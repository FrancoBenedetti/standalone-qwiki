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
// Creator edit_chapter_status shows disabled published option on published docs and omits archived option
if (preg_match('/<select[^>]*id="edit-chapter-status"[^>]*>(.*?)<\/select>/s', $creatorHtml, $m)) {
    assertCond('Creator edit-chapter-status marks published option disabled', preg_match('/<option[^>]*value="published"[^>]*disabled/', $m[1]) === 1, $failures);
    assertCond('Creator edit-chapter-status omits archived option', strpos($m[1], 'value="archived"') === false, $failures);
    assertCond('Creator edit-chapter-status includes draft & review', strpos($m[1], 'value="draft"') !== false && strpos($m[1], 'value="review"') !== false, $failures);
} else {
    assertCond('Creator edit-chapter-status select is rendered', false, $failures);
}
assertCond('Creator on published doc has #edit-chapter-status-hidden preserving published', strpos($creatorHtml, 'id="edit-chapter-status-hidden" value="published"') !== false, $failures);

// Creator edit-chapter-readonly-input is hidden/omitted
assertCond('Creator: #group-edit-chapter-readonly is omitted', strpos($creatorHtml, 'id="group-edit-chapter-readonly"') === false, $failures);
// Editor: edit-book-readonly & btn-delete-book are omitted
assertCond('Editor: #group-edit-book-readonly is omitted', strpos($editorHtml, 'id="group-edit-book-readonly"') === false, $failures);
assertCond('Editor: #btn-delete-book is omitted', strpos($editorHtml, 'id="btn-delete-book"') === false, $failures);

// 6. Important #2/#3/#4/#5 and Critical #2/#4 UI gating regressions
// Important #2: creator on a draft doc keeps status select editable (not disabled) with hidden disabled published option
$draftTmpDir = sys_get_temp_dir() . '/qwiki_rbac_ui_draft_' . getmypid();
@mkdir($draftTmpDir . '/content', 0755, true);
file_put_contents($draftTmpDir . '/content/draft-doc.md', "# Draft Doc\n\nBody.\n");
file_put_contents($draftTmpDir . '/qwiki.json', json_encode([
    'title' => 'RBAC UI Draft Test Wiki',
    'books' => [
        [
            'id' => 'getting-started',
            'title' => 'Getting Started',
            'visibility' => 'public',
            'items' => [
                [
                    'title' => 'Draft Document',
                    'slug' => 'draft-doc',
                    'type' => 'markdown',
                    'file' => 'content/draft-doc.md',
                    'status' => 'draft',
                ],
            ],
        ],
    ],
]));
$creatorDraftHtml = renderIndexAsRole('creator', $draftTmpDir);
@unlink($draftTmpDir . '/content/draft-doc.md');
@rmdir($draftTmpDir . '/content');
@unlink($draftTmpDir . '/qwiki.json');
@rmdir($draftTmpDir);

if (preg_match('/<select[^>]*id="edit-chapter-status"([^>]*)>(.*?)<\/select>/s', $creatorDraftHtml, $dm)) {
    assertCond('Creator on draft doc: #edit-chapter-status is NOT disabled', strpos($dm[1], 'disabled') === false, $failures);
    assertCond('Creator on draft doc: published option is disabled hidden', preg_match('/<option[^>]*value="published"[^>]*disabled[^>]*hidden/', $dm[2]) === 1, $failures);
    assertCond('Creator on draft doc: draft option is selected', preg_match('/<option[^>]*value="draft"[^>]*selected/', $dm[2]) === 1, $failures);
    assertCond('Creator on draft doc: no #edit-chapter-status-hidden rendered', strpos($creatorDraftHtml, 'id="edit-chapter-status-hidden"') === false, $failures);
} else {
    assertCond('Creator on draft doc: edit-chapter-status select is rendered', false, $failures);
}

// Important #3: viewer does NOT see gallery or ai_visuals buttons/modals; creator DOES
$viewerHtml = renderIndexAsRole('viewer', $tmpDir);
assertCond('Viewer: does NOT see #btn-util-gallery', preg_match("/id=['\"]btn-util-gallery['\"]/", $viewerHtml) === 0, $failures);
assertCond('Viewer: does NOT see #btn-util-ai_visuals', preg_match("/id=['\"]btn-util-ai_visuals['\"]/", $viewerHtml) === 0, $failures);
assertCond('Viewer: does NOT render #modal-gallery', strpos($viewerHtml, 'id="modal-gallery"') === false, $failures);
assertCond('Viewer: does NOT render #modal-ai-visuals', strpos($viewerHtml, 'id="modal-ai-visuals"') === false, $failures);
assertCond('Creator: sees #btn-util-gallery', preg_match("/id=['\"]btn-util-gallery['\"]/", $creatorHtml) === 1, $failures);
assertCond('Creator: sees #btn-util-ai_visuals', preg_match("/id=['\"]btn-util-ai_visuals['\"]/", $creatorHtml) === 1, $failures);
assertCond('Creator: renders #modal-gallery', strpos($creatorHtml, 'id="modal-gallery"') !== false, $failures);
assertCond('Creator: renders #modal-ai-visuals', strpos($creatorHtml, 'id="modal-ai-visuals"') !== false, $failures);

// Important #4: hyperlink edit modal & creation tab gated on canManageStructure
assertCond('Creator: does NOT see #edit-link-modal', strpos($creatorHtml, 'id="edit-link-modal"') === false, $failures);
assertCond('Reviewer: does NOT see #edit-link-modal', strpos($reviewerHtml, 'id="edit-link-modal"') === false, $failures);
assertCond('Creator: does NOT see tab-link in create_chapter modal', strpos($creatorHtml, 'data-tab="tab-link"') === false && strpos($creatorHtml, 'id="tab-link"') === false, $failures);
assertCond('Reviewer: does NOT see tab-link in create_chapter modal', strpos($reviewerHtml, 'data-tab="tab-link"') === false && strpos($reviewerHtml, 'id="tab-link"') === false, $failures);
assertCond('Editor: sees #edit-link-modal', strpos($editorHtml, 'id="edit-link-modal"') !== false, $failures);
assertCond('Editor: sees tab-link in create_chapter modal', strpos($editorHtml, 'data-tab="tab-link"') !== false && strpos($editorHtml, 'id="tab-link"') !== false, $failures);

// Important #5: edit_category.php omits admin_only visibility option for editor, includes for admin
if (preg_match('/<select[^>]*id="edit-book-visibility-input"[^>]*>(.*?)<\/select>/s', $editorHtml, $evm)) {
    assertCond('Editor: #edit-book-visibility-input omits admin_only option', strpos($evm[1], 'value="admin_only"') === false, $failures);
    assertCond('Editor: #edit-book-visibility-input includes public & logged_in', strpos($evm[1], 'value="public"') !== false && strpos($evm[1], 'value="logged_in"') !== false, $failures);
} else {
    assertCond('Editor: #edit-book-visibility-input is rendered', false, $failures);
}
if (preg_match('/<select[^>]*id="edit-book-visibility-input"[^>]*>(.*?)<\/select>/s', $adminHtml, $avm)) {
    assertCond('Admin: #edit-book-visibility-input includes admin_only option', strpos($avm[1], 'value="admin_only"') !== false, $failures);
} else {
    assertCond('Admin: #edit-book-visibility-input is rendered', false, $failures);
}

// Critical #2: tool-activity-log hides purge and settings tab/view from reviewer and editor
foreach (['reviewer' => $reviewerHtml, 'editor' => $editorHtml] as $rName => $rHtml) {
    assertCond("{$rName}: tool-activity-log omits #btn-act-purge", strpos($rHtml, 'id="btn-act-purge"') === false, $failures);
    assertCond("{$rName}: tool-activity-log omits #act-tab-btn-settings", strpos($rHtml, 'id="act-tab-btn-settings"') === false, $failures);
    assertCond("{$rName}: tool-activity-log omits #act-view-settings", strpos($rHtml, 'id="act-view-settings"') === false, $failures);
}
assertCond('Admin: tool-activity-log includes #btn-act-purge', strpos($adminHtml, 'id="btn-act-purge"') !== false, $failures);
assertCond('Admin: tool-activity-log includes #act-tab-btn-settings', strpos($adminHtml, 'id="act-tab-btn-settings"') !== false, $failures);
assertCond('Admin: tool-activity-log includes #act-view-settings', strpos($adminHtml, 'id="act-view-settings"') !== false, $failures);

// Critical #4: tool-postbox hides settings tab/view, token, and readOnly checkbox from editor
assertCond('Editor: tool-postbox omits #postbox-tab-btn-settings', strpos($editorHtml, 'id="postbox-tab-btn-settings"') === false, $failures);
assertCond('Editor: tool-postbox omits #postbox-view-settings', strpos($editorHtml, 'id="postbox-view-settings"') === false, $failures);
assertCond('Editor: tool-postbox omits #postbox-ingest-readonly', strpos($editorHtml, 'id="postbox-ingest-readonly"') === false, $failures);
assertCond('Editor: tool-postbox omits #postbox-my-token-field', strpos($editorHtml, 'id="postbox-my-token-field"') === false, $failures);
assertCond('Admin: tool-postbox includes #postbox-tab-btn-settings', strpos($adminHtml, 'id="postbox-tab-btn-settings"') !== false, $failures);
assertCond('Admin: tool-postbox includes #postbox-view-settings', strpos($adminHtml, 'id="postbox-view-settings"') !== false, $failures);
assertCond('Admin: tool-postbox includes #postbox-ingest-readonly', strpos($adminHtml, 'id="postbox-ingest-readonly"') !== false, $failures);
assertCond('Admin: tool-postbox includes #postbox-my-token-field', strpos($adminHtml, 'id="postbox-my-token-field"') !== false, $failures);

echo "\nTests Complete: " . ($failures === 0 ? "ALL PASSED! 🎉" : "{$failures} FAILED! ❌") . "\n";
exit($failures > 0 ? 1 : 0);
