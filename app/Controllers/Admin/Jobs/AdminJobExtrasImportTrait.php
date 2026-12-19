<?php
/**
 * Trait AdminJobExtrasImportTrait
 * Job alerts and interview questions moderation.
 */
trait AdminJobExtrasImportTrait {

    public function jobAlerts(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        $overview = JobAlertService::getAdminAlertsOverview();
        $this->view('admin.job-alerts', [
            'pageTitle' => 'Job Alerts Management',
            'alerts' => $overview['alerts'],
            'totalActive' => $overview['totalActive'],
        ], 'dashboard');
    }

    public function deleteJobAlert(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        if (!$this->validateCsrf()) return;
        JobAlertService::deleteAlertById((int)$id);
        $this->flash('success', 'Alert deleted.'); $this->redirect(url('/admin/job-alerts'));
    }

    public function interviewQuestions(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        $allowedStatuses = ['pending', 'approved', 'rejected'];
        $rawStatus = $_GET['status'] ?? 'pending';
        $status = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'pending';
        $listData = \App\Services\InterviewQuestionService::listForAdmin($status);
        $this->view('admin.interview-questions', [
            'pageTitle' => 'Interview Questions',
            'questions' => $listData['questions'],
            'status' => $status,
            'counts' => $listData['counts'],
        ], 'dashboard');
    }

    public function approveInterviewQuestion(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        if (!$this->validateCsrf()) return;
        \App\Services\InterviewQuestionService::setQuestionStatus((int)$id, 'approved');
        $this->flash('success', 'Question approved.'); $this->redirect(url('/admin/interview-questions'));
    }

    public function rejectInterviewQuestion(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('jobs')) return;
        if (!$this->validateCsrf()) return;
        \App\Services\InterviewQuestionService::setQuestionStatus((int)$id, 'rejected');
        $this->flash('success', 'Question rejected.'); $this->redirect(url('/admin/interview-questions'));
    }

    public function updateInterviewQuestion(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['jobs', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        $companyName = trim((string)$this->input('company_name_text', ''));
        $updated = \App\Services\InterviewQuestionService::updateQuestionForAdmin(
            (int)$id,
            $companyName,
            (string)$this->input('role_title', ''),
            (string)$this->input('question', ''),
            $this->input('answer_hint', '') ?: null,
            (string)$this->input('difficulty', 'medium'),
            (string)$this->input('question_type', 'technical')
        );
        if (!$updated) {
            $this->flash('error', 'Question not found.');
            $this->redirect(url('/admin/interview-questions'));
            return;
        }

        $this->flash('success', 'Question updated successfully!');
        $this->redirect(url('/admin/interview-questions'));
    }

    public function deleteInterviewQuestion(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['jobs', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        \App\Services\InterviewQuestionService::deleteQuestionById((int)$id);
        $this->flash('success', 'Question deleted successfully!');
        $this->redirect(url('/admin/interview-questions'));
    }
}
