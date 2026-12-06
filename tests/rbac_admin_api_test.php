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

// -------------------------------------------------------------------------
// 8. Critical #1: reorder_tree Preserves & Protects admin_only Nodes
// -------------------------------------------------------------------------
echo "\n--- 8. Critical #1: reorder_tree admin_only Preservation & Validation ---\n";
$regDir = sys_get_temp_dir() . '/qwiki_rbac_reg_' . uniqid();
@mkdir($regDir . '/content/admin-book/admin-sub', 0755, true);
@mkdir($regDir . '/content/pub-cat/sub-cat', 0755, true);
@mkdir($regDir . '/content/pub-cat/admin-sub-folder', 0755, true);
@mkdir($regDir . '/content/logged-cat', 0755, true);

file_put_contents($regDir . '/content/admin-book/admin-doc.md', "# Secret Admin Doc\n");
file_put_contents($regDir . '/content/admin-book/admin-sub/deep-doc.md', "# Deep Admin Doc\n");
file_put_contents($regDir . '/content/pub-cat/pub-doc.md', "# Public Doc\n");
file_put_contents($regDir . '/content/pub-cat/hidden-in-pub.md', "# Secret Hidden In Pub\n");
file_put_contents($regDir . '/content/pub-cat/protected-doc.md', "# Protected Doc\n");
file_put_contents($regDir . '/content/pub-cat/sub-cat/sub-visible.md', "# Sub Visible\n");
file_put_contents($regDir . '/content/pub-cat/sub-cat/sub-admin-doc.md', "# Sub Admin Doc\n");
file_put_contents($regDir . '/content/pub-cat/admin-sub-folder/leaf.md', "# Leaf Inside Admin Sub\n");
file_put_contents($regDir . '/content/logged-cat/logged-doc.md', "# Logged Doc\n");
file_put_contents($regDir . '/content/logged-cat/arch-doc.md', "# Archived Doc\n");
file_put_contents($regDir . '/content/logged-cat/orphan-upload.md', "# Orphan File On Disk\n");

$regBooks = [
    [
        'id' => 'admin-book',
        'title' => 'Admin Secret Book',
        'folder' => 'admin-book',
        'visibility' => 'admin_only',
        'items' => [
            ['title' => 'Admin Doc', 'slug' => 'admin-doc', 'type' => 'markdown', 'file' => 'content/admin-book/admin-doc.md', 'status' => 'published'],
            ['title' => 'Admin Remote', 'slug' => 'admin-remote', 'type' => 'remote', 'url' => 'https://example.com/share', 'readOnly' => true, 'editable' => false, 'status' => 'published'],
            [
                'id' => 'admin-sub',
                'title' => 'Admin Sub',
                'type' => 'folder',
                'folder' => 'admin-book/admin-sub',
                'items' => [
                    ['title' => 'Deep Admin Doc', 'slug' => 'deep-doc', 'type' => 'markdown', 'file' => 'content/admin-book/admin-sub/deep-doc.md', 'status' => 'published'],
                ],
            ],
        ],
    ],
    [
        'title' => 'Admin Root Link',
        'slug' => 'admin-root-link',
        'type' => 'link',
        'url' => 'https://secret-root.example.com',
        'visibility' => 'admin_only',
    ],
    [
        'id' => 'pub-cat',
        'title' => 'Public Category',
        'folder' => 'pub-cat',
        'visibility' => 'public',
        'items' => [
            ['title' => 'Public Doc', 'slug' => 'pub-doc', 'type' => 'markdown', 'file' => 'content/pub-cat/pub-doc.md', 'status' => 'published'],
            ['title' => 'Secret Admin Title', 'slug' => 'hidden-in-pub', 'type' => 'markdown', 'file' => 'content/pub-cat/hidden-in-pub.md', 'status' => 'published', 'visibility' => 'admin_only'],
            ['title' => 'Protected Doc', 'slug' => 'protected-doc', 'type' => 'markdown', 'file' => 'content/pub-cat/protected-doc.md', 'status' => 'published', 'readOnly' => true, 'shareKey' => 'sk-prot-doc'],
            [
                'id' => 'sub-cat',
                'title' => 'Visible Sub',
                'type' => 'folder',
                'folder' => 'pub-cat/sub-cat',
                'visibility' => 'public',
                'items' => [
                    ['title' => 'Sub Visible', 'slug' => 'sub-visible', 'type' => 'markdown', 'file' => 'content/pub-cat/sub-cat/sub-visible.md', 'status' => 'published'],
                    ['title' => 'Sub Admin Doc', 'slug' => 'sub-admin-doc', 'type' => 'markdown', 'file' => 'content/pub-cat/sub-cat/sub-admin-doc.md', 'status' => 'published', 'visibility' => 'admin_only'],
                    ['title' => 'Sub Admin Link', 'slug' => 'sub-admin-link', 'type' => 'link', 'url' => 'https://internal.example.com', 'visibility' => 'admin_only'],
                ],
            ],
            [
                'id' => 'admin-sub-folder',
                'title' => 'Admin Sub Folder',
                'type' => 'folder',
                'folder' => 'pub-cat/admin-sub-folder',
                'visibility' => 'admin_only',
                'items' => [
                    ['title' => 'Leaf Inside Admin Sub', 'slug' => 'leaf-inside-admin-sub', 'type' => 'markdown', 'file' => 'content/pub-cat/admin-sub-folder/leaf.md', 'status' => 'published', 'visibility' => 'public'],
                ],
            ],
        ],
    ],
    [
        'id' => 'logged-cat',
        'title' => 'Logged Category',
        'folder' => 'logged-cat',
        'visibility' => 'logged_in',
        'items' => [
            ['title' => 'Logged Doc', 'slug' => 'logged-doc', 'type' => 'markdown', 'file' => 'content/logged-cat/logged-doc.md', 'status' => 'published'],
            ['title' => 'Archived Doc', 'slug' => 'arch-doc', 'type' => 'markdown', 'file' => 'content/logged-cat/arch-doc.md', 'status' => 'archived'],
            ['title' => 'Nav Link', 'slug' => 'nav-link', 'type' => 'link', 'url' => 'https://docs.example.com'],
        ],
    ],
];

$regCfg = [
    'siteTitle' => 'RBAC Regression Test',
    'books' => $regBooks,
    'users' => [
        ['username' => 'user_creator', 'role' => 'creator', 'passwordHash' => 'x'],
        ['username' => 'user_reviewer', 'role' => 'reviewer', 'passwordHash' => 'x'],
        ['username' => 'user_editor', 'role' => 'editor', 'passwordHash' => 'x'],
        ['username' => 'user_admin', 'role' => 'admin', 'passwordHash' => 'x'],
    ],
    'allowPublicRead' => true,
];
file_put_contents($regDir . '/qwiki.json', json_encode($regCfg, JSON_PRETTY_PRINT));

// 8a. Rejections for editor reorder_tree BEFORE mutating anything
$beforeJson = file_get_contents($regDir . '/qwiki.json');

$res = callAdminApi($regDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode([
        ['id' => 'pub-cat', 'items' => [
            ['slug' => 'pub-doc', 'visibility' => 'admin_only'],
            ['id' => 'sub-cat', 'items' => [['slug' => 'sub-visible']]],
        ]],
        ['id' => 'logged-cat', 'items' => [['slug' => 'logged-doc'], ['slug' => 'arch-doc'], ['slug' => 'nav-link']]],
    ]),
]);
assertTest(empty($res['success']), 'editor reorder_tree rejects node with visibility=admin_only');
assertTest(file_get_contents($regDir . '/qwiki.json') === $beforeJson, 'qwiki.json untouched after forged visibility rejection');

$res = callAdminApi($regDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode([
        ['id' => 'admin-book', 'items' => []],
        ['id' => 'pub-cat', 'items' => [['slug' => 'pub-doc'], ['id' => 'sub-cat', 'items' => [['slug' => 'sub-visible']]]]],
        ['id' => 'logged-cat', 'items' => [['slug' => 'logged-doc'], ['slug' => 'arch-doc'], ['slug' => 'nav-link']]],
    ]),
]);
assertTest(empty($res['success']), 'editor reorder_tree rejects referencing admin_only category id');
assertTest(file_get_contents($regDir . '/qwiki.json') === $beforeJson, 'qwiki.json untouched after admin_only id rejection');

$res = callAdminApi($regDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode([
        ['id' => 'pub-cat', 'items' => [['slug' => 'hidden-in-pub'], ['id' => 'sub-cat', 'items' => [['slug' => 'sub-visible']]]]],
        ['id' => 'logged-cat', 'items' => [['slug' => 'logged-doc'], ['slug' => 'arch-doc'], ['slug' => 'nav-link']]],
    ]),
]);
assertTest(empty($res['success']), 'editor reorder_tree rejects referencing admin_only doc slug');

$res = callAdminApi($regDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode([
        ['id' => 'pub-cat', 'items' => [['slug' => 'pub-doc']]],
        ['id' => 'logged-cat', 'items' => [['slug' => 'logged-doc'], ['slug' => 'arch-doc'], ['slug' => 'nav-link'], ['slug' => 'sub-visible']]],
    ]),
]);
assertTest(empty($res['success']), 'editor reorder_tree rejects omitting visible sub-cat that owns admin_only children');
assertTest(file_exists($regDir . '/content/pub-cat/sub-cat/sub-visible.md'), 'sub-visible.md NOT moved when omitting parent fails validation');

// 8b. Valid editor reorder_tree: swap logged-cat before pub-cat and move sub-visible out of sub-cat
$res = callAdminApi($regDir, 'editor', [
    'action' => 'reorder_tree',
    'tree' => json_encode([
        ['id' => 'logged-cat', 'items' => [
            ['slug' => 'logged-doc'],
            ['slug' => 'arch-doc'],
            ['slug' => 'nav-link'],
            ['slug' => 'sub-visible'],
        ]],
        ['id' => 'pub-cat', 'items' => [
            ['slug' => 'pub-doc'],
            ['slug' => 'protected-doc'],
            ['id' => 'sub-cat', 'items' => []],
        ]],
    ]),
]);
assertTest(!empty($res['success']), 'editor reorder_tree succeeds on visible-only tree', json_encode($res));

$afterCfg = json_decode(file_get_contents($regDir . '/qwiki.json'), true);
$rootKeys = array_map(fn($b) => $b['id'] ?? ($b['slug'] ?? ''), $afterCfg['books'] ?? []);
assertTest($rootKeys === ['admin-book', 'admin-root-link', 'logged-cat', 'pub-cat'], 'editor reorder_tree preserves admin_only root book & link in place and reorders visible books', json_encode($rootKeys));
assertTest(Navigation::findChapterBySlug($afterCfg['books'], 'admin-doc') !== null, 'admin-doc preserved inside admin-book');
assertTest(Navigation::findChapterBySlug($afterCfg['books'], 'deep-doc') !== null, 'deep-doc preserved inside admin-sub');
assertTest(Navigation::findChapterBySlug($afterCfg['books'], 'hidden-in-pub') !== null, 'hidden-in-pub preserved inside pub-cat');
assertTest(Navigation::findChapterBySlug($afterCfg['books'], 'sub-admin-doc') !== null, 'sub-admin-doc preserved inside emptied sub-cat');
assertTest(Navigation::findChapterByIdentifier($afterCfg['books'], 'sub-admin-link') !== null, 'sub-admin-link preserved inside emptied sub-cat');
assertTest(Navigation::findChapterBySlug($afterCfg['books'], 'leaf-inside-admin-sub') !== null, 'leaf-inside-admin-sub preserved inside admin-sub-folder');
$movedParent = null;
$movedDoc = Navigation::findChapterBySlug($afterCfg['books'], 'sub-visible', $movedParent);
assertTest($movedDoc !== null && ($movedParent['id'] ?? '') === 'logged-cat', 'sub-visible moved cleanly to logged-cat');

// 8c. Admin reorder_tree CAN move admin-book
$adminBooksTree = $afterCfg['books'];
$first = array_shift($adminBooksTree);
$adminBooksTree[] = $first;
$res = callAdminApi($regDir, 'admin', [
    'action' => 'reorder_tree',
    'tree' => json_encode($adminBooksTree),
]);
assertTest(!empty($res['success']), 'admin reorder_tree allowed to reorder admin_only books', json_encode($res));

// -------------------------------------------------------------------------
// 9. Critical #3: admin_only, archived & readOnly Guards Across api/admin.php
// -------------------------------------------------------------------------
echo "\n--- 9. Critical #3: api/admin.php admin_only, archived & readOnly Guards ---\n";

// edit_book
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_book', 'bookId' => 'admin-book', 'title' => 'Hacked Admin Book']);
assertTest(empty($res['success']), 'editor edit_book rejected on admin_only root book');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_book', 'bookId' => 'admin-sub-folder', 'title' => 'Hacked Admin Sub']);
assertTest(empty($res['success']), 'editor edit_book rejected on admin_only subfolder');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_book', 'bookId' => 'logged-cat', 'title' => 'Escalated', 'visibility' => 'admin_only']);
assertTest(empty($res['success']), 'editor edit_book rejected when setting visibility=admin_only');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_book', 'bookId' => 'logged-cat', 'title' => 'Logged Category Updated']);
assertTest(!empty($res['success']), 'editor edit_book succeeds on logged-cat when visibility omitted', json_encode($res));
$cfgNow = json_decode(file_get_contents($regDir . '/qwiki.json'), true);
$loggedCatNode = Navigation::findCategoryById($cfgNow['books'], 'logged-cat');
assertTest(($loggedCatNode['visibility'] ?? '') === 'logged_in', 'editor edit_book omitting visibility preserves logged_in instead of resetting to public');

// edit_chapter
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'hidden-in-pub', 'title' => 'Hacked', 'type' => 'markdown']);
assertTest(empty($res['success']), 'editor edit_chapter rejected on direct admin_only chapter');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'leaf-inside-admin-sub', 'title' => 'Hacked Leaf', 'type' => 'markdown']);
assertTest(empty($res['success']), 'editor edit_chapter rejected on chapter inside admin_only subfolder');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'logged-doc', 'title' => 'Logged Doc', 'type' => 'markdown', 'targetBookId' => 'admin-book']);
assertTest(empty($res['success']), 'editor edit_chapter rejected when moving doc into admin_only book');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'logged-doc', 'title' => 'Logged Doc', 'type' => 'markdown', 'targetBookId' => 'admin-sub-folder']);
assertTest(empty($res['success']), 'editor edit_chapter rejected when moving doc into admin_only subfolder');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'logged-doc', 'title' => 'Logged Doc', 'type' => 'markdown', 'visibility' => 'admin_only']);
assertTest(empty($res['success']), 'editor edit_chapter rejected when setting visibility=admin_only');

// set_chapter_status
$res = callAdminApi($regDir, 'editor', ['action' => 'set_chapter_status', 'slug' => 'hidden-in-pub', 'status' => 'draft']);
assertTest(empty($res['success']), 'editor set_chapter_status rejected on admin_only doc');
$res = callAdminApi($regDir, 'editor', ['action' => 'set_chapter_status', 'file' => './content/pub-cat/admin-sub-folder/leaf.md', 'status' => 'draft']);
assertTest(empty($res['success']), 'editor set_chapter_status rejected via ./ obfuscated file path in admin_only folder');
$res = callAdminApi($regDir, 'editor', ['action' => 'set_chapter_status', 'shareKey' => 'sk-prot-doc', 'status' => 'draft']);
assertTest(empty($res['success']), 'editor set_chapter_status rejected via shareKey on readOnly doc');

// save_markdown
$hiddenOrig = file_get_contents($regDir . '/content/pub-cat/hidden-in-pub.md');
$res = callAdminApi($regDir, 'editor', ['action' => 'save_markdown', 'slug' => 'hidden-in-pub', 'file' => 'content/pub-cat/hidden-in-pub.md', 'content' => 'OVERWRITE']);
assertTest(empty($res['success']), 'editor save_markdown rejected on admin_only slug');
$res = callAdminApi($regDir, 'editor', ['action' => 'save_markdown', 'file' => './content/pub-cat//hidden-in-pub.md', 'content' => 'OVERWRITE']);
assertTest(empty($res['success']), 'editor save_markdown rejected via ./ and // path obfuscation on admin_only file');
$res = callAdminApi($regDir, 'editor', ['action' => 'save_markdown', 'file' => 'content/pub-cat/admin-sub-folder/leaf.md', 'content' => 'OVERWRITE']);
assertTest(empty($res['success']), 'editor save_markdown rejected on leaf inside admin_only subfolder');
assertTest(file_get_contents($regDir . '/content/pub-cat/hidden-in-pub.md') === $hiddenOrig, 'admin_only markdown file untouched on disk');
$res = callAdminApi($regDir, 'creator', ['action' => 'save_markdown', 'file' => './content/pub-cat/protected-doc.md', 'content' => 'OVERWRITE']);
assertTest(empty($res['success']), 'creator save_markdown rejected on readOnly doc via ./ path obfuscation');

// lock_acquire, lock_heartbeat, lock_release
$res = callAdminApi($regDir, 'editor', ['action' => 'lock_acquire', 'file' => './content/pub-cat/hidden-in-pub.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'editor lock_acquire rejected on obfuscated admin_only file');
$res = callAdminApi($regDir, 'editor', ['action' => 'lock_heartbeat', 'file' => 'content/pub-cat/admin-sub-folder/leaf.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'editor lock_heartbeat rejected on leaf inside admin_only subfolder');
$res = callAdminApi($regDir, 'editor', ['action' => 'lock_release', 'file' => 'content/pub-cat/hidden-in-pub.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'editor lock_release rejected on admin_only file');
$res = callAdminApi($regDir, 'creator', ['action' => 'lock_acquire', 'file' => 'content/logged-cat/arch-doc.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'creator lock_acquire rejected on archived file');
$res = callAdminApi($regDir, 'creator', ['action' => 'lock_heartbeat', 'file' => 'content/logged-cat/arch-doc.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'creator lock_heartbeat rejected on archived file');
$res = callAdminApi($regDir, 'creator', ['action' => 'lock_release', 'file' => 'content/logged-cat/arch-doc.md', 'tab_id' => 't1']);
assertTest(empty($res['success']), 'creator lock_release rejected on archived file');

// add_book, create_markdown, add_gdoc, add_link, add_remote, refresh_remote_cache
$res = callAdminApi($regDir, 'editor', ['action' => 'add_book', 'title' => 'Sub Under Admin', 'parentId' => 'admin-book']);
assertTest(empty($res['success']), 'editor add_book under admin_only book rejected');
$res = callAdminApi($regDir, 'editor', ['action' => 'create_markdown', 'bookId' => 'admin-sub-folder', 'title' => 'Sneaky Note']);
assertTest(empty($res['success']), 'editor create_markdown inside admin_only subfolder rejected');
$res = callAdminApi($regDir, 'editor', ['action' => 'create_markdown', 'bookId' => 'pub-cat/admin-sub-folder', 'title' => 'Sneaky Note Via Folder']);
assertTest(empty($res['success']), 'editor create_markdown inside admin_only subfolder rejected via folder path');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'logged-doc', 'title' => 'Logged Doc', 'type' => 'markdown', 'targetBookId' => 'pub-cat/admin-sub-folder']);
assertTest(empty($res['success']), 'editor edit_chapter rejected when moving doc into admin_only subfolder via folder path', json_encode($res));
$res = callAdminApi($regDir, 'editor', ['action' => 'add_gdoc', 'bookId' => 'admin-book', 'title' => 'Sneaky GDoc', 'url' => 'https://docs.google.com/document/d/e/test/pub']);
assertTest(empty($res['success']), 'editor add_gdoc inside admin_only book rejected');
$res = callAdminApi($regDir, 'editor', ['action' => 'add_link', 'bookId' => 'admin-book', 'title' => 'Sneaky Link', 'url' => 'https://example.com']);
assertTest(empty($res['success']), 'editor add_link inside admin_only book rejected');
$res = callAdminApi($regDir, 'editor', ['action' => 'add_remote', 'bookId' => 'admin-book', 'title' => 'Sneaky Remote', 'url' => 'http://127.0.0.1/share']);
assertTest(empty($res['success']) && stripos($res['error'] ?? '', 'Unauthorized') !== false, 'editor add_remote inside admin_only book rejected before URL fetch', json_encode($res));
$res = callAdminApi($regDir, 'editor', ['action' => 'refresh_remote_cache', 'slug' => 'admin-remote']);
assertTest(empty($res['success']) && stripos($res['error'] ?? '', 'Unauthorized') !== false, 'editor refresh_remote_cache on admin_only doc rejected', json_encode($res));

// replace_document_file & upload_file on admin_only / archived
$tmpRepl1 = tempnam(sys_get_temp_dir(), 'qwiki_repl_');
file_put_contents($tmpRepl1, "# Replaced Attempt\n");
$filePayload = ['document' => ['name' => 'attempt.md', 'type' => 'text/markdown', 'tmp_name' => $tmpRepl1, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpRepl1)]];
$res = callAdminApi($regDir, 'editor', ['action' => 'replace_document_file', 'slug' => 'hidden-in-pub'], [], $filePayload);
assertTest(empty($res['success']), 'editor replace_document_file rejected on admin_only doc');
$res = callAdminApi($regDir, 'creator', ['action' => 'replace_document_file', 'slug' => 'arch-doc'], [], $filePayload);
assertTest(empty($res['success']), 'creator replace_document_file rejected on archived doc');
$res = callAdminApi($regDir, 'editor', ['action' => 'upload_file', 'bookId' => 'admin-sub-folder', 'title' => 'Uploaded In Secret'], [], $filePayload);
assertTest(empty($res['success']), 'editor upload_file into admin_only folder rejected');
$res = callAdminApi($regDir, 'editor', ['action' => 'upload_file', 'bookId' => 'pub-cat', 'title' => 'Hidden In Pub'], [], $filePayload);
assertTest(!empty($res['conflict']) && !empty($res['isProtected']) && ($res['existingTitle'] ?? '') !== 'Secret Admin Title', 'editor upload_file conflict against admin_only doc marks protected and omits admin_only title', json_encode($res));
$res = callAdminApi($regDir, 'editor', ['action' => 'upload_file', 'bookId' => 'pub-cat', 'title' => 'Hidden In Pub', 'conflictAction' => 'replace'], [], $filePayload);
assertTest(empty($res['success']), 'editor upload_file conflictAction=replace rejected on admin_only doc');
@unlink($tmpRepl1);

// delete_chapter
$res = callAdminApi($regDir, 'editor', ['action' => 'delete_chapter', 'bookId' => 'pub-cat', 'slug' => 'hidden-in-pub']);
assertTest(empty($res['success']), 'editor delete_chapter rejected on admin_only doc');
$res = callAdminApi($regDir, 'editor', ['action' => 'delete_chapter', 'bookId' => 'pub-cat', 'slug' => 'leaf-inside-admin-sub']);
assertTest(empty($res['success']), 'editor delete_chapter rejected on leaf inside admin_only subfolder');
$res = callAdminApi($regDir, 'editor', ['action' => 'delete_chapter', 'bookId' => 'pub-cat', 'slug' => 'sub-admin-link']);
assertTest(empty($res['success']), 'editor delete_chapter rejected on admin_only link');

// -------------------------------------------------------------------------
// 10. Important #4: Hyperlink Management Scoped to canManageStructure()
// -------------------------------------------------------------------------
echo "\n--- 10. Important #4: Hyperlink Management RBAC ---\n";
$res = callAdminApi($regDir, 'creator', ['action' => 'edit_chapter', 'slug' => 'nav-link', 'title' => 'Hijacked Link', 'type' => 'link', 'url' => 'https://evil.example']);
assertTest(empty($res['success']), 'creator blocked from edit_chapter on link item');
$res = callAdminApi($regDir, 'reviewer', ['action' => 'edit_chapter', 'slug' => 'nav-link', 'title' => 'Hijacked Link', 'type' => 'link', 'url' => 'https://evil.example']);
assertTest(empty($res['success']), 'reviewer blocked from edit_chapter on link item');
$res = callAdminApi($regDir, 'reviewer', ['action' => 'edit_chapter', 'slug' => 'logged-doc', 'title' => 'Converted Link', 'type' => 'link', 'url' => 'https://evil.example']);
assertTest(empty($res['success']), 'reviewer blocked from converting document to type=link');
$res = callAdminApi($regDir, 'reviewer', ['action' => 'delete_chapter', 'bookId' => 'logged-cat', 'slug' => 'nav-link']);
assertTest(empty($res['success']), 'reviewer blocked from deleting link item');
$res = callAdminApi($regDir, 'editor', ['action' => 'edit_chapter', 'slug' => 'nav-link', 'title' => 'Nav Link Updated', 'type' => 'link', 'url' => 'https://docs.example.org']);
assertTest(!empty($res['success']), 'editor allowed to edit link item', json_encode($res));
$res = callAdminApi($regDir, 'editor', ['action' => 'delete_chapter', 'bookId' => 'logged-cat', 'slug' => 'nav-link']);
assertTest(!empty($res['success']), 'editor allowed to delete link item', json_encode($res));

// -------------------------------------------------------------------------
// 11. Important #6: upload_file Orphan-Replacement Uses resolve_creation_status()
// -------------------------------------------------------------------------
echo "\n--- 11. Important #6: upload_file Orphan-Replacement Status ---\n";
$tmpOrphan = tempnam(sys_get_temp_dir(), 'qwiki_orphan_');
file_put_contents($tmpOrphan, "# Reindexed Orphan Content\n");
$res = callAdminApi($regDir, 'creator', [
    'action' => 'upload_file',
    'bookId' => 'logged-cat',
    'title' => 'Orphan Upload',
    'conflictAction' => 'replace',
    'status' => 'published',
], [], [
    'document' => [
        'name' => 'orphan-upload.md',
        'type' => 'text/markdown',
        'tmp_name' => $tmpOrphan,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpOrphan),
    ],
]);
@unlink($tmpOrphan);
assertTest(!empty($res['success']), 'creator upload_file orphan-replacement succeeds', json_encode($res));
$cfgAfterOrphan = json_decode(file_get_contents($regDir . '/qwiki.json'), true);
$orphanCh = Navigation::findChapterBySlug($cfgAfterOrphan['books'], 'orphan-upload');
assertTest($orphanCh !== null && ($orphanCh['status'] ?? '') === 'draft', 'creator orphan-replacement forces status=draft despite status=published param', json_encode($orphanCh));

shell_exec('rm -rf ' . escapeshellarg($regDir));

// Cleanup
shell_exec('rm -rf ' . escapeshellarg($tempDir));

echo "\n========================================\n";
echo "Results: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
