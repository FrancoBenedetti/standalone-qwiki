<?php
/**
 * Form Page Extension Action Handler
 */
use Qwiki\Core\Auth;
use Qwiki\Core\Config;
use Qwiki\Core\Navigation;
use Qwiki\Core\DocumentService;
use Qwiki\Core\LockManager;
use Qwiki\Core\AuditLogger;
use Qwiki\Core\Mailer;

if (!class_exists('Qwiki\Core\Navigation') && file_exists(dirname(__DIR__, 3) . '/lib/Core/Navigation.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/Navigation.php';
}
if (!class_exists('Qwiki\Core\DocumentService') && file_exists(dirname(__DIR__, 3) . '/lib/Core/DocumentService.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/DocumentService.php';
}
if (!class_exists('Qwiki\Core\LockManager') && file_exists(dirname(__DIR__, 3) . '/lib/Core/LockManager.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/LockManager.php';
}
if (!class_exists('Qwiki\Core\AuditLogger') && file_exists(dirname(__DIR__, 3) . '/lib/Core/AuditLogger.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/AuditLogger.php';
}
if (!class_exists('Qwiki\Core\Mailer') && file_exists(dirname(__DIR__, 3) . '/lib/Core/Mailer.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/Mailer.php';
}

$baseDir = Config::getBaseDir();
$action = $action ?? $_REQUEST['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';

if (!function_exists('form_find_target_folder')) {
    function form_find_target_folder(&$node, $targetId) {
        if (($node['id'] ?? '') === $targetId) {
            return $node['folder'] ?? $node['id'];
        }
        if (!empty($node['items'])) {
            foreach ($node['items'] as &$child) {
                if (isset($child['type']) && $child['type'] === 'folder') {
                    $found = form_find_target_folder($child, $targetId);
                    if ($found !== null) {
                        $parentFolder = $node['folder'] ?? $node['id'];
                        return $parentFolder . '/' . $found;
                    }
                }
            }
        }
        return null;
    }
}

if (!function_exists('form_insert_chapter')) {
    function form_insert_chapter(&$node, $targetId, $chapterData) {
        if (($node['id'] ?? '') === $targetId) {
            if (!isset($node['items'])) $node['items'] = [];
            $node['items'][] = $chapterData;
            return true;
        }
        if (!empty($node['items'])) {
            foreach ($node['items'] as &$child) {
                if (isset($child['type']) && $child['type'] === 'folder') {
                    if (form_insert_chapter($child, $targetId, $chapterData)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}

if (!function_exists('form_update_chapter_title')) {
    function form_update_chapter_title(&$node, $slug, $newTitle) {
        if (($node['slug'] ?? '') === $slug) {
            $node['title'] = $newTitle;
            return true;
        }
        if (!empty($node['items'])) {
            foreach ($node['items'] as &$child) {
                if (form_update_chapter_title($child, $slug, $newTitle)) {
                    return true;
                }
            }
        }
        return false;
    }
}

if (!function_exists('form_authorize_file')) {
    function form_authorize_file(string $baseDir, string $file): array {
        $trimmed = trim($file);
        $canonical = Navigation::normalizeRelPath($trimmed);
        $abs = Config::safePath($baseDir, $trimmed);
        $realBase = realpath($baseDir);
        if ($abs && $realBase) {
            $normAbs = str_replace('\\', '/', $abs);
            $normBase = rtrim(str_replace('\\', '/', $realBase), '/');
            if (strpos($normAbs, $normBase . '/') === 0) {
                $canonical = substr($normAbs, strlen($normBase) + 1);
            }
        }
        $cfg = Config::load();
        $books = $cfg['books'] ?? [];
        if (!Auth::isAdmin() && (Navigation::isNodeAdminOnly($books, $trimmed) || Navigation::isNodeAdminOnly($books, $canonical))) {
            return ['allowed' => false, 'error' => 'Unauthorized', 'canonicalFile' => $canonical, 'config' => $cfg, 'chapter' => null];
        }
        $chapter = Navigation::findChapterByIdentifier($books, $canonical) ?: Navigation::findChapterByIdentifier($books, $trimmed);
        if ($chapter && !Navigation::isChapterVisibleForStatus($chapter, Auth::isAdmin(), Auth::canViewDrafts(), Auth::canViewArchived())) {
            return ['allowed' => false, 'error' => 'Unauthorized', 'canonicalFile' => $canonical, 'config' => $cfg, 'chapter' => $chapter];
        }
        return ['allowed' => true, 'canonicalFile' => $canonical, 'config' => $cfg, 'chapter' => $chapter];
    }
}

if (!function_exists('form_extract_uploaded_files')) {
    /**
     * Normalize $_FILES['fields'][$fieldId] into a flat list of file entries.
     */
    function form_extract_uploaded_files(string $fieldId): array {
        if (empty($_FILES['fields']) || !is_array($_FILES['fields']['name'] ?? null)) {
            return [];
        }
        $names = $_FILES['fields']['name'][$fieldId] ?? null;
        if ($names === null) {
            return [];
        }
        $types = $_FILES['fields']['type'][$fieldId] ?? [];
        $tmps  = $_FILES['fields']['tmp_name'][$fieldId] ?? [];
        $errs  = $_FILES['fields']['error'][$fieldId] ?? [];
        $sizes = $_FILES['fields']['size'][$fieldId] ?? [];

        if (!is_array($names)) {
            return [[
                'name'     => (string)$names,
                'type'     => (string)$types,
                'tmp_name' => (string)$tmps,
                'error'    => (int)$errs,
                'size'     => (int)$sizes,
            ]];
        }

        $out = [];
        foreach ($names as $idx => $name) {
            if (!is_scalar($name)) {
                continue;
            }
            $out[] = [
                'name'     => (string)$name,
                'type'     => is_scalar($types[$idx] ?? '') ? (string)($types[$idx] ?? '') : '',
                'tmp_name' => is_scalar($tmps[$idx] ?? '') ? (string)($tmps[$idx] ?? '') : '',
                'error'    => is_scalar($errs[$idx] ?? UPLOAD_ERR_NO_FILE) ? (int)($errs[$idx] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE,
                'size'     => is_scalar($sizes[$idx] ?? 0) ? (int)($sizes[$idx] ?? 0) : 0,
            ];
        }
        return $out;
    }
}

// --------------------------------------------------------------------------
// 1. PUBLIC / VIEWER ACTION: Submit Form Response
// --------------------------------------------------------------------------
if ($action === 'submit_form' || $action === 'ext_form_submit') {
    $file = trim($_POST['file'] ?? '');
    $fieldsData = $_POST['fields'] ?? [];
    $hp = trim($_POST['_qwiki_hp'] ?? '');
    $token = trim($_POST['_qwiki_t'] ?? '');

    if (empty($file)) {
        echo json_encode(['success' => false, 'error' => 'Missing form reference']);
        return;
    }

    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath) || !preg_match('/\.form\.json$/i', $absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'Form document not found']);
        return;
    }

    $schema = json_decode(file_get_contents($absolutePath), true);
    if (!is_array($schema)) {
        echo json_encode(['success' => false, 'error' => 'Invalid form configuration']);
        return;
    }

    // A. Anti-spam Honeypot Check: silently pretend success if filled by a bot
    if (!empty($hp)) {
        echo json_encode([
            'success' => true,
            'message' => $schema['successMessage'] ?? 'Thank you! Your response has been recorded.'
        ]);
        return;
    }

    // B. Anti-spam Timestamp Token Verification
    $config = Config::load();
    $formAuth = form_authorize_file($baseDir, $file);
    if (!Auth::isAdmin() && Navigation::isNodeAdminOnly($config['books'] ?? [], $formAuth['canonicalFile'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    if (!empty($formAuth['chapter']) && strtolower(trim((string)($formAuth['chapter']['status'] ?? Navigation::DEFAULT_STATUS))) === 'archived' && !Auth::canViewArchived()) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $secret = $config['adminPasswordHash'] ?? 'qwiki-form-token';
    if (!empty($token)) {
        $tokenParts = explode('.', $token);
        if (count($tokenParts) === 2) {
            $tokenTime = (int)$tokenParts[0];
            $tokenHash = $tokenParts[1];
            if (hash_hmac('sha256', (string)$tokenTime, $secret) === $tokenHash) {
                $elapsed = time() - $tokenTime;
                if ($elapsed < 2) {
                    echo json_encode(['success' => false, 'error' => 'Submission received too quickly. Please try again.']);
                    return;
                }
            }
        }
    }

    // C. Authentication requirement check
    $user = Auth::getCurrentUser();
    $isLoggedIn = !empty($user);
    if (!empty($schema['requireLogin']) && !$isLoggedIn) {
        echo json_encode(['success' => false, 'error' => 'You must be logged in to submit this form.']);
        return;
    }

    // D. Validation against field definitions
    $schemaFields = $schema['fields'] ?? [];
    $sanitized = [];
    $attachments = [];
    $totalAttachmentBytes = 0;
    $maxPerFileBytes = 10 * 1024 * 1024;
    $maxTotalAttachmentBytes = 15 * 1024 * 1024;
    $blockedExts = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'msi', 'dll', 'ps1', 'scr', 'jar', 'hta', 'svg', 'html', 'htm', 'xhtml'];
    $blockedMimes = [
        'application/x-executable', 'application/x-dosexec', 'application/x-sharedlib',
        'application/x-mach-binary', 'text/x-php', 'application/x-httpd-php',
        'text/html', 'image/svg+xml', 'application/javascript', 'text/javascript',
        'application/x-sh', 'application/x-shellscript'
    ];
    $defaultAllowedExts = ['pdf', 'doc', 'docx', 'txt', 'md', 'png', 'jpg', 'jpeg', 'webp'];

    foreach ($schemaFields as $sf) {
        $fId = $sf['id'] ?? '';
        $fLabel = $sf['label'] ?? $fId;
        $fReq = !empty($sf['required']);
        $fType = $sf['type'] ?? 'text';

        if ($fType === 'file') {
            $rawUploads = form_extract_uploaded_files($fId);
            $activeUploads = [];
            foreach ($rawUploads as $up) {
                if ($up['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $activeUploads[] = $up;
            }

            if ($fReq && empty($activeUploads)) {
                echo json_encode(['success' => false, 'error' => "Please attach a file for: {$fLabel}"]);
                return;
            }

            $maxFiles = max(1, min(10, (int)($sf['maxFiles'] ?? 2)));
            if (count($activeUploads) > $maxFiles) {
                echo json_encode(['success' => false, 'error' => "You can upload at most {$maxFiles} file(s) for: {$fLabel}"]);
                return;
            }

            $acceptRaw = trim((string)($sf['accept'] ?? ''));
            $allowedExts = [];
            if ($acceptRaw !== '') {
                foreach (explode(',', $acceptRaw) as $tok) {
                    $ext = strtolower(ltrim(trim($tok), '.'));
                    if ($ext !== '' && preg_match('/^[a-z0-9]+$/', $ext) && !in_array($ext, $blockedExts, true)) {
                        $allowedExts[] = $ext;
                    }
                }
            }
            if (empty($allowedExts)) {
                $allowedExts = $defaultAllowedExts;
            }

            $uploadedNames = [];
            foreach ($activeUploads as $up) {
                if ($up['error'] !== UPLOAD_ERR_OK) {
                    $errHint = ($up['error'] === UPLOAD_ERR_INI_SIZE || $up['error'] === UPLOAD_ERR_FORM_SIZE)
                        ? 'File exceeds server upload size limit'
                        : 'File upload failed (error code ' . $up['error'] . ')';
                    echo json_encode(['success' => false, 'error' => "{$fLabel}: {$errHint}"]);
                    return;
                }

                $tmpPath = $up['tmp_name'];
                if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
                    echo json_encode(['success' => false, 'error' => "Uploaded file could not be read for: {$fLabel}"]);
                    return;
                }

                $actualSize = max((int)$up['size'], (int)@filesize($tmpPath));
                if ($actualSize > $maxPerFileBytes) {
                    echo json_encode(['success' => false, 'error' => "File exceeds the 10 MB per-file limit for: {$fLabel}"]);
                    return;
                }
                $totalAttachmentBytes += $actualSize;
                if ($totalAttachmentBytes > $maxTotalAttachmentBytes) {
                    echo json_encode(['success' => false, 'error' => "Total uploaded attachments exceed the 15 MB limit."]);
                    return;
                }

                $safeName = str_replace(["\r", "\n", '"', "\0"], '', $up['name']);
                $safeName = basename(str_replace('\\', '/', $safeName));
                $safeName = preg_replace('/[\x00-\x1F\x7F]/', '', $safeName);
                if ($safeName === '' || $safeName === '.' || $safeName === '..') {
                    echo json_encode(['success' => false, 'error' => "Invalid filename for: {$fLabel}"]);
                    return;
                }

                $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
                if ($ext === '' || in_array($ext, $blockedExts, true) || !in_array($ext, $allowedExts, true)) {
                    echo json_encode(['success' => false, 'error' => "File type '.{$ext}' is not allowed for: {$fLabel}"]);
                    return;
                }

                $mime = $up['type'] ?: 'application/octet-stream';
                if (function_exists('finfo_open')) {
                    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detected = @finfo_file($finfo, $tmpPath);
                        @finfo_close($finfo);
                        if (is_string($detected) && $detected !== '') {
                            $detectedLower = strtolower(trim($detected));
                            if (in_array($detectedLower, $blockedMimes, true)) {
                                echo json_encode(['success' => false, 'error' => "Uploaded file content ({$detectedLower}) is not allowed for: {$fLabel}"]);
                                return;
                            }
                            if ($ext === 'pdf' && $detectedLower !== 'application/pdf') {
                                echo json_encode(['success' => false, 'error' => "Uploaded .pdf file content does not match PDF format for: {$fLabel}"]);
                                return;
                            }
                            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && strpos($detectedLower, 'image/') !== 0) {
                                echo json_encode(['success' => false, 'error' => "Uploaded image file content does not match image format for: {$fLabel}"]);
                                return;
                            }
                            $mime = $detected;
                        }
                    }
                }

                $uploadedNames[] = $safeName;
                $attachments[] = [
                    'path' => $tmpPath,
                    'name' => $safeName,
                    'mime' => $mime,
                ];
            }

            $sanitized[$fId] = implode(', ', $uploadedNames);
            continue;
        }

        $val = $fieldsData[$fId] ?? null;

        if ($fReq) {
            if ($val === null || $val === '' || (is_array($val) && count($val) === 0)) {
                echo json_encode(['success' => false, 'error' => "Please fill in the required field: {$fLabel}"]);
                return;
            }
        }

        if ($val !== null && $val !== '') {
            if ($fType === 'email') {
                $trimmedEmail = trim($val);
                if (!filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL)) {
                    echo json_encode(['success' => false, 'error' => "Please enter a valid email address for: {$fLabel}"]);
                    return;
                }
                $sanitized[$fId] = $trimmedEmail;
            } elseif (is_array($val)) {
                $cleanArr = [];
                foreach ($val as $subVal) {
                    $cleanArr[] = trim(strip_tags((string)$subVal));
                }
                $sanitized[$fId] = $cleanArr;
            } else {
                $sanitized[$fId] = trim(strip_tags((string)$val));
            }
        } else {
            $sanitized[$fId] = '';
        }
    }

    // E. Construct Atomic Record
    $submissionId = 'sub_' . bin2hex(random_bytes(6));
    $timestamp = date('Y-m-d H:i:s');
    $ipHash = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 12);
    $submittedBy = $user['username'] ?? 'guest';

    $record = [
        'id' => $submissionId,
        'created_at' => $timestamp,
        'ip_hash' => $ipHash,
        'submitted_by' => $submittedBy,
        'data' => $sanitized
    ];

    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);
    $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

    if (file_put_contents($subFile, $line, FILE_APPEND | LOCK_EX) === false) {
        echo json_encode(['success' => false, 'error' => 'Failed to write submission to disk. Check permissions.']);
        return;
    }

    // F. Optional Notifications (Email & Webhook)
    if (!empty($schema['notificationEmail']) && filter_var($schema['notificationEmail'], FILTER_VALIDATE_EMAIL)) {
        $formTitle = $schema['title'] ?? 'Form';
        $subject = "[Qwiki Form] New Submission: " . $formTitle;

        $body = "A new form response was submitted on {$timestamp}.\n\n";
        $body .= "Form: " . $formTitle . "\n";
        $body .= "Submitted By: {$submittedBy}\n\n";
        $body .= "--- Answers ---\n";

        $replyToEmail = null;
        foreach ($schemaFields as $sf) {
            $fId = $sf['id'] ?? '';
            $fLabel = $sf['label'] ?? $fId;
            $fType = $sf['type'] ?? '';
            $ans = $sanitized[$fId] ?? '';
            if ($fType === 'email' && empty($replyToEmail) && !empty($ans) && filter_var($ans, FILTER_VALIDATE_EMAIL)) {
                $replyToEmail = $ans;
            }
            if (is_array($ans)) {
                $ans = implode(', ', $ans);
            }
            $body .= "• {$fLabel}: {$ans}\n";
        }

        $customHeaders = [
            'X-Mailer' => 'Qwiki Form Notifications',
        ];
        if (!empty($replyToEmail)) {
            $customHeaders['Reply-To'] = "<{$replyToEmail}>";
        }
        $configuredFrom = $config['smtp']['fromEmail'] ?? '';
        if (empty($configuredFrom)) {
            $legacySender = $config['systemEmail'] ?? $config['senderEmail'] ?? '';
            if (!empty($legacySender) && filter_var($legacySender, FILTER_VALIDATE_EMAIL)) {
                $customHeaders['From'] = Mailer::formatAddress($legacySender, $config['title'] ?? 'Qwiki');
            }
        }

        $mailRes = Mailer::send($schema['notificationEmail'], $subject, $body, $customHeaders, $attachments);
        if (empty($mailRes['success'])) {
            $errMsg = $mailRes['error'] ?? 'Unknown mail dispatch error.';
            error_log("Qwiki Form: Unable to dispatch notification email to {$schema['notificationEmail']}: {$errMsg}");
        }
    } elseif (!empty($attachments)) {
        error_log("Qwiki Form: Form '{$file}' received " . count($attachments) . " uploaded file(s), but no valid notificationEmail is configured to receive attachments.");
    }

    if (!empty($schema['webhookUrl']) && preg_match('#^https?://#i', $schema['webhookUrl'])) {
        $webhookPayload = json_encode([
            'event' => 'form_submission',
            'form_title' => $schema['title'] ?? '',
            'form_file' => $file,
            'submission' => $record
        ]);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nContent-Length: " . strlen($webhookPayload) . "\r\n",
                'content' => $webhookPayload,
                'timeout' => 3
            ]
        ]);
        @file_get_contents($schema['webhookUrl'], false, $ctx);
    }

    echo json_encode([
        'success' => true,
        'message' => $schema['successMessage'] ?? 'Thank you! Your response has been recorded.'
    ]);
    return;
}

// --------------------------------------------------------------------------
// 2. CONTENT EDITOR ACTIONS
// --------------------------------------------------------------------------
if (!Auth::canEditContent()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    return;
}

// Action: Create Form Document
if ($action === 'create_form' || $action === 'ext_form_create') {
    $title = trim($_POST['title'] ?? '');
    $bookId = $_POST['bookId'] ?? '';
    $schemaRaw = $_POST['schema_json'] ?? '';

    if (empty($title)) {
        echo json_encode(['success' => false, 'error' => 'Document title is required']);
        return;
    }

    $slug = Config::makeSlug($title);
    if (empty($slug)) {
        $slug = 'form-' . time();
    }

    $config = Config::load();
    if (!Auth::isAdmin() && !empty($bookId) && Navigation::isNodeAdminOnly($config['books'] ?? [], $bookId)) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $targetFolder = $bookId;
    foreach ($config['books'] as $b) {
        $resolved = form_find_target_folder($b, $bookId);
        if ($resolved !== null) {
            $targetFolder = $resolved;
            break;
        }
    }

    $contentDir = $baseDir . '/content/' . $targetFolder;
    if (!is_dir($contentDir)) {
        if (!@mkdir($contentDir, 0755, true)) {
            echo json_encode(['success' => false, 'error' => 'Cannot create folder ' . $contentDir]);
            return;
        }
    }

    $slug = Navigation::generateUniqueSlug($slug, $config['books'], $contentDir, 'form.json');
    $filePath = 'content/' . $targetFolder . '/' . $slug . '.form.json';
    $absolutePath = $baseDir . '/' . $filePath;

    $schema = json_decode($schemaRaw, true);
    if (!is_array($schema)) {
        $schema = [
            'title' => $title,
            'description' => trim($_POST['description'] ?? ''),
            'submitButtonText' => 'Submit',
            'successMessage' => 'Thank you! Your response has been recorded.',
            'requireLogin' => false,
            'allowMultiple' => true,
            'fields' => [
                [
                    'id' => 'name',
                    'label' => 'Your Name',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'Jane Doe'
                ],
                [
                    'id' => 'email',
                    'label' => 'Email Address',
                    'type' => 'email',
                    'required' => true,
                    'placeholder' => 'jane@example.com'
                ],
                [
                    'id' => 'message',
                    'label' => 'Message',
                    'type' => 'textarea',
                    'required' => true,
                    'placeholder' => 'Write your message here...'
                ]
            ]
        ];
    } else {
        $schema['title'] = $title;
        if (isset($_POST['description'])) {
            $schema['description'] = trim($_POST['description']);
        }
    }

    $jsonStr = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($absolutePath, $jsonStr, LOCK_EX) === false) {
        echo json_encode(['success' => false, 'error' => 'Failed to write form schema to disk']);
        return;
    }

    // Pre-create empty submissions file
    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);
    if (!file_exists($subFile)) {
        file_put_contents($subFile, '', LOCK_EX);
    }

    $chapterData = [
        'title' => $title,
        'slug' => $slug,
        'type' => 'form',
        'file' => $filePath
    ];
    if (!Auth::canPublish()) {
        $chapterData['status'] = 'draft';
    }
    Navigation::ensureDocId($chapterData);

    $inserted = false;
    foreach ($config['books'] as &$book) {
        if (form_insert_chapter($book, $bookId, $chapterData)) {
            $inserted = true;
            break;
        }
    }

    if ($inserted && Config::save($config)) {
        AuditLogger::logMutation('doc_created', 200, [
            'docId' => $chapterData['docId'] ?? '',
            'slug' => $slug,
            'title' => $title,
            'bookId' => $bookId,
            'file' => $filePath,
            'type' => 'form',
            'source' => 'ui_form_create'
        ], Auth::getCurrentUser()['username'] ?? 'admin');
        echo json_encode([
            'success' => true,
            'slug' => $slug,
            'bookId' => $bookId,
            'file' => $filePath
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to update configuration tree']);
    }
    return;
}

// Action: Save Form Schema
if ($action === 'save_form_schema' || $action === 'ext_form_save_schema') {
    $file = trim($_POST['file'] ?? '');
    $schemaRaw = $_POST['schema_json'] ?? '';

    if (empty($file) || empty($schemaRaw)) {
        echo json_encode(['success' => false, 'error' => 'File path and schema are required']);
        return;
    }

    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $canonicalFile = $authCheck['canonicalFile'];

    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath) || !preg_match('/\.form\.json$/i', $absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'Form document not found']);
        return;
    }

    if (Config::isChapterProtected($canonicalFile, $authCheck['config']['books'] ?? [])) {
        echo json_encode(['success' => false, 'error' => 'This document is protected and cannot be edited.']);
        return;
    }

    $actor = Auth::getCurrentUser()['username'] ?? 'admin';
    $tabId = trim($_POST['tab_id'] ?? '');
    if (!empty($tabId)) {
        $lockCheck = LockManager::verifyOrRejectSave($canonicalFile, $tabId, $actor);
        if (empty($lockCheck['allowed'])) {
            echo json_encode(['success' => false, 'error' => $lockCheck['error'] ?? 'Document is locked by another editor.']);
            return;
        }
    }

    $schema = json_decode($schemaRaw, true);
    if (!is_array($schema)) {
        echo json_encode(['success' => false, 'error' => 'Invalid JSON schema payload']);
        return;
    }

    $config = Config::load();
    $slug = basename($canonicalFile, '.form.json');
    $targetChapter = null;
    $docIdAdded = false;
    $findFormChapter = function(&$nodes) use (&$findFormChapter, $canonicalFile, &$targetChapter, &$docIdAdded) {
        foreach ($nodes as &$node) {
            if (!empty($node['file']) && Navigation::normalizeRelPath((string)$node['file']) === $canonicalFile) {
                if (empty($node['docId'])) {
                    Navigation::ensureDocId($node);
                    $docIdAdded = true;
                }
                $targetChapter = $node;
                return true;
            }
            if (!empty($node['items']) && is_array($node['items'])) {
                if ($findFormChapter($node['items'])) return true;
            }
        }
        return false;
    };
    $findFormChapter($config['books']);
    if (!$targetChapter) {
        $targetChapter = ['slug' => $slug, 'file' => $canonicalFile, 'type' => 'form'];
        Navigation::ensureDocId($targetChapter);
    }

    $jsonStr = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $saveRes = DocumentService::replaceContent($targetChapter, $absolutePath, [
        'content' => $jsonStr,
        'oldAbsFile' => $absolutePath,
        'oldRelFile' => $canonicalFile,
        'newRelFile' => $canonicalFile,
        'source' => 'ui_form_save',
        'actor' => $actor,
        'event' => 'doc_saved',
    ]);
    if (empty($saveRes['success'])) {
        echo json_encode(['success' => false, 'error' => 'Failed to save form schema']);
        return;
    }

    // Sync title in qwiki.json if title changed
    $updated = false;
    if (!empty($schema['title'])) {
        foreach ($config['books'] as &$book) {
            if (form_update_chapter_title($book, $slug, $schema['title'])) {
                $updated = true;
                break;
            }
        }
    }
    if ($docIdAdded || $updated) {
        Config::save($config);
    }

    echo json_encode(['success' => true]);
    return;
}

// Action: Get Form Schema
if ($action === 'get_form_schema' || $action === 'ext_form_get_schema') {
    $file = trim($_POST['file'] ?? $_GET['file'] ?? '');
    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'File not found']);
        return;
    }

    $schema = json_decode(file_get_contents($absolutePath), true);
    echo json_encode(['success' => true, 'schema' => $schema]);
    return;
}

// Action: Get Submissions
if ($action === 'get_form_submissions' || $action === 'ext_form_get_submissions') {
    $file = trim($_POST['file'] ?? $_GET['file'] ?? '');
    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'File not found']);
        return;
    }

    $schema = json_decode(file_get_contents($absolutePath), true);
    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);

    $items = [];
    if (file_exists($subFile)) {
        $lines = file($subFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines) {
            foreach ($lines as $line) {
                $entry = json_decode($line, true);
                if (is_array($entry)) {
                    $items[] = $entry;
                }
            }
        }
    }

    echo json_encode([
        'success' => true,
        'schema' => $schema,
        'submissions' => array_reverse($items),
        'total' => count($items)
    ]);
    return;
}

// Action: Delete Single Submission
if ($action === 'delete_form_submission' || $action === 'ext_form_delete_submission') {
    $file = trim($_POST['file'] ?? '');
    $subId = trim($_POST['id'] ?? '');

    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }

    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'File not found']);
        return;
    }

    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);
    if (!file_exists($subFile)) {
        echo json_encode(['success' => false, 'error' => 'No submissions found']);
        return;
    }

    $lines = file($subFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $kept = [];
    foreach ($lines as $line) {
        $entry = json_decode($line, true);
        if (is_array($entry) && ($entry['id'] ?? '') === $subId) {
            continue;
        }
        $kept[] = $line;
    }

    $newContent = count($kept) > 0 ? implode("\n", $kept) . "\n" : '';
    file_put_contents($subFile, $newContent, LOCK_EX);

    echo json_encode(['success' => true]);
    return;
}

// Action: Clear All Submissions
if ($action === 'clear_form_submissions' || $action === 'ext_form_clear_submissions') {
    $file = trim($_POST['file'] ?? '');
    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath)) {
        echo json_encode(['success' => false, 'error' => 'File not found']);
        return;
    }

    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);
    file_put_contents($subFile, '', LOCK_EX);

    echo json_encode(['success' => true]);
    return;
}

// Action: Export Submissions to CSV
if ($action === 'export_form_csv' || $action === 'ext_form_export_csv') {
    $file = trim($_GET['file'] ?? $_POST['file'] ?? '');
    $authCheck = form_authorize_file($baseDir, $file);
    if (empty($authCheck['allowed'])) {
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        return;
    }
    $absolutePath = Config::safePath($baseDir, $file);
    if (!$absolutePath || !file_exists($absolutePath)) {
        http_response_code(404);
        echo "Form document not found";
        return;
    }

    $schema = json_decode(file_get_contents($absolutePath), true);
    $fields = $schema['fields'] ?? [];
    $subFile = preg_replace('/\.form\.json$/i', '.submissions.json', $absolutePath);

    $slug = basename($file, '.form.json');
    $filename = $slug . '-submissions-' . date('Y-m-d') . '.csv';

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    $out = fopen('php://output', 'w');
    // Output UTF-8 BOM for Microsoft Excel compatibility
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Headers
    $headers = ['Submission ID', 'Date / Time', 'Submitted By', 'IP Hash'];
    $fieldMap = [];
    foreach ($fields as $f) {
        $fId = $f['id'] ?? '';
        $fLabel = $f['label'] ?? $fId;
        $headers[] = $fLabel;
        $fieldMap[] = $fId;
    }
    fputcsv($out, $headers);

    // Rows
    if (file_exists($subFile)) {
        $handle = fopen($subFile, 'r');
        if ($handle) {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if (empty($line)) continue;
                $entry = json_decode($line, true);
                if (!is_array($entry)) continue;

                $row = [
                    $entry['id'] ?? '',
                    $entry['created_at'] ?? '',
                    $entry['submitted_by'] ?? '',
                    $entry['ip_hash'] ?? ''
                ];

                $entryData = $entry['data'] ?? [];
                foreach ($fieldMap as $fId) {
                    $val = $entryData[$fId] ?? '';
                    if (is_array($val)) {
                        $row[] = implode(', ', $val);
                    } else {
                        $row[] = (string)$val;
                    }
                }
                fputcsv($out, $row);
            }
            fclose($handle);
        }
    }

    fclose($out);
    return;
}
