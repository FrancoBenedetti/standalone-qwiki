<?php
namespace Qwiki\Core;

require_once __DIR__ . '/QwikiParsedown.php';
require_once __DIR__ . '/MetadataManager.php';
require_once __DIR__ . '/Translator.php';
require_once __DIR__ . '/Navigation.php';
require_once __DIR__ . '/DocumentService.php';
require_once __DIR__ . '/AuditLogger.php';
require_once __DIR__ . '/Mailer.php';

class ExtensionManager {
    private static $instance = null;
    private $extensionsDir = null;
    private $webExtensionsDir = 'assets/extensions';
    private $pageTypes = [];
    private $utilities = [];
    private $discovered = false;

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        $baseDir = Config::getBaseDir();
        $this->extensionsDir = $baseDir . '/assets/extensions';
        if (!is_dir($this->extensionsDir)) {
            $sharedExtensions = dirname(__DIR__, 2) . '/assets/extensions';
            if (is_dir($sharedExtensions)) {
                $this->extensionsDir = $sharedExtensions;
            }
        }
        $assetsUrl = defined('QWIKI_ASSETS_URL') ? rtrim(QWIKI_ASSETS_URL, '/') : 'assets';
        $this->webExtensionsDir = $assetsUrl . '/extensions';
    }

    public function discover() {
        if ($this->discovered) {
            return;
        }

        if (!is_dir($this->extensionsDir)) {
            @mkdir($this->extensionsDir, 0755, true);
        }

        $dirs = glob($this->extensionsDir . '/*', GLOB_ONLYDIR);
        if ($dirs) {
            foreach ($dirs as $dir) {
                $manifestFile = $dir . '/manifest.json';
                if (file_exists($manifestFile)) {
                    $manifest = json_decode(file_get_contents($manifestFile), true);
                    if (is_array($manifest)) {
                        $this->registerExtension($dir, $manifest);
                    }
                }
            }
        }

        $this->discovered = true;
    }

    private function registerExtension($dir, array $manifest) {
        $id = $manifest['id'] ?? basename($dir);
        $type = $manifest['type'] ?? 'page_type';
        $folderName = basename($dir);
        $webPath = $this->webExtensionsDir . '/' . $folderName;

        $manifest['base_dir'] = $dir;
        $manifest['web_path'] = $webPath;

        if ($type === 'page_type') {
            $this->pageTypes[$id] = $manifest;
        } elseif ($type === 'utility') {
            $this->utilities[$id] = $manifest;
        }
    }

    public function isExtensionEnabled(string $id): bool {
        $this->discover();
        $config = Config::load();
        $ext = $this->pageTypes[$id] ?? $this->utilities[$id] ?? null;

        if (!empty($ext['requiresSiteApiKey']) && !Config::hasSiteGeminiApiKey($config)) {
            return false;
        }

        $extensions = $config['extensions'] ?? [];
        if (array_key_exists($id, $extensions)) {
            return !empty($extensions[$id]);
        }
        if (is_array($ext) && array_key_exists('defaultEnabled', $ext)) {
            return !empty($ext['defaultEnabled']);
        }
        return true;
    }

    public function getAllExtensions(): array {
        $this->discover();
        $config = Config::load();
        $hasSiteKey = Config::hasSiteGeminiApiKey($config);
        $all = [];
        foreach ($this->pageTypes as $id => $ext) {
            $ext['enabled'] = $this->isExtensionEnabled($id);
            $ext['keySatisfied'] = empty($ext['requiresSiteApiKey']) || $hasSiteKey;
            $ext['category'] = 'page_type';
            $all[$id] = $ext;
        }
        foreach ($this->utilities as $id => $ext) {
            $ext['enabled'] = $this->isExtensionEnabled($id);
            $ext['keySatisfied'] = empty($ext['requiresSiteApiKey']) || $hasSiteKey;
            $ext['category'] = 'utility';
            $all[$id] = $ext;
        }
        return $all;
    }

    public function getEnabledPageTypes(): array {
        $this->discover();
        $enabled = [];
        foreach ($this->pageTypes as $id => $ext) {
            if ($this->isExtensionEnabled($id)) {
                $enabled[$id] = $ext;
            }
        }
        return $enabled;
    }

    public function getEnabledUtilities(): array {
        $this->discover();
        $enabled = [];
        foreach ($this->utilities as $id => $ext) {
            if ($this->isExtensionEnabled($id)) {
                $enabled[$id] = $ext;
            }
        }
        return $enabled;
    }

    public function getPageTypes() {
        $this->discover();
        return $this->pageTypes;
    }

    public function getPageType($id) {
        $this->discover();
        return $this->pageTypes[$id] ?? null;
    }

    public function getUtilities() {
        $this->discover();
        return $this->utilities;
    }

    public function getUtility($id) {
        $this->discover();
        return $this->utilities[$id] ?? null;
    }

    public function renderBadge($docType) {
        $this->discover();
        $type = strtolower($docType);
        if (isset($this->pageTypes[$type])) {
            $badge = $this->pageTypes[$type]['badge'] ?? null;
            if (is_array($badge)) {
                if (!empty($badge['svg'])) {
                    return $badge['svg'];
                }
                if (!empty($badge['label'])) {
                    return htmlspecialchars($badge['label']);
                }
            } elseif (is_string($badge)) {
                return htmlspecialchars($badge);
            }
        }
        return null;
    }

    public function renderPage($activeChapter, $activeBook, $config) {
        $this->discover();
        if (!$activeChapter) {
            return '';
        }

        $type = strtolower($activeChapter['type'] ?? 'markdown');
        $baseDir = Config::getBaseDir();

        // 1. Built-in: Markdown
        if ($type === 'markdown' || $type === 'md') {
            $filePath = $baseDir . '/' . ($activeChapter['file'] ?? '');
            if (file_exists($filePath)) {
                $rawMarkdown = file_get_contents($filePath);
                $frontmatterMode = $config['frontmatter'] ?? 'collapse';

                if ($frontmatterMode === 'raw') {
                    $parsedown = class_exists('\QwikiParsedown') ? new \QwikiParsedown() : new \Parsedown();
                    return $parsedown->text($rawMarkdown);
                }

                $fmData = MetadataManager::parseFrontmatter($rawMarkdown);
                $parsedown = class_exists('\QwikiParsedown') ? new \QwikiParsedown() : new \Parsedown();
                $renderedBody = $parsedown->text($fmData['body']);

                if ($fmData['hasFrontmatter'] && $frontmatterMode !== 'hidden') {
                    $widgetHtml = MetadataManager::renderFrontmatterWidget($fmData, $frontmatterMode === 'expanded');
                    return $widgetHtml . $renderedBody;
                }

                return $renderedBody;
            } else {
                return "<div class='alert warning'>Markdown file not found: " . htmlspecialchars($activeChapter['file'] ?? '') . "</div>";
            }
        }

        // 2. Built-in: PDF
        if ($type === 'pdf') {
            $baseUrl = Config::getBaseUrl();
            if (!empty($_GET['share'])) {
                $pdfViewUrl = $baseUrl . '?share=' . urlencode($_GET['share']) . '&view=raw';
            } else {
                $catSlug = $activeBook['id'] ?? '';
                $docSlug = $activeChapter['slug'] ?? '';
                if (!empty($catSlug) && !empty($docSlug)) {
                    $pdfViewUrl = $baseUrl . urlencode($catSlug) . '/' . urlencode($docSlug) . '?view=raw';
                } else {
                    $pdfViewUrl = $baseUrl . '?doc=' . urlencode($docSlug) . '&view=raw';
                }
            }
            $escapedPdfUrl = htmlspecialchars($pdfViewUrl);
            $downloadPdfLabel = htmlspecialchars(\__('doc.download_original_pdf', 'Download Original PDF'));
            return "
                <div class=\"pdf-viewer-container\">
                    <iframe src=\"{$escapedPdfUrl}\" title=\"PDF Viewer\"></iframe>
                </div>
                <p style=\"margin-top: 1rem;\"><a href=\"{$escapedPdfUrl}\" target=\"_blank\" class=\"btn btn-outline btn-sm\">{$downloadPdfLabel}</a></p>
            ";
        }

        // 3. Built-in: Google Doc
        if ($type === 'gdoc') {
            $docUrl = $activeChapter['url'] ?? '';
            if ($docUrl) {
                if (strpos($docUrl, 'embedded=true') === false) {
                    $docUrl .= (strpos($docUrl, '?') !== false) ? '&embedded=true' : '?embedded=true';
                }
                $ctx = stream_context_create(['http' => ['timeout' => 5, 'header' => "User-Agent: Mozilla/5.0\r\n"]]);
                $html = @file_get_contents($docUrl, false, $ctx);
                
                if ($html && function_exists('str_get_html')) {
                    $dom = str_get_html($html);
                    if ($dom && $dom->find('#contents', 0)) {
                        $body = $dom->find('#contents', 0)->innertext;
                        return "<div class='gdoc-content'>" . $body . "</div>";
                    } elseif ($dom && $dom->find('body', 0)) {
                        return "<div class='gdoc-content'>" . $dom->find('body', 0)->innertext . "</div>";
                    }
                }
                return "<div class='gdoc-container'><iframe src='" . htmlspecialchars($docUrl) . "' style='width:100%; height:750px; border:1px solid var(--border-color); border-radius:8px;'></iframe></div>";
            }
            return "<p>No Google Doc URL provided.</p>";
        }

        // 4. Built-in: Remote Federated Document
        if ($type === 'remote') {
            require_once __DIR__ . '/RemoteContentManager.php';
            return RemoteContentManager::renderRemotePage($activeChapter, $config);
        }

        // 4. Custom Extension Page Types
        if (isset($this->pageTypes[$type])) {
            $ext = $this->pageTypes[$type];
            $rendererFile = $ext['base_dir'] . '/' . ($ext['renderer'] ?? 'renderer.php');
            if (file_exists($rendererFile)) {
                $isReadOnly = !$this->isExtensionEnabled($type);
                ob_start();
                // Pass variables into scope of included renderer
                $chapter = $activeChapter;
                $book = $activeBook;
                $extension = $ext;
                $isAdmin = \Qwiki\Core\Auth::isAdmin() && !$isReadOnly;
                include $rendererFile;
                $content = ob_get_clean();

                if ($isReadOnly) {
                    $extTitle = htmlspecialchars(\__('ext.' . $type . '.title', $ext['title'] ?? ucfirst($type)));
                    $noticeMsg = \__('ext.readonly_banner_html', '<strong>Read-only mode:</strong> The <em>{title}</em> extension is disabled on this wiki. Editing is disabled.', ['title' => $extTitle]);
                    $notice = "<div class=\"alert alert-info\" style=\"margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.5rem;\">"
                        . "<span>🔒</span> <span>{$noticeMsg}</span>"
                        . "</div>\n";
                    return $notice . $content;
                }

                return $content;
            }
        }

        return "<div class='alert warning'>Unsupported document type: " . htmlspecialchars($type) . "</div>";
    }

    public function extractSearchableText($item, $baseDir) {
        $this->discover();
        $type = strtolower($item['type'] ?? 'markdown');

        if ($type === 'markdown' || $type === 'md') {
            $file = $item['file'] ?? '';
            if ($file) {
                $filePath = $baseDir . '/' . $file;
                if (file_exists($filePath)) {
                    return file_get_contents($filePath);
                }
            }
            return '';
        }

        if ($type === 'remote') {
            require_once __DIR__ . '/RemoteContentManager.php';
            return RemoteContentManager::extractSearchableText($item);
        }

        if (isset($this->pageTypes[$type])) {
            $ext = $this->pageTypes[$type];
            $searchExtractor = $ext['base_dir'] . '/' . ($ext['search_extractor'] ?? 'search_extractor.php');
            if (file_exists($searchExtractor)) {
                $chapter = $item;
                return include $searchExtractor;
            }

            // Fallback: read file and strip HTML tags if HTML
            $file = $item['file'] ?? '';
            if ($file) {
                $filePath = $baseDir . '/' . $file;
                if (file_exists($filePath)) {
                    return strip_tags(file_get_contents($filePath));
                }
            }
        }

        return '';
    }

    public function handleAction($action, array $requestData) {
        $this->discover();

        // 1. Check if an extension matches action directly or via action prefix
        foreach ($this->utilities as $id => $util) {
            $handlerFile = $util['base_dir'] . '/' . ($util['handler'] ?? 'handler.php');
            if (file_exists($handlerFile)) {
                $supportedActions = $util['actions'] ?? [$id, 'ext_' . $id];
                if (in_array($action, $supportedActions) || strpos($action, 'ext_' . $id) === 0) {
                    if (!$this->isExtensionEnabled($id)) {
                        if (!headers_sent()) {
                            http_response_code(403);
                        }
                        echo json_encode(['success' => false, 'error' => "Extension '{$id}' is disabled on this wiki"]);
                        return true;
                    }
                    $utility = $util;
                    try {
                        $handlerResult = include $handlerFile;
                        if (is_array($handlerResult)) {
                            echo json_encode($handlerResult, JSON_INVALID_UTF8_SUBSTITUTE);
                        }
                    } catch (\Throwable $e) {
                        error_log("Extension [{$id}] action error: " . $e->getMessage());
                        echo json_encode(['success' => false, 'error' => 'Extension error: ' . $e->getMessage()]);
                    }
                    return true;
                }
            }
        }

        // 2. Check page types for custom handlers (e.g. create_html)
        foreach ($this->pageTypes as $id => $pt) {
            $handlerFile = $pt['base_dir'] . '/' . ($pt['handler'] ?? 'handler.php');
            if (file_exists($handlerFile)) {
                $supportedActions = $pt['actions'] ?? ['add_' . $id, 'create_' . $id, 'edit_' . $id, 'ext_' . $id];
                if (in_array($action, $supportedActions) || strpos($action, 'ext_' . $id) === 0) {
                    if (!$this->isExtensionEnabled($id)) {
                        if (!headers_sent()) {
                            http_response_code(403);
                        }
                        echo json_encode(['success' => false, 'error' => "Extension '{$id}' is disabled on this wiki"]);
                        return true;
                    }
                    $pageType = $pt;
                    try {
                        $handlerResult = include $handlerFile;
                        if (is_array($handlerResult)) {
                            echo json_encode($handlerResult, JSON_INVALID_UTF8_SUBSTITUTE);
                        }
                    } catch (\Throwable $e) {
                        error_log("Extension [{$id}] action error: " . $e->getMessage());
                        echo json_encode(['success' => false, 'error' => 'Extension error: ' . $e->getMessage()]);
                    }
                    return true;
                }
            }
        }

        return false;
    }

    public function getFrontendAssets() {
        $this->discover();
        $styles = [];
        $scripts = [];

        $all = array_merge($this->getEnabledPageTypes(), $this->getEnabledUtilities());
        foreach ($all as $ext) {
            if (!empty($ext['styles'])) {
                foreach ((array)$ext['styles'] as $style) {
                    if (preg_match('#^(https?:)?//#i', $style)) {
                        $styles[] = $style;
                    } else {
                        $localPath = $ext['base_dir'] . '/' . ltrim($style, '/');
                        $v = file_exists($localPath) ? '?v=' . filemtime($localPath) : '';
                        $styles[] = $ext['web_path'] . '/' . ltrim($style, '/') . $v;
                    }
                }
            } elseif (file_exists($ext['base_dir'] . '/style.css')) {
                $v = '?v=' . filemtime($ext['base_dir'] . '/style.css');
                $styles[] = $ext['web_path'] . '/style.css' . $v;
            }

            if (!empty($ext['scripts'])) {
                foreach ((array)$ext['scripts'] as $script) {
                    if (preg_match('#^(https?:)?//#i', $script)) {
                        $scripts[] = $script;
                    } else {
                        $localPath = $ext['base_dir'] . '/' . ltrim($script, '/');
                        $v = file_exists($localPath) ? '?v=' . filemtime($localPath) : '';
                        $scripts[] = $ext['web_path'] . '/' . ltrim($script, '/') . $v;
                    }
                }
            } elseif (file_exists($ext['base_dir'] . '/script.js')) {
                $v = '?v=' . filemtime($ext['base_dir'] . '/script.js');
                $scripts[] = $ext['web_path'] . '/script.js' . $v;
            }
        }

        return [
            'styles' => array_unique($styles),
            'scripts' => array_unique($scripts)
        ];
    }

    public function renderAddDocumentTabs() {
        $this->discover();
        foreach ($this->getEnabledPageTypes() as $id => $ext) {
            $tabId = 'tab-ext-' . htmlspecialchars($id);
            $icon = $ext['icon'] ?? '📄';
            $title = htmlspecialchars(\__('ext.' . $id . '.title', $ext['title'] ?? ucfirst($id)));
            echo "<button class='tab-btn' data-tab='{$tabId}'>{$icon} {$title}</button>\n";
        }
    }

    public function renderAddDocumentForms($activeBook, $config, $categoryHierarchy = [], $currentCategoryId = '') {
        $this->discover();
        foreach ($this->getEnabledPageTypes() as $id => $ext) {
            $tabId = 'tab-ext-' . htmlspecialchars($id);
            $modalFile = $ext['base_dir'] . '/' . ($ext['modal'] ?? 'modal.html.php');
            if (file_exists($modalFile)) {
                echo "<form id='{$tabId}' class='tab-content' data-ext-id='" . htmlspecialchars($id) . "'>\n";
                $extension = $ext;
                include $modalFile;
                echo "</form>\n";
            }
        }
    }

    /**
     * Determine whether the current session can access a utility extension.
     */
    public function canAccessUtility(array $util): bool {
        if (!empty($util['requiredCapability'])) {
            return \Qwiki\Core\Auth::hasCapability((string)$util['requiredCapability']);
        }
        if (!empty($util['allowedRoles']) && is_array($util['allowedRoles'])) {
            return in_array(\Qwiki\Core\Auth::getUserRole(), $util['allowedRoles'], true);
        }
        if (!empty($util['adminOnly'])) {
            return \Qwiki\Core\Auth::isAdmin();
        }
        return true;
    }

    public function renderUtilityModals(?bool $isAdmin = null): void {
        $this->discover();
        foreach ($this->getEnabledUtilities() as $id => $util) {
            if ($isAdmin !== true && !$this->canAccessUtility($util)) {
                continue;
            }
            $modalFile = $util['base_dir'] . '/' . ($util['modal'] ?? 'modal.html.php');
            if (file_exists($modalFile)) {
                $utility = $util;
                include $modalFile;
            }
        }
    }

    public function renderHeaderUtilityButtons($isAdmin = null) {
        $this->discover();
        foreach ($this->getEnabledUtilities() as $id => $util) {
            if ($isAdmin !== true && !$this->canAccessUtility($util)) {
                continue;
            }
            $placement = $util['placement'] ?? 'dropdown';
            if (!in_array($placement, ['dropdown', 'header_menu'], true)) {
                continue;
            }
            $icon = $util['icon'] ?? '⚡';
            $title = htmlspecialchars(\__('ext.' . $id . '.title', $util['title'] ?? ucfirst($id)));
            $btnId = 'btn-util-' . htmlspecialchars($id);
            echo "<button class='dropdown-item' id='{$btnId}'><span class='dropdown-item-icon'>{$icon}</span> <span class='dropdown-item-text'>{$title}</span></button>\n";
        }
    }

    public function renderChapterHeaderUtilityButtons($isAdmin = null) {
        $this->discover();
        foreach ($this->getEnabledUtilities() as $id => $util) {
            if ($isAdmin !== true && !$this->canAccessUtility($util)) {
                continue;
            }
            $placement = $util['placement'] ?? 'dropdown';
            if ($placement !== 'chapter_header') {
                continue;
            }
            $icon = $util['icon'] ?? '⚡';
            $title = htmlspecialchars(\__('ext.' . $id . '.title', $util['title'] ?? ucfirst($id)));
            $btnId = 'btn-chapter-' . htmlspecialchars($id);
            echo "<button type='button' class='btn btn-outline btn-sm' id='{$btnId}' title='{$title}'>{$icon}</button>\n";
        }
    }

    public function renderToolbarUtilityWidgets(?bool $isAdmin = null, string $context = 'header'): void {
        $this->discover();
        foreach ($this->getEnabledUtilities() as $id => $util) {
            if ($isAdmin !== true && !$this->canAccessUtility($util)) {
                continue;
            }
            $placement = $util['placement'] ?? 'dropdown';
            if ($placement !== 'header_toolbar') {
                continue;
            }
            $widgetFile = $util['base_dir'] . '/' . ($util['widget'] ?? 'widget.html.php');
            if (file_exists($widgetFile)) {
                $utility = $util;
                $toolbarContext = $context;
                include $widgetFile;
            }
        }
    }
}
