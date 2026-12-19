<?php
/**
 * NexHire - Dashboard Controller (Role-based redirect)
 */
class DashboardController extends Controller {
    public function index(): void {
        $this->requireAuth();
        $role = Session::get('user_role');
        match ($role) {
            ROLE_JOBSEEKER => $this->redirect(url('/seeker/dashboard')),
            ROLE_RECRUITER => $this->redirect(url('/recruiter/dashboard')),
            ROLE_ADMIN     => $this->redirect(url('/admin/dashboard')),
            default        => $this->redirect(url('/login')),
        };
    }
}
