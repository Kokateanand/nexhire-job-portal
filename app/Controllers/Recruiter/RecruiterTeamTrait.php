<?php
/**
 * NexHire - Recruiter Team Collaboration & Referral Program Trait
 */
trait RecruiterTeamTrait {

    public function team(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();

        if (!TeamAccessService::isEnabled()) {
            $this->flash('info', 'Company team management is currently disabled by administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $company = (new Company())->getByRecruiterId($userId);
        if (!$company) {
            $this->flash('info', 'Please complete your company profile first before inviting team members.');
            $this->redirect(url('/recruiter/company'));
            return;
        }

        $teamData = TeamAccessService::getCompanyTeam((int)$company['id']);
        $memberCtx = TeamAccessService::getMemberContext($userId);
        $canManageTeam = TeamAccessService::hasPermission($userId, 'manage_team');

        $this->view('recruiter.team', [
            'pageTitle'     => 'Company Team & Hiring Seats',
            'company'       => $company,
            'team'          => $teamData,
            'memberContext' => $memberCtx,
            'canManageTeam' => $canManageTeam,
        ], 'dashboard');
    }

    public function inviteTeamMember(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $userId = (int)Session::userId();

        $company = (new Company())->getByRecruiterId($userId);
        if (!$company) {
            $this->flash('error', 'Company profile required before inviting teammates.');
            $this->redirect(url('/recruiter/company'));
            return;
        }

        $email = trim((string)$this->input('email', ''));
        $fullName = trim((string)$this->input('full_name', ''));
        $teamRole = trim((string)$this->input('team_role', 'hiring_manager'));

        $res = TeamAccessService::inviteMember((int)$company['id'], $userId, $email, $fullName, $teamRole);
        if ($res['success']) {
            $this->flash('success', "Invitation dispatched to {$email}! Invite link: " . $res['accept_url']);
        } else {
            $this->flash('error', $res['error'] ?? 'Could not send invitation.');
        }
        $this->redirect(url('/recruiter/team'));
    }

    public function updateTeamMemberRole(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $userId = (int)Session::userId();
        $company = (new Company())->getByRecruiterId($userId);
        if (!$company) {
            $this->redirect(url('/recruiter/team'));
            return;
        }

        $newRole = trim((string)$this->input('team_role', 'hiring_manager'));
        $res = TeamAccessService::updateMemberRole((int)$company['id'], $userId, (int)$id, $newRole);
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? 'Action completed.');
        $this->redirect(url('/recruiter/team'));
    }

    public function removeTeamMember(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $userId = (int)Session::userId();
        $company = (new Company())->getByRecruiterId($userId);
        if (!$company) {
            $this->redirect(url('/recruiter/team'));
            return;
        }

        $res = TeamAccessService::removeMember((int)$company['id'], $userId, (int)$id);
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? 'Action completed.');
        $this->redirect(url('/recruiter/team'));
    }

    public function resendTeamInvite(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $userId = (int)Session::userId();
        $company = (new Company())->getByRecruiterId($userId);
        if (!$company) {
            $this->redirect(url('/recruiter/team'));
            return;
        }

        $res = TeamAccessService::resendInvite((int)$company['id'], $userId, (int)$id);
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? 'Action completed.');
        $this->redirect(url('/recruiter/team'));
    }

    public function referrals(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!ReferralService::isEnabled()) {
            $this->flash('info', 'Referral program is currently paused by administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $userId = (int)Session::userId();
        $summary = ReferralService::getWalletSummary($userId);
        $this->view('referrals.index', [
            'pageTitle'      => 'Refer & Earn — Credit Wallet',
            'summary'        => $summary,
            'dashboardUrl'   => url('/recruiter/dashboard'),
            'roleLabel'      => 'Employer / Recruiter',
            'referrerReward' => ReferralService::getReferrerReward(),
            'refereeReward'  => ReferralService::getRefereeReward(),
        ], 'dashboard');
    }
}
