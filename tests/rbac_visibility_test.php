<?php
/**
 * Test Suite: RBAC Lifecycle Visibility, Search, Feed & WikiChat Filtering (Task 2)
 */

require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Auth.php';
require_once __DIR__ . '/../lib/Core/Navigation.php';
require_once __DIR__ . '/../lib/Core/ExtensionManager.php';
require_once __DIR__ . '/../lib/Core/LlmAccess.php';
require_once __DIR__ . '/../assets/extensions/tool-wiki-chat/WikiChatService.php';

use Qwiki\Core\Config;
use Qwiki\Core\Auth;
use Qwiki\Core\Navigation;
use Qwiki\Core\LlmAccess;
use Qwiki\Extension\WikiChat\WikiChatService;

$passed = 0;
$failed = 0;

function assertTest(bool $condition, string $name): void {
    global $passed, $failed;
    if ($condition) {
        echo "✅ PASS: {$name}\n";
        $passed++;
    } else {
        echo "❌ FAIL: {$name}\n";
        $failed++;
    }
}

echo "Running RBAC Lifecycle Visibility & Filtering Test Suite...\n\n";

// ----------------------------------------------------
// 1. Navigation::isChapterVisibleForStatus()
// ----------------------------------------------------
echo "--- 1. Navigation::isChapterVisibleForStatus() ---\n";

$statuses = ['draft', 'review', 'published', 'archived'];

// public / viewer (isAdmin=false, canViewDrafts=false, canViewArchived=false)
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'published'], false, false, false) === true, 'public/viewer sees published');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'review'], false, false, false) === true, 'public/viewer sees review');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'draft'], false, false, false) === false, 'public/viewer does not see draft');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'archived'], false, false, false) === false, 'public/viewer does not see archived');

// creator (isAdmin=false, canViewDrafts=true, canViewArchived=false)
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'draft'], false, true, false) === true, 'creator sees draft');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'review'], false, true, false) === true, 'creator sees review');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'published'], false, true, false) === true, 'creator sees published');
assertTest(Navigation::isChapterVisibleForStatus(['status' => 'archived'], false, true, false) === false, 'creator does not see archived');

// reviewer / editor (isAdmin=false, canViewDrafts=true, canViewArchived=true)
foreach ($statuses as $st) {
    assertTest(Navigation::isChapterVisibleForStatus(['status' => $st], false, true, true) === true, "reviewer/editor sees {$st}");
}

// admin (isAdmin=true, regardless of flags)
foreach ($statuses as $st) {
    assertTest(Navigation::isChapterVisibleForStatus(['status' => $st], true, false, false) === true, "admin sees {$st} with default flags");
}

// ----------------------------------------------------
// 2. admin_only visibility nodes remain hidden from non-admins
// ----------------------------------------------------
echo "\n--- 2. admin_only Visibility Enforcement ---\n";

$books = [
    [
        'id' => 'public-book',
        'title' => 'Public Book',
        'type' => 'folder',
        'visibility' => 'public',
        'items' => [
            ['title' => 'Published Doc', 'slug' => 'pub-doc', 'type' => 'markdown', 'status' => 'published', 'visibility' => 'public'],
            ['title' => 'Draft Doc', 'slug' => 'draft-doc', 'type' => 'markdown', 'status' => 'draft', 'visibility' => 'public'],
            ['title' => 'Review Doc', 'slug' => 'review-doc', 'type' => 'markdown', 'status' => 'review', 'visibility' => 'public'],
            ['title' => 'Archived Doc', 'slug' => 'arch-doc', 'type' => 'markdown', 'status' => 'archived', 'visibility' => 'public'],
            ['title' => 'Admin Secret Doc', 'slug' => 'admin-secret', 'type' => 'markdown', 'status' => 'published', 'visibility' => 'admin_only'],
        ]
    ],
    [
        'id' => 'admin-book',
        'title' => 'Admin Only Book',
        'type' => 'folder',
        'visibility' => 'admin_only',
        'items' => [
            ['title' => 'Admin Book Doc', 'slug' => 'admin-book-doc', 'type' => 'markdown', 'status' => 'published', 'visibility' => 'public'],
        ]
    ]
];

// filterBooks for non-admin (creator/reviewer/editor)
$filteredNonAdmin = Navigation::filterBooks($books, false, true);
$filteredBookIds = array_column($filteredNonAdmin, 'id');
assertTest(in_array('public-book', $filteredBookIds, true), 'filterBooks includes public-book for logged-in non-admin');
assertTest(!in_array('admin-book', $filteredBookIds, true), 'filterBooks excludes admin-only book for creator/reviewer/editor');

// flattenNavTree for creator (canViewDrafts=true, canViewArchived=false)
$creatorFlat = [];
Navigation::flattenNavTree($books[0], 'public-book', $creatorFlat, false, true, true, false);
$creatorSlugs = array_column($creatorFlat, 'slug');
assertTest(in_array('pub-doc', $creatorSlugs, true), 'flattenNavTree includes published for creator');
assertTest(in_array('draft-doc', $creatorSlugs, true), 'flattenNavTree includes draft for creator');
assertTest(in_array('review-doc', $creatorSlugs, true), 'flattenNavTree includes review for creator');
assertTest(!in_array('arch-doc', $creatorSlugs, true), 'flattenNavTree excludes archived for creator');
assertTest(!in_array('admin-secret', $creatorSlugs, true), 'flattenNavTree excludes admin_only doc for creator');

// flattenNavTree for reviewer/editor (canViewDrafts=true, canViewArchived=true)
$reviewerFlat = [];
Navigation::flattenNavTree($books[0], 'public-book', $reviewerFlat, false, true, true, true);
$reviewerSlugs = array_column($reviewerFlat, 'slug');
assertTest(in_array('arch-doc', $reviewerSlugs, true), 'flattenNavTree includes archived for reviewer/editor');
assertTest(!in_array('admin-secret', $reviewerSlugs, true), 'flattenNavTree excludes admin_only doc for reviewer/editor');

// renderSidebarNode: structure controls only when canManageStructure=true (or isAdmin=true)
ob_start();
Navigation::renderSidebarNode($books[0], 'public-book', [], '', 0, false, true, true, null, true, false, false);
$creatorSidebarHtml = ob_get_clean();
assertTest(strpos($creatorSidebarHtml, 'Draft Doc') !== false, 'renderSidebarNode renders Draft Doc for creator');
assertTest(strpos($creatorSidebarHtml, 'Arch Doc') === false && strpos($creatorSidebarHtml, 'Archived Doc') === false, 'renderSidebarNode hides Archived Doc for creator');
assertTest(strpos($creatorSidebarHtml, 'Admin Secret Doc') === false, 'renderSidebarNode hides admin_only doc for creator');
assertTest(strpos($creatorSidebarHtml, 'btn-edit-cat-icon') === false, 'renderSidebarNode hides category edit button when canManageStructure=false');
assertTest(strpos($creatorSidebarHtml, "draggable='true'") === false, 'renderSidebarNode omits draggable when canManageStructure=false');

ob_start();
Navigation::renderSidebarNode($books[0], 'public-book', [], '', 0, false, true, true, null, true, true, true);
$editorSidebarHtml = ob_get_clean();
assertTest(strpos($editorSidebarHtml, 'Archived Doc') !== false, 'renderSidebarNode renders Archived Doc for editor');
assertTest(strpos($editorSidebarHtml, 'Admin Secret Doc') === false, 'renderSidebarNode hides admin_only doc for editor');
assertTest(strpos($editorSidebarHtml, 'btn-edit-cat-icon') !== false, 'renderSidebarNode shows category edit button when canManageStructure=true');
assertTest(strpos($editorSidebarHtml, "draggable='true'") !== false, 'renderSidebarNode includes draggable when canManageStructure=true');

// ----------------------------------------------------
// 3. WikiChatService::filterDocsForCaller()
// ----------------------------------------------------
echo "\n--- 3. WikiChatService::filterDocsForCaller() ---\n";

$tempDir = sys_get_temp_dir() . '/qwiki_rbac_vis_test_' . uniqid();
@mkdir($tempDir . '/content', 0755, true);
file_put_contents($tempDir . '/content/pub.md', "# Published\nHello published");
file_put_contents($tempDir . '/content/draft.md', "# Draft\nHello draft");
file_put_contents($tempDir . '/content/review.md', "# Review\nHello review");
file_put_contents($tempDir . '/content/arch.md', "# Archived\nHello archived");
file_put_contents($tempDir . '/content/secret.md', "# Secret\nHello admin");

$testConfig = [
    'title' => 'RBAC Visibility Test',
    'books' => [
        [
            'id' => 'docs',
            'title' => 'Docs',
            'type' => 'folder',
            'visibility' => 'public',
            'items' => [
                ['title' => 'Pub', 'slug' => 'pub', 'type' => 'markdown', 'file' => 'content/pub.md', 'status' => 'published', 'visibility' => 'public'],
                ['title' => 'Draft', 'slug' => 'draft', 'type' => 'markdown', 'file' => 'content/draft.md', 'status' => 'draft', 'visibility' => 'public'],
                ['title' => 'Review', 'slug' => 'review', 'type' => 'markdown', 'file' => 'content/review.md', 'status' => 'review', 'visibility' => 'public'],
                ['title' => 'Arch', 'slug' => 'arch', 'type' => 'markdown', 'file' => 'content/arch.md', 'status' => 'archived', 'visibility' => 'public'],
                ['title' => 'Secret', 'slug' => 'secret', 'type' => 'markdown', 'file' => 'content/secret.md', 'status' => 'published', 'visibility' => 'admin_only'],
            ]
        ]
    ]
];
file_put_contents($tempDir . '/qwiki.json', json_encode($testConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
Config::init($tempDir);

$allDocs = [
    ['slug' => 'pub', 'title' => 'Pub'],
    ['slug' => 'draft', 'title' => 'Draft'],
    ['slug' => 'review', 'title' => 'Review'],
    ['slug' => 'arch', 'title' => 'Arch'],
    ['slug' => 'secret', 'title' => 'Secret'],
];

// Viewer: only pub and review
$viewerDocs = WikiChatService::filterDocsForCaller($allDocs, false, true, false, false);
$viewerSlugs = array_column($viewerDocs, 'slug');
assertTest(in_array('pub', $viewerSlugs, true), 'WikiChat viewer sees published');
assertTest(in_array('review', $viewerSlugs, true), 'WikiChat viewer sees review');
assertTest(!in_array('draft', $viewerSlugs, true), 'WikiChat viewer does not see draft');
assertTest(!in_array('arch', $viewerSlugs, true), 'WikiChat viewer does not see archived');
assertTest(!in_array('secret', $viewerSlugs, true), 'WikiChat viewer does not see admin_only');

// Creator: pub, review, draft (no arch, no secret)
$creatorDocs = WikiChatService::filterDocsForCaller($allDocs, false, true, true, false);
$creatorChatSlugs = array_column($creatorDocs, 'slug');
assertTest(in_array('pub', $creatorChatSlugs, true), 'WikiChat creator sees published');
assertTest(in_array('draft', $creatorChatSlugs, true), 'WikiChat creator sees draft');
assertTest(in_array('review', $creatorChatSlugs, true), 'WikiChat creator sees review');
assertTest(!in_array('arch', $creatorChatSlugs, true), 'WikiChat creator does not see archived');
assertTest(!in_array('secret', $creatorChatSlugs, true), 'WikiChat creator does not see admin_only');

// Reviewer / Editor: pub, review, draft, arch (no secret)
$reviewerDocs = WikiChatService::filterDocsForCaller($allDocs, false, true, true, true);
$reviewerChatSlugs = array_column($reviewerDocs, 'slug');
assertTest(in_array('pub', $reviewerChatSlugs, true), 'WikiChat reviewer/editor sees published');
assertTest(in_array('draft', $reviewerChatSlugs, true), 'WikiChat reviewer/editor sees draft');
assertTest(in_array('review', $reviewerChatSlugs, true), 'WikiChat reviewer/editor sees review');
assertTest(in_array('arch', $reviewerChatSlugs, true), 'WikiChat reviewer/editor sees archived');
assertTest(!in_array('secret', $reviewerChatSlugs, true), 'WikiChat reviewer/editor does not see admin_only');

// ----------------------------------------------------
// 4. Navigation::isNodeAdminOnly() & findChapterByIdentifier()
// ----------------------------------------------------
echo "\n--- 4. Navigation::isNodeAdminOnly() & Path Normalization ---\n";

$adminCheckBooks = [
    [
        'id' => 'public-root',
        'title' => 'Public Root',
        'type' => 'folder',
        'visibility' => 'public',
        'items' => [
            ['title' => 'Pub', 'slug' => 'pub-leaf', 'type' => 'markdown', 'file' => 'content/public-root/pub-leaf.md', 'shareKey' => 'sk-pub'],
            ['title' => 'Direct Secret', 'slug' => 'secret-leaf', 'type' => 'markdown', 'file' => 'content/public-root/secret-leaf.md', 'visibility' => 'admin_only', 'shareKey' => 'sk-sec'],
            [
                'id' => 'admin-sub',
                'title' => 'Admin Subfolder',
                'type' => 'folder',
                'folder' => 'pub/admin-sub',
                'visibility' => 'admin_only',
                'items' => [
                    ['title' => 'Inherited Secret', 'slug' => 'inherited-leaf', 'type' => 'markdown', 'file' => 'content/public-root/admin-sub/inherited.md', 'visibility' => 'public', 'shareKey' => 'sk-inh'],
                ],
            ],
        ],
    ],
    [
        'id' => 'admin-root',
        'title' => 'Admin Root',
        'type' => 'folder',
        'folder' => 'content/admin-root',
        'visibility' => 'admin_only',
        'items' => [
            ['title' => 'Root Child', 'slug' => 'root-child', 'type' => 'markdown', 'file' => 'content/admin-root/root-child.md', 'visibility' => 'public'],
            ['title' => 'Root Link', 'slug' => 'root-child-link', 'type' => 'link', 'url' => 'https://example.com'],
        ],
    ],
];

assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'public-root') === false, 'isNodeAdminOnly false for public book');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'pub-leaf') === false, 'isNodeAdminOnly false for public leaf slug');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'content/public-root/pub-leaf.md') === false, 'isNodeAdminOnly false for public leaf file');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'secret-leaf') === true, 'isNodeAdminOnly true for direct admin_only slug');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, './content/public-root//secret-leaf.md') === true, 'isNodeAdminOnly normalizes ./ and // on file paths');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'sk-sec') === true, 'isNodeAdminOnly true for direct admin_only shareKey');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'admin-sub') === true, 'isNodeAdminOnly true for admin_only subfolder id');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'inherited-leaf') === true, 'isNodeAdminOnly true for public leaf inside admin_only subfolder');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'content/public-root/admin-sub/inherited.md') === true, 'isNodeAdminOnly true for file inside admin_only subfolder');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'admin-root') === true, 'isNodeAdminOnly true for admin_only root book');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'content/admin-root') === true, 'isNodeAdminOnly true for admin_only root book folder');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'pub/admin-sub') === true, 'isNodeAdminOnly true for admin_only subfolder folder');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'root-child') === true, 'isNodeAdminOnly true for public doc inside admin_only root book');
assertTest(Navigation::isNodeAdminOnly($adminCheckBooks, 'root-child-link') === true, 'isNodeAdminOnly true for link inside admin_only root book');
assertTest(Navigation::findChapterByIdentifier($adminCheckBooks, './content/public-root//secret-leaf.md') !== null, 'findChapterByIdentifier matches normalized relative path');

// Cleanup
@unlink($tempDir . '/content/pub.md');
@unlink($tempDir . '/content/draft.md');
@unlink($tempDir . '/content/review.md');
@unlink($tempDir . '/content/arch.md');
@unlink($tempDir . '/content/secret.md');
@rmdir($tempDir . '/content');
@unlink($tempDir . '/qwiki.json');
@rmdir($tempDir);

echo "\n========================================\n";
echo "Tests Passed: {$passed}\n";
echo "Tests Failed: {$failed}\n";
echo "========================================\n";
exit($failed > 0 ? 1 : 0);
