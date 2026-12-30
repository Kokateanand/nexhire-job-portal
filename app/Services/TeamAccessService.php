<?php
/**
 * NexHire - Multi-User Company Team Access & Seat Quota Service
 * Supports Owner, Admin, Hiring Manager, and Interviewer seats per verified/registered company,
 * enforcing subscription seat quotas, role-based capabilities, and invite workflows.
 */
class TeamAccessService {

    /** @var array<int, array|null> */
    private static array $memberContextCache = [];

    public static function clearMemberContextCache(?int $userId = null): void {
        if ($userId === null) {
            self::$memberContextCache = [];
        } else {
            unset(self::$memberContextCache[$userId]);
        }
    }

    public const ROLE_PERMISSIONS = [
        'owner'          => ['manage_team', 'manage_billing', 'manage_company', 'manage_jobs', 'manage_applicants', 'conduct_interviews', 'manage_ads'],
        'admin'          => ['manage_team', 'manage_billing', 'manage_company', 'manage_jobs', 'manage_applicants', 'conduct_interviews', 'manage_ads'],
        'hiring_manager' => ['manage_jobs', 'manage_applicants', 'conduct_interviews', 'manage_ads'],
        'interviewer'    => ['manage_applicants', 'conduct_interviews'],
    ];

    public static function isEnabled(): bool {
        return !function_exists('getSetting') || getSetting('company_teams_enabled', '1') === '1';
    }

    public static function isPanelMentionEnabled(): bool {
        return self::isEnabled() && (!function_exists('getSetting') || getSetting('company_team_allow_panel_auto_invite', '1') === '1');
    }

    public static function getRoleLabel(string $role): string {
        return match ($role) {
            'owner'          => 'Company Owner',
            'admin'          => 'Team Admin',
            'hiring_manager' => 'Hiring Manager',
            'interviewer'    => 'Interviewer / Panelist',
            default          => ucfirst(str_replace('_', ' ', $role)),
        };
    }

    /**
     * Resolve max team seats allowed for a company from active subscription plans or Admin default
     */
    public static function getCompanyMaxSeats(int $companyId): int {
        $defaultSeats = max(1, (int)(function_exists('getSetting') ? getSetting('company_team_default_max_seats', '5') : 5));
        if ($companyId <= 0) {
            return $defaultSeats;
        }

        $db = getDB();
        $stmt = $db->prepare("
            SELECT MAX(sp.max_team_seats) as plan_seats
            FROM recruiter_profiles rp
            JOIN user_subscriptions us ON us.user_id = rp.user_id AND us.status = 'active' AND (us.ends_at IS NULL OR us.ends_at > NOW())
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE rp.company_id = ?
        ");
        $stmt->execute([$companyId]);
        $planSeats = $stmt->fetchColumn();
        if ($planSeats !== false && $planSeats !== null && (int)$planSeats > 0) {
            return max($defaultSeats, (int)$planSeats);
        }

        return $defaultSeats;
    }

    /**
     * Ensure company owner has an active record in company_team_members (backfill guard)
     */
    public static function getMemberContext(int $userId): ?array {
        if ($userId <= 0) return null;
        if (array_key_exists($userId, self::$memberContextCache)) {
            return self::$memberContextCache[$userId];
        }
        $db = getDB();

        $stmt = $db->prepare("
            SELECT ctm.*, c.name as company_name, c.slug as company_slug
            FROM company_team_members ctm
            JOIN companies c ON c.id = ctm.company_id
            WHERE ctm.user_id = ? AND ctm.status = 'active'
            ORDER BY FIELD(ctm.team_role, 'owner', 'admin', 'hiring_manager', 'interviewer'), ctm.id ASC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return self::$memberContextCache[$userId] = $row;
        }

        // Legacy fallback: single recruiter profile mapped to company
        $rpStmt = $db->prepare("
            SELECT rp.company_id, c.name as company_name, c.slug as company_slug, u.email, u.full_name
            FROM recruiter_profiles rp
            JOIN companies c ON c.id = rp.company_id
            JOIN users u ON u.id = rp.user_id
            WHERE rp.user_id = ? AND rp.company_id IS NOT NULL AND rp.company_id > 0
            LIMIT 1
        ");
        $rpStmt->execute([$userId]);
        $legacy = $rpStmt->fetch(PDO::FETCH_ASSOC);
        if ($legacy) {
            $cid = (int)$legacy['company_id'];
            $chkOwner = $db->prepare("SELECT COUNT(*) FROM company_team_members WHERE company_id = ? AND status = 'active'");
            $chkOwner->execute([$cid]);
            // Security (A09-BUG-01): Only backfill as 'owner' for a legacy solo company with zero seats.
            // Never auto-promote unseated accounts to 'admin' on an already-claimed company.
            if ((int)$chkOwner->fetchColumn() !== 0) {
                return self::$memberContextCache[$userId] = null;
            }
            $role = 'owner';

            $db->prepare("
                INSERT IGNORE INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at)
                VALUES (?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())
            ")->execute([$cid, $userId, $userId, strtolower(trim($legacy['email'])), $legacy['full_name'], $role]);

            return self::$memberContextCache[$userId] = [
                'company_id'   => $cid,
                'user_id'      => $userId,
                'team_role'    => $role,
                'status'       => 'active',
                'company_name' => $legacy['company_name'],
                'company_slug' => $legacy['company_slug'],
            ];
        }

        return self::$memberContextCache[$userId] = null;
    }

    /**
     * Check whether a recruiter/team user holds a granular permission on their company workspace
     */
    public static function hasPermission(int $userId, string $permission): bool {
        if (!self::isEnabled()) {
            return true; // When teams feature is off, company owners have single-user access
        }
        $ctx = self::getMemberContext($userId);
        if (!$ctx) {
            // Security (STAT-A09-01): Fail closed if user points at an already-claimed company without an active seat.
            $db = getDB();
            $rpStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
            $rpStmt->execute([$userId]);
            $cid = (int)($rpStmt->fetchColumn() ?: 0);
            if ($cid > 0) {
                $chk = $db->prepare("SELECT COUNT(*) FROM company_team_members WHERE company_id = ? AND status = 'active'");
                $chk->execute([$cid]);
                if ((int)$chk->fetchColumn() > 0) {
                    return false;
                }
            }
            return true; // Genuine solo recruiter without company record yet (onboarding/profile creation)
        }
        $role = $ctx['team_role'] ?? 'owner';
        $allowed = self::ROLE_PERMISSIONS[$role] ?? self::ROLE_PERMISSIONS['owner'];
        if (!empty($ctx['permissions_json'])) {
            $custom = json_decode((string)$ctx['permissions_json'], true);
            if (is_array($custom)) {
                $allowed = $custom;
            }
        }
        return in_array($permission, $allowed, true);
    }

    /**
     * Verify owner OR active same-company team member permission (with strict multi-tenant boundary)
     */
    public static function canAccessCompanyResource(int $userId, int $ownerRecruiterId, ?int $companyId, string $permission): bool {
        if ($userId <= 0) {
            return false;
        }
        if ($userId === $ownerRecruiterId) {
            return self::hasPermission($userId, $permission);
        }
        if (!self::isEnabled() || !$companyId || $companyId <= 0) {
            return false;
        }
        $ctx = self::getMemberContext($userId);
        if (!$ctx || (int)$ctx['company_id'] !== (int)$companyId) {
            return false;
        }
        return self::hasPermission($userId, $permission);
    }

    /**
     * Resolve the accessible company ID for an active recruiter or company team seat.
     */
    public static function getAccessibleCompanyId(int $userId): int {
        if ($userId <= 0) {
            return 0;
        }
        $ctx = self::getMemberContext($userId);
        if (!empty($ctx['company_id'])) {
            return (int)$ctx['company_id'];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $cid = (int)($stmt->fetchColumn() ?: 0);
        if ($cid > 0) {
            $chk = $db->prepare("SELECT COUNT(*) FROM company_team_members WHERE company_id = ? AND status = 'active'");
            $chk->execute([$cid]);
            if ((int)$chk->fetchColumn() > 0) {
                return 0; // Unseated user must not read claimed company metrics/jobs (BUG-A10-01 / STAT-A09-01)
            }
        }
        return $cid;
    }

    /**
     * Parse @Name mentions inside Kanban / applicant notes and notify matching company teammates
     */
    public static function notifyMentionedTeammates(int $companyId, int $authorUserId, string $notesText, int $appId, int $jobId, string $jobTitle): int {
        if ($companyId <= 0 || !self::isPanelMentionEnabled() || !str_contains($notesText, '@')) {
            return 0;
        }
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ctm.user_id, COALESCE(u.full_name, ctm.full_name) as member_name
            FROM company_team_members ctm
            JOIN users u ON u.id = ctm.user_id
            WHERE ctm.company_id = ? AND ctm.status = 'active' AND ctm.user_id IS NOT NULL AND ctm.user_id != ?
        ");
        $stmt->execute([$companyId, $authorUserId]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($members)) {
            return 0;
        }

        $authorStmt = $db->prepare("SELECT full_name FROM users WHERE id = ? LIMIT 1");
        $authorStmt->execute([$authorUserId]);
        $authorName = (string)($authorStmt->fetchColumn() ?: 'Teammate');

        $notified = 0;
        $lowerNotes = strtolower($notesText);
        $notif = class_exists('Notification') ? new Notification() : null;

        foreach ($members as $m) {
            $full = trim((string)$m['member_name']);
            if ($full === '') continue;
            $tokens = preg_split('/\s+/', $full) ?: [];
            $matched = str_contains($lowerNotes, '@' . strtolower($full))
                || str_contains($lowerNotes, '@' . strtolower(str_replace(' ', '', $full)));
            if (!$matched) {
                foreach ($tokens as $tok) {
                    if (strlen($tok) >= 2 && str_contains($lowerNotes, '@' . strtolower($tok))) {
                        $matched = true;
                        break;
                    }
                }
            }

            if ($matched) {
                if ($notif) {
                    $notif->send(
                        (int)$m['user_id'],
                        "Mentioned by {$authorName}",
                        "{$authorName} mentioned you in candidate notes for \"{$jobTitle}\" (App #{$appId}).",
                        'team_mention',
                        url('/recruiter/applicants/' . $jobId),
                        'fa-at'
                    );
                }
                $notified++;
            }
        }
        return $notified;
    }

    /**
     * List active and pending seats for a company
     */
    public static function getCompanyTeam(int $companyId): array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ctm.*,
                   u.full_name as user_full_name, u.profile_photo, u.last_login_at,
                   inv.full_name as invited_by_name
            FROM company_team_members ctm
            LEFT JOIN users u ON u.id = ctm.user_id
            LEFT JOIN users inv ON inv.id = ctm.invited_by
            WHERE ctm.company_id = ? AND ctm.status != 'declined'
            ORDER BY FIELD(ctm.status, 'active', 'pending', 'revoked'), FIELD(ctm.team_role, 'owner', 'admin', 'hiring_manager', 'interviewer'), ctm.id ASC
        ");
        $stmt->execute([$companyId]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $usedSeats = 0;
        foreach ($members as $m) {
            if (in_array($m['status'], ['active', 'pending'], true)) {
                $usedSeats++;
            }
        }
        $maxSeats = self::getCompanyMaxSeats($companyId);

        return [
            'members'   => $members,
            'used'      => $usedSeats,
            'max_seats' => $maxSeats,
            'remaining' => max(0, $maxSeats - $usedSeats),
        ];
    }

    /**
     * Invite a new teammate by email into a company workspace
     */
    public static function inviteMember(int $companyId, int $inviterId, string $email, string $fullName, string $teamRole): array {
        if (!self::isEnabled()) {
            return ['success' => false, 'error' => 'Company team collaboration is disabled by administrator.'];
        }
        if (!self::hasPermission($inviterId, 'manage_team')) {
            return ['success' => false, 'error' => 'Only Company Owners or Team Admins can invite teammates.'];
        }

        $cleanEmail = strtolower(trim($email));
        if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Please enter a valid teammate email address.'];
        }
        if (!in_array($teamRole, ['admin', 'hiring_manager', 'interviewer'], true)) {
            $teamRole = 'hiring_manager';
        }

        $db = getDB();
        $teamData = self::getCompanyTeam($companyId);

        // Check existing seat record for this company + email
        $chkStmt = $db->prepare("SELECT * FROM company_team_members WHERE company_id = ? AND email = ? LIMIT 1");
        $chkStmt->execute([$companyId, $cleanEmail]);
        $existing = $chkStmt->fetch(PDO::FETCH_ASSOC);

        if ($existing && in_array($existing['status'], ['active', 'pending'], true)) {
            return ['success' => false, 'error' => 'This email already holds an active or pending seat in your company team.'];
        }

        if ($teamData['used'] >= $teamData['max_seats']) {
            return ['success' => false, 'error' => "Seat limit reached ({$teamData['used']}/{$teamData['max_seats']}). Upgrade your plan or contact admin to increase team seats."];
        }

        $token = bin2hex(random_bytes(24));
        $name = trim($fullName) ?: ucfirst(explode('@', $cleanEmail)[0]);

        if ($existing) {
            $db->prepare("
                UPDATE company_team_members
                SET invited_by = ?, full_name = ?, team_role = ?, invite_token = ?, status = 'pending', invited_at = NOW(), accepted_at = NULL
                WHERE id = ?
            ")->execute([$inviterId, $name, $teamRole, $token, (int)$existing['id']]);
            $memberId = (int)$existing['id'];
        } else {
            $db->prepare("
                INSERT INTO company_team_members (company_id, invited_by, email, full_name, team_role, invite_token, status, invited_at)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())
            ")->execute([$companyId, $inviterId, $cleanEmail, $name, $teamRole, $token]);
            $memberId = (int)$db->lastInsertId();
        }

        self::dispatchInviteNotifications($companyId, $inviterId, $cleanEmail, $name, $teamRole, $token);

        return ['success' => true, 'member_id' => $memberId, 'invite_token' => $token, 'accept_url' => url('/team/invite/accept/' . $token)];
    }

    public static function resendInvite(int $companyId, int $actorId, int $memberId): array {
        if (!self::hasPermission($actorId, 'manage_team')) {
            return ['success' => false, 'error' => 'Unauthorized to manage team invitations.'];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM company_team_members WHERE id = ? AND company_id = ? LIMIT 1");
        $stmt->execute([$memberId, $companyId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m || $m['status'] !== 'pending') {
            return ['success' => false, 'error' => 'Pending invitation not found.'];
        }
        $token = $m['invite_token'] ?: bin2hex(random_bytes(24));
        $db->prepare("UPDATE company_team_members SET invite_token = ?, invited_at = NOW() WHERE id = ?")->execute([$token, $memberId]);
        self::dispatchInviteNotifications($companyId, $actorId, $m['email'], (string)$m['full_name'], $m['team_role'], $token);
        return ['success' => true, 'message' => 'Invitation resent to ' . $m['email']];
    }

    public static function acceptInviteByToken(string $token, int $userId): array {
        if ($token === '' || $userId <= 0) {
            return ['success' => false, 'error' => 'Invalid invitation token.'];
        }
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ctm.*, c.name as company_name
            FROM company_team_members ctm
            JOIN companies c ON c.id = ctm.company_id
            WHERE ctm.invite_token = ? AND ctm.status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $invite = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$invite) {
            return ['success' => false, 'error' => 'Team invitation has expired, been revoked, or was already accepted.'];
        }

        $uStmt = $db->prepare("SELECT id, email, full_name, role, mobile FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $uStmt->execute([$userId]);
        $user = \App\Core\Crypto::decryptRow($uStmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false);
        if (!$user || $user['role'] !== ROLE_RECRUITER) {
            return ['success' => false, 'error' => 'Please sign in or register with a Recruiter account to accept a company team seat.'];
        }
        if (strtolower(trim($user['email'])) !== strtolower(trim($invite['email']))) {
            return ['success' => false, 'error' => 'This invitation was sent to ' . $invite['email'] . '. Please log in with that email address.'];
        }

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE company_team_members
                SET user_id = ?, full_name = ?, status = 'active', accepted_at = NOW(), invite_token = NULL
                WHERE id = ?
            ")->execute([$userId, $user['full_name'], (int)$invite['id']]);

            // Attach recruiter_profiles to this company
            $rpChk = $db->prepare("SELECT id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
            $rpChk->execute([$userId]);
            if ($rpChk->fetchColumn()) {
                $db->prepare("UPDATE recruiter_profiles SET company_id = ?, designation = COALESCE(NULLIF(designation, ''), ?) WHERE user_id = ?")
                   ->execute([(int)$invite['company_id'], self::getRoleLabel($invite['team_role']), $userId]);
            } else {
                $db->prepare("
                    INSERT INTO recruiter_profiles (user_id, company_id, designation, phone, account_type, hiring_for, created_at, updated_at)
                    VALUES (?, ?, ?, ?, 'company', 'own_company', NOW(), NOW())
                ")->execute([$userId, (int)$invite['company_id'], self::getRoleLabel($invite['team_role']), \App\Core\Crypto::encryptField((string)($user['mobile'] ?? ''), 'recruiter_profiles.phone', false) ?? '']);
            }
            $db->commit();
            self::clearMemberContextCache($userId);

            if (class_exists('Session')) {
                Session::remove('pending_team_invite');
            }
            return ['success' => true, 'company_id' => (int)$invite['company_id'], 'company_name' => $invite['company_name'], 'team_role' => $invite['team_role']];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return ['success' => false, 'error' => 'Failed to accept invitation: ' . $e->getMessage()];
        }
    }

    public static function updateMemberRole(int $companyId, int $actorId, int $memberId, string $newRole): array {
        if (!self::hasPermission($actorId, 'manage_team')) {
            return ['success' => false, 'error' => 'Unauthorized to change team roles.'];
        }
        if (!in_array($newRole, ['admin', 'hiring_manager', 'interviewer'], true)) {
            return ['success' => false, 'error' => 'Invalid team role selected.'];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM company_team_members WHERE id = ? AND company_id = ? LIMIT 1");
        $stmt->execute([$memberId, $companyId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            return ['success' => false, 'error' => 'Team member not found.'];
        }
        if ($m['team_role'] === 'owner') {
            return ['success' => false, 'error' => 'Company Owner role cannot be reassigned here.'];
        }
        $db->prepare("UPDATE company_team_members SET team_role = ? WHERE id = ?")->execute([$newRole, $memberId]);
        if (!empty($m['user_id'])) {
            self::clearMemberContextCache((int)$m['user_id']);
        }
        return ['success' => true, 'message' => 'Team role updated to ' . self::getRoleLabel($newRole)];
    }

    public static function removeMember(int $companyId, int $actorId, int $memberId): array {
        if (!self::hasPermission($actorId, 'manage_team')) {
            return ['success' => false, 'error' => 'Unauthorized to remove team members.'];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM company_team_members WHERE id = ? AND company_id = ? LIMIT 1");
        $stmt->execute([$memberId, $companyId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            return ['success' => false, 'error' => 'Team member not found.'];
        }
        if ($m['team_role'] === 'owner' || (int)$m['user_id'] === $actorId) {
            return ['success' => false, 'error' => 'Cannot revoke your own seat or the primary Company Owner seat.'];
        }
        $db->prepare("UPDATE company_team_members SET status = 'revoked', invite_token = NULL WHERE id = ?")->execute([$memberId]);
        if (!empty($m['user_id'])) {
            $db->prepare("UPDATE recruiter_profiles SET company_id = NULL WHERE user_id = ? AND company_id = ?")
               ->execute([(int)$m['user_id'], $companyId]);
            self::clearMemberContextCache((int)$m['user_id']);
        }
        return ['success' => true, 'message' => 'Team member seat revoked successfully.'];
    }

    private static function dispatchInviteNotifications(int $companyId, int $inviterId, string $email, string $name, string $role, string $token): void {
        try {
            $db = getDB();
            $cStmt = $db->prepare("SELECT name FROM companies WHERE id = ? LIMIT 1");
            $cStmt->execute([$companyId]);
            $compName = (string)($cStmt->fetchColumn() ?: 'Company');

            $uStmt = $db->prepare("SELECT full_name FROM users WHERE id = ? LIMIT 1");
            $uStmt->execute([$inviterId]);
            $inviterName = (string)($uStmt->fetchColumn() ?: 'Team Admin');

            $acceptUrl = function_exists('url') ? url('/team/invite/accept/' . $token) : ('/team/invite/accept/' . $token);

            if (class_exists('Mailer')) {
                Mailer::sendTemplate('team_invitation', $email, $name, [
                    'invitee_name' => $name,
                    'inviter_name' => $inviterName,
                    'company_name' => $compName,
                    'team_role'    => self::getRoleLabel($role),
                    'accept_url'   => $acceptUrl,
                ], 1);
            }

            $tuStmt = $db->prepare("SELECT id, role FROM users WHERE LOWER(email) = ? LIMIT 1");
            $tuStmt->execute([strtolower($email)]);
            $targetUser = $tuStmt->fetch(PDO::FETCH_ASSOC);
            if ($targetUser && class_exists('Notification')) {
                (new Notification())->send(
                    (int)$targetUser['id'],
                    "Team Invite from {$compName}",
                    "{$inviterName} invited you to join {$compName} as " . self::getRoleLabel($role) . ".",
                    'team_invite',
                    $acceptUrl,
                    'fa-users-cog'
                );
            }
        } catch (\Throwable $e) {
            error_log('TeamAccessService notify error: ' . $e->getMessage());
        }
    }
}
