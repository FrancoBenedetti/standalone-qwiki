<?php
/**
 * Integration & Unit Test Suite: Wiki Status Enforcement (suspended, readOnly, platform lock)
 */

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function assertTest(bool $cond, string $desc): void {
    global $passed, $failed;
    if ($cond) {
        echo "  ✅ PASS: {$desc}\n";
        $passed++;
    } else {
        echo "  ❌ FAIL: {$desc}\n";
        $failed++;
    }
}

function rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? @rmdir($file->getRealPath()) : @unlink($file->getRealPath());
    }
    @rmdir($dir);
}

/**
 * Execute a PHP snippet in a fresh subprocess and return ['code' => int, 'output' => string].
 * The snippet can call http_response_code() and echo output; we print status on a marker line.
 */
function runPhpEndpoint(string $baseDir, string $endpointFile, array $server = [], array $get = [], array $post = []): array {
    $runner = sys_get_temp_dir() . '/qwiki_runner_' . uniqid() . '.php';
    $code = <<<'PHP'
<?php
$payload = json_decode(base64_decode($argv[1]), true);
define('QWIKI_BASE_DIR', $payload['baseDir']);
$_SERVER['HTTP_HOST'] = 'qwiki.wiki';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = empty($payload['post']) ? 'GET' : 'POST';
foreach ($payload['server'] as $k => $v) {
    $_SERVER[$k] = $v;
}
$_GET = $payload['get'];
$_POST = $payload['post'];
$_REQUEST = array_merge($_GET, $_POST);

register_shutdown_function(function () {
    $status = http_response_code();
    if ($status === false) {
        $status = 200;
    }
    echo "\n__QWIKI_HTTP_STATUS__:" . $status;
});

ob_start();
require $payload['endpoint'];
PHP;
    file_put_contents($runner, $code);
    $arg = base64_encode(json_encode([
        'baseDir' => $baseDir,
        'endpoint' => $endpointFile,
        'server' => $server,
        'get' => $get,
        'post' => $post,
    ]));
    $cmd = 'php ' . escapeshellarg($runner) . ' ' . escapeshellarg($arg) . ' 2>&1';
    $raw = (string)shell_exec($cmd);
    @unlink($runner);

    $status = 200;
    $body = $raw;
    if (preg_match('/\n__QWIKI_HTTP_STATUS__:(\d+)$/', $raw, $m)) {
        $status = (int)$m[1];
        $body = substr($raw, 0, -strlen($m[0]));
    }
    return ['status' => $status, 'body' => $body];
}

echo "====================================================\n";
echo "  Running Wiki Status Enforcement Tests\n";
echo "====================================================\n\n";

$tempRoot = sys_get_temp_dir() . '/qwiki_status_test_' . uniqid();
$parentDir = $tempRoot . '/parent';
$subDir = $parentDir . '/sub1';
$lockedSubDir = $parentDir . '/locked-sub';
@mkdir($parentDir . '/content/getting-started', 0755, true);
@mkdir($subDir . '/content/getting-started', 0755, true);
@mkdir($lockedSubDir . '/content/getting-started', 0755, true);

file_put_contents($parentDir . '/content/getting-started/welcome.md', "# Welcome\nHello world.\n");
file_put_contents($subDir . '/content/getting-started/welcome.md', "# Sub Welcome\nHello sub.\n");
file_put_contents($lockedSubDir . '/content/getting-started/welcome.md', "# Locked Sub\n");
file_put_contents($subDir . '/.subwiki', "subwiki\n");
file_put_contents($lockedSubDir . '/.subwiki', "subwiki\n");

$apiKey = 'test_pub_key_12345';
$baseBooks = [
    [
        'id' => 'getting-started',
        'title' => 'Getting Started',
        'type' => 'folder',
        'items' => [
            [
                'title' => 'Welcome',
                'slug' => 'welcome',
                'type' => 'markdown',
                'file' => 'content/getting-started/welcome.md'
            ]
        ]
    ]
];

$writeJson = function (string $path, array $data): void {
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

$parentConfig = [
    'title' => 'Parent Wiki',
    'defaultBook' => 'getting-started',
    'publishApiKey' => $apiKey,
    'books' => $baseBooks,
    'subwikis' => [
        ['slug' => 'sub1', 'title' => 'Sub One'],
        ['slug' => 'locked-sub', 'title' => 'Locked Sub']
    ]
];
$subConfig = [
    'title' => 'Sub One',
    'isSubwiki' => true,
    'parentUrl' => '../',
    'defaultBook' => 'getting-started',
    'publishApiKey' => $apiKey,
    'books' => $baseBooks
];
$lockedSubConfig = [
    'title' => 'Locked Sub',
    'isSubwiki' => true,
    'parentUrl' => '../',
    'defaultBook' => 'getting-started',
    'suspended' => true,
    'suspendedByPlatform' => true,
    'suspendedReason' => 'Disabled by platform',
    'books' => $baseBooks
];

$writeJson($parentDir . '/qwiki.json', $parentConfig);
$writeJson($subDir . '/qwiki.json', $subConfig);
$writeJson($lockedSubDir . '/qwiki.json', $lockedSubConfig);
$writeJson($parentDir . '/users.json', ['users' => [['username' => 'admin', 'role' => 'admin', 'passwordHash' => password_hash('secret', PASSWORD_DEFAULT)]]]);
$writeJson($subDir . '/users.json', ['users' => [['username' => 'admin', 'role' => 'admin', 'passwordHash' => password_hash('secret', PASSWORD_DEFAULT)]]]);

// 1. Unit tests for Config helpers & SubwikiManager platform lock guards
echo "--- 1. Config Helpers & SubwikiManager Platform-Lock Guards ---\n";
require_once $root . '/lib/Core/Config.php';
require_once $root . '/lib/Core/SubwikiManager.php';
use Qwiki\Core\Config;
use Qwiki\Core\SubwikiManager;

Config::init($parentDir);
assertTest(Config::isWikiSuspended() === false, 'Active parent is not suspended');
assertTest(Config::isWikiReadOnly() === false, 'Active parent is not read-only');

// Test platform-locked subwiki cannot be restored or deleted by parent wiki admin
$list = SubwikiManager::listSubwikis();
$lockedItem = null;
foreach ($list as $item) {
    if (($item['slug'] ?? '') === 'locked-sub') {
        $lockedItem = $item;
    }
}
assertTest($lockedItem !== null && !empty($lockedItem['suspendedByPlatform']), 'listSubwikis exposes suspendedByPlatform=true');

$toggleRes = SubwikiManager::toggleSuspension('locked-sub', false, '');
assertTest(empty($toggleRes['success']) && strpos($toggleRes['error'] ?? '', 'platform administrator') !== false, 'toggleSuspension refuses to modify platform-disabled subwiki');

$delRes = SubwikiManager::deleteSubwiki('locked-sub', true);
assertTest(empty($delRes['success']) && strpos($delRes['error'] ?? '', 'platform administrator') !== false, 'deleteSubwiki refuses to delete platform-disabled subwiki');
assertTest(is_dir($lockedSubDir), 'Platform-disabled subwiki directory still exists after refused delete');

// 2. Suspended state (root & inherited by subwiki)
echo "\n--- 2. Suspended Enforcement (Root & Inherited Subwiki) ---\n";
$suspParent = $parentConfig;
$suspParent['suspended'] = true;
$suspParent['suspendedByPlatform'] = true;
$suspParent['suspendedReason'] = 'Account suspended by admin';
$writeJson($parentDir . '/qwiki.json', $suspParent);

// Check Config inheritance in subprocess
$cfgSubRes = runPhpEndpoint($subDir, $root . '/index.php');
assertTest($cfgSubRes['status'] === 503, 'Child subwiki index.php returns HTTP 503 when parent is suspended');
assertTest(strpos($cfgSubRes['body'], 'Account suspended by admin') !== false, 'Child subwiki displays parent suspension reason');

$idxRootRes = runPhpEndpoint($parentDir, $root . '/index.php');
assertTest($idxRootRes['status'] === 503, 'Root index.php returns HTTP 503 when suspended');

foreach (['admin.php', 'publish.php', 'feed.php', 'llm.php', 'search.php'] as $ep) {
    $rRoot = runPhpEndpoint($parentDir, $root . '/api/' . $ep);
    $jRoot = json_decode($rRoot['body'], true);
    assertTest($rRoot['status'] === 503 && ($jRoot['code'] ?? '') === 'WIKI_SUSPENDED', "Root api/{$ep} returns 503 WIKI_SUSPENDED");

    $rSub = runPhpEndpoint($subDir, $root . '/api/' . $ep);
    $jSub = json_decode($rSub['body'], true);
    assertTest($rSub['status'] === 503 && ($jSub['code'] ?? '') === 'WIKI_SUSPENDED', "Subwiki api/{$ep} returns 503 WIKI_SUSPENDED (inherited)");
}

// 3. Read-Only (overdue) state (root & inherited by subwiki)
echo "\n--- 3. Read-Only Enforcement (Root & Inherited Subwiki) ---\n";
$roParent = $parentConfig;
$roParent['readOnly'] = true;
$writeJson($parentDir . '/qwiki.json', $roParent);

$roIdxRoot = runPhpEndpoint($parentDir, $root . '/index.php');
assertTest($roIdxRoot['status'] === 200, 'Read-only root index.php still returns HTTP 200');
assertTest(strpos($roIdxRoot['body'], 'wiki-readonly-banner') !== false, 'Read-only root index.php renders wiki-readonly-banner');
assertTest(strpos($roIdxRoot['body'], 'id="btn-edit-markdown"') === false, 'Read-only root index.php hides btn-edit-markdown');
assertTest(strpos($roIdxRoot['body'], 'id="btn-add-chapter"') === false, 'Read-only root index.php hides btn-add-chapter');

$roIdxSub = runPhpEndpoint($subDir, $root . '/index.php');
assertTest($roIdxSub['status'] === 200 && strpos($roIdxSub['body'], 'wiki-readonly-banner') !== false, 'Child subwiki inherits read-only banner from parent');

foreach (['save_markdown', 'add_book', 'update_settings', 'ext_comments_add'] as $mutAction) {
    $r = runPhpEndpoint($parentDir, $root . '/api/admin.php', [], [], ['action' => $mutAction]);
    $j = json_decode($r['body'], true);
    assertTest($r['status'] === 403 && ($j['code'] ?? '') === 'WIKI_READ_ONLY', "api/admin.php blocks {$mutAction} with 403 WIKI_READ_ONLY");
}

$rSubMut = runPhpEndpoint($subDir, $root . '/api/admin.php', [], [], ['action' => 'save_markdown']);
$jSubMut = json_decode($rSubMut['body'], true);
assertTest($rSubMut['status'] === 403 && ($jSubMut['code'] ?? '') === 'WIKI_READ_ONLY', 'Child subwiki api/admin.php blocks save_markdown with 403 WIKI_READ_ONLY (inherited)');

// Allowed read actions on api/admin.php should NOT return WIKI_READ_ONLY
$rRead = runPhpEndpoint($parentDir, $root . '/api/admin.php', [], ['action' => 'list_themes']);
$jRead = json_decode($rRead['body'], true);
assertTest(($jRead['code'] ?? '') !== 'WIKI_READ_ONLY', 'api/admin.php allows read action list_themes in read-only mode');

$rLockRead = runPhpEndpoint($parentDir, $root . '/api/admin.php', [], ['action' => 'lock_status']);
$jLockRead = json_decode($rLockRead['body'], true);
assertTest(($jLockRead['code'] ?? '') !== 'WIKI_READ_ONLY', 'api/admin.php allows read action lock_status in read-only mode');

// api/publish.php read-only enforcement
$rPubDefault = runPhpEndpoint($parentDir, $root . '/api/publish.php', ['HTTP_X_API_KEY' => $apiKey], [], ['title' => 'New Doc']);
$jPubDefault = json_decode($rPubDefault['body'], true);
assertTest($rPubDefault['status'] === 403 && ($jPubDefault['code'] ?? '') === 'WIKI_READ_ONLY', 'api/publish.php blocks default publish with 403 WIKI_READ_ONLY');

$rPubCat = runPhpEndpoint($parentDir, $root . '/api/publish.php', ['HTTP_X_API_KEY' => $apiKey], [], ['action' => 'create_category', 'title' => 'Cat']);
$jPubCat = json_decode($rPubCat['body'], true);
assertTest($rPubCat['status'] === 403 && ($jPubCat['code'] ?? '') === 'WIKI_READ_ONLY', 'api/publish.php blocks create_category with 403 WIKI_READ_ONLY');

$rPubList = runPhpEndpoint($parentDir, $root . '/api/publish.php', ['HTTP_X_API_KEY' => $apiKey], ['action' => 'list_categories']);
$jPubList = json_decode($rPubList['body'], true);
assertTest($rPubList['status'] === 200 && !empty($jPubList['success']), 'api/publish.php allows list_categories in read-only mode');

rrmdir($tempRoot);

echo "\n----------------------------------------------------\n";
echo "Tests Completed: Passed: {$passed}, Failed: {$failed}\n";
echo "----------------------------------------------------\n";
exit($failed > 0 ? 1 : 0);
