<?php
// tests/test_mailer_attachments.php

require_once __DIR__ . '/../lib/Core/Config.php';
require_once __DIR__ . '/../lib/Core/Mailer.php';

use Qwiki\Core\Mailer;

$passed = 0;
$failed = 0;

function assertMailerTest($condition, $name) {
    global $passed, $failed;
    if ($condition) {
        echo "✅ PASS: {$name}\n";
        $passed++;
    } else {
        echo "❌ FAIL: {$name}\n";
        $failed++;
    }
}

echo "Running Mailer Attachment Tests...\n\n";

// 1. Plain text fallback when attachments array is empty
$plain = Mailer::buildMultipartPayload("Hello\nWorld", []);
assertMailerTest(
    ($plain['contentType'] ?? '') === 'text/plain; charset=UTF-8',
    'Empty attachments returns text/plain content type'
);
assertMailerTest(
    ($plain['transferEncoding'] ?? '') === '8bit',
    'Empty attachments returns 8bit transfer encoding'
);
assertMailerTest(
    ($plain['body'] ?? '') === "Hello\nWorld",
    'Empty attachments preserves original body'
);

// 2. Multipart/mixed payload with sanitized filename and base64 content
$tmpFile = tempnam(sys_get_temp_dir(), 'qwiki_att_');
$samplePdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n";
file_put_contents($tmpFile, $samplePdf);

$multi = Mailer::buildMultipartPayload('Form answers here', [
    [
        'path' => $tmpFile,
        'name' => "../evil\"\r\nname.pdf",
        'mime' => "application/pdf\r\nX-Injected: bad",
    ]
]);

assertMailerTest(
    strpos($multi['contentType'] ?? '', 'multipart/mixed; boundary="') === 0,
    'Non-empty attachments returns multipart/mixed content type with boundary'
);
assertMailerTest(
    ($multi['transferEncoding'] ?? '') === '',
    'Multipart outer message omits 8bit transfer encoding'
);

$body = $multi['body'] ?? '';
assertMailerTest(
    strpos($body, 'Content-Type: text/plain; charset=UTF-8') !== false
        && strpos($body, 'Form answers here') !== false,
    'Multipart payload includes text/plain body part'
);
assertMailerTest(
    strpos($body, 'Content-Disposition: attachment; filename="evilname.pdf"') !== false,
    'Attachment filename strips path traversal, quotes, and CR/LF'
);

// 2b. Windows backslash path in filename extracts basename
$winMulti = Mailer::buildMultipartPayload('Win path', [
    ['path' => $tmpFile, 'name' => 'C:\\Users\\Client\\spec.pdf', 'mime' => 'application/pdf']
]);
assertMailerTest(
    strpos($winMulti['body'] ?? '', 'Content-Disposition: attachment; filename="spec.pdf"') !== false,
    'Windows backslash filename extracts clean basename'
);
assertMailerTest(
    strpos($body, 'Content-Type: application/pdf') !== false
        && strpos($body, 'X-Injected') === false,
    'Attachment MIME type strips header injection'
);
assertMailerTest(
    strpos($body, trim(chunk_split(base64_encode($samplePdf)))) !== false,
    'Attachment body contains base64-encoded file bytes'
);

// 3. Missing/unreadable attachment path falls back gracefully
$missingOnly = Mailer::buildMultipartPayload('Only text', [
    ['path' => '/nonexistent/path/to/file.pdf', 'name' => 'missing.pdf', 'mime' => 'application/pdf']
]);
assertMailerTest(
    ($missingOnly['contentType'] ?? '') === 'text/plain; charset=UTF-8',
    'Unreadable attachment falls back to plain text without error'
);

@unlink($tmpFile);

echo "\nTotal Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
