<?php

namespace App\Services\DataTransfer;

use PDO;
use Exception;
use App\Services\AuditService;

/**
 * Batch revert/undo lifecycle and batch failed-row error CSV export for DataTransferService.
 */
trait DataTransferBatchRevertTrait {

    /**
     * Revert / Undo a completed, stopped ('processing'), or failed import batch.
     * Deletes created rows (+ unreferenced auto-created companies/placeholder recruiters) and restores updated rows.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function revertBatch(int $batchId, int $userId = 1, array $options = []): array {
        $db = getDB();

        $stmt = $db->prepare("SELECT * FROM data_import_batches WHERE id = ? LIMIT 1");
        $stmt->execute([$batchId]);
        $batch = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$batch) {
            throw new Exception("Import batch #{$batchId} not found.");
        }

        if ($batch['status'] === 'reverted') {
            throw new Exception("Batch #{$batchId} has already been reverted.");
        }

        if (!in_array($batch['status'], ['completed', 'processing', 'failed'], true)) {
            throw new Exception("Batch #{$batchId} cannot be reverted from status: {$batch['status']}");
        }

        $targetStatus = ($options['target_status'] ?? 'reverted') === 'failed' ? 'failed' : 'reverted';
        $summaryReport = $options['summary_report'] ?? $batch['summary_report'];

        if (!empty($batch['staging_key'])) {
            self::cleanupStagedArtifacts(self::getImportStagingDir(), (string)$batch['staging_key']);
        }

        $itemStmt = $db->prepare("SELECT id, entity_type, record_id, action, original_data FROM data_import_batch_items WHERE batch_id = ? ORDER BY id DESC");
        $itemStmt->execute([$batchId]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        $db->beginTransaction();

        try {
            $deletedCount = 0;
            $restoredCount = 0;
            $createdIdsByEntity = [];
            $autoRecruiters = [];
            $autoCompanies = [];
            $autoGeo = [
                'talukas' => [],
                'districts' => [],
                'states' => [],
                'countries' => [],
            ];
            $autoBlogCats = [];
            $autoFaqCats = [];

            foreach ($items as $item) {
                $recordId = (int)$item['record_id'];
                if (!$recordId) continue;

                if ($item['action'] === 'created') {
                    $ent = (string)$item['entity_type'];
                    $createdIdsByEntity[$ent][$recordId] = true;
                    if (!empty($item['original_data'])) {
                        $meta = json_decode($item['original_data'], true);
                        if (is_array($meta)) {
                            if (!empty($meta['_auto_recruiter_id'])) {
                                $autoRecruiters[(int)$meta['_auto_recruiter_id']] = true;
                            }
                            if (!empty($meta['_auto_company_id'])) {
                                $autoCompanies[(int)$meta['_auto_company_id']] = true;
                            }
                            if (!empty($meta['_auto_taluka_id'])) {
                                $autoGeo['talukas'][(int)$meta['_auto_taluka_id']] = true;
                            }
                            if (!empty($meta['_auto_district_id'])) {
                                $autoGeo['districts'][(int)$meta['_auto_district_id']] = true;
                            }
                            if (!empty($meta['_auto_state_id'])) {
                                $autoGeo['states'][(int)$meta['_auto_state_id']] = true;
                            }
                            if (!empty($meta['_auto_country_id'])) {
                                $autoGeo['countries'][(int)$meta['_auto_country_id']] = true;
                            }
                            if (!empty($meta['_auto_blog_cat_id'])) {
                                $autoBlogCats[(int)$meta['_auto_blog_cat_id']] = true;
                            }
                            if (!empty($meta['_auto_faq_cat_id'])) {
                                $autoFaqCats[(int)$meta['_auto_faq_cat_id']] = true;
                            }
                        }
                    }
                    $deletedCount++;
                } elseif ($item['action'] === 'updated' && !empty($item['original_data'])) {
                    $snapshot = json_decode($item['original_data'], true);
                    if ($snapshot) {
                        self::restoreEntityRecord($item['entity_type'], $recordId, $snapshot, $db);
                        $restoredCount++;
                    }
                }
            }

            // Batch delete created primary entities in chunks of 500 across ALL 18 importable entities
            foreach ($createdIdsByEntity as $ent => $idSet) {
                $ids = array_keys($idSet);

                if ($ent === 'jobs') {
                    foreach (array_chunk($ids, 500) as $idChunk) {
                        $ph = implode(',', array_fill(0, count($idChunk), '?'));
                        $db->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($idChunk);
                    }
                } elseif ($ent === 'recruiters') {
                    foreach (array_chunk($ids, 500) as $idChunk) {
                        $ph = implode(',', array_fill(0, count($idChunk), '?'));
                        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id IN ({$ph})")->execute($idChunk);
                        $db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($idChunk);
                    }
                } elseif ($ent === 'users') {
                    foreach (array_chunk($ids, 500) as $idChunk) {
                        $ph = implode(',', array_fill(0, count($idChunk), '?'));
                        $db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($idChunk);
                    }
                } else {
                    $def = self::getEntityDefinition($ent);
                    $tbl = $def['table'] ?? '';
                    if ($tbl !== '') {
                        if ($ent === 'categories') {
                            foreach (array_chunk($ids, 500) as $idChunk) {
                                $ph = implode(',', array_fill(0, count($idChunk), '?'));
                                $db->prepare("UPDATE job_categories SET parent_id = NULL WHERE parent_id IN ({$ph})")->execute($idChunk);
                            }
                        }
                        foreach (array_chunk($ids, 500) as $idChunk) {
                            $ph = implode(',', array_fill(0, count($idChunk), '?'));
                            $db->prepare("DELETE FROM `{$tbl}` WHERE id IN ({$ph})")->execute($idChunk);
                        }
                    }
                }
            }

            // Remove auto-created helper parents ONLY if unreferenced
            if (!empty($autoRecruiters)) {
                foreach (array_chunk(array_keys($autoRecruiters), 500) as $rChunk) {
                    $ph = implode(',', array_fill(0, count($rChunk), '?'));
                    $db->prepare("DELETE FROM recruiter_profiles WHERE user_id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.recruiter_id = recruiter_profiles.user_id)")->execute($rChunk);
                    $db->prepare("DELETE FROM users WHERE id IN ({$ph}) AND role != 'admin' AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.recruiter_id = users.id)")->execute($rChunk);
                }
            }
            if (!empty($autoCompanies)) {
                foreach (array_chunk(array_keys($autoCompanies), 500) as $cChunk) {
                    $ph = implode(',', array_fill(0, count($cChunk), '?'));
                    $db->prepare("DELETE FROM recruiter_profiles WHERE company_id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM users u WHERE u.id = recruiter_profiles.user_id)")->execute($cChunk);
                    $db->prepare("DELETE FROM companies WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.company_id = companies.id) AND NOT EXISTS (SELECT 1 FROM recruiter_profiles rp WHERE rp.company_id = companies.id)")->execute($cChunk);
                }
            }
            if (!empty($autoGeo['talukas'])) {
                foreach (array_chunk(array_keys($autoGeo['talukas']), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM talukas WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM villages v WHERE v.taluka_id = talukas.id)")->execute($ch);
                }
            }
            if (!empty($autoGeo['districts'])) {
                foreach (array_chunk(array_keys($autoGeo['districts']), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM districts WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM talukas t WHERE t.district_id = districts.id)")->execute($ch);
                }
            }
            if (!empty($autoGeo['states'])) {
                foreach (array_chunk(array_keys($autoGeo['states']), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM states WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM districts d WHERE d.state_id = states.id)")->execute($ch);
                }
            }
            if (!empty($autoGeo['countries'])) {
                foreach (array_chunk(array_keys($autoGeo['countries']), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM countries WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM states s WHERE s.country_id = countries.id)")->execute($ch);
                }
            }
            if (!empty($autoBlogCats)) {
                foreach (array_chunk(array_keys($autoBlogCats), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM blog_categories WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM blogs b WHERE b.category_id = blog_categories.id)")->execute($ch);
                }
            }
            if (!empty($autoFaqCats)) {
                foreach (array_chunk(array_keys($autoFaqCats), 500) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $db->prepare("DELETE FROM faq_categories WHERE id IN ({$ph}) AND NOT EXISTS (SELECT 1 FROM faqs f WHERE f.category_id = faq_categories.id)")->execute($ch);
                }
            }

            if ($targetStatus === 'failed') {
                $uStmt = $db->prepare("
                    UPDATE data_import_batches 
                    SET status = 'failed', completed_at = COALESCE(completed_at, NOW()), summary_report = ?, reverted_at = NOW(), reverted_by = ? 
                    WHERE id = ?
                ");
                $uStmt->execute([$summaryReport, $userId, $batchId]);
            } else {
                $uStmt = $db->prepare("
                    UPDATE data_import_batches 
                    SET status = 'reverted', reverted_at = NOW(), reverted_by = ? 
                    WHERE id = ?
                ");
                $uStmt->execute([$userId, $batchId]);
            }

            $db->commit();

            if (class_exists('App\Services\AuditService')) {
                AuditService::log('data_import.reverted', "Import batch #{$batch['batch_code']} ({$targetStatus}): deleted {$deletedCount} records, restored {$restoredCount} records", 'data_import_batches', $batchId);
            }

            return [
                'success' => true,
                'batch_id' => $batchId,
                'batch_code' => $batch['batch_code'],
                'deleted_created_records' => $deletedCount,
                'restored_updated_records' => $restoredCount,
                'status' => $targetStatus
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Generate downloadable errors.csv from a completed batch or failed preview rows.
     */
    public static function exportBatchErrors(int $batchId): void {
        $db = getDB();
        $bStmt = $db->prepare("SELECT * FROM data_import_batches WHERE id = ?");
        $bStmt->execute([$batchId]);
        $batch = $bStmt->fetch(PDO::FETCH_ASSOC);

        if (!$batch) {
            throw new Exception("Batch #{$batchId} not found.");
        }

        $stmt = $db->prepare("SELECT * FROM data_import_batch_items WHERE batch_id = ? AND action = 'failed' ORDER BY row_number ASC, id ASC");
        $stmt->execute([$batchId]);
        $failedItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filename = "errors_{$batch['entity_type']}_{$batch['batch_code']}.csv";

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-Type: text/csv; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
        }

        $out = fopen('php://output', 'w');
        // UTF-8 BOM
        fwrite($out, "\xEF\xBB\xBF");

        $headersWritten = false;
        foreach ($failedItems as $item) {
            $rowData = !empty($item['row_data']) ? json_decode($item['row_data'], true) : [];
            if (!is_array($rowData)) $rowData = [];
            $rowData = \App\Core\Crypto::stripSensitiveExportFields($rowData);

            if (!$headersWritten) {
                $keys = array_keys($rowData);
                $keys = array_filter($keys, fn($k) => !str_starts_with((string)$k, '_'));
                fputcsv($out, array_map([self::class, 'sanitizeCsvCell'], array_merge(['line_number', 'error_reason'], $keys)));
                $headersWritten = true;
            }

            $rowValues = [];
            foreach ($rowData as $k => $v) {
                if (str_starts_with((string)$k, '_')) continue;
                $rowValues[] = self::sanitizeCsvCell($v);
            }

            fputcsv($out, array_merge([
                self::sanitizeCsvCell($item['row_number'] ?? ''),
                self::sanitizeCsvCell($item['error_message'] ?? ''),
            ], $rowValues));
        }

        if (!$headersWritten) {
            fputcsv($out, ['line_number', 'error_reason', 'message']);
            fputcsv($out, [1, 'No failed rows recorded in this batch.', 'Success']);
        }

        fclose($out);
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }
}
