# `page-form` File Upload & Email Attachment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `file` upload field type to Standalone Qwiki's `page-form` extension and `multipart/mixed` email attachment support to `Qwiki\Core\Mailer` so respondents can attach 1–2 documents that are emailed with the form submission without being stored on disk.

**Architecture:** `Qwiki\Core\Mailer` gains an optional `$attachments` parameter that builds a standard `multipart/mixed` MIME payload with base64-encoded parts for both `sendSmtp()` and `sendPhpMail()`. The `page-form` extension adds a `file` field type across its builder (`script.js`), renderer (`renderer.php`, `style.css`), and submission handler (`handler.php`), validating uploads from `$_FILES`, passing temp paths to `Mailer::send()`, and recording only sanitized filenames in `.submissions.json`.

**Tech Stack:** PHP 8+, Vanilla JS (ES6+), CSS, zero external dependencies.

**Spec:** [2026-12-13-page-form-file-upload-design.md](file:///home/franco/Projects/standalone-qwiki/docs/superpowers/specs/2026-12-13-page-form-file-upload-design.md)

## Global Constraints
- Zero external dependencies: no Composer packages or third-party mail libraries.
- Email-only: uploaded files are read from `$_FILES` temp paths, attached to the email, and never persisted to `uploads/` or `content/`.
- Default limits: max 2 files per `file` field (configurable 1–2+), max 10 MB per file, max 15 MB total attachments per submission.
- Default accepted extensions: `.pdf,.doc,.docx,.txt,.md,.png,.jpg,.jpeg,.webp`.
- i18n parity: any new `__('...')` or `t('...')` keys must exist in `assets/extensions/tool-language/locales/` and pass `php bin/check-i18n.php`.

## Review Focus
1. **Filename header injection / path traversal** — Attachment filenames with `../`, quotes, or `\r`/`\n` must be stripped to safe basenames before appearing in MIME headers (`Task 1`).
2. **Optional `file` field with no file selected (`UPLOAD_ERR_NO_FILE`)** — Submitting a form with an optional `file` field left empty must succeed with `""` recorded (`Task 3`).
3. **Oversized, too many, or disallowed file extensions** — Uploading `.php`/`.exe`, > `maxFiles`, or > 10 MB must return `success: false` with a clear error message and write nothing to `.submissions.json` (`Task 3`).
4. **MIME `multipart/mixed` formatting in `Mailer`** — Both `buildMimeMessage()` (for SMTP and `mail()`) must produce valid `Content-Type: multipart/mixed`, `text/plain` body part, and base64-encoded `Content-Disposition: attachment` parts (`Task 1`).
5. **Missing `notificationEmail` with `file` field** — Form builder shows a non-blocking warning when a `file` field is added without `notificationEmail`; submission still records filenames cleanly without crashing (`Task 2`, `Task 3`).

---

### Task 1: Add MIME Attachment Support to `Qwiki\Core\Mailer`

**Files:**
- Modify: `lib/Core/Mailer.php:18-100,239-270`
- Test: `tests/test_mailer_attachments.php` (create)

**Interfaces:**
- Produces:
  - `Mailer::send(string $to, string $subject, string $body, array $headers = [], array $attachments = []): array`
  - `Mailer::sendPhpMail(string $to, string $subject, string $body, array $smtpConfig = [], array $customHeaders = [], array $attachments = []): array`
  - `Mailer::sendSmtp(string $to, string $subject, string $body, array $smtp, array $customHeaders = [], array $attachments = []): array`
  - `Mailer::buildMultipartPayload(string $body, array $attachments): array` returning `['contentType' => string, 'transferEncoding' => string, 'body' => string]`
  - Attachment item shape: `['path' => string, 'name' => string, 'mime' => string]`

- [ ] **Step 1: Write the failing test**

Create `tests/test_mailer_attachments.php` testing:
1. `Mailer::buildMultipartPayload('Hello world', [])` returns `text/plain; charset=UTF-8` and unchanged body.
2. `Mailer::buildMultipartPayload('Form answers', [['path' => $tmpPdf, 'name' => "../evil\"\r\n.pdf", 'mime' => 'application/pdf']])` returns `multipart/mixed; boundary="..."` with `text/plain; charset=UTF-8` part, `Content-Disposition: attachment; filename="evil.pdf"` (no `../`, quotes, or CR/LF), and `base64`-encoded file content.
3. Missing/unreadable attachment path is skipped gracefully without fatal error.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/test_mailer_attachments.php`
Expected: FAIL (`Call to undefined method Qwiki\Core\Mailer::buildMultipartPayload()`).

- [ ] **Step 3: Implement `buildMultipartPayload()` and `$attachments` parameter in `lib/Core/Mailer.php`**

- Add `public static function buildMultipartPayload(string $body, array $attachments): array` that filters readable files, sanitizes `$att['name']` via `basename` + stripping `[\r\n"\\]` + fallback `'attachment.bin'`, sanitizes `$att['mime']` (fallback `'application/octet-stream'`), and builds a `multipart/mixed` body using `chunk_split(base64_encode(file_get_contents($path)))`.
- Update `send()`, `sendPhpMail()`, and `sendSmtp()` signatures to accept `array $attachments = []`.
- In `sendPhpMail()` and `sendSmtp()`, when `$attachments` is non-empty, use `buildMultipartPayload()` to set `Content-Type`, `Content-Transfer-Encoding` (omit `8bit` on outer `multipart/mixed` header), and the MIME body.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/test_mailer_attachments.php`
Expected: PASS (all assertions pass, exit code 0).

- [ ] **Step 5: Commit**

```bash
git add lib/Core/Mailer.php tests/test_mailer_attachments.php
git commit -m "feat(mailer): add zero-dependency MIME attachment support"
```

---

### Task 2: Add `file` Field Type to `page-form` Builder & Renderer

**Files:**
- Modify: `assets/extensions/page-form/script.js:103-230,378-405`
- Modify: `assets/extensions/page-form/renderer.php:105-172`
- Modify: `assets/extensions/page-form/style.css`

**Interfaces:**
- Consumes: Existing `createFieldBuilder` in `assets/extensions/page-form/script.js`
- Produces:
  - Schema field shape for `type === 'file'`: `{ id, label, type: 'file', required, help, maxFiles: 1|2, accept: string }`
  - Rendered form `<form id="qwiki-rendered-form" ... enctype="multipart/form-data">` with `<input type="file" name="fields[<id>][]" id="fld-<id>" accept="..." multiple>` (omits `multiple` if `maxFiles === 1`).

- [ ] **Step 1: Add `file` field option and settings to `createFieldBuilder` in `assets/extensions/page-form/script.js`**

- Add `<option value="file">File Upload (PDF, Docs, Images)</option>` to `.fld-type`.
- When `f.type === 'file'`, render a compact config row for `maxFiles` (select `1` or `2`, default `2`) and `accept` (text input defaulting to `.pdf,.doc,.docx,.txt,.md,.png,.jpg,.jpeg,.webp`), and hide the `options` textarea.
- In `syncFields()`, preserve `maxFiles` (int, default 2) and `accept` (string) when `type === 'file'`.
- In the form builder save/create handlers, if any field has `type === 'file'` and `notificationEmail` is empty, show a non-blocking `alert`/`confirm` or inline notice reminding the admin that `notificationEmail` is required for file delivery.

- [ ] **Step 2: Add client-side file count & size validation on `#qwiki-rendered-form` submit in `assets/extensions/page-form/script.js`**

- Before `fetch('api/admin.php', ...)`, inspect any `input[type="file"]` in `renderedForm`:
  - Enforce `files.length <= maxFiles` (from `data-max-files`, default `2`).
  - Enforce each file `size <= 10 * 1024 * 1024` (10 MB) and total `<= 15 * 1024 * 1024` (15 MB).
  - Show inline error in `#form-feedback-area` if exceeded and abort submit.

- [ ] **Step 3: Render `file` fields in `assets/extensions/page-form/renderer.php` and style in `style.css`**

- Add `enctype="multipart/form-data"` to `<form id="qwiki-rendered-form" ...>`.
- Add `<?php elseif ($fType === 'file'): ?>` branch rendering `<input type="file" name="fields[<?= $fId ?>][]" id="fld-<?= $fId ?>" class="form-control form-file-input" accept="<?= htmlspecialchars($fAccept) ?>" data-max-files="<?= (int)$fMaxFiles ?>" <?= $fMaxFiles > 1 ? 'multiple' : '' ?> <?= $fReq ? 'required' : '' ?>>` plus a small hint showing max files and 10 MB limit.
- Style `.form-file-input` cleanly in `assets/extensions/page-form/style.css`.

- [ ] **Step 4: Verify JS syntax and existing form tests**

Run: `node --check assets/extensions/page-form/script.js && php -l assets/extensions/page-form/renderer.php && php tests/test_form_page_extension.php`
Expected: No syntax errors; `test_form_page_extension.php` passes.

- [ ] **Step 5: Commit**

```bash
git add assets/extensions/page-form/script.js assets/extensions/page-form/renderer.php assets/extensions/page-form/style.css
git commit -m "feat(page-form): add file upload field to builder and renderer"
```

---

### Task 3: Handle `$_FILES` Validation & Email Attachments in `page-form/handler.php`

**Files:**
- Modify: `assets/extensions/page-form/handler.php:118-298`
- Modify: `tests/test_form_page_extension.php`

**Interfaces:**
- Consumes: `Mailer::send(string $to, string $subject, string $body, array $headers = [], array $attachments = []): array` from `Task 1`
- Produces: `ext_form_submit` validates `$_FILES['fields']` for `type === 'file'` fields, records sanitized filename(s) in `.submissions.json` and email body, and passes validated temp files to `Mailer::send(..., $attachments)`.

- [ ] **Step 1: Write failing tests in `tests/test_form_page_extension.php`**

Add test cases for:
1. Submitting a form with a `file` field (valid `.pdf` temp file in `$_FILES['fields']`) succeeds, records the sanitized filename in `.submissions.json`, and does not persist any file into `uploads/` or `content/`.
2. Submitting a form with an optional `file` field and `UPLOAD_ERR_NO_FILE` succeeds with `""` recorded.
3. Submitting a form with a required `file` field and no file fails with `success: false`.
4. Submitting a `.php` file or > `maxFiles` (e.g. 3 files when `maxFiles` is 2) or > 10 MB fails with `success: false` and writes no submission record.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/test_form_page_extension.php`
Expected: FAIL on the new `file` field assertions.

- [ ] **Step 3: Implement `$_FILES` extraction, validation, and attachment passing in `assets/extensions/page-form/handler.php`**

- Add a helper function `form_extract_uploaded_files(string $fieldId): array` that normalizes `$_FILES['fields']` (handling both array `name="fields[id][]"` and single-file `name="fields[id]"` shapes) into a list of `['name', 'type', 'tmp_name', 'error', 'size']`.
- For `$fType === 'file'` in `ext_form_submit`:
  - Filter out `UPLOAD_ERR_NO_FILE` entries.
  - Reject any non-`UPLOAD_ERR_OK` error with a clear message.
  - Enforce `$maxFiles` (from `$sf['maxFiles'] ?? 2`, clamped `>= 1`), per-file max `10 * 1024 * 1024`, and cumulative attachment cap `15 * 1024 * 1024`.
  - Validate extension against `$sf['accept']` (default `.pdf,.doc,.docx,.txt,.md,.png,.jpg,.jpeg,.webp`) and explicitly block dangerous extensions (`php`, `phtml`, `phar`, `exe`, `sh`, `bat`, `js`).
  - Detect MIME type via `finfo_open(FILEINFO_MIME_TYPE)` if available, falling back to `$_FILES` type or `application/octet-stream`.
  - Store sanitized filename(s) in `$sanitized[$fId]` (array or comma-joined string) and append `['path' => $tmpName, 'name' => $safeName, 'mime' => $mime]` to `$attachments`.
- Pass `$attachments` as the 5th argument to `Mailer::send($schema['notificationEmail'], $subject, $body, $customHeaders, $attachments)`.

- [ ] **Step 4: Run tests and i18n checks to verify everything passes**

Run: `php tests/test_mailer_attachments.php && php tests/test_form_page_extension.php && php bin/check-i18n.php`
Expected: All tests pass, exit code 0.

- [ ] **Step 5: Commit**

```bash
git add assets/extensions/page-form/handler.php tests/test_form_page_extension.php
git commit -m "feat(page-form): validate uploaded files and attach to notification emails"
```
