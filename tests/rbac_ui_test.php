<?php
/**
 * RBAC UI Capability Gating Tests
 * Verifies index.php, modals, and JS capability gating across all 5 roles.
 */

echo "Running RBAC UI Tests...\n\n";

$failures = 0;

function assertCond(string $name, bool $cond, int &$failures): void {
    if ($cond) {
        echo "✅ PASS: {$name}\n";
    } else {
        echo "❌ FAIL: {$name}\n";
        $failures++;
    }
}

$tmpDir = sys_get_temp_dir() . '/qwiki_rbac_ui_' . getmypid();
@mkdir($tmpDir . '/content', 0755, true);
file_put_contents($tmpDir . '/content/test-doc.md', "# Test Document\n\nHello world.\n");
file_put_contents($tmpDir . '/qwiki.json', json_encode([
    'title' => 'RBAC UI Test Wiki',
    'books' => [
        [
            'id' => 'getting-started',
            'title' => 'Getting Started',
            'visibility' => 'public',
            'items' => [
                [
                    'title' => 'Test Document',
                    'slug' => 'test-doc',
                    'type' => 'markdown',
                    'file' => 'content/test-doc.md',
                    'status' => 'published',
                ],
            ],
        ],
    ],
]));

register_shutdown_function(function () use ($tmpDir) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
    }
    @rmdir($tmpDir);
});

function renderIndexAsRole(string $role, string $baseDir): string {
    $isAdminFlag = ($role === 'admin') ? 'true' : 'false';
    $roleEsc = addslashes($role);
    $baseEsc = addslashes($baseDir);
    $cmd = 'php -r ' . escapeshellarg(<<<PHP
define("QWIKI_BASE_DIR", "{$baseEsc}");
require_once "lib/Core/Config.php";
require_once "lib/Core/Auth.php";
use Qwiki\Core\Config;
use Qwiki\Core\Auth;
Config::init("{$baseEsc}");
Auth::startSession();
\$_SERVER["REQUEST_METHOD"] = "GET";
\$_SERVER["HTTP_HOST"] = "localhost";
\$_SERVER["SCRIPT_NAME"] = "/index.php";
\$_SERVER["REQUEST_URI"] = "/index.php";
\$_SESSION["qwiki_instance"] = Auth::getInstanceIdentifier();
\$_SESSION["qwiki_user"] = ["username" => "{$roleEsc}_tester", "role" => "{$roleEsc}"];
if ({$isAdminFlag}) {
    \$_SESSION["qwiki_admin"] = true;
} else {
    unset(\$_SESSION["qwiki_admin"]);
}
ob_start();
include "index.php";
echo ob_get_clean();
PHP
    );
    return (string)shell_exec($cmd);
}

$creatorHtml  = renderIndexAsRole('creator', $tmpDir);
$reviewerHtml = renderIndexAsRole('reviewer', $tmpDir);
$editorHtml   = renderIndexAsRole('editor', $tmpDir);
$adminHtml    = renderIndexAsRole('admin', $tmpDir);

// 1. Creator UI checks
assertCond('Creator: sees #btn-add-chapter', strpos($creatorHtml, 'id="btn-add-chapter"') !== false, $failures);
assertCond('Creator: sees #btn-edit-markdown', strpos($creatorHtml, 'id="btn-edit-markdown"') !== false, $failures);
assertCond('Creator: sees #btn-replace-document', strpos($creatorHtml, 'id="btn-replace-document"') !== false, $failures);
assertCond('Creator: sees #btn-chapter-revisions', strpos($creatorHtml, 'id="btn-chapter-revisions"') !== false, $failures);
assertCond('Creator: sees #btn-edit-chapter-meta', strpos($creatorHtml, 'id="btn-edit-chapter-meta"') !== false, $failures);

assertCond('Creator: does NOT see #btn-add-book', strpos($creatorHtml, 'id="btn-add-book"') === false, $failures);
assertCond('Creator: does NOT see #btn-delete-chapter', strpos($creatorHtml, 'id="btn-delete-chapter"') === false, $failures);
assertCond('Creator: does NOT see #btn-send-to-postbox', strpos($creatorHtml, 'id="btn-send-to-postbox"') === false, $failures);
assertCond('Creator: does NOT see #btn-trash-bin', strpos($creatorHtml, 'id="btn-trash-bin"') === false, $failures);
assertCond('Creator: does NOT see #btn-settings', strpos($creatorHtml, 'id="btn-settings"') === false, $failures);
assertCond('Creator: does NOT see #btn-users', strpos($creatorHtml, 'id="btn-users"') === false, $failures);
assertCond('Creator: does NOT see #btn-llm-keys', strpos($creatorHtml, 'id="btn-llm-keys"') === false, $failures);
assertCond('Creator: does NOT see #btn-subwikis', strpos($creatorHtml, 'id="btn-subwikis"') === false, $failures);
assertCond('Creator: sees QWIKI_CAPS & QWIKI_ROLE', strpos($creatorHtml, 'window.QWIKI_CAPS') !== false && strpos($creatorHtml, 'window.QWIKI_ROLE') !== false, $failures);

// 2. Reviewer UI checks
assertCond('Reviewer: sees #btn-trash-bin', strpos($reviewerHtml, 'id="btn-trash-bin"') !== false, $failures);
assertCond('Reviewer: sees #btn-delete-chapter', strpos($reviewerHtml, 'id="btn-delete-chapter"') !== false, $failures);
assertCond('Reviewer: sees btn-util-activity_log', strpos($reviewerHtml, 'btn-util-activity_log') !== false, $failures);
assertCond('Reviewer: does NOT see #btn-add-book', strpos($reviewerHtml, 'id="btn-add-book"') === false, $failures);
assertCond('Reviewer: does NOT see #btn-send-to-postbox', strpos($reviewerHtml, 'id="btn-send-to-postbox"') === false, $failures);
assertCond('Reviewer: does NOT see #btn-settings', strpos($reviewerHtml, 'id="btn-settings"') === false, $failures);
assertCond('Reviewer: does NOT see #btn-users', strpos($reviewerHtml, 'id="btn-users"') === false, $failures);
assertCond('Reviewer: does NOT see #btn-llm-keys', strpos($reviewerHtml, 'id="btn-llm-keys"') === false, $failures);

// 3. Editor UI checks
assertCond('Editor: sees #btn-add-book', strpos($editorHtml, 'id="btn-add-book"') !== false, $failures);
assertCond('Editor: sees #btn-send-to-postbox', strpos($editorHtml, 'id="btn-send-to-postbox"') !== false, $failures);
assertCond('Editor: sees btn-util-postbox', strpos($editorHtml, 'btn-util-postbox') !== false, $failures);
assertCond('Editor: does NOT see #btn-settings', strpos($editorHtml, 'id="btn-settings"') === false, $failures);
assertCond('Editor: does NOT see #btn-users', strpos($editorHtml, 'id="btn-users"') === false, $failures);
assertCond('Editor: does NOT see #btn-llm-keys', strpos($editorHtml, 'id="btn-llm-keys"') === false, $failures);
assertCond('Editor: does NOT see #btn-subwikis', strpos($editorHtml, 'id="btn-subwikis"') === false, $failures);
assertCond('Editor: does NOT see btn-util-backup', strpos($editorHtml, 'btn-util-backup') === false, $failures);

// 4. Users modal includes all 5 roles
foreach (['viewer', 'creator', 'reviewer', 'editor', 'admin'] as $r) {
    assertCond("Admin users.php modal includes role option '{$r}'", strpos($adminHtml, 'value="' . $r . '"') !== false, $failures);
}

// 5. Modal gating checks
// Creator edit_chapter_status should not have published/archived options
if (preg_match('/<select[^>]*id="edit-chapter-status"[^>]*>(.*?)<\/select>/s', $creatorHtml, $m)) {
    assertCond('Creator edit-chapter-status omits published option', strpos($m[1], 'value="published"') === false, $failures);
    assertCond('Creator edit-chapter-status omits archived option', strpos($m[1], 'value="archived"') === false, $failures);
    assertCond('Creator edit-chapter-status includes draft & review', strpos($m[1], 'value="draft"') !== false && strpos($m[1], 'value="review"') !== false, $failures);
} else {
    assertCond('Creator edit-chapter-status select is rendered', false, $failures);
}

// Creator edit-chapter-readonly-input is hidden/omitted
assertCond('Creator: #group-edit-chapter-readonly is omitted', strpos($creatorHtml, 'id="group-edit-chapter-readonly"') === false, $failures);
// Editor: edit-book-readonly & btn-delete-book are omitted
assertCond('Editor: #group-edit-book-readonly is omitted', strpos($editorHtml, 'id="group-edit-book-readonly"') === false, $failures);
assertCond('Editor: #btn-delete-book is omitted', strpos($editorHtml, 'id="btn-delete-book"') === false, $failures);

echo "\nTests Complete: " . ($failures === 0 ? "ALL PASSED! 🎉" : "{$failures} FAILED! ❌") . "\n";
exit($failures > 0 ? 1 : 0);
