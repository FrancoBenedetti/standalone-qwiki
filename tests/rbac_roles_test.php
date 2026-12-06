<?php
require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Auth.php';

use Qwiki\Core\Config;
use Qwiki\Core\Auth;

function assertTrue(bool $cond, string $message): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertRoleCaps(string $role, array $expected): void {
    $_SESSION['qwiki_instance'] = Auth::getInstanceIdentifier();
    $_SESSION['qwiki_user'] = $role === 'public' ? null : ['username' => 'test_' . $role, 'role' => $role];
    $_SESSION['qwiki_admin'] = ($role === 'admin');

    $actualRole = Auth::getUserRole();
    if ($actualRole !== $role) {
        fwrite(STDERR, "FAIL: expected getUserRole() === '{$role}', got '{$actualRole}'\n");
        exit(1);
    }

    $capsMap = Auth::getCapabilities();
    if (!is_array($capsMap) || count($capsMap) !== count($expected)) {
        fwrite(STDERR, "FAIL: role={$role} getCapabilities() count mismatch: expected " . count($expected) . ", got " . count($capsMap) . "\n");
        exit(1);
    }

    foreach ($expected as $method => $val) {
        $actual = Auth::$method();
        if ($actual !== $val) {
            fwrite(STDERR, "FAIL: role={$role} {$method}() expected " . var_export($val, true) . ", got " . var_export($actual, true) . "\n");
            exit(1);
        }
        $hasCap = Auth::hasCapability($method);
        if ($hasCap !== $val) {
            fwrite(STDERR, "FAIL: role={$role} hasCapability('{$method}') expected " . var_export($val, true) . ", got " . var_export($hasCap, true) . "\n");
            exit(1);
        }
        if (($capsMap[$method] ?? null) !== $val) {
            fwrite(STDERR, "FAIL: role={$role} getCapabilities()['{$method}'] expected " . var_export($val, true) . ", got " . var_export($capsMap[$method] ?? null, true) . "\n");
            exit(1);
        }
    }
}

function rrmdir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            rrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$testDir = sys_get_temp_dir() . '/qwiki_rbac_roles_test_' . bin2hex(random_bytes(4));
mkdir($testDir, 0755, true);
Config::init($testDir);
Auth::startSession();

try {
    // 1. VALID_ROLES constant
    assertTrue(
        Auth::VALID_ROLES === ['viewer', 'creator', 'reviewer', 'editor', 'admin'],
        'Auth::VALID_ROLES must match exact ordered role list'
    );

    // 2. Full capability matrix across all 6 states
    $matrix = [
        'public' => [
            'isLoggedIn'            => false,
            'isViewer'              => false,
            'isAdmin'               => false,
            'canViewDrafts'         => false,
            'canViewArchived'       => false,
            'canViewAdminOnlyNodes' => false,
            'canEditContent'        => false,
            'canSubmitForReview'    => false,
            'canPublish'            => false,
            'canDeleteContent'      => false,
            'canRestoreTrash'       => false,
            'canManageStructure'    => false,
            'canUsePostbox'         => false,
            'canViewActivityLog'    => false,
        ],
        'viewer' => [
            'isLoggedIn'            => true,
            'isViewer'              => true,
            'isAdmin'               => false,
            'canViewDrafts'         => false,
            'canViewArchived'       => false,
            'canViewAdminOnlyNodes' => false,
            'canEditContent'        => false,
            'canSubmitForReview'    => false,
            'canPublish'            => false,
            'canDeleteContent'      => false,
            'canRestoreTrash'       => false,
            'canManageStructure'    => false,
            'canUsePostbox'         => false,
            'canViewActivityLog'    => false,
        ],
        'creator' => [
            'isLoggedIn'            => true,
            'isViewer'              => true,
            'isAdmin'               => false,
            'canViewDrafts'         => true,
            'canViewArchived'       => false,
            'canViewAdminOnlyNodes' => false,
            'canEditContent'        => true,
            'canSubmitForReview'    => true,
            'canPublish'            => false,
            'canDeleteContent'      => false,
            'canRestoreTrash'       => false,
            'canManageStructure'    => false,
            'canUsePostbox'         => false,
            'canViewActivityLog'    => false,
        ],
        'reviewer' => [
            'isLoggedIn'            => true,
            'isViewer'              => true,
            'isAdmin'               => false,
            'canViewDrafts'         => true,
            'canViewArchived'       => true,
            'canViewAdminOnlyNodes' => false,
            'canEditContent'        => true,
            'canSubmitForReview'    => true,
            'canPublish'            => true,
            'canDeleteContent'      => true,
            'canRestoreTrash'       => true,
            'canManageStructure'    => false,
            'canUsePostbox'         => false,
            'canViewActivityLog'    => true,
        ],
        'editor' => [
            'isLoggedIn'            => true,
            'isViewer'              => true,
            'isAdmin'               => false,
            'canViewDrafts'         => true,
            'canViewArchived'       => true,
            'canViewAdminOnlyNodes' => false,
            'canEditContent'        => true,
            'canSubmitForReview'    => true,
            'canPublish'            => true,
            'canDeleteContent'      => true,
            'canRestoreTrash'       => true,
            'canManageStructure'    => true,
            'canUsePostbox'         => true,
            'canViewActivityLog'    => true,
        ],
        'admin' => [
            'isLoggedIn'            => true,
            'isViewer'              => true,
            'isAdmin'               => true,
            'canViewDrafts'         => true,
            'canViewArchived'       => true,
            'canViewAdminOnlyNodes' => true,
            'canEditContent'        => true,
            'canSubmitForReview'    => true,
            'canPublish'            => true,
            'canDeleteContent'      => true,
            'canRestoreTrash'       => true,
            'canManageStructure'    => true,
            'canUsePostbox'         => true,
            'canViewActivityLog'    => true,
        ],
    ];

    foreach ($matrix as $role => $expectedCaps) {
        assertRoleCaps($role, $expectedCaps);
    }

    // 3. Unknown capability returns false
    assertTrue(Auth::hasCapability('nonExistentCap') === false, 'Unknown capability must return false');

    // 4. Unknown role in session normalizes to viewer
    $_SESSION['qwiki_instance'] = Auth::getInstanceIdentifier();
    $_SESSION['qwiki_user'] = ['username' => 'legacy_user', 'role' => 'unknown_role'];
    $_SESSION['qwiki_admin'] = false;
    assertTrue(Auth::getUserRole() === 'viewer', 'Unknown role in session must normalize to viewer');
    assertTrue(Auth::canEditContent() === false, 'Normalized unknown role must not gain edit rights');

    // 5. Foreign instance session is rejected as public
    $_SESSION['qwiki_instance'] = '/some/foreign/instance';
    $_SESSION['qwiki_user'] = ['username' => 'foreign_admin', 'role' => 'admin'];
    $_SESSION['qwiki_admin'] = true;
    assertTrue(Auth::getUserRole() === 'public', 'Foreign instance session must return public role');
    assertTrue(Auth::canEditContent() === false, 'Foreign instance session must have no edit rights');
    assertTrue(Auth::isAdmin() === false, 'Foreign instance session must not be admin');

    // 6. addUser accepts all 5 roles and defaults unknown roles to viewer
    Config::saveUsers([
        'users' => [
            [
                'username' => 'admin',
                'role' => 'admin',
                'passwordHash' => password_hash('adminpass', PASSWORD_DEFAULT),
                'createdAt' => date('Y-m-d H:i:s'),
            ],
        ],
    ]);

    $_SESSION['qwiki_instance'] = Auth::getInstanceIdentifier();
    $_SESSION['qwiki_user'] = ['username' => 'admin', 'role' => 'admin'];
    $_SESSION['qwiki_admin'] = true;

    foreach (['viewer', 'creator', 'reviewer', 'editor', 'admin'] as $targetRole) {
        $uname = 'user_' . $targetRole;
        $res = Auth::addUser($uname, 'pass1234', $targetRole);
        assertTrue(!empty($res['success']), "addUser failed for role {$targetRole}: " . ($res['error'] ?? ''));
        $saved = Auth::getUser($uname);
        assertTrue($saved !== null && $saved['role'] === $targetRole, "Saved role mismatch for {$uname}");
    }

    $fallbackRes = Auth::addUser('user_invalid', 'pass1234', 'superuser');
    assertTrue(!empty($fallbackRes['success']), 'addUser with unknown role should succeed and normalize to viewer');
    $fallbackUser = Auth::getUser('user_invalid');
    assertTrue($fallbackUser !== null && $fallbackUser['role'] === 'viewer', 'Unknown role in addUser must default to viewer');

    // 7. Non-admin roles cannot call addUser
    foreach (['viewer', 'creator', 'reviewer', 'editor'] as $nonAdminRole) {
        $_SESSION['qwiki_user'] = ['username' => 'user_' . $nonAdminRole, 'role' => $nonAdminRole];
        $_SESSION['qwiki_admin'] = false;
        $denied = Auth::addUser('blocked_' . $nonAdminRole, 'pass1234', 'viewer');
        assertTrue(empty($denied['success']), "addUser must be denied for {$nonAdminRole}");
    }

    // 8. twoFactorPolicy === 'required_admins' applies strictly to admin, not editor/reviewer/creator
    $policyConfig = ['twoFactorPolicy' => 'required_admins'];
    foreach (['creator', 'reviewer', 'editor'] as $nonAdminRole) {
        Auth::logout();
        $loginRes = Auth::login('user_' . $nonAdminRole, 'pass1234', $policyConfig);
        assertTrue(!empty($loginRes['success']) && empty($loginRes['require2fa_setup']), "{$nonAdminRole} must not be forced into 2FA setup under required_admins");
        assertTrue(Auth::getUserRole() === $nonAdminRole, "Login must establish {$nonAdminRole} session role");
        assertTrue(Auth::isAdmin() === false, "{$nonAdminRole} session must not set isAdmin");
    }

    Auth::logout();
    $adminLoginRes = Auth::login('admin', 'adminpass', $policyConfig);
    assertTrue(!empty($adminLoginRes['success']) && !empty($adminLoginRes['require2fa_setup']), 'admin must require 2FA setup under required_admins');

    echo "ALL RBAC ROLES & CAPABILITY TESTS PASSED!\n";
} finally {
    Auth::logout();
    rrmdir($testDir);
}
