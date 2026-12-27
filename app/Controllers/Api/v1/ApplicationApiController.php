<?php
/**
 * NexHire - Version 1 Application API Controller
 * Candidacy lifecycle endpoints (submit application, list applications, view details).
 */

namespace App\Controllers\Api\v1;

use App\Controllers\Api\BaseApiController;
use Application;
use Job;
use Throwable;

class ApplicationApiController extends BaseApiController {

    /**
     * List applications for current user (candidate submissions or recruiter received)
     * GET /api/v1/applications
     */
    public function index(): void {
        $user = $this->requireAuthenticatedUser();
        $page = max(1, (int)($this->input('page') ?? 1));
        $perPage = min(50, max(1, (int)($this->input('per_page') ?? 15)));

        try {
            $appModel = new Application();

            if ($user['role'] === 'jobseeker') {
                $applications = $appModel->getBySeeker((int)$user['id'], $page, $perPage);
                $total = (int)($applications['total'] ?? 0);
                $appData = $applications['data'] ?? $applications;
            } else {
                $recApps = $appModel->getRecruiterApplicationsPage((int)$user['id'], $page, $perPage);
                $total = (int)$recApps['total'];
                $appData = $recApps['data'];
            }

            $meta = $this->paginationMeta($total, $page, $perPage);
            $this->respondSuccess($appData, 'Applications retrieved', $meta);

        } catch (Throwable $e) {
            $this->respondServerError('Failed to list applications', $e);
        }
    }

    /**
     * Get application details
     * GET /api/v1/applications/{id}
     */
    public function show(string|int $id): void {
        $user = $this->requireAuthenticatedUser();
        $appId = (int)$id;

        try {
            $appModel = new Application();
            $app = $appModel->findById($appId);

            if (!$app) {
                $this->respondNotFound("Application #{$appId} not found");
                return;
            }

            // Verify access permission
            $isCandidate = (int)$app['jobseeker_id'] === $user['id'];
            $isEmployer = false;
            if ($user['role'] === 'recruiter') {
                $job = (new Job())->findById((int)$app['job_id']);
                $isEmployer = $job && ((int)$job['recruiter_id'] === $user['id']);
            }
            $isAdmin = false;
            if ($user['role'] === 'admin') {
                $isAdmin = class_exists('\AdminScopeService') 
                    ? \AdminScopeService::canAccessEntity('jobs', (int)$app['job_id'], (int)$user['id'])
                    : true;
            }

            if (!$isCandidate && !$isEmployer && !$isAdmin) {
                $this->respondForbidden("You do not have permission to view Application #{$appId}");
                return;
            }

            // Security & Privacy: If candidate is viewing, never expose confidential recruiter notes or internal evaluation rating
            if ($user['role'] === 'jobseeker') {
                unset($app['recruiter_notes'], $app['internal_notes'], $app['rating']);
            }

            $this->respondSuccess($app, 'Application details retrieved');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to get application', $e);
        }
    }

    /**
     * Submit application to a job
     * POST /api/v1/jobs/{id}/apply
     */
    public function apply(string|int $id): void {
        $user = $this->requireAuthenticatedUser(['jobseeker']);
        $jobId = (int)$id;

        try {
            if (!class_exists('ApplicationService') && defined('APP_PATH') && file_exists(APP_PATH . '/Services/ApplicationService.php')) {
                require_once APP_PATH . '/Services/ApplicationService.php';
            }

            $body = $this->getJsonBody();
            $coverLetter = htmlspecialchars(trim((string)($body['cover_letter'] ?? '')), ENT_QUOTES, 'UTF-8');
            $resumePath = isset($body['resume_path']) ? (string)$body['resume_path'] : null;
            $screeningAnswers = is_array($body['screening_answers'] ?? null) ? $body['screening_answers'] : [];

            $appService = new ApplicationService();
            $res = $appService->apply($jobId, (int)$user['id'], $resumePath, $coverLetter, $screeningAnswers);

            if (empty($res['success'])) {
                $errMsg = (string)($res['error'] ?? 'Failed to submit application.');
                $lowerErr = strtolower($errMsg);
                if (str_contains($lowerErr, 'already applied') || str_contains($lowerErr, 'previously withdrawn')) {
                    $this->respondError($errMsg, 409, [], 'ALREADY_APPLIED');
                    return;
                }
                if (
                    str_contains($lowerErr, 'blocked this employer')
                    || str_contains($lowerErr, 'cannot apply to their own')
                    || str_contains($lowerErr, 'not eligible')
                    || str_contains($lowerErr, 'unauthorized')
                ) {
                    $this->respondForbidden($errMsg);
                    return;
                }
                if (
                    str_contains($lowerErr, 'not found')
                    || str_contains($lowerErr, 'no longer active')
                    || str_contains($lowerErr, 'removed or deactivated')
                    || str_contains($lowerErr, 'employer account is inactive')
                ) {
                    $this->respondNotFound($errMsg);
                    return;
                }
                $this->respondError($errMsg, 422, [], 'APPLICATION_VALIDATION_ERROR');
                return;
            }

            $appModel = new Application();
            $newApplication = $appModel->findById((int)($res['application_id'] ?? 0));
            if ($newApplication) {
                unset($newApplication['recruiter_notes'], $newApplication['internal_notes'], $newApplication['rating']);
            }
            $this->respondCreated($newApplication, 'Application submitted successfully');

        } catch (Throwable $e) {
            $this->respondServerError('Failed to submit application', $e);
        }
    }
}
