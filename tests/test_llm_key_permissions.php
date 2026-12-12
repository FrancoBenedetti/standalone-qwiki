<?php
/**
 * Comprehensive tests for LLM API Key Permissions (read / create / update / delete)
 * and category / document-type enforcement across LlmAccess, api/llm.php, and api/publish.php.
 */

require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Navigation.php';
require_once __DIR__ . '/../lib/Core/LlmAccess.php';

use Qwiki\Core\Config;
use Qwiki\Core\LlmAccess;

$passed = 0;
$failed = 0;

function assertTest($condition, $label, $detail = '') {
    global $passed, $failed;
    if ($condition) {
        echo "✅ PASS: {$label}\n";
        $passed++;
    } else {
        echo "❌ FAIL: {$label}" . ($detail !== '' ? " ({$detail})" : "") . "\n";
        $failed++;
    }
}

function callPublishApi($baseDir, $postData, $serverHeaders = [], $getData = []) {
    $script = __DIR__ . '/../api/publish.php';
    $runner = <<<'PHP'
$baseDir = $argv[1];
$post = json_decode($argv[2], true) ?: [];
$server = json_decode($argv[3], true) ?: [];
$get = json_decode($argv[4], true) ?: [];
$script = $argv[5];

define('QWIKI_BASE_DIR', $baseDir);
define('QWIKI_BASE_URL', 'https://wiki.test/');
$_POST = $post;
$_GET = $get;
$_SERVER = array_merge($_SERVER, $server);
$_SERVER['REQUEST_METHOD'] = !empty($post) ? 'POST' : 'GET';
$_SERVER['HTTP_HOST'] = 'wiki.test';
$_SERVER['SCRIPT_NAME'] = '/api/publish.php';
$_FILES = [];

ob_start();
register_shutdown_function(function() {
    $body = ob_get_clean();
    $code = http_response_code();
    echo json_encode(['status' => $code ?: 200, 'body' => $body]);
});
require $script;
PHP;

    $cmd = sprintf(
        'php -r %s %s %s %s %s %s',
        escapeshellarg($runner),
        escapeshellarg($baseDir),
        escapeshellarg(json_encode($postData)),
        escapeshellarg(json_encode($serverHeaders)),
        escapeshellarg(json_encode($getData)),
        escapeshellarg($script)
    );
    $raw = shell_exec($cmd);
    $envelope = json_decode((string)$raw, true);
    $body = is_array($envelope) ? ($envelope['body'] ?? '') : (string)$raw;
    $status = is_array($envelope) ? (int)($envelope['status'] ?? 0) : 0;
    return [
        'status' => $status,
        'raw' => $body,
        'json' => json_decode($body, true)
    ];
}

function callLlmApi($baseDir, $getData, $serverHeaders = []) {
    $script = __DIR__ . '/../api/llm.php';
    $runner = <<<'PHP'
$baseDir = $argv[1];
$get = json_decode($argv[2], true) ?: [];
$server = json_decode($argv[3], true) ?: [];
$script = $argv[4];

define('QWIKI_BASE_DIR', $baseDir);
define('QWIKI_BASE_URL', 'https://wiki.test/');
$_GET = $get;
$_SERVER = array_merge($_SERVER, $server);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'wiki.test';
$_SERVER['SCRIPT_NAME'] = '/api/llm.php';

ob_start();
register_shutdown_function(function() {
    $body = ob_get_clean();
    $code = http_response_code();
    echo json_encode(['status' => $code ?: 200, 'body' => $body]);
});
require $script;
PHP;

    $cmd = sprintf(
        'php -r %s %s %s %s %s',
        escapeshellarg($runner),
        escapeshellarg($baseDir),
        escapeshellarg(json_encode($getData)),
        escapeshellarg(json_encode($serverHeaders)),
        escapeshellarg($script)
    );
    $raw = shell_exec($cmd);
    $envelope = json_decode((string)$raw, true);
    $body = is_array($envelope) ? ($envelope['body'] ?? '') : (string)$raw;
    $status = is_array($envelope) ? (int)($envelope['status'] ?? 0) : 0;
    return [
        'status' => $status,
        'raw' => $body,
        'json' => json_decode($body, true)
    ];
}

echo "Running LLM Key Permissions & Write-Scope Enforcement Test Suite...\n\n";

// --- 1. Unit tests for LlmAccess permission & scope helpers ---
echo "--- 1. LlmAccess Normalization & Scope Helpers ---\n";

assertTest(LlmAccess::normalizePermissions(null) === ['read'], 'Null permissions normalize to read-only');
assertTest(LlmAccess::normalizePermissions([]) === ['read'], 'Empty array permissions normalize to read-only');
assertTest(LlmAccess::normalizePermissions('create,delete') === ['read', 'create', 'delete'], 'Comma string permissions include read and canonical order');
assertTest(LlmAccess::normalizePermissions(['write']) === ['read', 'create', 'update'], 'Alias "write" expands to read+create+update');
assertTest(LlmAccess::normalizePermissions(['add', 'edit']) === ['read', 'create', 'update'], 'Aliases "add"/"edit" map to create/update');
assertTest(LlmAccess::normalizePermissions(['invalid', 'delete']) === ['read', 'delete'], 'Invalid permission names are ignored');

assertTest(LlmAccess::hasPermission([], 'read') === true, 'Legacy key without permissions field has read');
assertTest(LlmAccess::hasPermission([], 'create') === false, 'Legacy key without permissions field does NOT have create');
assertTest(LlmAccess::hasPermission([], 'update') === false, 'Legacy key without permissions field does NOT have update');
assertTest(LlmAccess::hasPermission([], 'delete') === false, 'Legacy key without permissions field does NOT have delete');

$sampleBooks = [
    [
        'id' => 'guides',
        'title' => 'Guides',
        'type' => 'folder',
        'folder' => 'content/guides',
        'items' => [
            [
                'id' => 'sub-guides',
                'title' => 'Sub Guides',
                'type' => 'folder',
                'folder' => 'content/guides/sub-guides',
                'items' => []
            ]
        ]
    ],
    [
        'id' => 'restricted',
        'title' => 'Restricted',
        'type' => 'folder',
        'folder' => 'content/restricted',
        'items' => []
    ]
];

assertTest(LlmAccess::isCategoryInScope(['category' => ''], 'restricted', $sampleBooks) === true, 'Unscoped key allows any category');
assertTest(LlmAccess::isCategoryInScope(['category' => 'guides'], 'guides', $sampleBooks) === true, 'Scoped key allows exact category');
assertTest(LlmAccess::isCategoryInScope(['category' => 'guides'], 'sub-guides', $sampleBooks) === true, 'Scoped key allows descendant subcategory');
assertTest(LlmAccess::isCategoryInScope(['category' => 'guides'], 'guides/sub-guides', $sampleBooks) === true, 'Scoped key allows path-style descendant subcategory');
assertTest(LlmAccess::isCategoryInScope(['category' => 'guides'], 'restricted', $sampleBooks) === false, 'Scoped key rejects sibling category');
assertTest(LlmAccess::isCategoryInScope(['category' => 'guides'], 'nonexistent', $sampleBooks) === false, 'Scoped key rejects unknown category');

// --- 2. Prepare Isolated Temp Tenant Workspace ---
$tempDir = sys_get_temp_dir() . '/qwiki_llm_perms_test_' . uniqid();
@mkdir($tempDir . '/content/guides/sub-guides', 0755, true);
@mkdir($tempDir . '/content/restricted', 0755, true);

file_put_contents($tempDir . '/content/guides/existing-guide.md', "# Existing Guide\nInitial content.\n");
file_put_contents($tempDir . '/content/guides/sub-guides/nested-guide.md', "# Nested Guide\nNested content.\n");
file_put_contents($tempDir . '/content/guides/survey.form.json', json_encode(['title' => 'Survey', 'fields' => [['id' => 'q1', 'label' => 'Q1', 'type' => 'text']]]));
file_put_contents($tempDir . '/content/guides/survey.submissions.json', json_encode(['id' => 'sub-1', 'created_at' => date('c'), 'data' => ['q1' => 'hello']]) . "\n");
file_put_contents($tempDir . '/content/restricted/secret-doc.md', "# Secret\nTop secret.\n");

$publishKey = 'pub-master-key-2026';
$legacyKey = 'qwk_llm_legacy_no_perms_field';
$readOnlyKey = 'qwk_llm_readonly_all';
$createOnlyScopedKey = 'qwk_llm_create_guides_md';
$updateOnlyScopedKey = 'qwk_llm_update_guides_md';
$deleteScopedKey = 'qwk_llm_delete_guides_md_form';
$updateUnscopedKey = 'qwk_llm_update_all';

$initialConfig = [
    'title' => 'LLM Permissions Wiki',
    'theme' => 'theme-default.css',
    'publishApiKey' => $publishKey,
    'llmKeys' => [
        [
            'id' => 'key-legacy',
            'name' => 'Legacy Key',
            'key' => $legacyKey,
            'category' => '',
            'allowedTypes' => ['markdown', 'html', 'form'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ],
        [
            'id' => 'key-readonly',
            'name' => 'Read Only Key',
            'key' => $readOnlyKey,
            'category' => '',
            'allowedTypes' => ['markdown', 'html', 'form'],
            'permissions' => ['read'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ],
        [
            'id' => 'key-create-scoped',
            'name' => 'Create Guides MD',
            'key' => $createOnlyScopedKey,
            'category' => 'guides',
            'allowedTypes' => ['markdown'],
            'permissions' => ['read', 'create'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ],
        [
            'id' => 'key-update-scoped',
            'name' => 'Update Guides MD',
            'key' => $updateOnlyScopedKey,
            'category' => 'guides',
            'allowedTypes' => ['markdown'],
            'permissions' => ['read', 'update'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ],
        [
            'id' => 'key-delete-scoped',
            'name' => 'Delete Guides MD+Form',
            'key' => $deleteScopedKey,
            'category' => 'guides',
            'allowedTypes' => ['markdown', 'form'],
            'permissions' => ['read', 'delete'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ],
        [
            'id' => 'key-update-unscoped',
            'name' => 'Update All',
            'key' => $updateUnscopedKey,
            'category' => '',
            'allowedTypes' => ['markdown', 'html'],
            'permissions' => ['read', 'update'],
            'status' => 'active',
            'createdAt' => date('Y-m-d H:i:s'),
            'lastUsedAt' => null
        ]
    ],
    'books' => [
        [
            'id' => 'guides',
            'title' => 'Guides',
            'type' => 'folder',
            'folder' => 'content/guides',
            'items' => [
                [
                    'docId' => 'doc_existing_guide',
                    'title' => 'Existing Guide',
                    'slug' => 'existing-guide',
                    'type' => 'markdown',
                    'file' => 'content/guides/existing-guide.md',
                    'shareKey' => '1111222233334444',
                    'status' => 'published'
                ],
                [
                    'docId' => 'doc_survey_form',
                    'title' => 'Survey',
                    'slug' => 'survey',
                    'type' => 'form',
                    'file' => 'content/guides/survey.form.json',
                    'shareKey' => '5555666677778888',
                    'status' => 'published'
                ],
                [
                    'id' => 'sub-guides',
                    'title' => 'Sub Guides',
                    'type' => 'folder',
                    'folder' => 'content/guides/sub-guides',
                    'items' => [
                        [
                            'docId' => 'doc_nested_guide',
                            'title' => 'Nested Guide',
                            'slug' => 'nested-guide',
                            'type' => 'markdown',
                            'file' => 'content/guides/sub-guides/nested-guide.md',
                            'shareKey' => 'aaaa1111bbbb2222',
                            'status' => 'published'
                        ]
                    ]
                ]
            ]
        ],
        [
            'id' => 'restricted',
            'title' => 'Restricted',
            'type' => 'folder',
            'folder' => 'content/restricted',
            'items' => [
                [
                    'docId' => 'doc_secret',
                    'title' => 'Secret Doc',
                    'slug' => 'secret-doc',
                    'type' => 'markdown',
                    'file' => 'content/restricted/secret-doc.md',
                    'shareKey' => '9999aaaabbbbcccc',
                    'status' => 'published'
                ]
            ]
        ]
    ]
];

file_put_contents($tempDir . '/qwiki.json', json_encode($initialConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

// --- 2. Read-Only & Legacy Key Enforcement ---
echo "\n--- 2. Read-Only & Legacy Keys ---\n";

$treeRes = callLlmApi($tempDir, ['mode' => 'tree'], ['HTTP_AUTHORIZATION' => 'Bearer ' . $createOnlyScopedKey]);
assertTest(!empty($treeRes['json']['success']) && ($treeRes['json']['permissions'] ?? null) === ['read', 'create'], 'api/llm.php?mode=tree exposes normalized key permissions');

foreach (['Legacy key' => $legacyKey, 'Read-only key' => $readOnlyKey] as $label => $token) {
    $rRead = callPublishApi($tempDir, ['action' => 'get_doc', 'slug' => 'existing-guide'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rRead['status'] === 200 && !empty($rRead['json']['success']), "{$label} can read via get_doc");

    $rCreate = callPublishApi($tempDir, ['action' => 'publish_doc', 'bookId' => 'guides', 'title' => 'Unauthorized New', 'content' => '# Nope'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rCreate['status'] === 403 && ($rCreate['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from creating new page (403)", $rCreate['raw']);

    $rUpdate = callPublishApi($tempDir, ['action' => 'update_doc', 'bookId' => 'guides', 'slug' => 'existing-guide', 'title' => 'Hacked', 'content' => '# Hacked'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rUpdate['status'] === 403 && ($rUpdate['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from updating existing page (403)", $rUpdate['raw']);

    $rDelete = callPublishApi($tempDir, ['action' => 'delete_chapter', 'slug' => 'existing-guide'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rDelete['status'] === 403 && ($rDelete['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from deleting page (403)", $rDelete['raw']);

    $rCat = callPublishApi($tempDir, ['action' => 'create_category', 'id' => 'rogue-cat', 'title' => 'Rogue'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rCat['status'] === 403 && ($rCat['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from creating category (403)", $rCat['raw']);

    $rStatus = callPublishApi($tempDir, ['action' => 'set_status', 'slug' => 'existing-guide', 'status' => 'draft'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rStatus['status'] === 403 && ($rStatus['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from changing status (403)", $rStatus['raw']);

    $rTheme = callPublishApi($tempDir, ['action' => 'set_site_theme', 'theme' => 'theme-article-modern.css'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rTheme['status'] === 403 && ($rTheme['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from changing site theme (403)", $rTheme['raw']);

    $rUpload = callPublishApi($tempDir, ['action' => 'upload_image'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rUpload['status'] === 403 && ($rUpload['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from uploading assets (403)", $rUpload['raw']);

    $rDelSub = callPublishApi($tempDir, ['action' => 'delete_form_submission', 'slug' => 'survey', 'id' => 'sub-1'], ['HTTP_X_API_KEY' => $token]);
    assertTest($rDelSub['status'] === 403 && ($rDelSub['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', "{$label} blocked from deleting form submissions (403)", $rDelSub['raw']);
}

// --- 3. Create-Only Scoped Key ---
echo "\n--- 3. Create-Only Scoped Key (guides, markdown) ---\n";

$cNew = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'title' => 'Brand New Guide',
    'content' => '# Brand New Guide'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cNew['status'] === 200 && !empty($cNew['json']['success']) && empty($cNew['json']['updated']), 'Create-only key can add new markdown page in scoped category', $cNew['raw']);

$cNested = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'sub-guides',
    'title' => 'New Nested Page',
    'content' => '# New Nested Page'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cNested['status'] === 200 && !empty($cNested['json']['success']), 'Create-only key can add new page inside descendant subcategory', $cNested['raw']);

$cOverwrite = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'slug' => 'existing-guide',
    'title' => 'Existing Guide',
    'content' => '# Overwritten'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cOverwrite['status'] === 403 && ($cOverwrite['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', 'Create-only key blocked from overwriting existing page', $cOverwrite['raw']);

$cOutOfScope = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'restricted',
    'title' => 'Sneaky Page',
    'content' => '# Sneaky'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cOutOfScope['status'] === 403 && ($cOutOfScope['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Create-only scoped key blocked from adding page outside category scope', $cOutOfScope['raw']);

$cWrongType = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'type' => 'html',
    'title' => 'HTML Page',
    'content' => '<h1>HTML</h1>'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cWrongType['status'] === 403 && ($cWrongType['json']['code'] ?? '') === 'DOC_TYPE_NOT_PERMITTED', 'Create-only markdown key blocked from publishing disallowed HTML type', $cWrongType['raw']);

$cSubCatOk = callPublishApi($tempDir, [
    'action' => 'create_category',
    'id' => 'child-cat',
    'title' => 'Child Cat',
    'parentId' => 'guides'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cSubCatOk['status'] === 200 && !empty($cSubCatOk['json']['success']), 'Create-only scoped key can create subcategory inside authorized branch', $cSubCatOk['raw']);

$cTopCatFail = callPublishApi($tempDir, [
    'action' => 'create_category',
    'id' => 'rogue-top-cat',
    'title' => 'Rogue Top Cat'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cTopCatFail['status'] === 403 && ($cTopCatFail['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Create-only scoped key blocked from creating top-level category', $cTopCatFail['raw']);

$cUpdateCatFail = callPublishApi($tempDir, [
    'action' => 'update_category',
    'id' => 'guides',
    'title' => 'Renamed Guides'
], ['HTTP_X_API_KEY' => $createOnlyScopedKey]);
assertTest($cUpdateCatFail['status'] === 403 && ($cUpdateCatFail['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', 'Create-only key blocked from updating existing category', $cUpdateCatFail['raw']);

// --- 4. Update-Only Scoped Key ---
echo "\n--- 4. Update-Only Scoped Key (guides, markdown) ---\n";

$uExisting = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'slug' => 'existing-guide',
    'title' => 'Existing Guide Updated',
    'content' => "# Updated\nBy update-only key."
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uExisting['status'] === 200 && !empty($uExisting['json']['success']) && !empty($uExisting['json']['updated']), 'Update-only key can update existing page in scoped category', $uExisting['raw']);

$uNested = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'sub-guides',
    'slug' => 'nested-guide',
    'title' => 'Nested Guide Updated',
    'content' => '# Updated nested'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uNested['status'] === 200 && !empty($uNested['json']['success']), 'Update-only key can update existing page in descendant subcategory', $uNested['raw']);

$uNewFail = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'title' => 'Forbidden New Page',
    'content' => '# Should not be created'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uNewFail['status'] === 403 && ($uNewFail['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', 'Update-only key blocked from creating new page', $uNewFail['raw']);

$uCrossCatDocId = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'guides',
    'docId' => 'doc_secret',
    'title' => 'Stolen Secret',
    'content' => '# Hijacked'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uCrossCatDocId['status'] === 403 && ($uCrossCatDocId['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Update-only scoped key blocked from hijacking out-of-scope doc via docId', $uCrossCatDocId['raw']);

$uStatusOk = callPublishApi($tempDir, [
    'action' => 'set_status',
    'slug' => 'existing-guide',
    'status' => 'review'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uStatusOk['status'] === 200 && ($uStatusOk['json']['status'] ?? '') === 'review', 'Update-only scoped key can update status of in-scope page', $uStatusOk['raw']);

$uStatusOut = callPublishApi($tempDir, [
    'action' => 'set_status',
    'slug' => 'secret-doc',
    'status' => 'archived'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uStatusOut['status'] === 403 && ($uStatusOut['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Update-only scoped key blocked from updating status of out-of-scope page', $uStatusOut['raw']);

$uShareOut = callPublishApi($tempDir, [
    'action' => 'resolve_share_key',
    'shareKey' => '9999aaaabbbbcccc'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uShareOut['status'] === 403 && ($uShareOut['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Scoped key blocked from resolving shareKey outside category scope', $uShareOut['raw']);

$uDeleteFail = callPublishApi($tempDir, [
    'action' => 'delete_chapter',
    'slug' => 'existing-guide'
], ['HTTP_X_API_KEY' => $updateOnlyScopedKey]);
assertTest($uDeleteFail['status'] === 403 && ($uDeleteFail['json']['code'] ?? '') === 'INSUFFICIENT_KEY_PERMISSION', 'Update-only key blocked from deleting page', $uDeleteFail['raw']);

// --- 5. Delete-Enabled Scoped Key & Unscoped Update Key ---
echo "\n--- 5. Delete Scoped Key & Unscoped Update Key ---\n";

$dOutOfScope = callPublishApi($tempDir, [
    'action' => 'delete_chapter',
    'slug' => 'secret-doc'
], ['HTTP_X_API_KEY' => $deleteScopedKey]);
assertTest($dOutOfScope['status'] === 403 && ($dOutOfScope['json']['code'] ?? '') === 'CATEGORY_OUT_OF_SCOPE', 'Delete-enabled scoped key blocked from deleting out-of-scope page', $dOutOfScope['raw']);

$dInScope = callPublishApi($tempDir, [
    'action' => 'delete_chapter',
    'slug' => 'brand-new-guide',
    'permanent' => '1'
], ['HTTP_X_API_KEY' => $deleteScopedKey]);
assertTest($dInScope['status'] === 200 && !empty($dInScope['json']['deleted']), 'Delete-enabled scoped key can delete in-scope page', $dInScope['raw']);

$dFormSub = callPublishApi($tempDir, [
    'action' => 'delete_form_submission',
    'slug' => 'survey',
    'id' => 'sub-1'
], ['HTTP_X_API_KEY' => $deleteScopedKey]);
assertTest($dFormSub['status'] === 200 && !empty($dFormSub['json']['deleted']), 'Delete-enabled scoped key can delete in-scope form submission', $dFormSub['raw']);

$uSiteTheme = callPublishApi($tempDir, [
    'action' => 'set_site_theme',
    'theme' => 'theme-article-modern.css'
], ['HTTP_X_API_KEY' => $updateUnscopedKey]);
assertTest($uSiteTheme['status'] === 200 && ($uSiteTheme['json']['theme'] ?? '') === 'theme-article-modern.css', 'Unscoped key with update permission can update site theme', $uSiteTheme['raw']);

// --- 6. Site-Wide publishApiKey Unchanged ---
echo "\n--- 6. Site-Wide publishApiKey Full Access ---\n";
$pRes = callPublishApi($tempDir, [
    'action' => 'publish_doc',
    'bookId' => 'restricted',
    'title' => 'Master Published',
    'content' => '# Master'
], ['HTTP_X_API_KEY' => $publishKey]);
assertTest($pRes['status'] === 200 && !empty($pRes['json']['success']), 'Site-wide publishApiKey retains full write access', $pRes['raw']);

// --- 7. Live Config updateKeyPermissions Round-Trip (Isolated Tenant via Subprocess) ---
echo "\n--- 7. LlmAccess::generateKey & updateKeyPermissions Persistence ---\n";
$permCycleScript = <<<'PHP'
$baseDir = $argv[1];
define('QWIKI_BASE_DIR', $baseDir);
define('QWIKI_BASE_URL', 'https://wiki.test/');
require_once __DIR__ . '/lib/Core/Config.php';
require_once __DIR__ . '/lib/Core/LlmAccess.php';
use Qwiki\Core\LlmAccess;

$genDefault = LlmAccess::generateKey('Default Perms Key', 'guides', ['markdown']);
$genCustom = LlmAccess::generateKey('Custom Perms Key', 'guides', ['markdown'], null, ['create', 'update']);
$upd = LlmAccess::updateKeyPermissions($genDefault['key']['id'], ['update', 'delete']);
$listed = LlmAccess::listKeys();
$foundDefault = null;
foreach ($listed as $k) {
    if ($k['id'] === $genDefault['key']['id']) $foundDefault = $k;
}
echo json_encode([
    'defaultInitial' => $genDefault['key']['permissions'] ?? null,
    'customInitial' => $genCustom['key']['permissions'] ?? null,
    'updateOk' => $upd['success'] ?? false,
    'updatedPerms' => $foundDefault['permissions'] ?? null,
    'tokenPreserved' => ($foundDefault['key'] ?? '') === ($genDefault['key']['key'] ?? ''),
]);
PHP;
$cycleRaw = shell_exec(sprintf('php -r %s %s', escapeshellarg($permCycleScript), escapeshellarg($tempDir)));
$cycle = json_decode((string)$cycleRaw, true);
assertTest(($cycle['defaultInitial'] ?? null) === ['read'], 'generateKey defaults to read-only permissions');
assertTest(($cycle['customInitial'] ?? null) === ['read', 'create', 'update'], 'generateKey persists requested permissions');
assertTest(!empty($cycle['updateOk']) && ($cycle['updatedPerms'] ?? null) === ['read', 'update', 'delete'], 'updateKeyPermissions updates stored permissions');
assertTest(!empty($cycle['tokenPreserved']), 'updateKeyPermissions preserves original API key token');

// Cleanup temp directory
$it = new RecursiveDirectoryIterator($tempDir, RecursiveDirectoryIterator::SKIP_DOTS);
$files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
foreach ($files as $f) {
    if ($f->isDir()) @rmdir($f->getRealPath());
    else @unlink($f->getRealPath());
}
@rmdir($tempDir);

echo "\n============================================\n";
echo "Test Results: {$passed} passed, {$failed} failed.\n";
echo "============================================\n";

exit($failed > 0 ? 1 : 0);
