<?php
/**
 * Shared Create-Form & Soft-Delete Job Controller Actions Trait.
 * Eliminates repeated createJob() and deleteJob() across Admin and Recruiter traits.
 */

require_once dirname(__DIR__, 2) . '/Services/JobMutationService.php';

trait SharedJobActionsTrait {

    /**
     * Prepare job creation form state (role check, quota/KYC/scope checks, view payload) or null if already responded/redirected.
     *
     * @return array{view: string, data: array<string, mixed>, layout: string}|null
     */
    abstract protected function prepareCreateJobFormContext(): ?array;

    /**
     * Authorize job deletion for the current role & return deletion policy options, or null if already responded/redirected.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function authorizeJobDeletion(int $jobId, Job $jobModel): ?array;

    public function createJob(): void {
        $ctx = $this->prepareCreateJobFormContext();
        if ($ctx === null) {
            return;
        }
        $this->view($ctx['view'], $ctx['data'], $ctx['layout'] ?? 'dashboard');
    }

    public function deleteJob(string $id): void {
        $jobId = (int) $id;
        $jobModel = new Job();
        $policy = $this->authorizeJobDeletion($jobId, $jobModel);
        if ($policy === null) {
            return;
        }

        $job = $policy['job'];
        $hasApps = JobMutationService::softDeleteAndCascade($jobModel, $jobId, $job, $policy['cascade'] ?? []);
        $msg = $hasApps ? (string)$policy['msg_with_apps'] : (string)$policy['msg_empty'];

        if (!empty($policy['support_ajax']) && $this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }

        $this->flash('success', $msg);
        if (!empty($policy['redirect'])) {
            $this->redirect(url((string)$policy['redirect']));
        } else {
            $this->back();
        }
    }
}
