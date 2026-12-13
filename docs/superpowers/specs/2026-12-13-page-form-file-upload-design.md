# Design: `page-form` File Upload & Email Attachment Support

**Date:** 2026-12-13
**Status:** Proposed (awaiting approval)

## Intent & Why
Enable prospective `qwiki-builder` service clients (and other form respondents) to attach one or two source documents (e.g., PDFs, Word documents, Markdown/text, or images) when submitting a Standalone Qwiki form (`page-form`). Uploaded documents are emailed as attachments together with the form responses to the form's configured `notificationEmail`.

## Goals, Non-Goals & Anti-Goals
- **Goals:**
  - Add a `file` field type to the `page-form` builder, renderer, and submission handler.
  - Support uploading 1–2 files per `file` field (default max 2 files, configurable).
  - Email uploaded files as MIME attachments via `Mailer::send()` to the form's `notificationEmail`.
  - Record only sanitized filenames in `.submissions.json` so admins can see what was attached.
- **Non-Goals:**
  - Persistent server-side storage of uploaded form files or download links in the Submissions modal.
  - Cloud storage integrations or async pre-upload endpoints.
- **Anti-Goals:**
  - Introducing third-party Composer/mail libraries (must remain zero-dependency PHP).
  - Leaving untrusted uploaded files on disk after the request completes.

## Constraints
- **Email-only:** Uploaded files are read from PHP's temporary `$_FILES` upload path, attached to the email, and never persisted to `uploads/` or `content/`.
- **Size & type safety:** Default max 2 files per field, 10 MB per file (15 MB total request attachment cap, subject to PHP `upload_max_filesize`/`post_max_size`). Default accepted extensions: `.pdf,.doc,.docx,.txt,.md,.png,.jpg,.jpeg,.webp`.
- **i18n parity:** Any new UI labels in `page-form` must be added to `assets/extensions/tool-language/locales/` and pass `php bin/check-i18n.php`.

## Approaches Considered
1. **Zero-dependency `Mailer` MIME `multipart/mixed` + `page-form` `file` field (Chosen):**
   - Extends `Qwiki\Core\Mailer::send()` to accept an optional `$attachments` array and build `multipart/mixed` messages for both SMTP and `mail()`.
   - Adds `file` field type to `page-form` (`script.js`, `renderer.php`, `handler.php`, `style.css`), submitting via `FormData` and reading `$_FILES` directly.
   - *Tradeoff:* Subject to PHP's `upload_max_filesize` / `post_max_size` and SMTP attachment size limits, which is acceptable for 1–2 client documents.
2. **Third-party mailer (PHPMailer) or separate async upload endpoint (Rejected):**
   - Breaks Standalone Qwiki's zero-dependency architecture or requires temporary disk storage and cleanup.

## Design Details
- **`lib/Core/Mailer.php`:**
  - Add optional `array $attachments = []` parameter to `Mailer::send()`, `sendSmtp()`, and `sendPhpMail()`. Each attachment item: `['path' => string, 'name' => string, 'mime' => string]`.
  - When `$attachments` is non-empty, generate a `multipart/mixed` boundary, place the `text/plain; charset=UTF-8` body in the first part, and append base64-encoded (`chunk_split`) attachment parts with `Content-Disposition: attachment` and sanitized filenames.
- **`assets/extensions/page-form/script.js`:**
  - Add `file` ("File Upload") to the field type `<select>` in the form builder, with per-field options for max files (1–2, default 2) and accepted extensions (default `.pdf,.doc,.docx,.txt,.md,.png,.jpg,.jpeg,.webp`).
  - Validate selected file count and file size client-side before `fetch()` submission.
- **`assets/extensions/page-form/renderer.php` & `style.css`:**
  - Add `enctype="multipart/form-data"` to `#qwiki-rendered-form`.
  - Render `<input type="file" name="fields[<id>][]" ...>` (with `multiple` when `maxFiles > 1` and `accept="..."`).
- **`assets/extensions/page-form/handler.php`:**
  - Parse `$_FILES['fields']` for `file` fields during `ext_form_submit`.
  - Validate `UPLOAD_ERR_OK`, file count (`<= maxFiles`), file size (`<= 10 MB` per file), extension allowlist, and MIME type via `finfo` (where available).
  - Store sanitized filename(s) in `$sanitized[$fId]` for `.submissions.json` and email body listing.
  - Pass validated temp files to `Mailer::send(..., $attachments)`. If `notificationEmail` is empty when a file is uploaded, or if `Mailer::send()` fails, log the error clearly (and warn in the form builder when a `file` field is present without `notificationEmail`).

## Left to the Builder
- Exact CSS styling for the file input and selected-file list in `style.css`.
- Unit/integration test cases for `Mailer` MIME attachment formatting and `page-form` file validation.
