<?php
require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Auth.php';
require_once __DIR__ . '/../lib/Core/Navigation.php';
require_once __DIR__ . '/../lib/Core/ExtensionManager.php';

use Qwiki\Core\Config;
use Qwiki\Core\Auth;
use Qwiki\Core\ExtensionManager;

function assertTrue(bool $cond, string $message): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function setSessionRole(string $role, string $username = ''): void {
    $_SESSION['qwiki_instance'] = Auth::getInstanceIdentifier();
    if ($role === 'public') {
        $_SESSION['qwiki_user'] = null;
        $_SESSION['qwiki_admin'] = false;
        return;
    }
    $_SESSION['qwiki_user'] = [
        'username' => $username !== '' ? $username : ('user_' . $role),
        'role' => $role,
    ];
    $_SESSION['qwiki_admin'] = ($role === 'admin');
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

$repoRoot = realpath(__DIR__ . '/..');
$testDir = sys_get_temp_dir() . '/qwiki_rbac_ext_test_' . bin2hex(random_bytes(4));
mkdir($testDir . '/content/general', 0755, true);
mkdir($testDir . '/data', 0755, true);
mkdir($testDir . '/uploads', 0755, true);

// Copy assets/extensions symlink or point Config::init to testDir while ExtensionManager uses repoRoot/assets/extensions
// Note: ExtensionManager uses Config::getBaseDir() . '/assets/extensions'
symlink($repoRoot . '/assets', $testDir . '/assets');

$sampleMd = "# Intro\nHello world\n";
file_put_contents($testDir . '/content/general/intro.md', $sampleMd);

$config = [
    'title' => 'RBAC Extensions Test',
    'users' => [],
    'books' => [
        [
            'id' => 'general',
            'title' => 'General',
            'allowComments' => true,
            'allowTalk' => true,
            'items' => [
                [
                    'title' => 'Intro',
                    'slug' => 'intro',
                    'type' => 'markdown',
                    'file' => 'content/general/intro.md',
                    'status' => 'published',
                    'docId' => 'doc-intro-1',
                ],
            ],
        ],
    ],
];
file_put_contents($testDir . '/qwiki.json', json_encode($config, JSON_PRETTY_PRINT));

Config::init($testDir);
Auth::startSession();

try {
    $extManager = new ExtensionManager($testDir);
    $extManager->discover();

    // ---------------------------------------------------------
    // 1. ExtensionManager::canAccessUtility() across all roles
    // ---------------------------------------------------------
    assertTrue(
        method_exists($extManager, 'canAccessUtility'),
        'ExtensionManager::canAccessUtility() method must exist'
    );

    $postboxManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-postbox/manifest.json'), true);
    $activityManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-activity-log/manifest.json'), true);
    $revisionsManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-revisions/manifest.json'), true);
    $backupManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-backup/manifest.json'), true);

    $expectedMatrix = [
        'public'   => ['postbox' => false, 'activity' => false, 'revisions' => false, 'backup' => false],
        'viewer'   => ['postbox' => false, 'activity' => false, 'revisions' => false, 'backup' => false],
        'creator'  => ['postbox' => false, 'activity' => false, 'revisions' => true,  'backup' => false],
        'reviewer' => ['postbox' => false, 'activity' => true,  'revisions' => true,  'backup' => false],
        'editor'   => ['postbox' => true,  'activity' => true,  'revisions' => true,  'backup' => false],
        'admin'    => ['postbox' => true,  'activity' => true,  'revisions' => true,  'backup' => true],
    ];

    foreach ($expectedMatrix as $role => $expects) {
        setSessionRole($role);
        assertTrue(
            $extManager->canAccessUtility($postboxManifest) === $expects['postbox'],
            "canAccessUtility(tool-postbox) for role={$role}"
        );
        assertTrue(
            $extManager->canAccessUtility($activityManifest) === $expects['activity'],
            "canAccessUtility(tool-activity-log) for role={$role}"
        );
        assertTrue(
            $extManager->canAccessUtility($revisionsManifest) === $expects['revisions'],
            "canAccessUtility(tool-revisions) for role={$role}"
        );
        assertTrue(
            $extManager->canAccessUtility($backupManifest) === $expects['backup'],
            "canAccessUtility(tool-backup) for role={$role}"
        );
    }

    // Synthetic allowedRoles test
    $allowedRolesUtil = ['id' => 'custom', 'allowedRoles' => ['reviewer', 'editor']];
    setSessionRole('creator');
    assertTrue($extManager->canAccessUtility($allowedRolesUtil) === false, 'allowedRoles denies creator');
    setSessionRole('reviewer');
    assertTrue($extManager->canAccessUtility($allowedRolesUtil) === true, 'allowedRoles allows reviewer');
    setSessionRole('editor');
    assertTrue($extManager->canAccessUtility($allowedRolesUtil) === true, 'allowedRoles allows editor');

    // renderHeaderUtilityButtons(false) respects canAccessUtility for non-admin roles
    setSessionRole('editor');
    ob_start();
    $extManager->renderHeaderUtilityButtons(false);
    $editorBtns = ob_get_clean();
    assertTrue(strpos($editorBtns, 'btn-util-postbox') !== false, 'Editor sees postbox button');
    assertTrue(strpos($editorBtns, 'btn-util-activity_log') !== false, 'Editor sees activity_log button');
    assertTrue(strpos($editorBtns, 'btn-util-backup') === false, 'Editor does not see backup button');

    setSessionRole('reviewer');
    ob_start();
    $extManager->renderHeaderUtilityButtons(false);
    $reviewerBtns = ob_get_clean();
    assertTrue(strpos($reviewerBtns, 'btn-util-postbox') === false, 'Reviewer does not see postbox button');
    assertTrue(strpos($reviewerBtns, 'btn-util-activity_log') !== false, 'Reviewer sees activity_log button');

    setSessionRole('viewer');
    ob_start();
    $extManager->renderHeaderUtilityButtons(false);
    $viewerBtns = ob_get_clean();
    assertTrue(strpos($viewerBtns, 'btn-util-postbox') === false, 'Viewer does not see postbox button');
    assertTrue(strpos($viewerBtns, 'btn-util-activity_log') === false, 'Viewer does not see activity_log button');

    // ---------------------------------------------------------
    // 2. Handler Authorization & Creation Status Checks
    // ---------------------------------------------------------
    $runHandler = function (string $action, array $post = [], array $get = []) use ($extManager): array {
        $_POST = $post;
        $_GET = $get;
        $_REQUEST = array_merge($get, $post, ['action' => $action]);
        ob_start();
        $extManager->handleAction($action, $_REQUEST);
        $out = ob_get_clean();
        $decoded = json_decode($out, true);
        return is_array($decoded) ? $decoded : ['_raw' => $out];
    };

    // 2a. tool-postbox (postboxJsonReply calls exit, so invoke via isolated PHP subprocess)
    $runPostboxSubprocess = function (string $role) use ($repoRoot, $testDir): array {
        $script = <<<'PHP'
<?php
$repoRoot = $argv[1];
$testDir  = $argv[2];
$role     = $argv[3];
require_once $repoRoot . '/lib/Core/Config.php';
require_once $repoRoot . '/lib/Core/Auth.php';
require_once $repoRoot . '/lib/Core/Navigation.php';
require_once $repoRoot . '/lib/Core/ExtensionManager.php';
\Qwiki\Core\Config::init($testDir);
\Qwiki\Core\Auth::startSession();
$_SESSION['qwiki_instance'] = \Qwiki\Core\Auth::getInstanceIdentifier();
$_SESSION['qwiki_user'] = ['username' => 'user_' . $role, 'role' => $role];
$_SESSION['qwiki_admin'] = ($role === 'admin');
$em = new \Qwiki\Core\ExtensionManager($testDir);
$em->discover();
$_REQUEST = ['action' => 'ext_postbox_count'];
$em->handleAction('ext_postbox_count', $_REQUEST);
PHP;
        $tmpScript = $testDir . '/run_postbox.php';
        file_put_contents($tmpScript, $script);
        $cmd = 'php ' . escapeshellarg($tmpScript) . ' ' . escapeshellarg($repoRoot) . ' ' . escapeshellarg($testDir) . ' ' . escapeshellarg($role);
        $out = shell_exec($cmd);
        @unlink($tmpScript);
        $decoded = json_decode((string)$out, true);
        return is_array($decoded) ? $decoded : ['_raw' => $out];
    };

    foreach (['viewer', 'creator', 'reviewer'] as $deniedRole) {
        $res = $runPostboxSubprocess($deniedRole);
        assertTrue(empty($res['success']), "ext_postbox_count denied for {$deniedRole}");
    }
    foreach (['editor', 'admin'] as $allowedRole) {
        $res = $runPostboxSubprocess($allowedRole);
        assertTrue(!empty($res['success']), "ext_postbox_count allowed for {$allowedRole}");
    }

    // 2b. tool-activity-log
    foreach (['viewer', 'creator'] as $deniedRole) {
        setSessionRole($deniedRole);
        $res = $runHandler('ext_activity_get_stats');
        assertTrue(empty($res['success']), "ext_activity_get_stats denied for {$deniedRole}");
    }
    foreach (['reviewer', 'editor', 'admin'] as $allowedRole) {
        setSessionRole($allowedRole);
        $res = $runHandler('ext_activity_get_stats');
        assertTrue(!empty($res['success']), "ext_activity_get_stats allowed for {$allowedRole}");
    }

    // 2c. tool-revisions
    setSessionRole('viewer');
    $res = $runHandler('ext_revisions_list', ['slug' => 'intro']);
    assertTrue(empty($res['success']), 'ext_revisions_list denied for viewer');
    foreach (['creator', 'reviewer', 'editor', 'admin'] as $allowedRole) {
        setSessionRole($allowedRole);
        $res = $runHandler('ext_revisions_list', ['slug' => 'intro']);
        assertTrue(!empty($res['success']), "ext_revisions_list allowed for {$allowedRole}");
    }

    // 2d. tool-backup
    foreach (['viewer', 'creator', 'reviewer', 'editor'] as $deniedRole) {
        setSessionRole($deniedRole);
        $res = $runHandler('ext_backup_scan');
        assertTrue(empty($res['success']), "ext_backup_scan denied for {$deniedRole}");
    }
    setSessionRole('admin');
    $res = $runHandler('ext_backup_scan');
    assertTrue(!empty($res['success']), 'ext_backup_scan allowed for admin');

    // 2e. tool-gallery
    setSessionRole('viewer');
    $res = $runHandler('ext_gallery_list');
    assertTrue(empty($res['success']), 'ext_gallery_list denied for viewer');
    setSessionRole('creator');
    $res = $runHandler('ext_gallery_list');
    assertTrue(!empty($res['success']), 'ext_gallery_list allowed for creator');

    // 2f. tool-ai-visuals
    setSessionRole('viewer');
    $res = $runHandler('ext_ai_visuals_generate', ['prompt' => '']);
    assertTrue(($res['error'] ?? '') === 'Unauthorized', 'ext_ai_visuals_generate rejects viewer as Unauthorized');
    setSessionRole('creator');
    $res = $runHandler('ext_ai_visuals_generate', ['prompt' => '']);
    assertTrue(($res['error'] ?? '') !== 'Unauthorized', 'ext_ai_visuals_generate passes auth guard for creator');

    // 2g. page-form creation: viewer denied, creator forced to draft, editor not forced to draft
    setSessionRole('viewer');
    $res = $runHandler('ext_form_create', ['title' => 'Viewer Form', 'bookId' => 'general']);
    assertTrue(empty($res['success']), 'ext_form_create denied for viewer');

    setSessionRole('creator');
    $res = $runHandler('ext_form_create', ['title' => 'Creator Form', 'bookId' => 'general']);
    assertTrue(!empty($res['success']), 'ext_form_create allowed for creator');
    $cfgNow = Config::load();
    $creatorFormNode = null;
    foreach ($cfgNow['books'][0]['items'] as $it) {
        if (($it['slug'] ?? '') === ($res['slug'] ?? '')) {
            $creatorFormNode = $it;
        }
    }
    assertTrue($creatorFormNode !== null && ($creatorFormNode['status'] ?? '') === 'draft', 'Creator form is forced to draft');

    setSessionRole('editor');
    $res = $runHandler('ext_form_create', ['title' => 'Editor Form', 'bookId' => 'general']);
    assertTrue(!empty($res['success']), 'ext_form_create allowed for editor');
    $cfgNow = Config::load();
    $editorFormNode = null;
    foreach ($cfgNow['books'][0]['items'] as $it) {
        if (($it['slug'] ?? '') === ($res['slug'] ?? '')) {
            $editorFormNode = $it;
        }
    }
    assertTrue($editorFormNode !== null && ($editorFormNode['status'] ?? 'published') !== 'draft', 'Editor form is not forced to draft');

    // 2h. page-html creation: viewer denied, creator forced to draft, editor not forced to draft
    setSessionRole('viewer');
    $res = $runHandler('ext_html_create', ['title' => 'Viewer HTML', 'bookId' => 'general']);
    assertTrue(empty($res['success']), 'ext_html_create denied for viewer');

    setSessionRole('creator');
    $res = $runHandler('ext_html_create', ['title' => 'Creator HTML', 'bookId' => 'general']);
    assertTrue(!empty($res['success']), 'ext_html_create allowed for creator');
    $cfgNow = Config::load();
    $creatorHtmlNode = null;
    foreach ($cfgNow['books'][0]['items'] as $it) {
        if (($it['slug'] ?? '') === ($res['slug'] ?? '')) {
            $creatorHtmlNode = $it;
        }
    }
    assertTrue($creatorHtmlNode !== null && ($creatorHtmlNode['status'] ?? '') === 'draft', 'Creator HTML doc is forced to draft');

    setSessionRole('editor');
    $res = $runHandler('ext_html_create', ['title' => 'Editor HTML', 'bookId' => 'general']);
    assertTrue(!empty($res['success']), 'ext_html_create allowed for editor');
    $cfgNow = Config::load();
    $editorHtmlNode = null;
    foreach ($cfgNow['books'][0]['items'] as $it) {
        if (($it['slug'] ?? '') === ($res['slug'] ?? '')) {
            $editorHtmlNode = $it;
        }
    }
    assertTrue($editorHtmlNode !== null && ($editorHtmlNode['status'] ?? 'published') !== 'draft', 'Editor HTML doc is not forced to draft');

    // 2i. tool-gemini-assistant: apply_meta allowed for creator, siteApiKey restricted to admin
    setSessionRole('viewer');
    $res = $runHandler('ext_gemini_apply_meta', ['slug' => 'intro', 'description' => 'Viewer meta', 'tags' => ['x']]);
    assertTrue(empty($res['success']), 'ext_gemini_apply_meta denied for viewer');

    setSessionRole('creator');
    $res = $runHandler('ext_gemini_apply_meta', ['slug' => 'intro', 'description' => 'Creator meta', 'tags' => ['rbactest']]);
    assertTrue(!empty($res['success']), 'ext_gemini_apply_meta allowed for creator');

    setSessionRole('editor');
    $res = $runHandler('ext_gemini_save_settings', ['siteApiKey' => 'AIzaTestSiteKey123456']);
    assertTrue(empty($res['success']), 'ext_gemini_save_settings siteApiKey denied for editor');

    // 2j. tool-comments: creator cannot edit another user's comment; reviewer can
    setSessionRole('viewer', 'alice');
    $addRes = $runHandler('ext_comments_add', ['book' => 'general', 'slug' => 'intro', 'content' => 'Alice comment']);
    assertTrue(!empty($addRes['success']), 'Viewer can add comment');
    $commentId = $addRes['comment']['id'] ?? '';
    assertTrue($commentId !== '', 'Comment ID returned');

    setSessionRole('creator', 'bob');
    $editRes = $runHandler('ext_comments_edit', ['book' => 'general', 'slug' => 'intro', 'commentId' => $commentId, 'content' => 'Bob edit']);
    assertTrue(empty($editRes['success']), 'Creator cannot edit another user comment');

    setSessionRole('reviewer', 'carol');
    $editRes = $runHandler('ext_comments_edit', ['book' => 'general', 'slug' => 'intro', 'commentId' => $commentId, 'content' => 'Carol moderated']);
    assertTrue(!empty($editRes['success']), 'Reviewer can moderate another user comment');

    // 2k. tool-talk: creator cannot save raw talk markdown; reviewer and editor can
    setSessionRole('creator');
    $talkRes = $runHandler('ext_talk_save_raw', ['book' => 'general', 'slug' => 'intro', 'markdown' => '# Talk']);
    assertTrue(empty($talkRes['success']), 'Creator cannot save raw talk markdown');

    setSessionRole('reviewer');
    $talkRes = $runHandler('ext_talk_save_raw', ['book' => 'general', 'slug' => 'intro', 'markdown' => '# Talk by Reviewer']);
    assertTrue(!empty($talkRes['success']), 'Reviewer can save raw talk markdown');

    echo "PASS: All RBAC extension tests passed!\n";
} finally {
    if (is_link($testDir . '/assets')) {
        @unlink($testDir . '/assets');
    }
    rrmdir($testDir);
}
