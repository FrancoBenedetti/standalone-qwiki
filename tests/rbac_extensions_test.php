<?php
require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Auth.php';
require_once __DIR__ . '/../lib/Core/Navigation.php';
require_once __DIR__ . '/../lib/Core/ExtensionManager.php';

use Qwiki\Core\Config;
use Qwiki\Core\Auth;
use Qwiki\Core\Navigation;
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
    $runPostboxSubprocess = function (string $role, string $action = 'ext_postbox_count', array $post = [], array $get = []) use ($repoRoot, $testDir): array {
        $script = sprintf(
            '<?php
            require_once %s;
            require_once %s;
            require_once %s;
            require_once %s;
            \Qwiki\Core\Config::init(%s);
            \Qwiki\Core\Auth::startSession();
            $_SESSION["qwiki_instance"] = \Qwiki\Core\Auth::getInstanceIdentifier();
            $_SESSION["qwiki_user"] = ["username" => %s, "role" => %s];
            $_SESSION["qwiki_admin"] = %s;
            $_POST = %s;
            $_GET = %s;
            $_REQUEST = array_merge($_GET, $_POST, ["action" => %s]);
            $em = new \Qwiki\Core\ExtensionManager(%s);
            $em->discover();
            $em->handleAction(%s, $_REQUEST);
            ',
            var_export($repoRoot . '/lib/Core/Config.php', true),
            var_export($repoRoot . '/lib/Core/Auth.php', true),
            var_export($repoRoot . '/lib/Core/Navigation.php', true),
            var_export($repoRoot . '/lib/Core/ExtensionManager.php', true),
            var_export($testDir, true),
            var_export('user_' . $role, true),
            var_export($role, true),
            var_export($role === 'admin', true),
            var_export($post, true),
            var_export($get, true),
            var_export($action, true),
            var_export($testDir, true),
            var_export($action, true)
        );
        $tmpScript = $testDir . '/run_postbox_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($tmpScript, $script);
        $cmd = 'php ' . escapeshellarg($tmpScript) . ' 2>&1';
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

    // ---------------------------------------------------------
    // 3. Important #3: tool-gallery & tool-ai-visuals capability matrix
    // ---------------------------------------------------------
    $galleryManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-gallery/manifest.json'), true);
    $visualsManifest = json_decode(file_get_contents($repoRoot . '/assets/extensions/tool-ai-visuals/manifest.json'), true);
    foreach (['public' => false, 'viewer' => false, 'creator' => true, 'reviewer' => true, 'editor' => true, 'admin' => true] as $role => $expected) {
        setSessionRole($role);
        assertTrue($extManager->canAccessUtility($galleryManifest) === $expected, "canAccessUtility(tool-gallery) for {$role}");
        assertTrue($extManager->canAccessUtility($visualsManifest) === $expected, "canAccessUtility(tool-ai-visuals) for {$role}");
    }

    // ---------------------------------------------------------
    // 4. Critical #2: tool-activity-log destructive & settings isolation
    // ---------------------------------------------------------
    $cfgSeed = Config::load();
    $cfgSeed['ipPrivacyMode'] = 'hash';
    $cfgSeed['logRetentionDays'] = 30;
    Config::save($cfgSeed);

    foreach (['reviewer', 'editor'] as $logReaderRole) {
        setSessionRole($logReaderRole);
        $logsRes = $runHandler('ext_activity_get_logs');
        assertTrue(!empty($logsRes['success']), "{$logReaderRole} allowed ext_activity_get_logs");
        $statsRes = $runHandler('ext_activity_get_stats');
        assertTrue(!empty($statsRes['success']), "{$logReaderRole} allowed ext_activity_get_stats");

        $_POST = [];
        $_GET = [];
        $_REQUEST = ['action' => 'ext_activity_export_csv'];
        ob_start();
        $extManager->handleAction('ext_activity_export_csv', $_REQUEST);
        $csvOut = ob_get_clean();
        assertTrue(strpos($csvOut, 'Category,Event,Status') !== false, "{$logReaderRole} allowed ext_activity_export_csv");

        $purgeRes = $runHandler('ext_activity_purge_logs', ['keep_days' => 1]);
        assertTrue(empty($purgeRes['success']), "{$logReaderRole} denied ext_activity_purge_logs");
        $saveRes = $runHandler('ext_activity_save_settings', ['ip_privacy_mode' => 'raw', 'retention_days' => 7]);
        assertTrue(empty($saveRes['success']), "{$logReaderRole} denied ext_activity_save_settings");
    }

    $cfgAfterLogAttempt = Config::load();
    assertTrue(($cfgAfterLogAttempt['ipPrivacyMode'] ?? '') === 'hash', 'ipPrivacyMode unchanged after non-admin save attempt');
    assertTrue((int)($cfgAfterLogAttempt['logRetentionDays'] ?? 0) === 30, 'logRetentionDays unchanged after non-admin save attempt');

    setSessionRole('admin');
    $adminPurge = $runHandler('ext_activity_purge_logs', ['keep_days' => 30]);
    assertTrue(!empty($adminPurge['success']), 'admin allowed ext_activity_purge_logs');
    $adminSaveLog = $runHandler('ext_activity_save_settings', ['ip_privacy_mode' => 'masked', 'retention_days' => 45]);
    assertTrue(!empty($adminSaveLog['success']), 'admin allowed ext_activity_save_settings');

    // ---------------------------------------------------------
    // 5. Critical #3: Multi-status & admin_only fixture for revisions, HTML, Form, Gemini, Postbox
    // ---------------------------------------------------------
    mkdir($testDir . '/content/admin-cat', 0755, true);
    mkdir($testDir . '/content/ro-cat', 0755, true);
    mkdir($testDir . '/content/logged-cat', 0755, true);

    file_put_contents($testDir . '/content/admin-cat/admin-md.md', "# Admin Only Doc\nTop secret body.\n");
    file_put_contents($testDir . '/content/admin-cat/admin-html.html', "<html><body><h1>Admin HTML</h1></body></html>");
    file_put_contents($testDir . '/content/general/admin-leaf.md', "# Admin Leaf\nSecret leaf inside public category.\n");
    file_put_contents($testDir . '/content/general/draft-md.md', "# Draft Doc\nDraft body.\n");
    file_put_contents($testDir . '/content/general/arch-md.md', "# Archived Doc\nArchived body.\n");
    file_put_contents($testDir . '/content/general/ro-md.md', "# ReadOnly Doc\nImmutable body.\n");
    file_put_contents($testDir . '/content/general/pub-html.html', "<html><body><h1>Public HTML</h1></body></html>");
    file_put_contents($testDir . '/content/general/arch-html.html', "<html><body><h1>Archived HTML</h1></body></html>");
    file_put_contents($testDir . '/content/general/ro-html.html', "<html><body><h1>ReadOnly HTML</h1></body></html>");
    file_put_contents($testDir . '/content/ro-cat/ro-child-md.md', "# Protected Category Child\n");
    file_put_contents($testDir . '/content/logged-cat/logged-md.md', "# Logged In Doc\n");

    $sampleFormSchema = json_encode(['title' => 'Test Form', 'fields' => [['name' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true]]]);
    $sampleSubLine = json_encode(['id' => 'sub1', 'submittedAt' => '2026-12-06T12:00:00Z', 'fields' => ['email' => 'a@example.com']]) . "\n";
    file_put_contents($testDir . '/content/admin-cat/admin-form.form.json', $sampleFormSchema);
    file_put_contents($testDir . '/content/admin-cat/admin-form.submissions.json', $sampleSubLine);
    file_put_contents($testDir . '/content/general/arch-form.form.json', $sampleFormSchema);
    file_put_contents($testDir . '/content/general/arch-form.submissions.json', $sampleSubLine);
    file_put_contents($testDir . '/content/general/pub-form.form.json', $sampleFormSchema);
    file_put_contents($testDir . '/content/general/pub-form.submissions.json', $sampleSubLine);

    $fixtureCfg = Config::load();
    $fixtureCfg['postboxToken'] = 'secret-site-token-999';
    $fixtureCfg['postboxPeers'] = [
        ['id' => 'r1', 'name' => 'Peer One', 'url' => 'https://peer.example.com', 'token' => 'peer-secret-123'],
    ];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Admin Leaf', 'slug' => 'admin-leaf', 'type' => 'markdown', 'file' => 'content/general/admin-leaf.md', 'status' => 'published', 'visibility' => 'admin_only', 'docId' => 'doc-admin-leaf'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Draft Doc', 'slug' => 'draft-md', 'type' => 'markdown', 'file' => 'content/general/draft-md.md', 'status' => 'draft', 'docId' => 'doc-draft-md'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Archived Doc', 'slug' => 'arch-md', 'type' => 'markdown', 'file' => 'content/general/arch-md.md', 'status' => 'archived', 'docId' => 'doc-arch-md'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'ReadOnly Doc', 'slug' => 'ro-md', 'type' => 'markdown', 'file' => 'content/general/ro-md.md', 'status' => 'published', 'readOnly' => true, 'docId' => 'doc-ro-md'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Public HTML', 'slug' => 'pub-html', 'type' => 'html', 'file' => 'content/general/pub-html.html', 'status' => 'published', 'docId' => 'doc-pub-html'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Archived HTML', 'slug' => 'arch-html', 'type' => 'html', 'file' => 'content/general/arch-html.html', 'status' => 'archived', 'docId' => 'doc-arch-html'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'ReadOnly HTML', 'slug' => 'ro-html', 'type' => 'html', 'file' => 'content/general/ro-html.html', 'status' => 'published', 'readOnly' => true, 'docId' => 'doc-ro-html'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Public Form', 'slug' => 'pub-form', 'type' => 'form', 'file' => 'content/general/pub-form.form.json', 'status' => 'published', 'docId' => 'doc-pub-form'];
    $fixtureCfg['books'][0]['items'][] = ['title' => 'Archived Form', 'slug' => 'arch-form', 'type' => 'form', 'file' => 'content/general/arch-form.form.json', 'status' => 'archived', 'docId' => 'doc-arch-form'];
    $fixtureCfg['books'][] = [
        'id' => 'admin-cat',
        'title' => 'Admin Only Category',
        'folder' => 'content/admin-cat',
        'visibility' => 'admin_only',
        'items' => [
            ['title' => 'Admin MD', 'slug' => 'admin-md', 'type' => 'markdown', 'file' => 'content/admin-cat/admin-md.md', 'status' => 'published', 'docId' => 'doc-admin-md'],
            ['title' => 'Admin HTML', 'slug' => 'admin-html', 'type' => 'html', 'file' => 'content/admin-cat/admin-html.html', 'status' => 'published', 'docId' => 'doc-admin-html'],
            ['title' => 'Admin Form', 'slug' => 'admin-form', 'type' => 'form', 'file' => 'content/admin-cat/admin-form.form.json', 'status' => 'published', 'docId' => 'doc-admin-form'],
        ],
    ];
    $fixtureCfg['books'][] = [
        'id' => 'ro-cat',
        'title' => 'Protected Category',
        'folder' => 'content/ro-cat',
        'readOnly' => true,
        'items' => [
            ['title' => 'RO Child MD', 'slug' => 'ro-child-md', 'type' => 'markdown', 'file' => 'content/ro-cat/ro-child-md.md', 'status' => 'published', 'docId' => 'doc-ro-child-md'],
        ],
    ];
    $fixtureCfg['books'][] = [
        'id' => 'logged-cat',
        'title' => 'Logged In Category',
        'folder' => 'content/logged-cat',
        'visibility' => 'logged_in',
        'items' => [
            ['title' => 'Logged MD', 'slug' => 'logged-md', 'type' => 'markdown', 'file' => 'content/logged-cat/logged-md.md', 'status' => 'published', 'docId' => 'doc-logged-md'],
        ],
    ];
    Config::save($fixtureCfg);

    // Seed real revisions via DocumentService::replaceContent()
    require_once $repoRoot . '/lib/Core/DocumentService.php';
    foreach ([
        ['slug' => 'admin-md', 'docId' => 'doc-admin-md', 'file' => 'content/admin-cat/admin-md.md'],
        ['slug' => 'arch-md', 'docId' => 'doc-arch-md', 'file' => 'content/general/arch-md.md'],
        ['slug' => 'ro-md', 'docId' => 'doc-ro-md', 'file' => 'content/general/ro-md.md'],
        ['slug' => 'draft-md', 'docId' => 'doc-draft-md', 'file' => 'content/general/draft-md.md'],
    ] as $seedMeta) {
        $abs = $testDir . '/' . $seedMeta['file'];
        \Qwiki\Core\DocumentService::replaceContent($seedMeta, $abs, [
            'content' => "# Updated {$seedMeta['slug']}\nVersion 2\n",
            'oldAbsFile' => $abs,
            'oldRelFile' => $seedMeta['file'],
            'newRelFile' => $seedMeta['file'],
            'actor' => 'user_admin',
            'source' => 'test_seed',
        ]);
    }

    require_once $repoRoot . '/assets/extensions/tool-revisions/RevisionManager.php';
    $adminRevId = \Qwiki\Extensions\Revisions\RevisionManager::listRevisions('doc-admin-md')[0]['revId'] ?? '';
    $archRevId = \Qwiki\Extensions\Revisions\RevisionManager::listRevisions('doc-arch-md')[0]['revId'] ?? '';
    $roRevId = \Qwiki\Extensions\Revisions\RevisionManager::listRevisions('doc-ro-md')[0]['revId'] ?? '';
    $draftRevId = \Qwiki\Extensions\Revisions\RevisionManager::listRevisions('doc-draft-md')[0]['revId'] ?? '';
    assertTrue($adminRevId !== '' && $archRevId !== '' && $roRevId !== '' && $draftRevId !== '', 'Real revisions seeded for tool-revisions tests');

    // 5a. tool-revisions RBAC & admin_only / archived / readOnly enforcement
    setSessionRole('editor');
    foreach (['ext_revisions_list', 'ext_revisions_get', 'ext_revisions_download', 'ext_revisions_restore'] as $revAct) {
        $res = $runHandler($revAct, ['slug' => 'admin-md', 'revId' => $adminRevId]);
        assertTrue(empty($res['success']), "editor denied {$revAct} on admin_only doc inside admin-cat");
        $res = $runHandler($revAct, ['slug' => 'admin-leaf', 'revId' => $adminRevId]);
        assertTrue(empty($res['success']), "editor denied {$revAct} on direct admin_only doc");
    }
    $res = $runHandler('ext_revisions_restore', ['slug' => 'ro-md', 'revId' => $roRevId]);
    assertTrue(empty($res['success']), 'editor denied ext_revisions_restore on readOnly doc');
    $res = $runHandler('ext_revisions_list', ['slug' => 'arch-md']);
    assertTrue(!empty($res['success']), 'editor allowed ext_revisions_list on archived doc');

    setSessionRole('creator');
    foreach (['ext_revisions_list', 'ext_revisions_get', 'ext_revisions_download', 'ext_revisions_restore'] as $revAct) {
        $res = $runHandler($revAct, ['slug' => 'arch-md', 'revId' => $archRevId]);
        assertTrue(empty($res['success']), "creator denied {$revAct} on archived doc");
    }
    $res = $runHandler('ext_revisions_restore', ['slug' => 'draft-md', 'revId' => $draftRevId]);
    assertTrue(!empty($res['success']), 'creator allowed ext_revisions_restore on draft doc');

    setSessionRole('admin');
    $res = $runHandler('ext_revisions_get', ['slug' => 'admin-md', 'revId' => $adminRevId]);
    assertTrue(!empty($res['success']), 'admin allowed ext_revisions_get on admin_only doc');

    // 5b. page-html RBAC & path obfuscation enforcement
    setSessionRole('editor');
    assertTrue(empty($runHandler('get_html', [], ['file' => 'content/admin-cat/admin-html.html'])['success']), 'editor denied get_html on admin_only doc');
    assertTrue(empty($runHandler('get_html', [], ['file' => './content/admin-cat//admin-html.html'])['success']), 'editor denied get_html via obfuscated path on admin_only doc');
    assertTrue(empty($runHandler('save_html', ['file' => './content/admin-cat//admin-html.html', 'content' => '<h1>Hacked</h1>'])['success']), 'editor denied save_html via obfuscated path on admin_only doc');
    assertTrue(empty($runHandler('ext_html_create', ['title' => 'Sneaky HTML', 'bookId' => 'admin-cat'])['success']), 'editor denied ext_html_create in admin_only category');
    assertTrue(empty($runHandler('save_html', ['file' => 'content/general/ro-html.html', 'content' => '<h1>Hacked</h1>'])['success']), 'editor denied save_html on readOnly HTML doc');
    assertTrue(!empty($runHandler('get_html', [], ['file' => 'content/general/arch-html.html'])['success']), 'editor allowed get_html on archived HTML doc');

    setSessionRole('creator');
    assertTrue(empty($runHandler('get_html', [], ['file' => 'content/general/arch-html.html'])['success']), 'creator denied get_html on archived HTML doc');
    assertTrue(empty($runHandler('save_html', ['file' => 'content/general/arch-html.html', 'content' => '<h1>Hacked</h1>'])['success']), 'creator denied save_html on archived HTML doc');

    setSessionRole('admin');
    assertTrue(!empty($runHandler('get_html', [], ['file' => 'content/admin-cat/admin-html.html'])['success']), 'admin allowed get_html on admin_only HTML doc');

    // 5c. page-form RBAC & archived/admin_only enforcement
    $adminFormPath = 'content/admin-cat/admin-form.form.json';
    $adminFormObf = './content/admin-cat//admin-form.form.json';
    $archFormPath = 'content/general/arch-form.form.json';
    $pubFormPath = 'content/general/pub-form.form.json';

    setSessionRole('editor');
    assertTrue(empty($runHandler('ext_form_create', ['title' => 'Sneaky Form', 'bookId' => 'admin-cat'])['success']), 'editor denied ext_form_create in admin_only category');
    assertTrue(empty($runHandler('get_form_schema', [], ['file' => $adminFormPath])['success']), 'editor denied get_form_schema on admin_only form');
    assertTrue(empty($runHandler('save_form_schema', ['file' => $adminFormObf, 'schema_json' => $sampleFormSchema])['success']), 'editor denied save_form_schema via obfuscated path on admin_only form');
    assertTrue(empty($runHandler('get_form_submissions', [], ['file' => $adminFormPath])['success']), 'editor denied get_form_submissions on admin_only form');
    assertTrue(empty($runHandler('delete_form_submission', ['file' => $adminFormPath, 'id' => 'sub1'])['success']), 'editor denied delete_form_submission on admin_only form');
    assertTrue(empty($runHandler('clear_form_submissions', ['file' => $adminFormPath])['success']), 'editor denied clear_form_submissions on admin_only form');
    assertTrue(empty($runHandler('submit_form', ['file' => $adminFormPath, 'fields' => ['email' => 'x@y.z']])['success']), 'editor denied submit_form on admin_only form');
    $_POST = []; $_GET = ['file' => $adminFormPath]; $_REQUEST = ['action' => 'export_form_csv', 'file' => $adminFormPath];
    ob_start();
    $extManager->handleAction('export_form_csv', $_REQUEST);
    $csvDenied = json_decode(ob_get_clean(), true);
    assertTrue(empty($csvDenied['success']), 'editor denied export_form_csv on admin_only form');

    setSessionRole('creator');
    assertTrue(empty($runHandler('get_form_schema', [], ['file' => $archFormPath])['success']), 'creator denied get_form_schema on archived form');
    assertTrue(empty($runHandler('save_form_schema', ['file' => $archFormPath, 'schema_json' => $sampleFormSchema])['success']), 'creator denied save_form_schema on archived form');
    assertTrue(empty($runHandler('get_form_submissions', [], ['file' => $archFormPath])['success']), 'creator denied get_form_submissions on archived form');
    assertTrue(empty($runHandler('delete_form_submission', ['file' => $archFormPath, 'id' => 'sub1'])['success']), 'creator denied delete_form_submission on archived form');
    assertTrue(empty($runHandler('clear_form_submissions', ['file' => $archFormPath])['success']), 'creator denied clear_form_submissions on archived form');
    assertTrue(empty($runHandler('submit_form', ['file' => $archFormPath, 'fields' => ['email' => 'x@y.z']])['success']), 'creator denied submit_form on archived form');
    $_POST = []; $_GET = ['file' => $archFormPath]; $_REQUEST = ['action' => 'export_form_csv', 'file' => $archFormPath];
    ob_start();
    $extManager->handleAction('export_form_csv', $_REQUEST);
    $csvArchDenied = json_decode(ob_get_clean(), true);
    assertTrue(empty($csvArchDenied['success']), 'creator denied export_form_csv on archived form');

    setSessionRole('editor');
    assertTrue(!empty($runHandler('get_form_submissions', [], ['file' => $pubFormPath])['success']), 'editor allowed get_form_submissions on public form');
    $_POST = []; $_GET = ['file' => $pubFormPath]; $_REQUEST = ['action' => 'export_form_csv', 'file' => $pubFormPath];
    ob_start();
    $extManager->handleAction('export_form_csv', $_REQUEST);
    $csvPubOut = ob_get_clean();
    assertTrue(strpos($csvPubOut, 'Submission ID') !== false, 'editor allowed export_form_csv on public form');

    // 5d. tool-gemini-assistant modal dropdown filtering & endpoint enforcement
    $renderGeminiSelectHtml = static function (string $role) use ($repoRoot): string {
        setSessionRole($role);
        ob_start();
        include $repoRoot . '/assets/extensions/tool-gemini-assistant/modal.html.php';
        $html = ob_get_clean();
        if (preg_match('/<select[^>]*id="gemini-select-doc"[^>]*>(.*?)<\/select>/s', $html, $m)) {
            return $m[1];
        }
        return '';
    };

    $gViewerOpts = $renderGeminiSelectHtml('viewer');
    assertTrue(strpos($gViewerOpts, 'value="intro"') !== false && strpos($gViewerOpts, 'value="logged-md"') !== false, 'Gemini modal viewer sees public and logged_in published docs');
    assertTrue(strpos($gViewerOpts, 'value="draft-md"') === false && strpos($gViewerOpts, 'value="arch-md"') === false, 'Gemini modal viewer omits draft and archived docs');
    assertTrue(strpos($gViewerOpts, 'value="admin-md"') === false && strpos($gViewerOpts, 'value="admin-leaf"') === false, 'Gemini modal viewer omits admin_only docs');

    $gCreatorOpts = $renderGeminiSelectHtml('creator');
    assertTrue(strpos($gCreatorOpts, 'value="draft-md"') !== false, 'Gemini modal creator sees draft docs');
    assertTrue(strpos($gCreatorOpts, 'value="arch-md"') === false && strpos($gCreatorOpts, 'value="admin-md"') === false && strpos($gCreatorOpts, 'value="admin-leaf"') === false, 'Gemini modal creator omits archived and admin_only docs');

    $gEditorOpts = $renderGeminiSelectHtml('editor');
    assertTrue(strpos($gEditorOpts, 'value="draft-md"') !== false && strpos($gEditorOpts, 'value="arch-md"') !== false, 'Gemini modal editor sees draft and archived docs');
    assertTrue(strpos($gEditorOpts, 'value="admin-md"') === false && strpos($gEditorOpts, 'value="admin-leaf"') === false, 'Gemini modal editor omits admin_only docs');

    $gAdminOpts = $renderGeminiSelectHtml('admin');
    assertTrue(strpos($gAdminOpts, 'value="admin-md"') !== false && strpos($gAdminOpts, 'value="admin-leaf"') !== false && strpos($gAdminOpts, 'value="arch-md"') !== false, 'Gemini modal admin sees all docs including admin_only and archived');

    setSessionRole('editor');
    foreach (['ext_gemini_generate_meta', 'ext_gemini_summarize', 'ext_gemini_apply_meta'] as $gAct) {
        $r1 = $runHandler($gAct, ['slug' => 'admin-md', 'description' => 'x']);
        assertTrue(empty($r1['success']) && ($r1['error'] ?? '') === 'Unauthorized', "editor denied {$gAct} on admin-md");
        $r2 = $runHandler($gAct, ['slug' => 'admin-leaf', 'description' => 'x']);
        assertTrue(empty($r2['success']) && ($r2['error'] ?? '') === 'Unauthorized', "editor denied {$gAct} on admin-leaf");
    }
    $roApply1 = $runHandler('ext_gemini_apply_meta', ['slug' => 'ro-md', 'description' => 'x']);
    assertTrue(empty($roApply1['success']) && stripos($roApply1['error'] ?? '', 'protected') !== false, 'editor denied ext_gemini_apply_meta on direct readOnly doc');
    $roApply2 = $runHandler('ext_gemini_apply_meta', ['slug' => 'ro-child-md', 'description' => 'x']);
    assertTrue(empty($roApply2['success']) && stripos($roApply2['error'] ?? '', 'protected') !== false, 'editor denied ext_gemini_apply_meta on child of readOnly category');

    setSessionRole('creator');
    foreach (['ext_gemini_generate_meta', 'ext_gemini_summarize', 'ext_gemini_apply_meta'] as $gAct) {
        $rArch = $runHandler($gAct, ['slug' => 'arch-md', 'description' => 'x']);
        assertTrue(empty($rArch['success']) && ($rArch['error'] ?? '') === 'Unauthorized', "creator denied {$gAct} on archived doc");
    }
    $rDraftOk = $runHandler('ext_gemini_generate_meta', ['slug' => 'draft-md']);
    assertTrue(($rDraftOk['error'] ?? '') !== 'Unauthorized', 'creator ext_gemini_generate_meta passes visibility guard on draft doc');

    // ---------------------------------------------------------
    // 6. Critical #3 & #4: tool-postbox admin_only isolation, settings lock & readOnly guard
    // ---------------------------------------------------------
    mkdir($testDir . '/sub-peer/data/postbox/inbox', 0755, true);
    file_put_contents($testDir . '/sub-peer/qwiki.json', json_encode(['title' => 'Sub Peer', 'books' => []]));

    $editorInbox = $runPostboxSubprocess('editor', 'ext_postbox_inbox');
    assertTrue(!empty($editorInbox['success']), 'editor allowed ext_postbox_inbox');
    assertTrue(!array_key_exists('token', $editorInbox['my_wiki'] ?? []), 'editor inbox omits my_wiki.token');
    $editorInboxCatIds = array_map(fn($c) => $c['id'] ?? '', $editorInbox['categories'] ?? []);
    assertTrue(!in_array('admin-cat', $editorInboxCatIds, true), 'editor inbox excludes admin_only category');

    $adminInbox = $runPostboxSubprocess('admin', 'ext_postbox_inbox');
    assertTrue(($adminInbox['my_wiki']['token'] ?? '') === 'secret-site-token-999', 'admin inbox receives my_wiki.token');
    $adminInboxCatIds = array_map(fn($c) => $c['id'] ?? '', $adminInbox['categories'] ?? []);
    assertTrue(in_array('admin-cat', $adminInboxCatIds, true), 'admin inbox includes admin_only category');

    $editorPeers = $runPostboxSubprocess('editor', 'ext_postbox_peers');
    assertTrue(!empty($editorPeers['success']), 'editor allowed ext_postbox_peers');
    assertTrue(!isset($editorPeers['my_token']), 'editor peers omits my_token');
    assertTrue(empty($editorPeers['remote_peers'][0]['token'] ?? ''), 'editor peers strips remote peer token');
    $editorPeerCatIds = array_map(fn($c) => $c['id'] ?? '', $editorPeers['categories'] ?? []);
    assertTrue(!in_array('admin-cat', $editorPeerCatIds, true), 'editor peers categories excludes admin_only category');
    $editorPeerDocSlugs = array_map(fn($d) => $d['slug'] ?? '', $editorPeers['documents'] ?? []);
    assertTrue(
        in_array('intro', $editorPeerDocSlugs, true)
        && !in_array('admin-leaf', $editorPeerDocSlugs, true)
        && !in_array('admin-md', $editorPeerDocSlugs, true),
        'editor peers documents excludes admin_only docs'
    );

    $adminPeers = $runPostboxSubprocess('admin', 'ext_postbox_peers');
    assertTrue(($adminPeers['my_token'] ?? '') === 'secret-site-token-999', 'admin peers receives my_token');
    $adminPeerDocSlugs = array_map(fn($d) => $d['slug'] ?? '', $adminPeers['documents'] ?? []);
    assertTrue(in_array('admin-leaf', $adminPeerDocSlugs, true) && in_array('admin-md', $adminPeerDocSlugs, true), 'admin peers documents includes admin_only docs');

    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_send', ['mode' => 'single', 'slug' => 'admin-md', 'target_peer_id' => 'local:sub-peer'])['success']), 'editor postbox_send single blocks admin_only doc');
    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_send', ['mode' => 'single', 'slug' => 'admin-leaf', 'target_peer_id' => 'local:sub-peer'])['success']), 'editor postbox_send single blocks admin_only leaf');
    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_send', ['mode' => 'category', 'category_id' => 'admin-cat', 'target_peer_id' => 'local:sub-peer'])['success']), 'editor postbox_send category blocks admin_only category');
    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_send', ['mode' => 'bulk', 'doc_keys' => json_encode([['slug' => 'intro'], ['slug' => 'admin-leaf']]), 'target_peer_id' => 'local:sub-peer'])['success']), 'editor postbox_send bulk rejects admin_only selection');

    $mixedCatSend = $runPostboxSubprocess('editor', 'ext_postbox_send', ['mode' => 'category', 'category_id' => 'general', 'target_peer_id' => 'local:sub-peer']);
    assertTrue(!empty($mixedCatSend['success']), 'editor postbox_send mixed public category succeeds: ' . json_encode($mixedCatSend));
    $stagedFiles = glob($testDir . '/sub-peer/uploads/.postbox/inbox/*.json') ?: [];
    assertTrue(count($stagedFiles) === 1, 'Mixed category transfer created 1 staged envelope');
    $stagedEnv = json_decode(file_get_contents($stagedFiles[0]), true);
    $packagedSlugs = array_map(fn($d) => $d['slug'] ?? '', $stagedEnv['documents'] ?? []);
    assertTrue(in_array('intro', $packagedSlugs, true) && !in_array('admin-leaf', $packagedSlugs, true), 'Mixed category transfer excludes admin_only doc');

    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_save_settings', ['regenerate_token' => '1'])['success']), 'editor denied ext_postbox_save_settings regenerate_token');
    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_save_settings', ['peers' => '[]'])['success']), 'editor denied ext_postbox_save_settings peers');
    assertTrue(Config::getPostboxToken() === 'secret-site-token-999', 'postboxToken unchanged after editor save attempt');
    assertTrue(empty($runPostboxSubprocess('editor', 'ext_postbox_download_cli')['success']), 'editor denied ext_postbox_download_cli');

    // Stage envelopes in $testDir inbox with readOnly=true to test ext_postbox_accept guards
    require_once $repoRoot . '/assets/extensions/tool-postbox/Envelope.php';
    $makeInboxBatch = static function (string $slug, string $title) use ($testDir): string {
        $env = [
            'envelope_version' => 1,
            'batch_id' => 'batch_' . $slug . '_' . bin2hex(random_bytes(3)),
            'created_at' => date('c'),
            'source' => ['title' => 'Sender', 'url' => 'https://sender.example'],
            'documents' => [[
                'title' => $title,
                'slug' => $slug,
                'type' => 'markdown',
                'readOnly' => true,
                'content' => "# {$title}\nDelivered\n",
                'assets' => [],
            ]],
        ];
        $res = \Qwiki\Extension\Postbox\Envelope::saveStagedEnvelope($testDir, $env);
        return $res['batch_id'] ?? '';
    };

    $batchForEditor = $makeInboxBatch('postbox-editor-doc', 'Postbox Editor Doc');
    $batchForAdmin = $makeInboxBatch('postbox-admin-doc', 'Postbox Admin Doc');
    assertTrue($batchForEditor !== '' && $batchForAdmin !== '', 'Inbox envelopes staged for postbox accept tests');

    $acceptAdminCat = $runPostboxSubprocess('editor', 'ext_postbox_accept', ['batch_id' => $batchForEditor, 'doc_index' => 0, 'target_book_id' => 'admin-cat']);
    assertTrue(empty($acceptAdminCat['success']), 'editor ext_postbox_accept rejected for admin_only category');

    $acceptEditorRo = $runPostboxSubprocess('editor', 'ext_postbox_accept', ['batch_id' => $batchForEditor, 'doc_index' => 0, 'target_book_id' => 'general', 'readOnly' => '1']);
    assertTrue(!empty($acceptEditorRo['success']), 'editor ext_postbox_accept succeeds into general category');
    $ingestedEditorDoc = Navigation::findChapterBySlug(Config::load()['books'] ?? [], 'postbox-editor-doc');
    assertTrue($ingestedEditorDoc !== null && empty($ingestedEditorDoc['readOnly']), 'editor ext_postbox_accept strips readOnly even when posted or present in envelope');

    $acceptAdminRo = $runPostboxSubprocess('admin', 'ext_postbox_accept', ['batch_id' => $batchForAdmin, 'doc_index' => 0, 'target_book_id' => 'general', 'readOnly' => '1']);
    assertTrue(!empty($acceptAdminRo['success']), 'admin ext_postbox_accept succeeds with readOnly=1');
    $ingestedAdminDoc = Navigation::findChapterBySlug(Config::load()['books'] ?? [], 'postbox-admin-doc');
    assertTrue($ingestedAdminDoc !== null && !empty($ingestedAdminDoc['readOnly']), 'admin ext_postbox_accept preserves readOnly=true');

    // ---------------------------------------------------------
    // 7. Important #1: Disabled extension $isReadOnly in page-html & page-form renderers
    // ---------------------------------------------------------
    $cfgDisabled = Config::load();
    $origExts = $cfgDisabled['extensions'] ?? null;
    $cfgDisabled['extensions'] = ['html' => false, 'form' => false];
    Config::save($cfgDisabled);

    $disabledEm = new ExtensionManager($testDir);
    $disabledEm->discover();

    $generalBook = Config::load()['books'][0];
    $pubHtmlChapter = Navigation::findChapterBySlug(Config::load()['books'] ?? [], 'pub-html');
    $pubFormChapter = Navigation::findChapterBySlug(Config::load()['books'] ?? [], 'pub-form');

    foreach (['editor', 'admin'] as $renderRole) {
        setSessionRole($renderRole);
        $renderedHtml = $disabledEm->renderPage($pubHtmlChapter, $generalBook, Config::load());
        assertTrue(strpos($renderedHtml, '🔒') !== false && strpos($renderedHtml, 'id="btn-edit-html-doc"') === false && strpos($renderedHtml, 'id="edit-html-modal"') === false, "Disabled page-html renderer hides edit UI for {$renderRole}");

        $renderedForm = $disabledEm->renderPage($pubFormChapter, $generalBook, Config::load());
        assertTrue(strpos($renderedForm, '🔒') !== false && strpos($renderedForm, 'id="btn-edit-form-schema"') === false && strpos($renderedForm, 'id="modal-edit-form-schema"') === false && strpos($renderedForm, 'id="btn-view-form-submissions"') === false, "Disabled page-form renderer hides schema/submissions UI for {$renderRole}");
    }

    $cfgRestore = Config::load();
    if ($origExts === null) {
        unset($cfgRestore['extensions']);
    } else {
        $cfgRestore['extensions'] = $origExts;
    }
    Config::save($cfgRestore);

    echo "PASS: All RBAC extension tests passed!\n";
} finally {
    if (is_link($testDir . '/assets')) {
        @unlink($testDir . '/assets');
    }
    rrmdir($testDir);
}
