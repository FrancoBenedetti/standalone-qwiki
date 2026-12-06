<?php
/**
 * Test Suite: Granular RBAC Endpoint & Field-Level Guards in api/admin.php
 */

require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Auth.php';
require_once __DIR__ . '/../lib/Core/Navigation.php';

use Qwiki\Core\Config;
use Qwiki\Core\Navigation;

$passed = 0;
$failed = 0;

function assertTest($condition, $name, $detail = '') {
    global $passed, $failed;
    if ($condition) {
        echo "✅ PASS: {$name}\n";
        $passed++;
    } else {
        echo "❌ FAIL: {$name}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failed++;
    }
}

function callAdminApi(string $tempDir, string $role, array $post = [], array $get = [], array $files = []): array {
    $adminPhp = realpath(__DIR__ . '/../api/admin.php');
    $configPhp = realpath(__DIR__ . '/../lib/Core/Config.php');
    $authPhp = realpath(__DIR__ . '/../lib/Core/Auth.php');

    $sessionSetup = '';
    if ($role !== 'public') {
        $isAdminFlag = ($role === 'admin') ? 'true' : 'false';
        $sessionSetup = sprintf(
            '$_SESSION["qwiki_user"] = ["username" => %s, "role" => %s];
             $_SESSION["qwiki_instance"] = \Qwiki\Core\Auth::getInstanceIdentifier();
             if (%s) { $_SESSION["qwiki_admin"] = true; }',
            var_export('user_' . $role, true),
            var_export($role, true),
            $isAdminFlag
        );
    }

    $script = sprintf(
        '<?php
        require_once %s;
        require_once %s;
        \Qwiki\Core\Config::init(%s);
        \Qwiki\Core\Auth::startSession();
        %s
        $_POST = %s;
        $_GET = %s;
        $_FILES = %s;
        $_REQUEST = array_merge($_GET, $_POST);
        require %s;
        ',
        var_export($configPhp, true),
        var_export($authPhp, true),
        var_export($tempDir, true),
        $sessionSetup,
        var_export($post, true),
        var_export($get, true),
        var_export($files, true),
        var_export($adminPhp, true)
    );

    $tmpScript = tempnam(sys_get_temp_dir(), 'qwiki_api_test_');
    file_put_contents($tmpScript, $script);
    $cmd = 'php ' . escapeshellarg($tmpScript) . ' 2>&1';
    $out = shell_exec($cmd);
    @unlink($tmpScript);

    $decoded = json_decode((string)$out, true);
    if (!is_array($decoded)) {
        return ['success' => false, '_raw' => (string)$out, 'error' => 'Invalid JSON output'];
    }
    return $decoded;
}

echo "Running RBAC Admin API & Field-Level Guards Test Suite...\n\n";

$tempDir = sys_get_temp_dir() . '/qwiki_rbac_api_test_' . uniqid();
@mkdir($tempDir . '/content/cat-a', 0755, true);
@mkdir($tempDir . '/content/cat-b', 0755, true);

$initialConfig = [
    'title' => 'RBAC API Test Wiki',
    'books' => [
        [
            'id' => 'cat-a',
            'title' => 'Category A',
            'type' => 'folder',
            'folder' => 'content/cat-a',
            'items' => [
                [
                    'docId' => 'doc_pub0000000000001',
                    'title' => 'Published Doc',
                    'slug' => 'pub-doc',
                    'type' => 'markdown',
                    'file' => 'content/cat-a/pub-doc.md',
                    'status' => 'published',
                ],
                [
                    'docId' => 'doc_drf0000000000002',
                    'title' => 'Draft Doc',
                    'slug' => 'draft-doc',
                    'type' => 'markdown',
                    'file' => 'content/cat-a/draft-doc.md',
                    'status' => 'draft',
                ],
                [
                    'docId' => 'doc_rev0000000000003',
                    'title' => 'Review Doc',
                    'slug' => 'review-doc',
                    'type' => 'markdown',
                    'file' => 'content/cat-a/review-doc.md',
                    'status' => 'review',
                ],
                [
                    'docId' => 'doc_arc0000000000004',
                    'title' => 'Archived Doc',
                    'slug' => 'arch-doc',
                    'type' => 'markdown',
                    'file' => 'content/cat-a/arch-doc.md',
                    'status' => 'archived',
                ],
                [
                    'docId' => 'doc_prt0000000000005',
                    'title' => 'Protected Doc',
                    'slug' => 'protected-doc',
                    'type' => 'markdown',
                    'file' => 'content/cat-a/protected-doc.md',
                    'status' => 'published',
                    'readOnly' => true,
                    'editable' => false,
                ],
            ],
        ],
        [
            'id' => 'cat-b',
            'title' => 'Category B',
            'type' => 'folder',
            'folder' => 'content/cat-b',
            'items' => [],
        ],
    ],
];

file_put_contents($tempDir . '/qwiki.json', json_encode($initialConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
file_put_contents($tempDir . '/content/cat-a/pub-doc.md', "# Published Doc\n");
file_put_contents($tempDir . '/content/cat-a/draft-doc.md', "# Draft Doc\n");
file_put_contents($tempDir . '/content/cat-a/review-doc.md', "# Review Doc\n");
file_put_contents($tempDir . '/content/cat-a/arch-doc.md', "# Archived Doc\n");
file_put_contents($tempDir . '/content/cat-a/protected-doc.md', "# Protected Doc\n");
file_put_contents($tempDir . '/users.json', json_encode([
    'users' => [
        ['username' => 'user_creator', 'role' => 'creator', 'passwordHash' => 'x'],
        ['username' => 'user_reviewer', 'role' => 'reviewer', 'passwordHash' => 'x'],
        ['username' => 'user_editor', 'role' => 'editor', 'passwordHash' => 'x'],
    ]
], JSON_PRETTY_PRINT));

Config::init($tempDir);

// -------------------------------------------------------------------------
// 1. Creator creating a doc forces status = 'draft'
// -------------------------------------------------------------------------
echo "--- 1. Content Creation Status Forcing ---\n";
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'create_markdown',
    'bookId' => 'cat-a',
    'title' => 'Creator New MD',
    'content' => "# Creator New MD\nBody",
    'status' => 'published',
]);
assertTest(!empty($res['success']), 'creator create_markdown succeeds', json_encode($res));
$loaded = json_decode(file_get_contents($tempDir . '/qwiki.json'), true);
$createdCh = Navigation::findChapterBySlug($loaded['books'], $res['slug'] ?? '');
assertTest(($createdCh['status'] ?? '') === 'draft', 'creator create_markdown forces status=draft even when published posted', 'got: ' . ($createdCh['status'] ?? 'unset'));

$tmpUpload = tempnam(sys_get_temp_dir(), 'qwiki_up_');
file_put_contents($tmpUpload, "# Uploaded by Creator\n");
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'upload_file',
    'bookId' => 'cat-a',
    'title' => 'Creator Upload MD',
    'status' => 'published',
], [], [
    'document' => [
        'name' => 'creator-upload.md',
        'type' => 'text/markdown',
        'tmp_name' => $tmpUpload,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpUpload),
    ]
]);
@unlink($tmpUpload);
assertTest(!empty($res['success']), 'creator upload_file succeeds', json_encode($res));
$loaded = json_decode(file_get_contents($tempDir . '/qwiki.json'), true);
$uploadedCh = Navigation::findChapterBySlug($loaded['books'], $res['slug'] ?? '');
assertTest(($uploadedCh['status'] ?? '') === 'draft', 'creator upload_file forces status=draft even when published posted', 'got: ' . ($uploadedCh['status'] ?? 'unset'));

// Viewer & public cannot create
$res = callAdminApi($tempDir, 'viewer', [
    'action' => 'create_markdown',
    'bookId' => 'cat-a',
    'title' => 'Viewer MD',
]);
assertTest(empty($res['success']), 'viewer create_markdown rejected');

// -------------------------------------------------------------------------
// 2. Creator status transitions (draft <-> review allowed, published/archived rejected)
// -------------------------------------------------------------------------
echo "\n--- 2. Creator Status Transition Guards ---\n";
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'draft-doc',
    'status' => 'published',
]);
assertTest(empty($res['success']), 'creator set_chapter_status(published) rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'draft-doc',
    'status' => 'archived',
]);
assertTest(empty($res['success']), 'creator set_chapter_status(archived) rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'draft-doc',
    'status' => 'review',
]);
assertTest(!empty($res['success']) && ($res['status'] ?? '') === 'review', 'creator set_chapter_status(draft->review) succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'review-doc',
    'status' => 'draft',
]);
assertTest(!empty($res['success']) && ($res['status'] ?? '') === 'draft', 'creator set_chapter_status(review->draft) succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'review-doc',
    'title' => 'Review Doc',
    'status' => 'published',
]);
assertTest(empty($res['success']), 'creator edit_chapter(status=published) rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'review-doc',
    'title' => 'Review Doc',
    'status' => 'archived',
]);
assertTest(empty($res['success']), 'creator edit_chapter(status=archived) rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'pub-doc',
    'status' => 'draft',
]);
assertTest(empty($res['success']), 'creator set_chapter_status(published->draft) unpublishing rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'set_chapter_status',
    'slug' => 'pub-doc',
    'status' => 'review',
]);
assertTest(empty($res['success']), 'creator set_chapter_status(published->review) unpublishing rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Published Doc',
    'status' => 'draft',
]);
assertTest(empty($res['success']), 'creator edit_chapter(published->draft) unpublishing rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Published Doc Meta Edit',
    'status' => 'published',
]);
assertTest(!empty($res['success']), 'creator edit_chapter on published doc with unchanged status=published succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'reviewer', [
    'action' => 'set_chapter_status',
    'slug' => 'draft-doc',
    'status' => 'published',
]);
assertTest(!empty($res['success']) && ($res['status'] ?? '') === 'published', 'reviewer set_chapter_status(published) succeeds', json_encode($res));

// -------------------------------------------------------------------------
// 3. Creator editing published vs archived doc & protected doc
// -------------------------------------------------------------------------
echo "\n--- 3. Content Mutation & Archived Guards ---\n";
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'save_markdown',
    'slug' => 'pub-doc',
    'file' => 'content/cat-a/pub-doc.md',
    'content' => "# Published Doc\nEdited by creator.\n",
]);
assertTest(!empty($res['success']), 'creator save_markdown on published doc succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'save_markdown',
    'slug' => 'arch-doc',
    'file' => 'content/cat-a/arch-doc.md',
    'content' => "# Archived Doc\nHacked.\n",
]);
assertTest(empty($res['success']), 'creator save_markdown on archived doc rejected');

$archBefore = file_get_contents($tempDir . '/content/cat-a/arch-doc.md');
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'save_markdown',
    'slug' => 'pub-doc',
    'file' => 'content/cat-a/arch-doc.md',
    'content' => "# Archived Doc\nSlug-File Mismatch Bypass.\n",
]);
assertTest(empty($res['success']), 'creator save_markdown with slug=pub-doc and file=arch-doc.md rejected');
assertTest(file_get_contents($tempDir . '/content/cat-a/arch-doc.md') === $archBefore, 'arch-doc.md was not overwritten via slug/file mismatch');

// Lock acquire, heartbeat, release on archived doc
$res = callAdminApi($tempDir, 'editor', [
    'action' => 'lock_acquire',
    'file' => 'content/cat-a/arch-doc.md',
    'tab_id' => 'tab-editor-1',
]);
assertTest(!empty($res['success']), 'editor lock_acquire on archived doc succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'lock_heartbeat',
    'file' => 'content/cat-a/arch-doc.md',
    'tab_id' => 'tab-editor-1',
]);
assertTest(empty($res['success']), 'creator lock_heartbeat on archived doc rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'lock_release',
    'file' => 'content/cat-a/arch-doc.md',
    'tab_id' => 'tab-creator-1',
    'force' => '1',
]);
assertTest(empty($res['success']), 'creator lock_release(force=1) on archived doc rejected');

$lockStatusRes = callAdminApi($tempDir, 'editor', [
    'action' => 'lock_status',
    'file' => 'content/cat-a/arch-doc.md',
    'tab_id' => 'tab-other',
]);
assertTest(!empty($lockStatusRes['status']['locked']), 'editor lock on archived doc remains intact after creator force-release attempt');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'arch-doc',
    'title' => 'Archived Hacked',
]);
assertTest(empty($res['success']), 'creator edit_chapter on archived doc rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'save_markdown',
    'slug' => 'protected-doc',
    'file' => 'content/cat-a/protected-doc.md',
    'content' => "# Protected Hacked\n",
]);
assertTest(empty($res['success']), 'creator save_markdown on readOnly/protected doc still rejected');

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'save_markdown',
    'slug' => 'arch-doc',
    'file' => 'content/cat-a/arch-doc.md',
    'content' => "# Archived Doc\nEdited by editor.\n",
]);
assertTest(!empty($res['success']), 'editor save_markdown on archived doc succeeds', json_encode($res));

// -------------------------------------------------------------------------
// 4. Structure & Field-Level Guards (category move, books, reorder, readOnly)
// -------------------------------------------------------------------------
echo "\n--- 4. Structure & Field-Level Guards ---\n";
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Published Doc Updated',
    'targetBookId' => 'cat-b',
]);
assertTest(empty($res['success']), 'creator edit_chapter with changed targetBookId rejected');

$res = callAdminApi($tempDir, 'creator', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Published Doc Updated',
    'targetBookId' => 'cat-a',
]);
assertTest(!empty($res['success']), 'creator edit_chapter with same targetBookId succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'reviewer', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Published Doc Updated',
    'targetBookId' => 'cat-b',
]);
assertTest(empty($res['success']), 'reviewer edit_chapter with changed targetBookId rejected');

foreach (['creator', 'reviewer'] as $r) {
    assertTest(empty(callAdminApi($tempDir, $r, ['action' => 'add_book', 'title' => 'New Cat'])['success']), "{$r} add_book rejected");
    assertTest(empty(callAdminApi($tempDir, $r, ['action' => 'edit_book', 'bookId' => 'cat-a', 'title' => 'Cat A2'])['success']), "{$r} edit_book rejected");
    assertTest(empty(callAdminApi($tempDir, $r, ['action' => 'delete_book', 'bookId' => 'cat-b'])['success']), "{$r} delete_book rejected");
    assertTest(empty(callAdminApi($tempDir, $r, ['action' => 'reorder_tree', 'tree' => '[]'])['success']), "{$r} reorder_tree rejected");
}

// Editor structure capabilities
$res = callAdminApi($tempDir, 'editor', [
    'action' => 'add_book',
    'title' => 'Editor Category',
]);
assertTest(!empty($res['success']), 'editor add_book succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'edit_book',
    'bookId' => 'cat-b',
    'title' => 'Category B Renamed',
]);
assertTest(!empty($res['success']), 'editor edit_book succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'edit_book',
    'bookId' => 'cat-b',
    'title' => 'Category B Locked',
    'readOnly' => '1',
]);
assertTest(empty($res['success']), 'editor edit_book toggling readOnly rejected');

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Moved By Editor',
    'targetBookId' => 'cat-b',
]);
assertTest(!empty($res['success']), 'editor edit_chapter category reassignment succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'edit_chapter',
    'slug' => 'pub-doc',
    'title' => 'Locked By Editor',
    'readOnly' => '1',
]);
assertTest(empty($res['success']), 'editor edit_chapter toggling readOnly rejected');

$res = callAdminApi($tempDir, 'editor', [
    'action' => 'delete_book',
    'bookId' => 'cat-b',
]);
assertTest(empty($res['success']), 'editor delete_book rejected');

$loaded = json_decode(file_get_contents($tempDir . '/qwiki.json'), true);
$res = callAdminApi($tempDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode($loaded['books']),
]);
assertTest(!empty($res['success']), 'editor reorder_tree succeeds', json_encode($res));

// -------------------------------------------------------------------------
// 5. Soft-Delete & Trash Guards
// -------------------------------------------------------------------------
echo "\n--- 5. Soft-Delete & Trash Guards ---\n";
$res = callAdminApi($tempDir, 'creator', [
    'action' => 'delete_chapter',
    'slug' => 'pub-doc',
]);
assertTest(empty($res['success']), 'creator delete_chapter rejected');

$res = callAdminApi($tempDir, 'reviewer', [
    'action' => 'delete_chapter',
    'slug' => 'pub-doc',
]);
assertTest(!empty($res['success']) && !empty($res['trashed']), 'reviewer delete_chapter (soft-delete) succeeds', json_encode($res));
$trashId = $res['trashId'] ?? '';

$res = callAdminApi($tempDir, 'reviewer', ['action' => 'trash_list']);
assertTest(!empty($res['success']) && count($res['items'] ?? []) >= 1, 'reviewer trash_list succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'reviewer', ['action' => 'trash_purge', 'trashId' => $trashId]);
assertTest(empty($res['success']), 'reviewer trash_purge rejected');

$res = callAdminApi($tempDir, 'reviewer', ['action' => 'trash_empty']);
assertTest(empty($res['success']), 'reviewer trash_empty rejected');

$res = callAdminApi($tempDir, 'editor', ['action' => 'trash_purge', 'trashId' => $trashId]);
assertTest(empty($res['success']), 'editor trash_purge rejected');

$res = callAdminApi($tempDir, 'editor', ['action' => 'trash_empty']);
assertTest(empty($res['success']), 'editor trash_empty rejected');

$res = callAdminApi($tempDir, 'editor', ['action' => 'trash_restore', 'trashId' => $trashId]);
assertTest(!empty($res['success']), 'editor trash_restore succeeds', json_encode($res));

$res = callAdminApi($tempDir, 'creator', ['action' => 'trash_list']);
assertTest(empty($res['success']), 'creator trash_list rejected');

// -------------------------------------------------------------------------
// 6. System Admin Endpoints Rejected for Non-Admins
// -------------------------------------------------------------------------
echo "\n--- 6. System Admin Endpoints Guards ---\n";
$adminOnlyActions = [
    ['action' => 'list_users'],
    ['action' => 'add_user', 'username' => 'x', 'password' => 'y', 'role' => 'viewer'],
    ['action' => 'create_llm_key', 'label' => 'test'],
    ['action' => 'update_settings', 'title' => 'Hacked'],
    ['action' => 'save_theme', 'theme' => 'default', 'css' => 'body{}'],
    ['action' => 'install_update'],
    ['action' => 'deploy_subwiki', 'slug' => 'sub', 'title' => 'Sub'],
];
foreach (['creator', 'reviewer', 'editor'] as $r) {
    foreach ($adminOnlyActions as $payload) {
        $act = $payload['action'];
        $res = callAdminApi($tempDir, $r, $payload);
        assertTest(empty($res['success']), "{$r} {$act} rejected");
    }
}

// -------------------------------------------------------------------------
// 7. Share Key Visibility Check
// -------------------------------------------------------------------------
echo "\n--- 7. Share Key Visibility ---\n";
$res = callAdminApi($tempDir, 'creator', ['action' => 'get_or_create_share_key', 'slug' => 'review-doc']);
assertTest(!empty($res['success']), 'creator get_or_create_share_key on review-doc succeeds', json_encode($res));
$res = callAdminApi($tempDir, 'creator', ['action' => 'get_or_create_share_key', 'slug' => 'draft-doc']);
assertTest(!empty($res['success']), 'creator get_or_create_share_key on draft-doc succeeds', json_encode($res));
$res = callAdminApi($tempDir, 'creator', ['action' => 'get_or_create_share_key', 'slug' => 'arch-doc']);
assertTest(empty($res['success']), 'creator get_or_create_share_key on archived doc rejected');

// Cleanup
shell_exec('rm -rf ' . escapeshellarg($tempDir));

echo "\n========================================\n";
echo "Results: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
