<?php
/**
 * Sync missing Row-Level Security metadata entries into `rls_policies`
 * covering all tables registered in App\Core\RowLevelSecurity::getPolicyMatrix().
 */
return static function (PDO $db): void {
    $hasTable = (int) $db->query("SHOW TABLES LIKE 'rls_policies'")->rowCount() > 0;
    if (!$hasTable) {
        return;
    }

    if (!class_exists(\App\Core\RowLevelSecurity::class)) {
        $rlsPath = dirname(__DIR__, 2) . '/app/Core/RowLevelSecurity.php';
        if (is_file($rlsPath)) {
            require_once $rlsPath;
        }
    }
    if (!class_exists(\App\Core\RowLevelSecurity::class)) {
        return;
    }

    $policies = \App\Core\RowLevelSecurity::getAllPolicies();
    $stmt = $db->prepare("
        INSERT INTO `rls_policies`
            (`table_name`, `rls_enabled`, `read_policy`, `write_policy`, `owner_column`, `tenant_column`, `public_read`, `access_roles`, `write_roles`, `enforcement_mode`)
        VALUES
            (:table_name, :rls_enabled, :read_policy, :write_policy, :owner_column, :tenant_column, :public_read, :access_roles, :write_roles, 'strict')
        ON DUPLICATE KEY UPDATE
            `rls_enabled` = VALUES(`rls_enabled`),
            `read_policy` = VALUES(`read_policy`),
            `write_policy` = VALUES(`write_policy`),
            `owner_column` = VALUES(`owner_column`),
            `tenant_column` = VALUES(`tenant_column`),
            `public_read` = VALUES(`public_read`),
            `access_roles` = VALUES(`access_roles`),
            `write_roles` = VALUES(`write_roles`)
    ");

    foreach ($policies as $tableName => $policy) {
        $stmt->execute([
            ':table_name'    => $tableName,
            ':rls_enabled'   => !empty($policy['rls_enabled']) ? 1 : 0,
            ':read_policy'   => (string) ($policy['read_policy'] ?? ''),
            ':write_policy'  => (string) ($policy['write_policy'] ?? ''),
            ':owner_column'  => $policy['owner_column'] ?? null,
            ':tenant_column' => $policy['tenant_column'] ?? null,
            ':public_read'   => !empty($policy['public_read']) ? 1 : 0,
            ':access_roles'  => implode(',', (array) ($policy['access_roles'] ?? ['admin'])),
            ':write_roles'   => implode(',', (array) ($policy['write_roles'] ?? ['admin'])),
        ]);
    }
};
