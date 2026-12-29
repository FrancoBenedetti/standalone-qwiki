<?php
namespace Qwiki\Core;

class Config {
    const VERSION = '1.23.3';

    private static $baseDir = null;
    private static $configFile = null;
    private static $usersFile = null;

    public static function init($baseDir = null) {
        if ($baseDir === null) {
            $baseDir = defined('QWIKI_BASE_DIR') ? QWIKI_BASE_DIR : dirname(dirname(__DIR__));
        }
        self::$baseDir = rtrim($baseDir, '/\\');
        self::$configFile = self::$baseDir . '/qwiki.json';
        self::$usersFile = self::$baseDir . '/users.json';
    }

    public static function getBaseDir() {
        if (self::$baseDir === null) {
            self::init();
        }
        return self::$baseDir;
    }

    public static function getConfigFile() {
        if (self::$configFile === null) {
            self::init();
        }
        return self::$configFile;
    }

    public static function getUsersFile() {
        if (self::$usersFile === null) {
            self::init();
        }
        return self::$usersFile;
    }

    public static function ensureSetup() {
        $configFile = self::getConfigFile();
        if (file_exists($configFile)) {
            return true;
        }

        $baseDir = self::getBaseDir();
        $demoDir = $baseDir . '/demo-data';

        if (file_exists($demoDir . '/qwiki-default.json')) {
            if (!is_dir($baseDir . '/uploads')) {
                @mkdir($baseDir . '/uploads', 0755, true);
            }
            if (!is_dir($baseDir . '/content')) {
                @mkdir($baseDir . '/content', 0755, true);
            }

            self::copyDir($demoDir . '/content', $baseDir . '/content');

            $copied = @copy($demoDir . '/qwiki-default.json', $configFile);
            if (!$copied) {
                return false;
            }

            if (file_exists($demoDir . '/users-default.json') && !file_exists($baseDir . '/users.json')) {
                @copy($demoDir . '/users-default.json', $baseDir . '/users.json');
            }

            if (file_exists($demoDir . '/htaccess-uploads') && is_dir($baseDir . '/uploads')) {
                @copy($demoDir . '/htaccess-uploads', $baseDir . '/uploads/.htaccess');
            }

            if (file_exists($demoDir . '/htaccess-content') && is_dir($baseDir . '/content')) {
                @copy($demoDir . '/htaccess-content', $baseDir . '/content/.htaccess');
            }
            return true;
        }
        return false;
    }

    public static function load() {
        $configFile = self::getConfigFile();
        if (!file_exists($configFile)) {
            self::ensureSetup();
        }

        $baseDir = self::getBaseDir();
        if (is_dir($baseDir . '/content') && !file_exists($baseDir . '/content/.htaccess')) {
            $htContent = "# Deny all direct web access to document repository files and directories\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
            @file_put_contents($baseDir . '/content/.htaccess', $htContent);
        }

        if (!file_exists($configFile)) {
            return ['title' => 'Standalone Qwiki', 'books' => []];
        }
        $data = json_decode(file_get_contents($configFile), true);
        if (is_array($data)) {
            if (isset($data['books']) && is_array($data['books'])) {
                if (self::normalizeBooks($data['books'])) {
                    self::save($data);
                }
            }
            if (!isset($data['twoFactorPolicy'])) {
                $data['twoFactorPolicy'] = 'optional';
            }
            if (!isset($data['smtp']) || !is_array($data['smtp'])) {
                $data['smtp'] = [
                    'enabled' => false,
                    'host' => '',
                    'port' => 587,
                    'encryption' => 'tls',
                    'username' => '',
                    'password' => '',
                    'fromEmail' => '',
                    'fromName' => 'Standalone Qwiki'
                ];
            }
            $govDefaults = [
                'responsibilityMode' => 'standard',
                'maintainerName' => '',
                'contentNotice' => '',
                'enforceNoticeOnSubwikis' => true,
                'abuseContact' => '',
                'showPageAttribution' => false,
                'requireEditorTerms' => false,
                'editorTermsVersion' => '1.0'
            ];
            $data['governance'] = array_merge(
                $govDefaults,
                isset($data['governance']) && is_array($data['governance']) ? $data['governance'] : []
            );
            return $data;
        }
        return ['title' => 'Standalone Qwiki', 'books' => []];
    }

    /**
     * Normalizes the root books structure by rescuing stranded non-link documents into categories
     * and pruning invalid phantom categories that lack an ID and content.
     *
     * @param array $books
     * @return bool True if any modifications were made
     */
    public static function normalizeBooks(array &$books): bool {
        if (empty($books) || !is_array($books)) {
            return false;
        }

        $modified = false;
        $cleanBooks = [];
        $strandedDocs = [];

        // First pass: separate valid top-level items from stranded documents and empty phantom categories
        foreach ($books as $node) {
            if (!is_array($node)) continue;

            $nodeId = trim($node['id'] ?? '');
            $nodeSlug = trim($node['slug'] ?? '');
            $nodeType = trim($node['type'] ?? '');

            // 1. Valid Top-Level Link
            if ($nodeType === 'link' || (!empty($nodeSlug) && !empty($node['url']) && empty($nodeId) && empty($node['items']))) {
                if ($nodeType !== 'link') {
                    $node['type'] = 'link';
                    $modified = true;
                }
                $cleanBooks[] = $node;
                continue;
            }

            // 2. Stranded non-link document at root level (has slug and no id)
            if (empty($nodeId) && !empty($nodeSlug)) {
                $strandedDocs[] = $node;
                $modified = true;
                continue;
            }

            // 3. Phantom category with empty id and no slug
            if (empty($nodeId) && empty($nodeSlug)) {
                // If it has items, assign a generated ID so it doesn't stay broken
                if (!empty($node['items']) && is_array($node['items'])) {
                    $generatedId = !empty($node['title']) ? preg_replace('/[^a-z0-9_-]/', '', strtolower(str_replace(' ', '-', (string)$node['title']))) : '';
                    if (empty($generatedId)) $generatedId = 'category-' . uniqid();
                    $node['id'] = $generatedId;
                    $node['type'] = 'folder';
                    $cleanBooks[] = $node;
                    $modified = true;
                } else {
                    // Empty phantom category without items and without ID: prune it!
                    $modified = true;
                }
                continue;
            }

            // 4. Regular Category / Book
            $cleanBooks[] = $node;
        }

        // If there are stranded documents, rescue them by placing them into the appropriate category
        if (!empty($strandedDocs)) {
            foreach ($strandedDocs as $doc) {
                $placed = false;
                $docFile = $doc['file'] ?? '';

                // Try to match category by file prefix: content/{categoryFolder}/...
                if (!empty($docFile) && strpos($docFile, 'content/') === 0) {
                    $parts = explode('/', substr($docFile, strlen('content/')));
                    $potentialCatFolder = $parts[0] ?? '';
                    if (!empty($potentialCatFolder)) {
                        foreach ($cleanBooks as &$targetCat) {
                            if (($targetCat['type'] ?? 'folder') === 'folder') {
                                if (($targetCat['id'] ?? '') === $potentialCatFolder
                                    || ($targetCat['folder'] ?? '') === 'content/' . $potentialCatFolder
                                    || ($targetCat['folder'] ?? '') === $potentialCatFolder) {
                                    if (!isset($targetCat['items']) || !is_array($targetCat['items'])) {
                                        $targetCat['items'] = [];
                                    }
                                    $targetCat['items'][] = $doc;
                                    $placed = true;
                                    break;
                                }
                            }
                        }
                    }
                }

                // If not matched, place in the first available folder category
                if (!$placed) {
                    foreach ($cleanBooks as &$targetCat) {
                        if (($targetCat['type'] ?? 'folder') === 'folder') {
                            if (!isset($targetCat['items']) || !is_array($targetCat['items'])) {
                                $targetCat['items'] = [];
                            }
                            $targetCat['items'][] = $doc;
                            $placed = true;
                            break;
                        }
                    }
                }

                // If no folder category exists at all in the wiki, create one
                if (!$placed) {
                    $cleanBooks[] = [
                        'id' => 'general',
                        'title' => 'General',
                        'type' => 'folder',
                        'items' => [$doc]
                    ];
                }
            }
        }

        if ($modified) {
            $books = $cleanBooks;
        }

        return $modified;
    }

    public static function save(array $config) {
        $configFile = self::getConfigFile();
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return file_put_contents($configFile, $json, LOCK_EX) !== false;
    }

    public static function loadUsers() {
        $usersFile = self::getUsersFile();
        if (!file_exists($usersFile)) {
            $initialUsers = [
                'users' => [
                    [
                        'username' => 'admin',
                        'role' => 'admin',
                        'passwordHash' => '$2y$10$H8vIUts/BIGCXGCmw9xFHuCBnPGgNHZ44F59OcQYYxDVKBmD19DIm',
                        'createdAt' => date('Y-m-d H:i:s')
                    ]
                ]
            ];
            file_put_contents($usersFile, json_encode($initialUsers, JSON_PRETTY_PRINT), LOCK_EX);
            return $initialUsers;
        }
        $data = json_decode(file_get_contents($usersFile), true);
        if (!is_array($data) || !isset($data['users']) || !is_array($data['users'])) {
            return ['users' => []];
        }

        foreach ($data['users'] as &$u) {
            if (!isset($u['email'])) {
                $u['email'] = null;
            }
            if (!isset($u['emailVerified'])) {
                $u['emailVerified'] = false;
            }
            if (!isset($u['emailVerifiedAt'])) {
                $u['emailVerifiedAt'] = null;
            }
            if (!isset($u['twoFactor']) || !is_array($u['twoFactor'])) {
                $u['twoFactor'] = null;
            }
        }
        unset($u);

        return $data;
    }

    public static function saveUsers(array $userData) {
        $usersFile = self::getUsersFile();
        $json = json_encode($userData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return file_put_contents($usersFile, $json, LOCK_EX) !== false;
    }

    public static function makeSlug($text) {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9\-]/', '-', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        return trim($slug, '-');
    }

    /**
     * Resolves a relative path within $baseDir while preventing directory traversal.
     * For documentation-mirror subwikis whose `content` directory is symlinked to the
     * parent `demo-data/content` directory, paths under `content/` are also permitted
     * within that canonical target.
     */
    public static function safePath($baseDir, $subPath) {
        $realBase = realpath($baseDir);
        if ($realBase === false) return false;

        $isWithinRoot = static function (string $path, string $root): bool {
            return $path === $root || strpos($path, $root . DIRECTORY_SEPARATOR) === 0;
        };

        $allowedRoots = [$realBase];
        $normalizedSub = ltrim(str_replace('\\', '/', (string)$subPath), '/');
        if (($normalizedSub === 'content' || strpos($normalizedSub, 'content/') === 0) && is_link($realBase . '/content')) {
            $contentReal = realpath($realBase . '/content');
            $canonicalDemoContent = realpath(dirname($realBase) . '/demo-data/content');
            if ($contentReal !== false && $canonicalDemoContent !== false && $contentReal === $canonicalDemoContent) {
                $allowedRoots[] = $contentReal;
            }
        }

        $combined = $realBase . '/' . $normalizedSub;
        $realTarget = realpath($combined);

        // If file doesn't exist yet, check directory part
        if ($realTarget === false) {
            $dirPart = dirname($combined);
            $realDir = realpath($dirPart);
            if ($realDir === false) {
                return false;
            }
            foreach ($allowedRoots as $root) {
                if ($isWithinRoot($realDir, $root)) {
                    return $realDir . DIRECTORY_SEPARATOR . basename($combined);
                }
            }
            return false;
        }

        foreach ($allowedRoots as $root) {
            if ($isWithinRoot($realTarget, $root)) {
                return $realTarget;
            }
        }
        return false;
    }

    public static function copyDir($src, $dst) {
        if (!is_dir($src)) return;
        @mkdir($dst, 0755, true);
        $dir = opendir($src);
        while (false !== ($file = readdir($dir))) {
            if ($file !== '.' && $file !== '..') {
                if (is_dir($src . '/' . $file)) {
                    self::copyDir($src . '/' . $file, $dst . '/' . $file);
                } else {
                    @copy($src . '/' . $file, $dst . '/' . $file);
                }
            }
        }
        closedir($dir);
    }

    public static function getReservedNames(): array {
        return ['api', 'assets', 'content', 'uploads', 'lib', 'tests', 'demo-data', 'wikis', '_core', 'admin'];
    }

    public static function isSubwiki(): bool {
        $baseDir = self::getBaseDir();
        if (file_exists($baseDir . '/.subwiki')) {
            return true;
        }
        $config = self::load();
        return !empty($config['isSubwiki']) || !empty($config['parentUrl']);
    }

    public static function isDemoMode(): bool {
        $env = getenv('QWIKI_DEMO_MODE');
        if ($env !== false && $env !== '') {
            return in_array(strtolower((string)$env), ['1', 'true', 'yes', 'on'], true);
        }
        $baseDir = self::getBaseDir();
        if (file_exists($baseDir . '/.demo')) {
            return true;
        }
        $config = self::load();
        return !empty($config['demoMode']);
    }

    public static function getParentWikiConfig(): ?array {
        if (!self::isSubwiki()) {
            return null;
        }
        $parentConfigFile = dirname(self::getBaseDir()) . '/qwiki.json';
        if (!file_exists($parentConfigFile)) {
            return null;
        }
        $parentData = @json_decode((string)file_get_contents($parentConfigFile), true);
        return is_array($parentData) ? $parentData : null;
    }

    public static function isWikiSuspended(?array $config = null): bool {
        if ($config === null) {
            $config = self::load();
        }
        if (!empty($config['suspended'])) {
            return true;
        }
        if (self::isSubwiki()) {
            $parent = self::getParentWikiConfig();
            if (is_array($parent) && !empty($parent['suspended'])) {
                return true;
            }
        }
        return false;
    }

    public static function getWikiSuspensionReason(?array $config = null): string {
        if ($config === null) {
            $config = self::load();
        }
        if (!empty($config['suspended'])) {
            return trim((string)($config['suspendedReason'] ?? ''));
        }
        if (self::isSubwiki()) {
            $parent = self::getParentWikiConfig();
            if (is_array($parent) && !empty($parent['suspended'])) {
                return trim((string)($parent['suspendedReason'] ?? ''));
            }
        }
        return '';
    }

    public static function isWikiReadOnly(?array $config = null): bool {
        if ($config === null) {
            $config = self::load();
        }
        if (!empty($config['readOnly'])) {
            return true;
        }
        if (self::isSubwiki()) {
            $parent = self::getParentWikiConfig();
            if (is_array($parent) && !empty($parent['readOnly'])) {
                return true;
            }
        }
        return false;
    }

    private static function normalizeProtectedPath(string $slugOrFile): string {
        $normalized = str_replace('\\', '/', trim($slugOrFile));
        $normalized = preg_replace('#/+#', '/', $normalized);
        $normalized = ltrim((string)$normalized, '/');
        while (strpos($normalized, './') === 0) {
            $normalized = substr($normalized, 2);
        }
        return $normalized;
    }

    public static function isChapterProtected(string $slugOrFile, ?array $nodes = null, bool $inheritedProtection = false): bool {
        if (empty($slugOrFile)) return false;
        if ($nodes === null) {
            $config = self::load();
            $nodes = $config['books'] ?? [];
        }
        $normTarget = self::normalizeProtectedPath($slugOrFile);
        foreach ($nodes as $node) {
            $isNodeDirectlyProtected = !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
            $isProtected = $inheritedProtection || $isNodeDirectlyProtected;
            if ($isProtected) {
                if (!empty($node['slug']) && $node['slug'] === $slugOrFile) {
                    return true;
                }
                if (!empty($node['file'])) {
                    $normFile = self::normalizeProtectedPath((string)$node['file']);
                    if ($normFile === $normTarget) {
                        return true;
                    }
                }
            }
            if (!empty($node['items']) && is_array($node['items'])) {
                if (self::isChapterProtected($slugOrFile, $node['items'], $isProtected)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function isChapterDirectlyProtected(string $slugOrFile, ?array $nodes = null): bool {
        if (empty($slugOrFile)) return false;
        if ($nodes === null) {
            $config = self::load();
            $nodes = $config['books'] ?? [];
        }
        $normTarget = self::normalizeProtectedPath($slugOrFile);
        foreach ($nodes as $node) {
            if (!empty($node['slug']) && $node['slug'] === $slugOrFile) {
                return !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
            }
            if (!empty($node['file'])) {
                $normFile = self::normalizeProtectedPath((string)$node['file']);
                if ($normFile === $normTarget) {
                    return !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
                }
            }
            if (!empty($node['items']) && is_array($node['items'])) {
                if (self::isChapterDirectlyProtected($slugOrFile, $node['items'])) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function isChapterAncestorProtected(string $slugOrFile, ?array $nodes = null, bool $inheritedProtection = false): bool {
        if (empty($slugOrFile)) return false;
        if ($nodes === null) {
            $config = self::load();
            $nodes = $config['books'] ?? [];
        }
        $normTarget = self::normalizeProtectedPath($slugOrFile);
        foreach ($nodes as $node) {
            if (!empty($node['slug']) && $node['slug'] === $slugOrFile) {
                return $inheritedProtection;
            }
            if (!empty($node['file'])) {
                $normFile = self::normalizeProtectedPath((string)$node['file']);
                if ($normFile === $normTarget) {
                    return $inheritedProtection;
                }
            }
            $isNodeDirectlyProtected = !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
            $isProtected = $inheritedProtection || $isNodeDirectlyProtected;
            if (!empty($node['items']) && is_array($node['items'])) {
                if (self::isChapterAncestorProtected($slugOrFile, $node['items'], $isProtected)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function isCategoryProtected(string $categoryId, ?array $nodes = null, bool $inheritedProtection = false): bool {
        if (empty($categoryId)) return false;
        if ($nodes === null) {
            $config = self::load();
            $nodes = $config['books'] ?? [];
        }
        foreach ($nodes as $node) {
            $isDirectlyProtected = !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
            $isProtected = $inheritedProtection || $isDirectlyProtected;

            if (($node['id'] ?? '') === $categoryId) {
                if ($isProtected) {
                    return true;
                }
                return self::nodeContainsProtectedItems($node);
            }

            if (!empty($node['items']) && is_array($node['items'])) {
                if (self::isCategoryProtected($categoryId, $node['items'], $isProtected)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function isCategoryDirectlyProtected(string $categoryId, ?array $nodes = null): bool {
        if (empty($categoryId)) return false;
        if ($nodes === null) {
            $config = self::load();
            $nodes = $config['books'] ?? [];
        }
        foreach ($nodes as $node) {
            if (($node['id'] ?? '') === $categoryId) {
                return !empty($node['readOnly']) || (isset($node['editable']) && $node['editable'] === false) || !empty($node['locked']);
            }
            if (!empty($node['items']) && is_array($node['items'])) {
                if (self::isCategoryDirectlyProtected($categoryId, $node['items'])) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function nodeContainsProtectedItems(array $node): bool {
        if (empty($node['items']) || !is_array($node['items'])) {
            return false;
        }
        foreach ($node['items'] as $item) {
            if (!is_array($item)) continue;
            $isItemProtected = !empty($item['readOnly']) || (isset($item['editable']) && $item['editable'] === false) || !empty($item['locked']);
            if ($isItemProtected) {
                return true;
            }
            if (!empty($item['items']) && is_array($item['items'])) {
                if (self::nodeContainsProtectedItems($item)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function getBaseUrl(): string {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
        $domainName = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $scriptDir = rtrim(dirname($scriptName === '/' || $scriptName === '\\' ? '' : $scriptName), '/\\');
        $normalizedDir = '/' . ltrim($scriptDir, '/\\');
        $webPath = preg_replace('#/(api|assets|content|tests).*$#i', '', $normalizedDir);
        $webPath = trim($webPath, '/\\');
        if ($webPath === '.') {
            $webPath = '';
        }
        return $protocol . $domainName . (!empty($webPath) ? '/' . $webPath . '/' : '/');
    }

    public static function isPostboxEnabled(): bool {
        $config = self::load();
        return !isset($config['postboxEnabled']) || !empty($config['postboxEnabled']);
    }

    public static function getPostboxToken(): string {
        $config = self::load();
        if (!empty($config['postboxToken']) && is_string($config['postboxToken'])) {
            return $config['postboxToken'];
        }
        try {
            $newToken = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            $newToken = md5(uniqid((string)mt_rand(), true));
        }
        $config['postboxToken'] = $newToken;
        self::save($config);
        return $newToken;
    }

    public static function setPostboxToken(string $token): bool {
        $config = self::load();
        $config['postboxToken'] = trim($token);
        return self::save($config);
    }

    public static function getPostboxPeers(): array {
        $config = self::load();
        return isset($config['postboxPeers']) && is_array($config['postboxPeers']) ? $config['postboxPeers'] : [];
    }

    public static function savePostboxPeers(array $peers): bool {
        $config = self::load();
        $config['postboxPeers'] = array_values($peers);
        return self::save($config);
    }

    public static function hasSiteGeminiApiKey(?array $config = null): bool {
        $envKey = getenv('GEMINI_API_KEY') ?: getenv('QWIKI_GEMINI_API_KEY');
        if (!empty($envKey) && trim((string)$envKey) !== '') {
            return true;
        }
        if ($config === null) {
            $config = self::load();
        }
        $siteKey = trim((string)($config['gemini']['apiKey'] ?? ''));
        return $siteKey !== '';
    }

    /**
     * Ensures an HTML document has an appropriate <base href="..."> tag
     * resolving relative paths based on document depth.
     *
     * @param string $content HTML file content
     * @param string $filePath Relative document path (e.g. content/category/slug.html)
     * @return string Modified HTML content
     */
    public static function ensureHtmlBaseHref(string $content, string $filePath): string {
        if (empty($content) || preg_match('/<base\s+[^>]*href=/i', $content)) {
            return $content;
        }

        $dir = dirname(str_replace('\\', '/', $filePath));
        $segments = array_filter(explode('/', $dir), function($s) { return $s !== '' && $s !== '.'; });
        $depth = count($segments);
        $relativeBase = $depth > 0 ? str_repeat('../', $depth) : './';

        if (preg_match('/<head[^>]*>/i', $content)) {
            return preg_replace('/(<head[^>]*>)/i', "$1\n    <base href=\"{$relativeBase}\">", $content, 1);
        }

        return "<base href=\"{$relativeBase}\">\n" . $content;
    }

    /**
     * Sanitizes raw HTML for self-contained documents (dossiers, reports).
     * Preserves <style>, @media print, <meta>, SVG, tables, and styling,
     * while stripping active execution vectors (<script>, inline event handlers, javascript: URIs).
     *
     * @param string $html Raw HTML content
     * @return string Sanitized HTML content
     */
    public static function sanitizeHtml(string $html): string {
        if (empty($html)) {
            return '';
        }

        // 1. Remove dangerous executable tags with content
        $dangerousTags = ['script', 'object', 'embed', 'applet', 'iframe', 'form'];
        foreach ($dangerousTags as $tag) {
            $html = preg_replace('/<\s*' . $tag . '\b[^>]*>[\s\S]*?<\s*\/\s*' . $tag . '\s*>/is', '', $html);
            // Clean up any unclosed or stray tags
            $html = preg_replace('/<\s*\/?\s*' . $tag . '\b[^>]*>/is', '', $html);
        }

        // 2. Remove inline event handlers (e.g. onload=..., onerror=..., onclick=...)
        $html = preg_replace('/\s+on[a-zA-Z]+\s*=\s*(["\']).*?\1/is', '', $html);
        $html = preg_replace('/\s+on[a-zA-Z]+\s*=\s*[^>\s]+/is', '', $html);

        // 3. Neutralize javascript: and data:text/html pseudo-protocols
        $html = preg_replace('/href\s*=\s*(["\']?)\s*(?:javascript:|data:text\/html)[^"\'\s>]*\1?/is', 'href="#"', $html);
        $html = preg_replace('/src\s*=\s*(["\']?)\s*(?:javascript:|data:text\/html)[^"\'\s>]*\1?/is', 'src=""', $html);

        return $html;
    }

    /**
     * Resolves the web URL for a given theme filename.
     * Checks if the theme exists in the tenant's local uploads/themes/ or assets/css/ folder,
     * otherwise falls back to the central assets URL.
     *
     * @param string $theme Theme filename (e.g. 'theme-article-classic.css')
     * @param string|null $assetsUrl Optional central assets URL
     * @return string Relative or absolute URL to the theme CSS file
     */
    public static function getThemeUrl(string $theme, ?string $assetsUrl = null): string {
        $theme = basename($theme);
        if (empty($theme)) {
            $theme = 'theme-default.css';
        }

        $baseDir = self::getBaseDir();
        $fallbackAssets = $assetsUrl !== null ? rtrim($assetsUrl, '/') : (defined('QWIKI_ASSETS_URL') ? rtrim(QWIKI_ASSETS_URL, '/') : 'assets');

        // Check 1: Tenant custom themes in uploads/themes/
        if (file_exists($baseDir . '/uploads/themes/' . $theme)) {
            return 'uploads/themes/' . $theme;
        }

        // Check 2: Tenant/Instance local assets/css/
        if (file_exists($baseDir . '/assets/css/' . $theme)) {
            return 'assets/css/' . $theme;
        }

        // Fallback: Central/Core assets URL
        return $fallbackAssets . '/css/' . $theme;
    }
}


