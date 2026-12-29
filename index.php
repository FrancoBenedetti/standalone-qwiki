<?php
require_once __DIR__ . '/lib/Parsedown.php';
require_once __DIR__ . '/lib/simple_html_dom.php';
require_once __DIR__ . '/lib/Core/Config.php';
require_once __DIR__ . '/lib/Core/Auth.php';
require_once __DIR__ . '/lib/Core/Navigation.php';
require_once __DIR__ . '/lib/Core/ExtensionManager.php';
require_once __DIR__ . '/lib/Core/DemoManager.php';
require_once __DIR__ . '/lib/Core/SubwikiManager.php';
require_once __DIR__ . '/lib/Core/QwikiParsedown.php';
require_once __DIR__ . '/lib/Core/MetadataManager.php';
require_once __DIR__ . '/lib/Core/DocumentService.php';
require_once __DIR__ . '/lib/Core/AuditLogger.php';
require_once __DIR__ . '/lib/Core/Translator.php';
require_once __DIR__ . '/lib/Core/Governance.php';

use Qwiki\Core\Config;
use Qwiki\Core\Auth;
use Qwiki\Core\Navigation;
use Qwiki\Core\ExtensionManager;
use Qwiki\Core\DemoManager;
use Qwiki\Core\SubwikiManager;
use Qwiki\Core\QwikiParsedown;
use Qwiki\Core\MetadataManager;
use Qwiki\Core\DocumentService;
use Qwiki\Core\AuditLogger;
use Qwiki\Core\Translator;
use Qwiki\Core\Governance;

Auth::startSession();
if (!defined('QWIKI_VERSION')) {
    define('QWIKI_VERSION', Config::VERSION);
}

// Check for API delegation via front-controller (e.g. multi-tenant hosted routing)
$apiRequestedPath = $_GET['path'] ?? '';
if (empty($apiRequestedPath)) {
    if (!empty($_SERVER['PATH_INFO'])) {
        $apiRequestedPath = trim($_SERVER['PATH_INFO'], '/');
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $parsedPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if ($parsedPath) {
            $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] === '/' || $_SERVER['SCRIPT_NAME'] === '\\' ? '' : $_SERVER['SCRIPT_NAME']), '/\\');
            if ($scriptDir !== '' && strpos($parsedPath, $scriptDir) === 0) {
                $parsedPath = substr($parsedPath, strlen($scriptDir));
            }
            $parsedPath = preg_replace('#^/index\.php(/|$)#', '$1', $parsedPath);
            $apiRequestedPath = trim($parsedPath, '/');
        }
    }
}
if (is_string($apiRequestedPath) && preg_match('#(^|/)(content|data)(/|$)#i', $apiRequestedPath)) {
    http_response_code(403);
    echo "Access denied.";
    exit;
}
if (is_string($apiRequestedPath) && (strpos($apiRequestedPath, 'api/') === 0 || $apiRequestedPath === 'api')) {
    $endpoint = basename($apiRequestedPath);
    if ($endpoint === 'api' || empty($endpoint)) {
        $endpoint = 'admin.php';
    }
    $targetApiFile = __DIR__ . '/api/' . $endpoint;
    if (file_exists($targetApiFile)) {
        require $targetApiFile;
        exit;
    }
}

$config = Config::load();
$baseDir = Config::getBaseDir();
$extManager = ExtensionManager::getInstance();
Translator::init($extManager);

// User session evaluation
$currentUser = Auth::getCurrentUser();
$isAdmin = Auth::isAdmin();
$isViewer = Auth::isViewer();
$caps = Auth::getCapabilities();
$userRole = Auth::getUserRole();
$canViewDrafts = Auth::canViewDrafts();
$canViewArchived = Auth::canViewArchived();
$canManageStructure = Auth::canManageStructure();
$canViewContent = Auth::canView($config);
$isSubwiki = Config::isSubwiki();
$isWikiReadOnly = Config::isWikiReadOnly($config);
$parentTitle = $isSubwiki ? SubwikiManager::getParentTitle($config) : '';

// Routing parameters
$requestedBookId = '';
$requestedFolderId = '';
$requestedChapterSlug = '';

// Base URL calculation for clean URLs
$baseUrl = Config::getBaseUrl();
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$domainName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] === '/' || $_SERVER['SCRIPT_NAME'] === '\\' ? '' : $_SERVER['SCRIPT_NAME']), '/\\');
$assetsUrl = defined('QWIKI_ASSETS_URL') ? rtrim(QWIKI_ASSETS_URL, '/') : 'assets';
$brandLogoUrl = SubwikiManager::resolveBrandLogoUrl($config, $isSubwiki, $assetsUrl);
$governanceNotice = Governance::resolveNotice($config, $domainName, $isSubwiki);

if (Config::isWikiSuspended($config)) {
    http_response_code(503);
    $suspReason = Config::getWikiSuspensionReason($config);
    $suspContact = $governanceNotice['parentAbuseContact'] !== '' ? $governanceNotice['parentAbuseContact'] : $governanceNotice['abuseContact'];
    $suspHref = Governance::buildReportHref($suspContact, $protocol . $domainName . ($_SERVER['REQUEST_URI'] ?? ''), '', (string)($config['title'] ?? 'Qwiki'));
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($config['title'] ?? 'Wiki') ?> — <?= htmlspecialchars(__('governance.suspended_title', 'Wiki Unavailable')) ?></title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #1e293b; margin: 0; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1.5rem; }
        .susp-card { max-width: 520px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 2.25rem; text-align: center; box-shadow: 0 4px 18px rgba(0,0,0,0.06); }
        .susp-icon { font-size: 2.5rem; margin-bottom: 0.75rem; }
        h1 { font-size: 1.35rem; margin: 0 0 0.75rem; }
        p { color: #475569; line-height: 1.55; margin: 0 0 1rem; font-size: 0.95rem; }
        .susp-reason { background: #f1f5f9; border-radius: 6px; padding: 0.75rem 1rem; font-size: 0.875rem; color: #334155; margin-bottom: 1.25rem; }
        a.susp-link { color: #2563eb; text-decoration: none; font-weight: 500; }
        a.susp-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="susp-card">
        <div class="susp-icon">⏸️</div>
        <h1><?= htmlspecialchars(__('governance.suspended_heading', 'This wiki has been temporarily suspended')) ?></h1>
        <p><?= htmlspecialchars(__('governance.suspended_desc', 'Access to this wiki is currently disabled by the domain administrator.')) ?></p>
        <?php if ($suspReason !== ''): ?>
            <div class="susp-reason"><?= htmlspecialchars($suspReason) ?></div>
        <?php endif; ?>
        <?php if ($suspHref !== ''): ?>
            <p><a class="susp-link" href="<?= htmlspecialchars($suspHref) ?>"><?= htmlspecialchars(__('governance.contact_domain_admin', 'Contact Domain Administrator')) ?></a></p>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
    exit;
}

// Check for action triggers: reset_password or verify_email
$routeAction = $_GET['action'] ?? '';
$resetPasswordToken = null;
$resetPasswordValidation = null;
$emailVerificationResult = null;

if ($routeAction === 'reset_password') {
    $resetPasswordToken = trim($_GET['token'] ?? '');
    $resetPasswordValidation = Auth::validateResetToken($resetPasswordToken);
} elseif ($routeAction === 'verify_email') {
    $verifyToken = trim($_GET['token'] ?? '');
    $emailVerificationResult = Auth::verifyEmail($verifyToken);
}

// Printable A4 QR Decal Sheet route (admin-only)
if (isset($_GET['qr_sheet']) && $_GET['qr_sheet'] === '1') {
    if (!$isAdmin) {
        http_response_code(403);
        echo 'Administrator access required to print QR decal sheets.';
        exit;
    }
    $qrDecals = [];
    $qrCategories = [];
    $configChanged = false;
    $collectDecals = function (&$nodes, $catTitle = '') use (&$collectDecals, &$qrDecals, &$qrCategories, &$configChanged, $baseUrl) {
        foreach ($nodes as &$node) {
            if (!empty($node['chapters']) && is_array($node['chapters'])) {
                $nodeCat = $node['title'] ?? $catTitle;
                foreach ($node['chapters'] as &$ch) {
                    $isPub = !isset($ch['publicShareable']) || !empty($ch['publicShareable']);
                    $isPublished = !isset($ch['status']) || $ch['status'] === 'published';
                    if (!$isPub || !$isPublished) {
                        continue;
                    }
                    if (empty($ch['shareKey'])) {
                        $ch['shareKey'] = Navigation::generateShareKey();
                        $configChanged = true;
                    }
                    if ($nodeCat !== '' && !in_array($nodeCat, $qrCategories, true)) {
                        $qrCategories[] = $nodeCat;
                    }
                    $qrDecals[] = [
                        'slug' => $ch['slug'] ?? '',
                        'title' => $ch['title'] ?? ($ch['slug'] ?? 'Manual'),
                        'category' => $nodeCat,
                        'shareUrl' => $baseUrl . '?share=' . urlencode($ch['shareKey']),
                    ];
                }
                unset($ch);
            }
            if (!empty($node['folders']) && is_array($node['folders'])) {
                $collectDecals($node['folders'], $node['title'] ?? $catTitle);
            }
        }
        unset($node);
    };
    if (!empty($config['books']) && is_array($config['books'])) {
        $collectDecals($config['books']);
    }
    if ($configChanged) {
        Config::save($config);
    }
    $siteTitle = $config['site_title'] ?? ($config['title'] ?? 'Qwiki Manual');
    require __DIR__ . '/templates/qr-sheet.php';
    exit;
}

// Share link routing
$shareKey = trim($_GET['share'] ?? '');
$isShareMode = false;
$shareError = null;

if (!empty($shareKey)) {
    $matchedParentBook = null;
    $matchedChapter = Navigation::findChapterByShareKey($config['books'] ?? [], $shareKey, $matchedParentBook);
    if (!$matchedChapter || !Navigation::isChapterVisibleForStatus($matchedChapter, $isAdmin, $canViewDrafts, $canViewArchived)) {
        $shareError = 'not_found';
    } else {
        $isPublic = !isset($matchedChapter['publicShareable']) || !empty($matchedChapter['publicShareable']);
        if (!$isPublic && !$isAdmin && !$isViewer) {
            $shareError = 'restricted';
        } else {
            $isShareMode = true;
            $activeBook = $matchedParentBook;
            $activeChapter = $matchedChapter;
            $canViewContent = true;
            $breadcrumbsTrail = [];
            $activePathIds = !empty($activeBook['id']) ? [$activeBook['id']] : [];
            $allowedBooks = !empty($activeBook) ? [$activeBook] : [];
        }
    }
}

// Support JSON API content negotiation for share links (federated transclusion)
$isJsonRequested = (($_GET['format'] ?? '') === 'json') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if (!empty($shareKey)) {
    AuditLogger::logShareAccess($shareKey, $matchedChapter, $shareError, $isJsonRequested);
}

// Handle raw view streaming for shared documents (e.g. HTML iframe & full-tab view)
if (!empty($shareKey) && (($_GET['view'] ?? '') === 'raw' || !empty($_GET['raw']))) {
    if ($shareError === 'not_found' || empty($matchedChapter)) {
        http_response_code(404);
        echo "<!DOCTYPE html><html><head><title>Share Link Not Found</title></head><body><h1>404 Not Found</h1><p>The shared document could not be found or the link has expired.</p></body></html>";
        exit;
    }
    if ($shareError === 'restricted') {
        http_response_code(403);
        echo "<!DOCTYPE html><html><head><title>Access Restricted</title></head><body><h1>403 Forbidden</h1><p>This shared document is restricted.</p></body></html>";
        exit;
    }
    DocumentService::streamDocumentRaw($matchedChapter, $baseDir, $baseUrl);
}

if (!empty($shareKey) && $isJsonRequested) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        exit;
    }

    if ($shareError === 'not_found' || empty($matchedChapter)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Share link not found'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($shareError === 'restricted') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Share link is restricted'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $chapterType = strtolower($matchedChapter['type'] ?? 'markdown');
    $rawContent = '';
    $remoteRawUrl = '';
    $remoteExternalUrl = '';
    $lastModified = time();
    $filePath = $baseDir . '/' . ($matchedChapter['file'] ?? '');

    if ($chapterType === 'pdf') {
        if (!empty($matchedChapter['file']) && file_exists($filePath)) {
            $lastModified = filemtime($filePath);
        }
    } elseif (!empty($matchedChapter['file']) && file_exists($filePath)) {
        $rawContent = file_get_contents($filePath);
        $lastModified = filemtime($filePath);
    } elseif ($chapterType === 'remote' && !empty($matchedChapter['url'])) {
        require_once __DIR__ . '/lib/Core/RemoteContentManager.php';
        $remoteRes = \Qwiki\Core\RemoteContentManager::fetchRemoteDocument($matchedChapter['url']);
        $rawContent = $remoteRes['content'] ?? '';
        $chapterType = strtolower($remoteRes['type'] ?? 'markdown');
        $remoteRawUrl = $remoteRes['rawUrl'] ?? '';
        $remoteExternalUrl = $remoteRes['remoteUrl'] ?? '';
    } elseif ($chapterType === 'gdoc') {
        $remoteExternalUrl = $matchedChapter['url'] ?? '';
    } elseif (!empty($matchedChapter['content'])) {
        $rawContent = $matchedChapter['content'];
    }

    $catId = $matchedParentBook['id'] ?? '';
    $fullUrl = $baseUrl . urlencode($catId) . '/' . urlencode($matchedChapter['slug'] ?? '');
    $shareUrl = rtrim($baseUrl, '/') . '/?share=' . urlencode($shareKey);
    if ($remoteRawUrl === '' && in_array($chapterType, ['pdf', 'html'], true)) {
        $remoteRawUrl = $shareUrl . '&view=raw';
    }

    echo json_encode([
        'success' => true,
        'shareKey' => $shareKey,
        'bookId' => $catId,
        'category' => $catId,
        'title' => $matchedChapter['title'] ?? '',
        'slug' => $matchedChapter['slug'] ?? '',
        'type' => $chapterType,
        'description' => $matchedChapter['description'] ?? '',
        'url' => $fullUrl,
        'shareUrl' => $shareUrl,
        'rawUrl' => $remoteRawUrl,
        'remoteUrl' => $remoteExternalUrl,
        'content' => $rawContent,
        'origin' => $baseUrl,
        'lastModified' => $lastModified,
        'readOnly' => true
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$activeChapter = $activeChapter ?? null;
$breadcrumbsTrail = $breadcrumbsTrail ?? [];
$activePathIds = $activePathIds ?? (!empty($activeBook['id']) ? [$activeBook['id']] : []);

if (!$isShareMode && !$shareError) {
    // Determine requested path across all server environments
    $rawPath = '';
    if (isset($_GET['path']) && !empty(trim($_GET['path'], '/'))) {
        $rawPath = trim($_GET['path'], '/');
    } elseif (!empty($_SERVER['PATH_INFO'])) {
        $rawPath = trim($_SERVER['PATH_INFO'], '/');
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $parsedPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if ($parsedPath) {
            if ($scriptDir !== '' && strpos($parsedPath, $scriptDir) === 0) {
                $parsedPath = substr($parsedPath, strlen($scriptDir));
            }
            $parsedPath = preg_replace('#^/index\.php(/|$)#', '$1', $parsedPath);
            $rawPath = trim($parsedPath, '/');
        }
    }

    if (!empty($rawPath)) {
        $segments = explode('/', $rawPath);
        $segCount = count($segments);
        $requestedBookId = urldecode($segments[0] ?? '');
        if ($segCount === 1) {
            $requestedFolderId = '';
            $requestedChapterSlug = '';
        } elseif ($segCount === 2) {
            $requestedFolderId = '';
            $requestedChapterSlug = urldecode($segments[1] ?? '');
        } else {
            $requestedFolderId = urldecode($segments[1] ?? '');
            $requestedChapterSlug = urldecode($segments[$segCount - 1] ?? '');
        }
    } else {
        $requestedBookId = $_GET['book'] ?? '';
        $requestedFolderId = $_GET['folder'] ?? $_GET['dir'] ?? '';
        $requestedChapterSlug = $_GET['chapter'] ?? $_GET['doc'] ?? '';
    }

    if (empty($requestedBookId)) {
        $requestedBookId = $config['defaultBook'] ?? ($config['books'][0]['id'] ?? '');
    }

    // Filter books based on visibility
    $allowedBooks = Navigation::filterBooks($config['books'] ?? [], $isAdmin, $isViewer);

    $hasExplicitRoute = !empty($rawPath) || !empty($_GET['book']) || !empty($_GET['chapter']) || !empty($_GET['doc']);
    $isAccessRestricted = false;

    // Active tree resolution state
    $activeBook = null;
    foreach ($allowedBooks as $book) {
        if (($book['id'] ?? '') === $requestedBookId) {
            $activeBook = $book;
            break;
        }
    }
    // Subfolder route resolution: if requestedBookId is actually a subfolder ID
    if (!$activeBook && !empty($requestedBookId) && !empty($allowedBooks)) {
        foreach ($allowedBooks as $b) {
            $dummyTrail = [];
            $dummyIds = [];
            $testChapter = Navigation::findChapterAndPath($b, $requestedBookId, $requestedChapterSlug, $dummyTrail, $dummyIds, $isAdmin, $isViewer);
            if ($testChapter) {
                $activeBook = $b;
                $activeChapter = $testChapter;
                $breadcrumbsTrail = $dummyTrail;
                $activePathIds = array_unique(array_merge([$b['id'] ?? ''], $dummyIds));
                break;
            }
        }
    }

    // Check if the requested route points to a restricted book in $config['books']
    if ($hasExplicitRoute && !$isAdmin) {
        if (!$activeBook && !empty($requestedBookId)) {
            foreach ($config['books'] ?? [] as $rawBook) {
                if (($rawBook['id'] ?? '') === $requestedBookId) {
                    $vis = $rawBook['visibility'] ?? 'public';
                    if ($vis === 'admin_only' || ($vis === 'logged_in' && !$isViewer)) {
                        $isAccessRestricted = true;
                        break;
                    }
                }
            }
        }
    }

    $isDocumentNotFound = false;

    if (!$activeBook && !$isAccessRestricted && $hasExplicitRoute && !empty($requestedBookId)) {
        $isDocumentNotFound = true;
        http_response_code(404);
        $breadcrumbsTrail = [['title' => 'Document Not Found', 'id' => '']];
    } elseif (!$activeBook && !empty($allowedBooks)) {
        foreach ($allowedBooks as $b) {
            if (($b['type'] ?? 'folder') === 'folder') {
                $activeBook = $b;
                break;
            }
        }
        if (!$activeBook) {
            $activeBook = $allowedBooks[0];
        }
    }

    $activeChapter = $activeChapter ?? null;
    $breadcrumbsTrail = $breadcrumbsTrail ?? [];
    $activePathIds = $activePathIds ?? ($activeBook ? [$activeBook['id'] ?? ''] : []);

    if ($activeBook && !$activeChapter && !$isAccessRestricted) {
        $dummyTrail = [];
        $dummyIds = [];
        $activeChapter = Navigation::findChapterAndPath($activeBook, $requestedFolderId, $requestedChapterSlug, $dummyTrail, $dummyIds, $isAdmin, $isViewer);

        // Fallback: 2-segment URL might be a subfolder instead of a chapter (e.g. /book/subfolder)
        if (!$activeChapter && !empty($requestedChapterSlug) && empty($requestedFolderId)) {
            $dummyTrail = [];
            $dummyIds = [];
            $fallbackFolderId = $requestedChapterSlug;
            $activeChapter = Navigation::findChapterAndPath($activeBook, $fallbackFolderId, '', $dummyTrail, $dummyIds, $isAdmin, $isViewer);
        }

        // Global fallback: find chapter across all books if requestedChapterSlug not found in activeBook
        if (!$activeChapter && !empty($requestedChapterSlug)) {
            foreach ($allowedBooks as $b) {
                if (($b['id'] ?? '') === ($activeBook['id'] ?? '')) continue;
                $dummyTrail = [];
                $dummyIds = [];
                $foundCandidate = Navigation::findChapterAndPath($b, '', $requestedChapterSlug, $dummyTrail, $dummyIds, $isAdmin, $isViewer);
                if ($foundCandidate) {
                    $activeBook = $b;
                    $activeChapter = $foundCandidate;
                    break;
                }
            }
        }

        // If not found in allowedBooks, check if it was restricted in any book
        if (!$activeChapter && $hasExplicitRoute && !$isAdmin) {
            foreach ($config['books'] ?? [] as $rawBook) {
                $checkTrail = [];
                $checkIds = [];
                $foundCandidate = Navigation::findChapterAndPath($rawBook, $requestedFolderId, $requestedChapterSlug, $checkTrail, $checkIds, true, true);
                if (!$foundCandidate && !empty($requestedChapterSlug)) {
                    $foundCandidate = Navigation::findChapterAndPath($rawBook, '', $requestedChapterSlug, $checkTrail, $checkIds, true, true);
                }
                if ($foundCandidate) {
                    $bVis = $rawBook['visibility'] ?? 'public';
                    $cVis = $foundCandidate['visibility'] ?? 'public';
                    if ($bVis === 'admin_only' || $cVis === 'admin_only' || (($bVis === 'logged_in' || $cVis === 'logged_in') && !$isViewer)) {
                        $isAccessRestricted = true;
                        break;
                    }
                }
            }
        }

        $isDocumentNotFound = false;
        if ($activeChapter && !Navigation::isChapterVisibleForStatus($activeChapter, $isAdmin, $canViewDrafts, $canViewArchived)) {
            $activeChapter = null;
        }
        if ($isAccessRestricted) {
            $activeChapter = null;
            $breadcrumbsTrail = [['title' => 'Access Restricted', 'id' => '']];
        } elseif ($activeChapter) {
            $breadcrumbsTrail = $dummyTrail;
            $activePathIds = array_unique(array_merge([$activeBook['id'] ?? ''], $dummyIds));
        } elseif (!empty($requestedChapterSlug)) {
            // Do not silently fall back to first document when an explicit document route is missing or draft/archived
            $isDocumentNotFound = true;
            http_response_code(404);
            $breadcrumbsTrail = [['title' => 'Document Not Found', 'id' => '']];
        } else {
            // Fallback to first document in the active book
            if (!empty($activeBook['items'])) {
                foreach ($activeBook['items'] as $item) {
                    if (!isset($item['type']) || ($item['type'] !== 'folder' && $item['type'] !== 'link')) {
                        $itemVis = $item['visibility'] ?? 'public';
                        if (!$isAdmin) {
                            if ($itemVis === 'admin_only') continue;
                            if ($itemVis === 'logged_in' && !$isViewer) continue;
                        }
                        if (!Navigation::isChapterVisibleForStatus($item, $isAdmin, $canViewDrafts, $canViewArchived)) continue;
                        $activeChapter = $item;
                        $breadcrumbsTrail = [['title' => $activeBook['title'] ?? '', 'id' => $activeBook['id'] ?? '']];
                        break;
                    }
                }
            }
        }
    } elseif ($isAccessRestricted) {
        $activeChapter = null;
        $breadcrumbsTrail = [['title' => 'Access Restricted', 'id' => '']];
    }
}

// Block direct access to content/ or data/ path if routed here
if (!empty($rawPath) && preg_match('#(^|/)(content|data)(/|$)#i', $rawPath)) {
    http_response_code(403);
    echo "<!DOCTYPE html><html><head><title>Access Restricted</title></head><body><h1>403 Forbidden</h1><p>Direct access to content or data repository is restricted.</p></body></html>";
    exit;
}

// Handle raw view streaming for standard documents (e.g. HTML iframe & full-tab view)
if (($_GET['view'] ?? '') === 'raw' || !empty($_GET['raw'])) {
    if (!$canViewContent || !empty($isAccessRestricted)) {
        http_response_code(403);
        echo "<!DOCTYPE html><html><head><title>Access Restricted</title></head><body><h1>403 Forbidden</h1><p>Sign-in required to view this document.</p></body></html>";
        exit;
    }
    if (!$activeChapter) {
        http_response_code(404);
        echo "<!DOCTYPE html><html><head><title>Document Not Found</title></head><body><h1>404 Not Found</h1><p>Document not found.</p></body></html>";
        exit;
    }
    if (!$isShareMode && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'iframe') {
        AuditLogger::logDocAccess($activeChapter, 'raw');
    }
    DocumentService::streamDocumentRaw($activeChapter, $baseDir, $baseUrl);
}

// Determine immediate containing category ID for active document
$currentCategoryId = '';
if (!empty($activeChapter['slug'])) {
    $currentCategoryId = Navigation::findChapterParentId($config['books'] ?? [], $activeChapter['slug']) ?? '';
}
if (empty($currentCategoryId) && !empty($breadcrumbsTrail)) {
    $lastCrumb = end($breadcrumbsTrail);
    $currentCategoryId = $lastCrumb['id'] ?? '';
}
if (empty($currentCategoryId) && $activeBook) {
    $currentCategoryId = $activeBook['id'] ?? '';
}

$categoryHierarchy = Navigation::getCategoriesHierarchy($config['books'] ?? [], '', 0, null, $isAdmin, $isViewer);

// Calculate Previous and Next Document Navigation
$flatNavList = [];
$prevDoc = null;
$nextDoc = null;

if (!$isShareMode && !$shareError) {
    foreach ($allowedBooks as $book) {
        Navigation::flattenNavTree($book, $book['id'] ?? '', $flatNavList, $isAdmin, $isViewer, $canViewDrafts, $canViewArchived);
    }

    if ($activeChapter) {
        $currentIndex = -1;
        foreach ($flatNavList as $index => $item) {
            if ($item['bookId'] === ($activeBook['id'] ?? '') && $item['slug'] === ($activeChapter['slug'] ?? '')) {
                $currentIndex = $index;
                break;
            }
        }
        if ($currentIndex !== -1) {
            if ($currentIndex > 0) {
                $prevDoc = $flatNavList[$currentIndex - 1];
            }
            if ($currentIndex < count($flatNavList) - 1) {
                $nextDoc = $flatNavList[$currentIndex + 1];
            }
        }
    }
}

// Content rendering via ExtensionManager
$renderedContent = '';
$rawMarkdownContent = '';
if ($activeChapter && !$shareError) {
    if (!$isShareMode && $canViewContent && empty($isAccessRestricted)) {
        AuditLogger::logDocAccess($activeChapter, 'html');
    }
    $renderedContent = $extManager->renderPage($activeChapter, $activeBook, $config);
    if (($activeChapter['type'] ?? 'markdown') === 'markdown') {
        $filePath = $baseDir . '/' . ($activeChapter['file'] ?? '');
        if (file_exists($filePath)) {
            $rawMarkdownContent = file_get_contents($filePath);
        }
    }
}

$isPageReadOnly = $isWikiReadOnly;
if ($activeChapter) {
    $isPageReadOnly = $isPageReadOnly
        || !empty($activeChapter['readOnly'])
        || (isset($activeChapter['editable']) && $activeChapter['editable'] === false)
        || (($activeChapter['type'] ?? '') === 'remote')
        || Config::isChapterProtected($activeChapter['slug'] ?? '', $config['books'] ?? [])
        || Config::isChapterProtected($activeChapter['file'] ?? '', $config['books'] ?? []);
}

// Theme Resolution
$siteTheme = $config['theme'] ?? 'theme-default.css';
$categoryTheme = $activeBook['theme'] ?? null;
$chapterTheme = $activeChapter['theme'] ?? null;
$resolvedTheme = $chapterTheme ?: $categoryTheme ?: $siteTheme;
$showDocTypesOnlyToAdmin = isset($config['showDocTypesOnlyToAdmin']) ? !empty($config['showDocTypesOnlyToAdmin']) : true;
$showPoweredBy = isset($config['showPoweredBy']) ? !empty($config['showPoweredBy']) : true;
$showSubwikisInSidebar = !empty($config['showSubwikisInSidebar']);
$sidebarSubwikis = $showSubwikisInSidebar ? SubwikiManager::getSidebarSubwikis($config) : [];
$wikiSelectorItems = $showSubwikisInSidebar ? SubwikiManager::getWikiSelectorItems($config, $baseUrl) : [];

// Collect Frontend Assets from Extensions
$extensionAssets = $extManager->getFrontendAssets();
$userTheme = isset($_COOKIE['qwiki_theme']) && in_array($_COOKIE['qwiki_theme'], ['light', 'dark']) ? $_COOKIE['qwiki_theme'] : 'dark';
$activeLang = Translator::getActiveLang();
$contentLang = (!empty($config['contentLanguage']) && is_string($config['contentLanguage']))
    ? $config['contentLanguage']
    : Translator::getDefaultLang();
$htmlLang = (!$canViewContent && empty($isShareMode)) ? $activeLang : $contentLang;
$i18nEnabled = Translator::isEnabled();
$availableLangCodes = array_keys(Translator::getAvailableLanguages());
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($htmlLang) ?>" data-theme="<?= $userTheme ?>" class="<?= $isShareMode ? 'mode-fullscreen' : '' ?>">
<head>
    <meta charset="UTF-8">
    <script>
        (function() {
            try {
                var savedTheme = localStorage.getItem('qwiki_theme');
                if (savedTheme && (savedTheme === 'light' || savedTheme === 'dark')) {
                    document.documentElement.setAttribute('data-theme', savedTheme);
                }
                var savedWidth = localStorage.getItem('qwiki_sidebar_width');
                if (savedWidth) {
                    document.documentElement.style.setProperty('--sidebar-width', savedWidth + 'px');
                }
                <?php if ($i18nEnabled): ?>
                var savedLang = localStorage.getItem('qwiki_lang');
                var availableLangs = <?= json_encode(array_values($availableLangCodes)) ?>;
                var serverLang = <?= json_encode($activeLang) ?>;
                var hasLangCookie = /(?:^|;\s*)qwiki_lang=/.test(document.cookie || '');
                if (savedLang && availableLangs.indexOf(savedLang) !== -1 && !hasLangCookie && savedLang !== serverLang) {
                    if (!sessionStorage.getItem('qwiki_lang_sync')) {
                        sessionStorage.setItem('qwiki_lang_sync', '1');
                        document.cookie = 'qwiki_lang=' + encodeURIComponent(savedLang) + '; path=/; max-age=31536000; SameSite=Lax';
                        window.location.reload();
                    }
                }
                <?php endif; ?>
            } catch(e) {}
        })();
    </script>
    <base href="<?= htmlspecialchars($baseUrl) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php
        if (!$canViewContent) {
            if ($routeAction === 'reset_password') {
                $pageDocTitle = __('page_title.reset_password', 'Reset Password') . ' - ' . ($config['title'] ?? __('common.documentation', 'Documentation'));
            } elseif ($routeAction === 'verify_email') {
                $pageDocTitle = __('page_title.verify_email', 'Email Verification') . ' - ' . ($config['title'] ?? __('common.documentation', 'Documentation'));
            } else {
                $pageDocTitle = ($config['title'] ?? __('common.documentation', 'Documentation')) . ' — ' . __('page_title.sign_in', 'Sign In');
            }
        } elseif (!empty($isAccessRestricted)) {
            $pageDocTitle = __('access.restricted_title', 'Access Restricted') . ' - ' . ($config['title'] ?? 'Standalone Qwiki');
        } else {
            $pageDocTitle = ($activeChapter['title'] ?? __('common.documentation', 'Documentation')) . ' - ' . ($config['title'] ?? 'Standalone Qwiki');
        }
    ?>
    <title><?= htmlspecialchars($pageDocTitle) ?></title>
    
    <!-- Open Graph & Social Share Tags -->
    <?php
        if ($canViewContent && empty($isAccessRestricted)) {
            $articleMeta = MetadataManager::resolveArticleMetadata(
                $activeChapter,
                $activeBook,
                $config,
                $baseUrl,
                $baseDir,
                $isShareMode,
                $shareKey,
                $shareError,
                $rawMarkdownContent
            );
            $canonicalUrl = $articleMeta['canonicalUrl'];
            echo MetadataManager::renderTags($articleMeta);
        } else {
            echo '<meta name="robots" content="noindex, nofollow">' . "\n";
        }
    ?>

    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($assetsUrl) ?>/images/favicon.svg?v=<?= @filemtime(__DIR__ . '/assets/images/favicon.svg') ?: QWIKI_VERSION ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($assetsUrl) ?>/images/favicon-32x32.png?v=<?= @filemtime(__DIR__ . '/assets/images/favicon-32x32.png') ?: QWIKI_VERSION ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($assetsUrl) ?>/images/favicon-16x16.png?v=<?= @filemtime(__DIR__ . '/assets/images/favicon-16x16.png') ?: QWIKI_VERSION ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($assetsUrl) ?>/images/apple-touch-icon.png?v=<?= @filemtime(__DIR__ . '/assets/images/apple-touch-icon.png') ?: QWIKI_VERSION ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($assetsUrl) ?>/css/qwiki.css?v=<?= @filemtime(__DIR__ . '/assets/css/qwiki.css') ?: time() ?>">
    <?php if ($resolvedTheme && $resolvedTheme !== 'theme-default.css'): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(Config::getThemeUrl($resolvedTheme, $assetsUrl)) ?>" id="dynamic-theme-css">
    <?php endif; ?>

    <!-- Extension Styles -->
    <?php foreach ($extensionAssets['styles'] as $styleFile): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($styleFile) ?>">
    <?php endforeach; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Toast UI Editor -->
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/latest/toastui-editor.min.css" />
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/latest/theme/toastui-editor-dark.min.css" />
    <!-- KaTeX Mathematics -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
</head>
<body class="<?= $isShareMode ? 'mode-fullscreen' : '' ?>">

    <?php if (!$canViewContent): ?>
        <div class="auth-gateway-wrapper" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
            <div class="auth-gateway-card">
                <div class="auth-gateway-topbar">
                    <div class="auth-gateway-brand">
                        <?php if ($brandLogoUrl !== ''): ?>
                            <img src="<?= htmlspecialchars($brandLogoUrl) ?>" alt="Logo" style="max-height: 36px; border-radius: 4px;">
                        <?php else: ?>
                            <span>⚡</span>
                            <span><?= htmlspecialchars($isSubwiki && !empty($parentTitle) ? $parentTitle : ($config['logoText'] ?? $config['title'] ?? 'Standalone Qwiki')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <?php $extManager->renderToolbarUtilityWidgets($isAdmin, 'auth'); ?>
                        <button type="button" class="btn btn-outline btn-sm theme-toggle-btn" id="theme-toggle" aria-label="<?= htmlspecialchars(__('header.toggle_theme', 'Toggle theme')) ?>" title="<?= htmlspecialchars(__('header.toggle_theme', 'Toggle theme')) ?>">
                            <span class="theme-icon-dark">🌙</span>
                            <span class="theme-icon-light" style="display: none;">☀️</span>
                            <span class="theme-label" style="font-size: 0.8rem; margin-left: 0.25rem;"><?= htmlspecialchars(__('header.theme', 'Theme')) ?></span>
                        </button>
                    </div>
                </div>
                <?php if ($routeAction === 'reset_password'): ?>
                    <div class="auth-gateway-header">
                        <div class="auth-gateway-icon">🔑</div>
                        <h2 class="auth-gateway-title"><?= htmlspecialchars(__('auth.reset_title', 'Reset Account Password')) ?></h2>
                        <?php if ($resetPasswordValidation && $resetPasswordValidation['valid']): ?>
                            <p class="auth-gateway-subtitle"><?= __('auth.reset_subtitle_html', 'Set a new password for account <strong>{username}</strong>.', ['username' => htmlspecialchars($resetPasswordValidation['username'])]) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($resetPasswordValidation && $resetPasswordValidation['valid']): ?>
                        <form id="standalone-reset-password-form">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($resetPasswordToken) ?>">
                            <div class="form-group" style="margin-bottom: 1rem;">
                                <label class="form-label" for="reset-new-password" style="display: block; font-weight: 500; font-size: 0.85rem; margin-bottom: 0.35rem;"><?= htmlspecialchars(__('auth.new_password_min', 'New Password (min 4 characters)')) ?></label>
                                <input type="password" id="reset-new-password" name="newPassword" class="form-control" placeholder="<?= htmlspecialchars(__('auth.enter_new_password', 'Enter new password')) ?>" required autocomplete="new-password" style="width: 100%; box-sizing: border-box;">
                            </div>
                            <div class="form-group" style="margin-bottom: 1.25rem;">
                                <label class="form-label" for="reset-confirm-password" style="display: block; font-weight: 500; font-size: 0.85rem; margin-bottom: 0.35rem;"><?= htmlspecialchars(__('auth.confirm_new_password', 'Confirm New Password')) ?></label>
                                <input type="password" id="reset-confirm-password" class="form-control" placeholder="<?= htmlspecialchars(__('auth.confirm_new_password_ph', 'Confirm new password')) ?>" required autocomplete="new-password" style="width: 100%; box-sizing: border-box;">
                            </div>
                            <div id="reset-password-status" style="display: none; padding: 0.75rem 1rem; border-radius: 6px; font-size: 0.85rem; margin-bottom: 1rem;"></div>
                            <button type="submit" class="btn btn-primary" id="btn-submit-reset-password" style="width: 100%; padding: 0.65rem 1rem; font-weight: 600;"><?= htmlspecialchars(__('auth.save_new_password', 'Save New Password')) ?></button>
                        </form>
                    <?php else: ?>
                        <div style="padding: 1rem; background: rgba(239,68,68,0.1); border: 1px solid #ef4444; border-radius: 6px; color: #b91c1c; font-size: 0.9rem; text-align: center; margin-bottom: 1.5rem;">
                            <?= htmlspecialchars($resetPasswordValidation['error'] ?? __('auth.reset_link_invalid', 'This password reset link is invalid or has expired.')) ?>
                        </div>
                    <?php endif; ?>
                    <div style="text-align: center; margin-top: 1rem;">
                        <a href="<?= htmlspecialchars($baseUrl) ?>" style="font-size: 0.85rem; color: var(--text-muted);"><?= htmlspecialchars(__('auth.back_to_sign_in', '← Back to Sign In')) ?></a>
                    </div>
                <?php elseif ($routeAction === 'verify_email'): ?>
                    <div class="auth-gateway-header">
                        <?php if ($emailVerificationResult && $emailVerificationResult['success']): ?>
                            <div class="auth-gateway-icon">✅</div>
                            <h2 class="auth-gateway-title"><?= htmlspecialchars(__('auth.email_verified_title', 'Email Verified!')) ?></h2>
                            <p class="auth-gateway-subtitle"><?= __('auth.email_verified_subtitle_html', 'Your email address <strong>{email}</strong> has been verified successfully.', ['email' => htmlspecialchars($emailVerificationResult['email'])]) ?></p>
                        <?php else: ?>
                            <div class="auth-gateway-icon">⚠️</div>
                            <h2 class="auth-gateway-title"><?= htmlspecialchars(__('auth.verification_failed_title', 'Verification Failed')) ?></h2>
                            <p class="auth-gateway-subtitle" style="color: #ef4444;"><?= htmlspecialchars($emailVerificationResult['error'] ?? __('auth.verify_link_invalid', 'This email verification link is invalid or has expired.')) ?></p>
                        <?php endif; ?>
                    </div>
                    <a href="<?= htmlspecialchars($baseUrl) ?>" class="btn btn-primary" style="display: block; width: 100%; box-sizing: border-box; text-align: center; padding: 0.65rem 1rem; font-weight: 600;"><?= htmlspecialchars(__('auth.continue_to_sign_in', 'Continue to Sign In')) ?></a>
                <?php else: ?>
                <div class="auth-gateway-header">
                    <div class="auth-gateway-icon">🔒</div>
                    <h2 class="auth-gateway-title"><?= htmlspecialchars($config['title'] ?? __('auth.private_portal_title', 'Private Documentation Portal')) ?></h2>
                    <p class="auth-gateway-subtitle"><?= htmlspecialchars(__('auth.portal_required_subtitle', 'Authentication is required to access this documentation portal.')) ?></p>
                </div>

                <form id="login-form">
                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label class="form-label" for="login-username" style="display: block; font-weight: 500; font-size: 0.85rem; margin-bottom: 0.35rem;"><?= htmlspecialchars(__('auth.username_or_email', 'Username or Email')) ?></label>
                        <input type="text" id="login-username" name="username" class="form-control" placeholder="<?= htmlspecialchars(__('auth.enter_username_or_email', 'Enter username or email')) ?>" autocomplete="username" required style="width: 100%; box-sizing: border-box;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0.5rem;">
                        <label class="form-label" for="login-password" style="display: block; font-weight: 500; font-size: 0.85rem; margin-bottom: 0.35rem;"><?= htmlspecialchars(__('auth.password', 'Password')) ?></label>
                        <input type="password" id="login-password" name="password" class="form-control" placeholder="<?= htmlspecialchars(__('auth.enter_password', 'Enter password')) ?>" autocomplete="current-password" required style="width: 100%; box-sizing: border-box;">
                    </div>
                    <div style="text-align: right; margin-bottom: 1.25rem;">
                        <button type="button" class="btn-link" id="btn-open-forgot-pwd" style="background: none; border: none; font-size: 0.8rem; color: var(--primary-color, #6366f1); cursor: pointer; text-decoration: underline; padding: 0;"><?= htmlspecialchars(__('auth.forgot_password', 'Forgot Password?')) ?></button>
                    </div>
                    <button type="submit" class="btn btn-primary" id="btn-login-submit" style="width: 100%; padding: 0.65rem 1rem; font-weight: 600;"><?= htmlspecialchars(__('auth.log_in_portal', 'Log In to Portal')) ?></button>
                </form>

                <form id="login-2fa-form" style="display: none;">
                    <div style="text-align: center; margin-bottom: 1.25rem;">
                        <div style="font-size: 2.25rem; margin-bottom: 0.25rem;">🔒</div>
                        <h4 style="margin: 0 0 0.25rem 0;" id="login-2fa-heading"><?= htmlspecialchars(__('auth.2fa_title', 'Two-Factor Authentication')) ?></h4>
                        <p style="font-size: 0.85rem; color: var(--text-muted); margin: 0;" id="login-2fa-desc"><?= htmlspecialchars(__('auth.2fa_desc', 'Enter the 6-digit verification code from your authenticator app.')) ?></p>
                    </div>
                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label class="form-label" for="login-2fa-code" id="login-2fa-label" style="text-align: center; display: block; font-weight: 500; font-size: 0.85rem; margin-bottom: 0.35rem;"><?= htmlspecialchars(__('auth.verification_code', 'Verification Code')) ?></label>
                        <input type="text" id="login-2fa-code" name="code" class="form-control" placeholder="000000" maxlength="10" autocomplete="one-time-code" style="text-align: center; font-size: 1.25rem; letter-spacing: 0.2rem; font-family: monospace; width: 100%; box-sizing: border-box;" required>
                    </div>
                    <button type="submit" class="btn btn-primary" id="btn-2fa-submit" style="width: 100%; margin-bottom: 0.75rem; padding: 0.65rem 1rem; font-weight: 600;"><?= htmlspecialchars(__('auth.verify_continue', 'Verify & Continue')) ?></button>
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; margin-top: 0.5rem;">
                        <button type="button" class="btn-link" id="btn-toggle-recovery-code" style="background: none; border: none; color: var(--primary-color, #6366f1); cursor: pointer; text-decoration: underline; padding: 0;"><?= htmlspecialchars(__('auth.use_recovery_code', 'Use recovery code')) ?></button>
                        <button type="button" class="btn-link" id="btn-back-to-login" style="background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 0;"><?= htmlspecialchars(__('auth.back_to_login', '← Back to login')) ?></button>
                    </div>
                </form>
                <?php endif; ?>

                <?php if ($isSubwiki): ?>
                    <div class="auth-gateway-footer">
                        <a href="<?= htmlspecialchars($config['parentUrl'] ?? '../') ?>"><?= htmlspecialchars(__('nav.back_to_parent', '← Back to {title}', ['title' => $parentTitle])) ?></a>
                    </div>
                <?php elseif ($showPoweredBy): ?>
                    <div class="auth-gateway-footer">
                        <?= __('common.powered_by_html', 'Powered by <a href="https://qwiki.wiki" target="_blank" rel="noopener noreferrer"><strong>Qwiki</strong></a>') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <?php if (!$isShareMode): ?>
        <!-- App Header -->
    <header class="app-header" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
        <div class="brand-container">
            <button class="mobile-toggle" id="mobile-toggle" aria-label="<?= htmlspecialchars(__('header.toggle_navigation', 'Toggle navigation')) ?>">☰</button>
            <div class="brand-header-group">
                <?php 
                $logoHref = $isSubwiki ? ($config['parentUrl'] ?? '../') : $baseUrl;
                $logoTitle = $isSubwiki ? __('nav.back_to_parent', 'Back to {title}', ['title' => ($parentTitle ?: __('nav.parent_wiki', 'Parent Wiki'))]) : ($config['title'] ?? __('nav.home', 'Home'));
                ?>
                <a href="<?= htmlspecialchars($logoHref) ?>" class="brand-logo" title="<?= htmlspecialchars($logoTitle) ?>">
                    <?php if ($brandLogoUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($brandLogoUrl) ?>" alt="Logo" style="max-height: 64px; border-radius: 4px;">
                    <?php else: ?>
                        ⚡ <?= htmlspecialchars($isSubwiki && !empty($parentTitle) ? $parentTitle : ($config['logoText'] ?? 'QWIKI')) ?>
                    <?php endif; ?>
                </a>
                <?php
                $currentWikiDisplayTitle = $config['title'] ?? ($isSubwiki ? __('common.subwiki', 'Subwiki') : __('common.documentation', 'Documentation'));
                $currentWikiBadgeTooltip = $isSubwiki
                    ? __('header.current_subwiki', 'Current Subwiki: {title}', ['title' => $currentWikiDisplayTitle])
                    : __('header.current_wiki', 'Current Wiki: {title}', ['title' => $currentWikiDisplayTitle]);
                ?>
                <span class="brand-separator" aria-hidden="true">/</span>
                <?php if ($showSubwikisInSidebar && count($wikiSelectorItems) > 1): ?>
                    <div class="dropdown brand-wiki-selector" id="brand-wiki-selector">
                        <button type="button" class="brand-subwiki-badge brand-wiki-selector-toggle" id="brand-wiki-selector-toggle" aria-haspopup="true" aria-expanded="false" title="<?= htmlspecialchars(__('header.switch_wiki', 'Switch wiki')) ?>">
                            <span class="subwiki-badge-icon">📚</span>
                            <span class="subwiki-badge-title"><?= htmlspecialchars($currentWikiDisplayTitle) ?></span>
                            <span class="subwiki-badge-caret" aria-hidden="true">▾</span>
                        </button>
                        <div class="dropdown-menu brand-wiki-selector-menu" id="brand-wiki-selector-menu" role="region" aria-label="<?= htmlspecialchars(__('header.switch_wiki', 'Switch wiki')) ?>">
                            <div class="wiki-selector-header">
                                <span><?= htmlspecialchars(__('header.switch_wiki', 'Switch wiki')) ?></span>
                            </div>
                            <div class="wiki-selector-search-wrap">
                                <input type="search" id="wiki-selector-search" class="wiki-selector-search" placeholder="<?= htmlspecialchars(__('header.find_wiki_placeholder', 'Find a wiki...')) ?>" autocomplete="off" aria-label="<?= htmlspecialchars(__('header.find_wiki_placeholder', 'Find a wiki...')) ?>">
                            </div>
                            <div class="wiki-selector-list" id="wiki-selector-list">
                                <?php foreach ($wikiSelectorItems as $wItem): ?>
                                    <a href="<?= htmlspecialchars($wItem['url']) ?>" class="wiki-selector-item<?= !empty($wItem['isCurrent']) ? ' active' : '' ?>" data-wiki-title="<?= htmlspecialchars($wItem['title']) ?>" data-wiki-slug="<?= htmlspecialchars($wItem['slug'] ?? '') ?>" title="<?= htmlspecialchars($wItem['title']) ?>">
                                        <span class="wiki-selector-check" aria-hidden="true"><?= !empty($wItem['isCurrent']) ? '✓' : '' ?></span>
                                        <span class="wiki-selector-item-main">
                                            <span class="wiki-selector-item-title"><?= htmlspecialchars($wItem['title']) ?></span>
                                        </span>
                                        <span class="badge-subwiki-count" title="<?= htmlspecialchars(__('sidebar.docs_count_title', '{count} Documents', ['count' => (int)($wItem['docCount'] ?? 0)])) ?>"><?= htmlspecialchars(__('sidebar.docs_count_short', '{count} docs', ['count' => (int)($wItem['docCount'] ?? 0)])) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <div class="wiki-selector-empty" id="wiki-selector-empty" style="display: none;">
                                <?= htmlspecialchars(__('header.no_wikis_match', 'No matching wikis found')) ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($baseUrl) ?>" class="brand-subwiki-badge" title="<?= htmlspecialchars($currentWikiBadgeTooltip) ?>">
                        <span class="subwiki-badge-icon">📚</span>
                        <span class="subwiki-badge-title"><?= htmlspecialchars($currentWikiDisplayTitle) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="header-actions">
            <?php $extManager->renderToolbarUtilityWidgets($isAdmin, 'header'); ?>
            <button class="btn btn-outline btn-sm" id="theme-toggle" title="<?= htmlspecialchars(__('header.toggle_dark_light', 'Toggle Dark/Light Mode')) ?>" aria-label="<?= htmlspecialchars(__('header.toggle_dark_light', 'Toggle Dark/Light Mode')) ?>"><span aria-hidden="true">🌙</span><span class="theme-btn-label"><?= htmlspecialchars(__('header.theme', 'Theme')) ?></span></button>
            <?php if ($isViewer): ?>
                <div class="dropdown">
                    <button class="btn btn-outline btn-sm dropdown-toggle" id="user-dropdown-toggle">
                        <span class="doc-badge badge-md" style="margin: 0; padding: 0.1rem 0.3rem;"><?= htmlspecialchars($currentUser['username'] ?? __('common.user', 'User')) ?></span> ▾
                    </button>
                    <div class="dropdown-menu">
                        <?php
                            $roleLabels = [
                                'admin'    => __('role.administrator', 'Administrator'),
                                'editor'   => __('role.editor', 'Editor'),
                                'reviewer' => __('role.reviewer', 'Reviewer'),
                                'creator'  => __('role.creator', 'Creator'),
                                'viewer'   => __('role.viewer', 'Viewer'),
                            ];
                            $roleBadges = [
                                'admin'    => __('role.admin_badge', 'admin'),
                                'editor'   => __('role.editor_badge', 'editor'),
                                'reviewer' => __('role.reviewer_badge', 'reviewer'),
                                'creator'  => __('role.creator_badge', 'creator'),
                                'viewer'   => __('role.viewer_badge', 'viewer'),
                            ];
                            $roleLabel = $roleLabels[$userRole] ?? __('role.viewer', 'Viewer');
                            $roleBadge = $roleBadges[$userRole] ?? __('role.viewer_badge', 'viewer');
                        ?>
                        <div class="dropdown-user-header">
                            <div class="dropdown-user-info">
                                <span class="dropdown-user-name"><?= htmlspecialchars($currentUser['username'] ?? __('common.user', 'User')) ?></span>
                                <span class="dropdown-user-role"><?= htmlspecialchars($roleLabel) ?></span>
                            </div>
                            <span class="doc-badge badge-md" style="margin: 0; padding: 0.1rem 0.4rem;"><?= htmlspecialchars($roleBadge) ?></span>
                        </div>
                        <div class="dropdown-header"><?= htmlspecialchars(__('menu.tools_utilities', 'Tools & Utilities')) ?></div>
                        <?php $extManager->renderHeaderUtilityButtons($isAdmin); ?>
                        <div class="dropdown-divider"></div>
                        <?php if (!empty($caps['canRestoreTrash'])): ?>
                            <div class="dropdown-header"><?= htmlspecialchars(__('menu.content_management', 'Content Management')) ?></div>
                            <button class="dropdown-item" id="btn-trash-bin">
                                <span class="dropdown-item-icon">🗑️</span>
                                <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.trash_bin', 'Trash Bin')) ?></span>
                            </button>
                            <div class="dropdown-divider"></div>
                        <?php endif; ?>
                        <?php if ($isAdmin): ?>
                            <div class="dropdown-header"><?= htmlspecialchars(__('menu.administration', 'Administration')) ?></div>
                            <button class="dropdown-item" id="btn-settings" data-theme="<?= htmlspecialchars($config['theme'] ?? 'theme-default.css') ?>">
                                <span class="dropdown-item-icon">⚙️</span>
                                <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.settings', 'Settings')) ?></span>
                            </button>
                            <button class="dropdown-item" id="btn-users">
                                <span class="dropdown-item-icon">👥</span>
                                <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.users', 'Users')) ?></span>
                            </button>
                            <button class="dropdown-item" id="btn-llm-keys">
                                <span class="dropdown-item-icon">🤖</span>
                                <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.llm_access', 'LLM & API Access')) ?></span>
                            </button>
                            <?php if (!$isSubwiki): ?>
                                <button class="dropdown-item" id="btn-subwikis">
                                    <span class="dropdown-item-icon">📚</span>
                                    <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.subwikis', 'Subwikis')) ?></span>
                                </button>
                                <button class="dropdown-item" id="btn-update-available" style="display: none; background-color: #f59e0b; color: #fff;">
                                    <span class="dropdown-item-icon">🎉</span>
                                    <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.update_available', 'Update Available!')) ?></span>
                                </button>
                            <?php endif; ?>
                            <div class="dropdown-divider"></div>
                        <?php endif; ?>
                        <button class="dropdown-item" id="btn-user-profile">
                            <span class="dropdown-item-icon">👤</span>
                            <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.account_security', 'Account & Security')) ?></span>
                        </button>
                        <div class="dropdown-divider"></div>
                        <button class="dropdown-item text-danger" id="btn-logout">
                            <span class="dropdown-item-icon">🚪</span>
                            <span class="dropdown-item-text"><?= htmlspecialchars(__('menu.logout', 'Logout')) ?></span>
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <button class="btn btn-outline btn-sm" id="btn-login" title="<?= htmlspecialchars(__('auth.login', 'Login')) ?>" aria-label="<?= htmlspecialchars(__('auth.login', 'Login')) ?>">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path><polyline points="10 17 15 12 10 7"></polyline><line x1="15" y1="12" x2="3" y2="12"></line></svg>
                    <span class="login-btn-label"><?= htmlspecialchars(__('auth.login', 'Login')) ?></span>
                </button>
            <?php endif; ?>
        </div>
    </header>
    <?php else: ?>
    <!-- Floating Minimal Share Bar -->
    <div class="share-floating-bar">
        <div class="share-bar-brand">
            <?php if ($brandLogoUrl !== ''): ?>
                <img src="<?= htmlspecialchars($brandLogoUrl) ?>" alt="Logo" style="max-height: 24px; border-radius: 3px;">
            <?php else: ?>
                ⚡ <?= htmlspecialchars($config['logoText'] ?? 'QWIKI') ?>
            <?php endif; ?>
            <span class="brand-separator" style="margin: 0 0.35rem; opacity: 0.6; font-size: 0.85rem;" aria-hidden="true">/</span>
            <span class="brand-subwiki-badge-share" style="font-weight: 600; font-size: 0.82rem; color: var(--text-secondary); display: inline-flex; align-items: center; gap: 0.25rem;">
                <span>📚</span>
                <span><?= htmlspecialchars($config['title'] ?? ($isSubwiki ? __('common.subwiki', 'Subwiki') : __('common.documentation', 'Documentation'))) ?></span>
            </span>
        </div>
        <div class="share-bar-title"><?= htmlspecialchars($activeChapter['title'] ?? ($shareError ? __('share.doc_share', 'Document Share') : __('common.document', 'Document'))) ?></div>
        <div class="share-bar-actions">
            <?php if (!$shareError && $activeChapter): ?>
            <div class="dropdown" id="share-social-dropdown">
                <button class="btn btn-outline btn-sm dropdown-toggle" id="btn-share-social" title="<?= htmlspecialchars(__('share.share_document', 'Share Document')) ?>">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>
                    <span><?= htmlspecialchars(__('share.share', 'Share')) ?></span>
                </button>
                <div class="dropdown-menu" id="share-social-menu" style="min-width: 175px;">
                    <a href="https://twitter.com/intent/tweet?url=<?= urlencode($canonicalUrl) ?>&text=<?= urlencode($activeChapter['title'] ?? '') ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item">
                        <?= htmlspecialchars(__('share.on_x', '𝕏 Share on X')) ?>
                    </a>
                    <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($canonicalUrl) ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item">
                        <?= htmlspecialchars(__('share.on_linkedin', '💼 Share on LinkedIn')) ?>
                    </a>
                    <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($canonicalUrl) ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item">
                        <?= htmlspecialchars(__('share.on_facebook', '📘 Share on Facebook')) ?>
                    </a>
                    <a href="https://api.whatsapp.com/send?text=<?= urlencode(($activeChapter['title'] ?? '') . ' ' . $canonicalUrl) ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item">
                        <?= htmlspecialchars(__('share.on_whatsapp', '💬 Share on WhatsApp')) ?>
                    </a>
                    <a href="https://t.me/share/url?url=<?= urlencode($canonicalUrl) ?>&text=<?= urlencode($activeChapter['title'] ?? '') ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item">
                        <?= htmlspecialchars(__('share.on_telegram', '✈️ Share on Telegram')) ?>
                    </a>
                    <button type="button" class="dropdown-item" id="btn-share-slack-bar" data-url="<?= htmlspecialchars($canonicalUrl) ?>" data-title="<?= htmlspecialchars($activeChapter['title'] ?? '') ?>">
                        <?= htmlspecialchars(__('share.on_slack', '#️⃣ Share on Slack')) ?>
                    </button>
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item" id="btn-copy-bar-share" data-url="<?= htmlspecialchars($canonicalUrl) ?>">
                        <?= htmlspecialchars(__('share.copy_link', '🔗 Copy Share Link')) ?>
                    </button>
                </div>
            </div>
            <?php endif; ?>
            <?php $extManager->renderToolbarUtilityWidgets($isAdmin, 'share'); ?>
            <button class="btn btn-outline btn-sm" id="theme-toggle" title="<?= htmlspecialchars(__('header.toggle_dark_light', 'Toggle Dark/Light Mode')) ?>">🌙</button>
            <button class="btn btn-outline btn-sm" id="btn-print-chapter" title="<?= htmlspecialchars(__('doc.print_pdf', 'Print or Download as PDF')) ?>">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
            </button>
            <?php if ($isViewer && $activeBook && $activeChapter): ?>
                <a href="<?= htmlspecialchars(urlencode($activeBook['id']) . '/' . urlencode($activeChapter['slug'])) ?>" class="btn btn-outline btn-sm" title="<?= htmlspecialchars(__('share.open_in_wiki', 'Open in Full Wiki')) ?>"><?= htmlspecialchars(__('share.open_in_wiki_btn', '↗ Open in Wiki')) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="app-container">
        <?php if (!$isShareMode): ?>
        <!-- Sidebar Navigation -->
        <aside class="app-sidebar" id="app-sidebar" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
            <div class="sidebar-resizer" id="sidebar-resizer" title="<?= htmlspecialchars(__('sidebar.resize_title', 'Drag right edge to resize sidebar')) ?>"></div>
            <div class="sidebar-search">
                <div class="sidebar-search-wrapper">
                    <input type="text" id="search-input" class="search-input" placeholder="<?= htmlspecialchars(__('sidebar.search_placeholder', 'Search documentation...')) ?>" autocomplete="off">
                    <button type="button" id="sidebar-search-clear" class="sidebar-search-clear" aria-label="<?= htmlspecialchars(__('sidebar.clear_search', 'Clear search')) ?>" title="<?= htmlspecialchars(__('sidebar.clear_search', 'Clear search')) ?>" style="display: none;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>
            </div>
            <?php if ($isSubwiki): ?>
            <div class="subwiki-parent-banner">
                <a href="<?= htmlspecialchars($config['parentUrl'] ?? '../') ?>">
                    <span>←</span>
                    <span><?= htmlspecialchars(__('nav.back_to_parent_short', 'Back to {title}', ['title' => $parentTitle])) ?></span>
                </a>
            </div>
            <?php endif; ?>
            <?php if (!$isWikiReadOnly && (!empty($caps['canEditContent']) || !empty($caps['canManageStructure']))): ?>
            <div class="sidebar-actions">
                <?php if (!empty($caps['canEditContent'])): ?>
                <button type="button" class="btn-sidebar-add-doc" id="btn-add-chapter" title="<?= htmlspecialchars(__('sidebar.new_doc_title', 'Create New Document')) ?>">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span><?= htmlspecialchars(__('sidebar.new_doc', 'New Document')) ?></span>
                </button>
                <?php endif; ?>
                <?php if (!empty($caps['canManageStructure'])): ?>
                <button type="button" class="btn-sidebar-add-cat" id="btn-add-book" title="<?= htmlspecialchars(__('sidebar.new_cat_title', 'Add New Category')) ?>">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path><line x1="12" y1="6" x2="12" y2="12"></line><line x1="9" y1="9" x2="15" y2="9"></line></svg>
                    <span style="font-size: 0.75rem; font-weight: 600;"><?= htmlspecialchars(__('sidebar.new_cat_short', '+ Cat')) ?></span>
                </button>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <nav class="sidebar-nav">
                <?php foreach ($allowedBooks as $book): ?>
                    <?php Navigation::renderSidebarNode($book, $book['id'] ?? '', $activePathIds, $activeChapter['slug'] ?? '', 0, $isAdmin, $isViewer, $showDocTypesOnlyToAdmin, $extManager, $canViewDrafts, $canViewArchived, $canManageStructure && !$isWikiReadOnly); ?>
                <?php endforeach; ?>
            </nav>
            <?php if ($showPoweredBy): ?>
            <div class="sidebar-footer">
                <a href="https://qwiki.wiki" target="_blank" rel="noopener noreferrer" class="qwiki-powered-badge" title="<?= htmlspecialchars(__('sidebar.powered_by_title', 'Powered by Qwiki (open-source wiki software — content is managed by this site\'s operators)')) ?>">
                    <span class="badge-icon">⚡</span>
                    <span class="badge-text"><?= __('common.powered_by_html', 'Powered by <strong>Qwiki</strong>') ?></span>
                    <svg class="badge-external-icon" viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                </a>
            </div>
            <?php endif; ?>
        </aside>
        <?php endif; ?>

        <!-- Main Content Area -->
        <main class="app-content">
            <?php if (!$isShareMode): ?>
            <div class="mobile-wiki-context-bar" id="mobile-wiki-context-bar"></div>
            <?php endif; ?>
            <?php if ($isWikiReadOnly && !$isShareMode): ?>
            <div class="wiki-readonly-banner" role="status" style="background: rgba(210, 153, 34, 0.14); border-bottom: 1px solid rgba(210, 153, 34, 0.4); color: var(--text-primary); padding: 0.6rem 1.25rem; font-size: 0.875rem; display: flex; align-items: center; gap: 0.5rem;">
                <span aria-hidden="true">🔒</span>
                <span><?= htmlspecialchars(__('governance.readonly_banner', 'This wiki is currently in read-only mode. Content can be viewed, but editing and changes are disabled.')) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($routeAction === 'reset_password'): ?>
                <div class="content-body" style="max-width: 480px; margin: 3rem auto; padding: 2.5rem; background: var(--bg-surface, #fff); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 4px 16px rgba(0,0,0,0.06);">
                    <div style="text-align: center; margin-bottom: 1.5rem;">
                        <div style="font-size: 2.75rem; margin-bottom: 0.5rem;">🔑</div>
                        <h2 style="margin: 0 0 0.5rem 0;"><?= htmlspecialchars(__('auth.reset_title', 'Reset Account Password')) ?></h2>
                        <?php if ($resetPasswordValidation && $resetPasswordValidation['valid']): ?>
                            <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0;"><?= __('auth.reset_subtitle_html', 'Set a new password for account <strong>{username}</strong>.', ['username' => htmlspecialchars($resetPasswordValidation['username'])]) ?></p>
                        <?php endif; ?>
                    </div>

                    <?php if ($resetPasswordValidation && $resetPasswordValidation['valid']): ?>
                        <form id="standalone-reset-password-form">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($resetPasswordToken) ?>">
                            <div class="form-group" style="margin-bottom: 1.25rem;">
                                <label class="form-label" for="reset-new-password"><?= htmlspecialchars(__('auth.new_password_min', 'New Password (min 4 characters)')) ?></label>
                                <input type="password" id="reset-new-password" name="newPassword" class="form-control" placeholder="<?= htmlspecialchars(__('auth.enter_new_password', 'Enter new password')) ?>" required autocomplete="new-password">
                            </div>
                            <div class="form-group" style="margin-bottom: 1.5rem;">
                                <label class="form-label" for="reset-confirm-password"><?= htmlspecialchars(__('auth.confirm_new_password', 'Confirm New Password')) ?></label>
                                <input type="password" id="reset-confirm-password" class="form-control" placeholder="<?= htmlspecialchars(__('auth.confirm_new_password_ph', 'Confirm new password')) ?>" required autocomplete="new-password">
                            </div>
                            <div id="reset-password-status" style="display: none; padding: 0.75rem 1rem; border-radius: 6px; font-size: 0.85rem; margin-bottom: 1rem;"></div>
                            <button type="submit" class="btn btn-primary" id="btn-submit-reset-password" style="width: 100%;"><?= htmlspecialchars(__('auth.save_new_password_login', 'Save New Password & Log In')) ?></button>
                        </form>
                    <?php else: ?>
                        <div style="padding: 1rem; background: rgba(239,68,68,0.1); border: 1px solid #ef4444; border-radius: 6px; color: #b91c1c; font-size: 0.9rem; text-align: center; margin-bottom: 1.5rem;">
                            <?= htmlspecialchars($resetPasswordValidation['error'] ?? __('auth.reset_link_invalid', 'This password reset link is invalid or has expired.')) ?>
                        </div>
                        <div style="text-align: center;">
                            <a href="<?= htmlspecialchars($baseUrl) ?>" class="btn btn-primary"><?= htmlspecialchars(__('common.return_home', 'Return to Homepage')) ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($routeAction === 'verify_email'): ?>
                <div class="content-body" style="max-width: 480px; margin: 3rem auto; padding: 2.5rem; text-align: center; background: var(--bg-surface, #fff); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 4px 16px rgba(0,0,0,0.06);">
                    <?php if ($emailVerificationResult && $emailVerificationResult['success']): ?>
                        <div style="font-size: 3rem; margin-bottom: 0.75rem;">✅</div>
                        <h2 style="margin: 0 0 0.75rem 0;"><?= htmlspecialchars(__('auth.email_verified_title', 'Email Verified!')) ?></h2>
                        <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.75rem;">
                            <?= __('auth.email_verified_subtitle_html', 'Your email address <strong>{email}</strong> has been verified successfully.', ['email' => htmlspecialchars($emailVerificationResult['email'])]) ?>
                        </p>
                    <?php else: ?>
                        <div style="font-size: 3rem; margin-bottom: 0.75rem;">⚠️</div>
                        <h2 style="margin: 0 0 0.75rem 0;"><?= htmlspecialchars(__('auth.verification_failed_title', 'Verification Failed')) ?></h2>
                        <p style="color: #ef4444; font-size: 0.9rem; margin-bottom: 1.75rem;">
                            <?= htmlspecialchars($emailVerificationResult['error'] ?? __('auth.verify_link_invalid', 'This email verification link is invalid or has expired.')) ?>
                        </p>
                    <?php endif; ?>
                    <a href="<?= htmlspecialchars($baseUrl) ?>" class="btn btn-primary"><?= htmlspecialchars(__('common.continue_to_docs', 'Continue to Documentation')) ?></a>
                </div>
            <?php elseif ($shareError === 'not_found'): ?>
                <div class="content-body" style="text-align: center; padding: 4rem 1.5rem;">
                    <div style="font-size: 3.5rem; margin-bottom: 1rem;">🔍</div>
                    <h2><?= htmlspecialchars(__('error.doc_not_found', 'Document Not Found')) ?></h2>
                    <p style="color: var(--text-muted); max-width: 460px; margin: 0 auto 2rem;"><?= htmlspecialchars(__('share.not_found_desc', 'The shared document could not be found or the link has expired.')) ?></p>
                    <a href="<?= htmlspecialchars($baseUrl) ?>" class="btn btn-primary"><?= htmlspecialchars(__('common.return_to_docs', 'Return to Documentation')) ?></a>
                </div>
            <?php elseif ($shareError === 'restricted'): ?>
                <div class="content-body" style="text-align: center; padding: 4rem 1.5rem;">
                    <div style="font-size: 3.5rem; margin-bottom: 1rem;">🔒</div>
                    <h2><?= htmlspecialchars(__('share.public_disabled_title', 'Public Sharing Disabled')) ?></h2>
                    <p style="color: var(--text-muted); max-width: 480px; margin: 0 auto 2rem;"><?= htmlspecialchars(__('share.public_disabled_desc', 'The administrator has disabled public sharing for this document. If you have an authorized account, please log in to access this documentation.')) ?></p>
                    <button class="btn btn-primary" onclick="document.getElementById('login-modal').classList.add('open')"><?= htmlspecialchars(__('auth.log_in', 'Log In')) ?></button>
                </div>
            <?php elseif ($activeChapter || !empty($isAccessRestricted)): ?>
                <?php if (!$isShareMode): ?>
                <div class="content-header" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
                    <div class="content-header-left" style="display: flex; align-items: center; gap: 0.6rem; min-width: 0;">
                        <button type="button" class="btn btn-outline btn-sm sidebar-collapse-btn" id="btn-toggle-left-sidebar" title="<?= htmlspecialchars(__('doc.toggle_sidebar_title', 'Toggle Navigation Sidebar ([)')) ?>" aria-label="<?= htmlspecialchars(__('doc.toggle_sidebar_aria', 'Toggle Navigation Sidebar')) ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="9" y1="3" x2="9" y2="21"></line>
                            </svg>
                        </button>
                        <div class="breadcrumbs">
                        <?php if (!empty($isAccessRestricted)): ?>
                            <span><?= htmlspecialchars(__('access.restricted_title', 'Access Restricted')) ?></span>
                        <?php else: ?>
                            <?php foreach ($breadcrumbsTrail as $index => $crumb): ?>
                                <?php if ($index > 0): ?><span>/</span><?php endif; ?>
                                <?php 
                                $crumbUrl = urlencode($activeBook['id'] ?? '');
                                if (($crumb['id'] ?? '') !== ($activeBook['id'] ?? '')) {
                                    $crumbUrl .= '/' . urlencode($crumb['id'] ?? '');
                                }
                                ?>
                                <a href="<?= $crumbUrl ?>"><?= htmlspecialchars($crumb['title'] ?? '') ?></a>
                            <?php endforeach; ?>
                            <?php if ($activeChapter): ?>
                                <span>/</span>
                                <span><?= htmlspecialchars($activeChapter['title'] ?? '') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($activeChapter): ?>
                    <div class="content-actions">
                        <div id="read-actions" style="display: flex; gap: 0.75rem; align-items: center;">
                            <?php if ($prevDoc || $nextDoc): ?>
                                <div class="header-chapter-nav" role="group" aria-label="<?= htmlspecialchars(__('doc.chapter_nav_aria', 'Chapter Navigation')) ?>">
                                    <?php if ($prevDoc): ?>
                                        <a href="<?= htmlspecialchars($prevDoc['url']) ?>" class="btn btn-outline btn-sm" title="<?= htmlspecialchars(__('doc.prev_chapter_title', 'Previous Chapter: {title}', ['title' => $prevDoc['title']])) ?>" aria-label="<?= htmlspecialchars(__('doc.prev_chapter_title', 'Previous Chapter: {title}', ['title' => $prevDoc['title']])) ?>">
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                        </a>
                                    <?php else: ?>
                                        <span class="btn btn-outline btn-sm disabled" aria-disabled="true" title="<?= htmlspecialchars(__('doc.no_prev_chapter', 'No previous chapter')) ?>" style="opacity: 0.4; pointer-events: none;">
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($nextDoc): ?>
                                        <a href="<?= htmlspecialchars($nextDoc['url']) ?>" class="btn btn-outline btn-sm" title="<?= htmlspecialchars(__('doc.next_chapter_title', 'Next Chapter: {title}', ['title' => $nextDoc['title']])) ?>" aria-label="<?= htmlspecialchars(__('doc.next_chapter_title', 'Next Chapter: {title}', ['title' => $nextDoc['title']])) ?>">
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                        </a>
                                    <?php else: ?>
                                        <span class="btn btn-outline btn-sm disabled" aria-disabled="true" title="<?= htmlspecialchars(__('doc.no_next_chapter', 'No next chapter')) ?>" style="opacity: 0.4; pointer-events: none;">
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (($activeChapter['type'] ?? '') === 'gdoc' && !empty($activeChapter['editUrl'])): ?>
                                <a href="<?= htmlspecialchars($activeChapter['editUrl']) ?>" target="_blank" class="btn btn-outline btn-sm" title="<?= htmlspecialchars(__('doc.edit_gdoc', 'Edit Google Doc')) ?>">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2-2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                                </a>
                            <?php endif; ?>
                            
                            <button class="btn btn-outline btn-sm" id="btn-print-chapter" title="<?= htmlspecialchars(__('doc.print_pdf', 'Print or Download as PDF')) ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                            </button>
                            <?php
                            $chapterShareKey = $activeChapter['shareKey'] ?? '';
                            $chapterShareUrl = !empty($chapterShareKey) ? ($baseUrl . '?share=' . urlencode($chapterShareKey)) : '';
                            ?>
                            <button class="btn btn-outline btn-sm" id="btn-share-chapter" title="<?= htmlspecialchars(__('share.share', 'Share')) ?>"
                                    data-slug="<?= htmlspecialchars($activeChapter['slug'] ?? '') ?>"
                                    data-title="<?= htmlspecialchars($activeChapter['title'] ?? '') ?>"
                                    data-share-key="<?= htmlspecialchars($chapterShareKey) ?>"
                                    data-share-url="<?= htmlspecialchars($chapterShareUrl) ?>"
                                    data-public-shareable="<?= (!isset($activeChapter['publicShareable']) || !empty($activeChapter['publicShareable'])) ? '1' : '0' ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>
                            </button>

                            <?php if ($isPageReadOnly): ?>
                                <span class="badge badge-secondary" title="<?= $isWikiReadOnly ? htmlspecialchars(__('governance.readonly_badge_title', 'This wiki is currently locked in read-only mode')) : htmlspecialchars(__('doc.protected_title', 'This document is protected against modifications')) ?>" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.35rem 0.65rem; font-size: 0.8rem; border-radius: 4px; opacity: 0.85;">
                                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    <?= $isWikiReadOnly ? htmlspecialchars(__('governance.readonly_badge', 'Read-Only Mode')) : (Config::isDemoMode() ? htmlspecialchars(__('doc.protected_demo_badge', 'Protected Demo Page')) : htmlspecialchars(__('doc.protected_badge', 'Protected Document'))) ?>
                                </span>
                            <?php endif; ?>

                            <?php if (!empty($caps['canEditContent'])): ?>
                                <?php if (!$isPageReadOnly && ($activeChapter['type'] ?? 'markdown') === 'markdown'): ?>
                                    <button class="btn btn-primary btn-sm" id="btn-edit-markdown" title="<?= htmlspecialchars(__('doc.edit_content', 'Edit Content')) ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                    </button>
                                <?php endif; ?>
                                <?php if (!$isWikiReadOnly && (!Config::isDemoMode() || !$isPageReadOnly)): ?>
                                    <button class="btn btn-outline btn-sm" id="btn-edit-chapter-meta" title="<?= htmlspecialchars(__('doc.edit_details', 'Edit Details')) ?>"
                                            data-title="<?= htmlspecialchars($activeChapter['title']) ?>"
                                            data-slug="<?= htmlspecialchars($activeChapter['slug']) ?>"
                                            data-type="<?= htmlspecialchars($activeChapter['type'] ?? 'markdown') ?>"
                                            data-url="<?= htmlspecialchars($activeChapter['url'] ?? '') ?>"
                                            data-edit-url="<?= htmlspecialchars($activeChapter['editUrl'] ?? '') ?>"
                                            data-file="<?= htmlspecialchars($activeChapter['file'] ?? '') ?>"
                                            data-theme="<?= htmlspecialchars($activeChapter['theme'] ?? '') ?>"
                                            data-og-title="<?= htmlspecialchars($activeChapter['ogTitle'] ?? '') ?>"
                                            data-description="<?= htmlspecialchars($activeChapter['description'] ?? '') ?>"
                                            data-image="<?= htmlspecialchars($activeChapter['image'] ?? '') ?>"
                                            data-public-shareable="<?= (!isset($activeChapter['publicShareable']) || !empty($activeChapter['publicShareable'])) ? '1' : '0' ?>"
                                            data-allow-comments="<?= isset($activeChapter['allowComments']) ? ($activeChapter['allowComments'] ? 'enabled' : 'disabled') : 'inherit' ?>"
                                            data-allow-talk="<?= isset($activeChapter['allowTalk']) ? ($activeChapter['allowTalk'] ? 'enabled' : 'disabled') : 'inherit' ?>"
                                            data-share-key="<?= htmlspecialchars($activeChapter['shareKey'] ?? '') ?>"
                                            data-status="<?= htmlspecialchars($activeChapter['status'] ?? 'published') ?>"
                                            data-book-id="<?= htmlspecialchars($currentCategoryId) ?>"
                                            data-category-id="<?= htmlspecialchars($currentCategoryId) ?>"
                                            data-doc-readonly="<?= (!empty($activeChapter['readOnly']) || (isset($activeChapter['editable']) && $activeChapter['editable'] === false) || !empty($activeChapter['locked'])) ? '1' : '0' ?>"
                                            data-doc-protected="<?= $isPageReadOnly ? '1' : '0' ?>"
                                            data-parent-locked="<?= (!empty($activeChapter['slug']) && Config::isChapterAncestorProtected($activeChapter['slug'], $config['books'] ?? [])) ? '1' : '0' ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                    </button>
                                <?php endif; ?>
                                <?php if (!$isPageReadOnly && in_array($activeChapter['type'] ?? 'markdown', ['markdown', 'pdf'])): ?>
                                    <button class="btn btn-outline btn-sm" id="btn-replace-document" title="<?= htmlspecialchars(__('doc.replace_content', 'Replace Document Content')) ?>"
                                            data-slug="<?= htmlspecialchars($activeChapter['slug']) ?>"
                                            data-title="<?= htmlspecialchars($activeChapter['title']) ?>"
                                            data-type="<?= htmlspecialchars($activeChapter['type'] ?? 'markdown') ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                                    </button>
                                <?php endif; ?>
                                <?php if ($extManager->isExtensionEnabled('revisions') && in_array($activeChapter['type'] ?? 'markdown', ['markdown', 'html', 'pdf', 'form'])): ?>
                                    <button type="button" class="btn btn-outline btn-sm" id="btn-chapter-revisions" title="<?= htmlspecialchars(__('doc.revision_history', 'Revision History')) ?>" aria-label="<?= htmlspecialchars(__('doc.revision_history', 'Revision History')) ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path><path d="M12 7v5l4 2"></path></svg>
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php $extManager->renderChapterHeaderUtilityButtons($isAdmin); ?>
                            <?php if (!empty($caps['canDeleteContent']) && !$isPageReadOnly): ?>
                                <button class="btn btn-outline btn-sm btn-danger-text" id="btn-delete-chapter" title="<?= htmlspecialchars(__('doc.delete_document', 'Delete Document')) ?>" data-book="<?= htmlspecialchars($activeBook['id'] ?? '') ?>" data-slug="<?= htmlspecialchars($activeChapter['slug']) ?>">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                                </button>
                            <?php endif; ?>
                            <?php if (!$isWikiReadOnly && !empty($caps['canUsePostbox'])): ?>
                                <button class="btn btn-outline btn-sm" id="btn-send-to-postbox" title="<?= htmlspecialchars(__('doc.send_to_postbox', 'Send to Postbox...')) ?>" data-book="<?= htmlspecialchars($activeBook['id'] ?? '') ?>" data-slug="<?= htmlspecialchars($activeChapter['slug']) ?>">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                                </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline btn-sm toc-collapse-btn" id="btn-toggle-right-toc" title="<?= htmlspecialchars(__('doc.toggle_toc_title', 'Toggle Table of Contents (])')) ?>" aria-label="<?= htmlspecialchars(__('doc.toggle_toc_aria', 'Toggle Table of Contents')) ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="15" y1="3" x2="15" y2="21"></line>
                                </svg>
                            </button>
                        </div>
                        <?php if (!empty($caps['canEditContent']) && !$isPageReadOnly && ($activeChapter['type'] ?? 'markdown') === 'markdown'): ?>
                        <div id="edit-actions" style="display: none; gap: 0.75rem; align-items: center;">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-editor-fullscreen" title="<?= htmlspecialchars(__('editor.fullscreen', 'Toggle Fullscreen (F11)')) ?>" aria-pressed="false">
                                <svg class="icon-expand" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 4px; vertical-align: text-bottom;"><polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>
                                <svg class="icon-compress" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none; margin-right: 4px; vertical-align: text-bottom;"><polyline points="4 14 10 14 10 20"></polyline><polyline points="20 10 14 10 14 4"></polyline><line x1="14" y1="10" x2="21" y2="3"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>
                                <span class="fullscreen-btn-label"><?= htmlspecialchars(__('editor.fullscreen_label', 'Fullscreen')) ?></span>
                            </button>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-editor-gallery" title="<?= htmlspecialchars(__('editor.gallery_title', 'Browse and select images from gallery')) ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 4px; vertical-align: text-bottom;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                <?= htmlspecialchars(__('editor.image_gallery', 'Image Gallery')) ?>
                            </button>
                            <button class="btn btn-outline btn-sm" id="btn-cancel-edit"><?= htmlspecialchars(__('common.cancel', 'Cancel')) ?></button>
                            <button class="btn btn-primary btn-sm" id="btn-save-inline-markdown" data-file="<?= htmlspecialchars($activeChapter['file'] ?? '') ?>"><?= htmlspecialchars(__('editor.save_changes', 'Save Changes')) ?></button>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($caps['canEditContent']) && !$isShareMode && !$isPageReadOnly && ($activeChapter['type'] ?? 'markdown') === 'markdown'): ?>
                    <textarea id="raw-markdown-data" style="display: none;"><?= htmlspecialchars($rawMarkdownContent) ?></textarea>
                    <div id="inline-editor-container" translate="no" lang="<?= htmlspecialchars($activeLang) ?>" style="display: none; margin-top: 1rem; width: 100%;"></div>
                <?php endif; ?>
                <div class="content-body" id="content-body"<?php if ($canViewContent && empty($isAccessRestricted)): ?> lang="<?= htmlspecialchars($contentLang) ?>" translate="yes"<?php endif; ?><?php if ($activeChapter && $canViewContent && empty($isAccessRestricted) && !$isShareMode): ?> data-slug="<?= htmlspecialchars($activeChapter['slug'] ?? '') ?>" data-book="<?= htmlspecialchars($currentCategoryId ?? '') ?>"<?php endif; ?>>
                    <?php if (!empty($isAccessRestricted)): ?>
                        <div translate="no" lang="<?= htmlspecialchars($activeLang) ?>" style="text-align: center; padding: 4rem 2rem;">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">🔒</div>
                            <h2><?= htmlspecialchars(__('access.restricted_title', 'Access Restricted')) ?></h2>
                            <p style="color: var(--text-muted); margin-bottom: 2rem;"><?= htmlspecialchars(__('access.restricted_desc', 'Authentication is required to view this document.')) ?></p>
                            <button class="btn btn-primary" onclick="document.getElementById('login-modal').classList.add('open')"><?= htmlspecialchars(__('auth.log_in_access', 'Log In to Access')) ?></button>
                        </div>
                    <?php elseif ($canViewContent): ?>
                        <?= $renderedContent ?>
                    <?php else: ?>
                        <div translate="no" lang="<?= htmlspecialchars($activeLang) ?>" style="text-align: center; padding: 4rem 2rem;">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">🔒</div>
                            <h2><?= htmlspecialchars(__('auth.private_portal_title', 'Private Documentation Portal')) ?></h2>
                            <p style="color: var(--text-muted); margin-bottom: 2rem;"><?= htmlspecialchars(__('auth.portal_content_desc', 'Authentication is required to view documentation content.')) ?></p>
                            <button class="btn btn-primary" onclick="document.getElementById('login-modal').classList.add('open')"><?= htmlspecialchars(__('auth.log_in_access', 'Log In to Access')) ?></button>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (!$isShareMode && empty($isAccessRestricted) && ($prevDoc || $nextDoc)): ?>
                <nav class="chapter-pager" translate="no" lang="<?= htmlspecialchars($activeLang) ?>" aria-label="<?= htmlspecialchars(__('doc.chapter_nav_aria', 'Chapter Navigation')) ?>">
                    <?php if ($prevDoc): ?>
                        <a href="<?= htmlspecialchars($prevDoc['url']) ?>" class="chapter-pager-card chapter-pager-prev">
                            <span class="chapter-pager-label"><?= htmlspecialchars(__('doc.prev_chapter_pager', '« Previous Chapter')) ?></span>
                            <span class="chapter-pager-title"><?= htmlspecialchars($prevDoc['title']) ?></span>
                        </a>
                    <?php else: ?>
                        <div class="chapter-pager-spacer"></div>
                    <?php endif; ?>
                    <?php if ($nextDoc): ?>
                        <a href="<?= htmlspecialchars($nextDoc['url']) ?>" class="chapter-pager-card chapter-pager-next">
                            <span class="chapter-pager-label"><?= htmlspecialchars(__('doc.next_chapter_pager', 'Next Chapter »')) ?></span>
                            <span class="chapter-pager-title"><?= htmlspecialchars($nextDoc['title']) ?></span>
                        </a>
                    <?php else: ?>
                        <div class="chapter-pager-spacer"></div>
                    <?php endif; ?>
                </nav>
                <?php endif; ?>
            <?php elseif (!empty($isDocumentNotFound)): ?>
                <div class="content-body" style="text-align: center; padding: 4rem 1.5rem;">
                    <div style="font-size: 3.5rem; margin-bottom: 1rem;">🔍</div>
                    <h2><?= htmlspecialchars(__('error.doc_not_found', 'Document Not Found')) ?></h2>
                    <p style="color: var(--text-muted); max-width: 460px; margin: 0 auto 2rem;"><?= htmlspecialchars(__('error.doc_not_found_desc', 'The requested document does not exist or is not published for public viewing.')) ?></p>
                    <a href="<?= htmlspecialchars($baseUrl) ?>" class="btn btn-primary"><?= htmlspecialchars(__('common.return_to_docs', 'Return to Documentation')) ?></a>
                </div>
            <?php else: ?>
                <div class="content-body">
                    <h1><?= htmlspecialchars(__('doc.none_selected_title', 'No Document Selected')) ?></h1>
                    <p><?= htmlspecialchars(__('doc.none_selected_desc', 'Select a category or document from the sidebar to view content.')) ?></p>
                </div>
            <?php endif; ?>
            <?php
            $currentPageUrl = $protocol . $domainName . ($_SERVER['REQUEST_URI'] ?? '');
            $currentPageTitle = $activeChapter['title'] ?? '';
            $wikiTitleStr = (string)($config['title'] ?? 'Qwiki');
            $reportHref = Governance::buildReportHref($governanceNotice['abuseContact'], $currentPageUrl, $currentPageTitle, $wikiTitleStr);
            $parentReportHref = $governanceNotice['parentAbuseContact'] !== ''
                ? Governance::buildReportHref($governanceNotice['parentAbuseContact'], $currentPageUrl, $currentPageTitle, $wikiTitleStr)
                : '';
            $showPageAttr = !empty($config['governance']['showPageAttribution']) && !empty($activeChapter) && empty($isAccessRestricted);
            $attrAuthor = trim((string)($activeChapter['updatedBy'] ?? ''));
            $attrTime = trim((string)($activeChapter['updatedAt'] ?? ''));
            if ($showPageAttr && $attrTime === '' && !empty($activeChapter['file'])) {
                $resolvedAttrPath = Config::safePath($baseDir, $activeChapter['file']);
                if ($resolvedAttrPath && file_exists($resolvedAttrPath)) {
                    $attrTime = date('Y-m-d', filemtime($resolvedAttrPath));
                }
            }
            ?>
            <footer class="content-responsibility-footer" aria-label="<?= htmlspecialchars(__('governance.footer_aria', 'Content Responsibility Notice')) ?>">
                <?php if ($showPageAttr && ($attrAuthor !== '' || $attrTime !== '')): ?>
                    <div class="content-page-attribution">
                        <?php if ($attrAuthor !== '' && $attrTime !== ''): ?>
                            <?= htmlspecialchars(__('governance.last_updated_by_on', 'Last updated by {author} on {date}', ['author' => $attrAuthor, 'date' => $attrTime])) ?>
                        <?php elseif ($attrAuthor !== ''): ?>
                            <?= htmlspecialchars(__('governance.last_updated_by', 'Last updated by {author}', ['author' => $attrAuthor])) ?>
                        <?php else: ?>
                            <?= htmlspecialchars(__('governance.last_updated_on', 'Last updated on {date}', ['date' => $attrTime])) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="content-responsibility-row">
                    <span class="content-responsibility-badge<?= $governanceNotice['isIndependent'] ? ' is-independent' : '' ?>">
                        <?= htmlspecialchars($governanceNotice['badge']) ?>
                    </span>
                    <span class="content-responsibility-text"><?= htmlspecialchars($governanceNotice['text']) ?></span>
                    <?php if ($reportHref !== ''): ?>
                        <a href="<?= htmlspecialchars($reportHref) ?>" class="content-responsibility-report"<?= strpos($reportHref, 'http') === 0 ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?= htmlspecialchars(__('governance.report_content', 'Report content')) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($parentReportHref !== ''): ?>
                        <a href="<?= htmlspecialchars($parentReportHref) ?>" class="content-responsibility-report"<?= strpos($parentReportHref, 'http') === 0 ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?= htmlspecialchars(__('governance.report_to_domain', 'Report to domain admin')) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </footer>
        </main>

        <?php if (!$isShareMode && !$shareError && empty($isAccessRestricted)): ?>
        <!-- Table of Contents Sidebar -->
        <aside class="app-toc" id="app-toc" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
            <div class="toc-header"><?= htmlspecialchars(__('toc.header', 'Table of Contents')) ?></div>
            <div class="toc-content" id="toc-content"></div>
        </aside>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php
    $templatesDir = is_dir(__DIR__ . '/templates') ? (__DIR__ . '/templates') : (dirname(__DIR__) . '/templates');
    ?>

    <div class="qwiki-ui-modals" translate="no" lang="<?= htmlspecialchars($activeLang) ?>">
    <?php if (!$canViewContent): ?>
        <?php require $templatesDir . '/modals/forgot_password.php'; ?>
    <?php else: ?>
        <?php if (!$isAdmin && !$isViewer): ?>
            <?php require $templatesDir . '/modals/login.php'; ?>
            <?php require $templatesDir . '/modals/forgot_password.php'; ?>
        <?php endif; ?>

        <?php require $templatesDir . '/modals/share.php'; ?>

        <?php if ($isAdmin): ?>
            <?php require $templatesDir . '/modals/users.php'; ?>
            <?php require $templatesDir . '/modals/llm_keys.php'; ?>
            <?php require $templatesDir . '/modals/settings.php'; ?>
            <?php if (!$isSubwiki): ?>
                <?php require $templatesDir . '/modals/subwikis.php'; ?>
            <?php endif; ?>
            <?php require $templatesDir . '/modals/theme_editor.php'; ?>
            <?php require $templatesDir . '/modals/update_available.php'; ?>
        <?php endif; ?>

        <?php if (!empty($caps['canManageStructure'])): ?>
            <?php require $templatesDir . '/modals/create_category.php'; ?>
            <?php require $templatesDir . '/modals/edit_category.php'; ?>
            <?php require $templatesDir . '/modals/delete_category_confirm.php'; ?>
            <?php require $templatesDir . '/modals/edit_link.php'; ?>
        <?php endif; ?>

        <?php if (!empty($caps['canRestoreTrash'])): ?>
            <?php require $templatesDir . '/modals/trash.php'; ?>
        <?php endif; ?>

        <?php if (!empty($caps['canEditContent'])): ?>
            <?php require $templatesDir . '/modals/create_chapter.php'; ?>
            <?php if ($activeChapter): ?>
                <?php require $templatesDir . '/modals/edit_chapter.php'; ?>
                <?php require $templatesDir . '/modals/replace_document.php'; ?>
            <?php endif; ?>
            <?php require $templatesDir . '/modals/upload_conflict.php'; ?>
            <?php if ($currentUser && !Governance::hasAcceptedTerms($currentUser, $config)): ?>
                <?php require $templatesDir . '/modals/editor_terms.php'; ?>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($isAdmin || $isViewer): ?>
            <?php require $templatesDir . '/modals/user_profile.php'; ?>
        <?php endif; ?>
        <!-- Utility Modals Injected by Extensions -->
        <?php $extManager->renderUtilityModals($isAdmin); ?>
    <?php endif; ?>
    </div>

    <script src="https://uicdn.toast.com/editor/latest/toastui-editor-all.min.js"></script>
    <script>
        window.__mermaidReady = new Promise(function (resolve) {
            window.__mermaidReadyResolve = resolve;
        });
    </script>
    <script type="module" onerror="window.__mermaidReadyResolve && window.__mermaidReadyResolve(null)">
        Promise.all([
            import('https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.esm.min.mjs'),
            import('https://cdn.jsdelivr.net/npm/@mermaid-js/layout-elk@0/dist/mermaid-layout-elk.esm.min.mjs')
        ]).then(function (mods) {
            const mermaid = mods[0].default;
            const elkLayouts = mods[1].default;
            mermaid.registerLayoutLoaders(elkLayouts);
            window.mermaid = mermaid;
            window.__mermaidReadyResolve(mermaid);
        }).catch(function (err) {
            console.warn('Mermaid/ELK load failed:', err);
            window.__mermaidReadyResolve(null);
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/soft-lock.js?v=<?= @filemtime(__DIR__ . '/assets/js/soft-lock.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/qrcode.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/qrcode.min.js') ?: time() ?>"></script>
    <script>
        window.QWIKI_CAPS = <?= json_encode($caps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        window.QWIKI_ROLE = <?= json_encode($userRole, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        window.QWIKI_I18N_CONFIG = <?= json_encode([
            'enabled' => $i18nEnabled,
            'lang' => $activeLang,
            'tuiLocale' => Translator::getToastUiLocale(),
            'available' => array_values($availableLangCodes),
            'strings' => Translator::getJsDictionary(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/core/theme.js?v=<?= @filemtime(__DIR__ . '/assets/js/core/theme.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/core/i18n.js?v=<?= @filemtime(__DIR__ . '/assets/js/core/i18n.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/core/sidebar.js?v=<?= @filemtime(__DIR__ . '/assets/js/core/sidebar.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/core/search.js?v=<?= @filemtime(__DIR__ . '/assets/js/core/search.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/core/modals.js?v=<?= @filemtime(__DIR__ . '/assets/js/core/modals.js') ?: time() ?>"></script>
    <script src="<?= htmlspecialchars($assetsUrl) ?>/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?: time() ?>"></script>

    <!-- Extension Scripts -->
    <?php foreach ($extensionAssets['scripts'] as $scriptFile): ?>
        <script src="<?= htmlspecialchars($scriptFile) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
