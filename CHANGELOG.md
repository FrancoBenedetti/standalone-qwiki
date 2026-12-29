# Changelog

All notable changes to Standalone Qwiki will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

## [1.24.0] - 2026-12-29

### Added
- **Wiki-Wide Status & Read-Only Enforcement (`lib/Core/Config.php`, `index.php`, `api/admin.php`, `api/publish.php`, `api/feed.php`, `api/llm.php`, `api/search.php`)**:
  - Added centralized status helpers in `Qwiki\Core\Config` (`getParentWikiConfig()`, `isWikiSuspended()`, `getWikiSuspensionReason()`, and `isWikiReadOnly()`) that resolve operational state for both root wikis and child subwikis with parent-to-subwiki inheritance.
  - Enforced suspended status across `index.php` and all API surfaces (`api/admin.php`, `api/publish.php`, `api/feed.php`, `api/llm.php`, `api/search.php`), returning HTTP `503` with `WIKI_SUSPENDED` (and displaying the inherited parent suspension reason on child subwikis).
  - Enforced wiki-wide read-only mode (`readOnly: true`) across `index.php`, `api/admin.php`, and `api/publish.php`: renders a `.wiki-readonly-banner` notice and `Read-Only Mode` badge, suppresses editing/creation/structure/Postbox controls in the UI, blocks write mutations with HTTP `403` `WIKI_READ_ONLY`, and permits safe read-only actions via explicit allowlists.
- **Platform-Locked Subwiki Guards & UI Indicators (`lib/Core/SubwikiManager.php`, `assets/js/app.js`)**:
  - Exposed `suspendedByPlatform` and `readOnly` flags in `SubwikiManager::listSubwikis()`, rendered `Platform Disabled` and `Read-Only` badges in the Subwikis manager, and prevented local admins from unsuspending or deleting platform-disabled subwikis (`Managed by platform admin`).
- **Localization & Automated Test Coverage (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`, `tests/wiki_status_enforcement_test.php`)**:
  - Added Afrikaans (`af`) and Italian (`it`) locale translations for `governance.readonly_badge`, `governance.readonly_badge_title`, and `governance.readonly_banner`.
  - Added `tests/wiki_status_enforcement_test.php` (34 assertions) verifying config helpers, platform-lock guards, root/inherited suspension enforcement, and read-only mode restrictions across entrypoints and APIs.

---

## [1.23.3] - 2026-12-28

### Fixed
- **Subwiki Selector Dropdown Readability (`assets/css/qwiki.css`, `tests/test_wiki_selector.js`)**:
  - Raised selector specificity to `.dropdown-menu.brand-wiki-selector-menu` so `.dropdown-menu`'s fixed `230px` width and vertical padding no longer override the wiki switcher menu.
  - Replaced fixed narrow sizing with content-aware width (`width: max-content; min-width: 300px; max-width: min(460px, calc(100vw - 2rem))`), increased `.wiki-selector-list` `max-height` to `320px`, and allowed `.wiki-selector-item-title` to wrap cleanly (`white-space: normal; overflow-wrap: break-word`) instead of clipping long subwiki names with ellipsis.
  - Updated the `<=640px` mobile rule to `.mobile-wiki-context-bar .dropdown-menu.brand-wiki-selector-menu` with viewport-clamped sizing, and added CSS regression assertions to `tests/test_wiki_selector.js`.
- **Mermaid Flowchart Layout & Readability (`assets/js/app.js`)**:
  - Switched the Mermaid diagram layout engine from `elk` to `dagre` and increased flowchart spacing and label wrapping defaults (`wrappingWidth: 240`, `nodeSpacing: 50`, `rankSpacing: 60`, `padding: 20`, `subGraphTitleMargin: { top: 10, bottom: 10 }`).

---

## [1.23.2] - 2026-12-21

### Fixed
- **Federated (`remote`) Document Category Moves & Creation (`templates/modals/edit_chapter.php`, `templates/modals/create_chapter.php`, `assets/js/app.js`, `api/admin.php`)**:
  - Added `remote` as a selectable document type in `#edit-chapter-type` and updated `toggleFields()` so editing a federated document displays its sharelink URL field instead of hiding it.
  - Updated `edit_chapter` in `api/admin.php` to allow moving `remote` documents between categories (`targetBookId`), preserve `$existingChapter['type']` when `type` is omitted/empty, and retain the document's `url` instead of wiping the federated link in `qwiki.json`.
  - Added a **Category / Folder** selector (`bookId`) to the **Remote Sharelink** tab (`#tab-remote`) in the New Document modal so users can choose the destination category directly when linking a federated document.
  - Added regression tests in `tests/test_remote_sharelink.php` (51 assertions passing) verifying `edit_chapter` category moves preserve `type="remote"` and `url`.

---

## [1.23.1] - 2026-12-21

### Fixed
- **Remote Share Link Rendering (`lib/Core/RemoteContentManager.php`, `index.php`)**:
  - Dispatched `RemoteContentManager::renderRemotePage()` by the remote document's `type`: remote `html` documents now render inside a sandboxed `srcdoc` `<iframe>` with an injected `<base href>` for relative assets instead of being parsed as Markdown and leaking `<style>` rules into the host Qwiki DOM.
  - Added native remote rendering support for `pdf` (`.pdf-viewer-container` iframe) and `gdoc` (`.gdoc-container` iframe), and preserved `rawUrl`/`remoteUrl` and resolved `type` (including chained `remote` documents) in `index.php`'s `format=json` share endpoint without attempting to `json_encode()` raw binary PDF bytes.
  - Added `min-width: 0` and `overflow-wrap: anywhere` to `.remote-doc-banner` and `.remote-doc-content` so long origin URLs wrap cleanly in narrow panes, and stripped `<style>`/`<script>` blocks in `extractSearchableText()`.
  - Expanded `tests/test_remote_sharelink.php` to 47 assertions covering remote `html`, `pdf`, and banner wrapping.
- **Form Notification Subject (`page-form`)**: Removed the hardcoded `[Qwiki Form]` prefix from form notification email subjects.

---

## [1.23.0] - 2026-12-13

### Added
- **Interactive Form File Uploads (`page-form`)**: Added a new `File Upload` field type (`type: "file"`) to the form builder and renderer (`enctype="multipart/form-data"`), allowing respondents to attach 1–2 documents (PDFs, Word docs, Markdown/text, or images; configurable max files and allowed extensions).
- **Zero-Dependency MIME Email Attachments (`Mailer`)**: Extended `Qwiki\Core\Mailer::send()`, `sendSmtp()`, and `sendPhpMail()` with `multipart/mixed` MIME attachment support via `Mailer::buildMultipartPayload()`, delivering form uploads directly to the form's configured `notificationEmail` without persisting untrusted uploads on disk.
- **Upload Validation & Security**: Enforces per-file (10 MB) and cumulative (15 MB) size limits, extension allowlists/blocklists, `finfo` MIME verification against disguised executables/scripts/HTML/SVG, filename sanitization, and i18n parity (`ext_form.file_upload_hint` in `af` and `it` locales).
- **Test Coverage**: Added `tests/test_mailer_attachments.php` and expanded `tests/test_form_page_extension.php` with file upload, validation, and MIME rejection tests.

---

## [1.22.1] - ISO-Compliant QR Code Generator & Screen Scannability - 2026-12-12

### 🐛 QR Code Generation & Scannability Fixes
- **Full ISO/IEC 18004 QR Generator (`assets/js/qrcode.min.js`)**: Replaced the truncated QR encoder with a full offline, zero-dependency ISO/IEC 18004 implementation supporting Versions 1–40, all four Error Correction Levels (`L`, `M`, `Q`, `H`), UTF-8 Byte mode, and full 8-mask penalty optimization (`§7.8.3`).
  - Fixed corrupt Version Information blocks for Version 7+ QR codes (Share URLs longer than 57 characters at Level H) by applying proper **BCH(18, 6)** encoding instead of writing raw version integers.
  - Fixed **16-bit** character count headers for Version 10+ Byte-mode payloads and eliminated silent Version 1 truncation on URLs exceeding 119 characters.
  - Fixed the Error Correction Level mismatch on 2FA TOTP enrollment QR codes (`ecl = 0` / Level M format header previously paired with Level L Reed-Solomon blocks).
  - Rendered crisp integer-grid SVG paths (`shape-rendering="crispEdges"`) with a built-in **4-module white quiet zone** on all sides for reliable scanning on screens, downloaded SVGs, and printed decals.
- **Share Modal QR Preview Sizing (`assets/css/qwiki.css`)**: Increased `.share-qr-preview svg` from `112px` to `152px` (with `4px` outer padding) so high-density Level-H share QR codes remain sharp and easy to scan off standard-DPI screens.
- **Automated ISO/IEC 18004 Decoder Test Suite (`tests/test_qrcode.js`)**: Added a 14-test Node verification suite that parses rendered SVGs, checks quiet zones and crisp-edge rendering, and strictly decodes payloads with BCH and GF(256) Reed-Solomon syndrome verification across Share URLs (V3–V16+), 2FA `otpauth://` URIs, all ECC levels, and UTF-8 strings.

---

## [1.22.0] - Scoped LLM Key Permissions & WAF-Safe Publishing - 2026-12-12

### 🔐 Granular LLM API Key Permissions & Write-Scope Enforcement
- **Per-Key Read/Write Permissions (`lib/Core/LlmAccess.php`, `api/admin.php`, `api/llm.php`)**: Added canonical per-key permissions (`read`, `create`, `update`, `delete`) with `LlmAccess::normalizePermissions()`, `LlmAccess::hasPermission()`, `LlmAccess::isCategoryInScope()`, and `LlmAccess::updateKeyPermissions()`. Keys default to **Read-only** (`["read"]`), including legacy keys without a stored `permissions` field, and `api/llm.php?mode=tree` now exposes each key's active `permissions`.
- **Strict Headless Publishing Enforcement (`api/publish.php`)**: Enforced key permissions (`INSUFFICIENT_KEY_PERMISSION`), category branch boundaries (`CATEGORY_OUT_OF_SCOPE`, including nested descendants and cross-category `docId` / `shareKey` hijack protection), and permitted document types (`DOC_TYPE_NOT_PERMITTED`) across document creation, updates, lifecycle changes, category management, media uploads, theme updates, deletions, and form submission management while preserving full access for site-wide `publishApiKey`.
- **LLM Keys Modal & Inline Permission Editor (`templates/modals/llm_keys.php`, `assets/js/app.js`)**: Added `Read`, `Add Pages` (`create`), `Update Pages` (`update`), and `Delete Pages` (`delete`) permission checkboxes plus `Forms (.form.json)` document type support when creating LLM keys, along with an inline **Permissions** editor (`update_llm_key_permissions`) to adjust key rights at any time without rotating the API token.
- **Documentation, LLM Skill & Localization (`docs/QWIKI_LLM_SKILL.md`, `demo-data/content/`, `assets/extensions/tool-language/locales/`, `tests/test_llm_key_permissions.php`)**: Added the standalone general LLM access skill guide (`docs/QWIKI_LLM_SKILL.md`), updated Features and Managing Content guides, added full Afrikaans (`af.json`) and Italian (`it.json`) locale parity, and added a 60-assertion test suite (`tests/test_llm_key_permissions.php`).

### 🚀 Headless Publishing API
- **WAF-Safe Base64 Content Publishing (`api/publish.php`, `tests/test_publish_pull_and_concurrency.php`)**: Added support for `content_base64` on document publishing requests when `content` is omitted, enabling automation scripts and AI agents to safely submit payloads that would otherwise trigger upstream WAF rules, with strict base64 validation returning HTTP 400 on malformed input.

---

## [1.21.0] - Granular Editorial RBAC Roles - 2026-12-06

### 🛡️ Access Control & Editorial Workflow
- **Granular Role & Capability Matrix (`lib/Core/Auth.php`)**: Added three new editorial roles — **`creator`**, **`reviewer`**, and **`editor`** — alongside existing `viewer` and `admin` roles, backed by centralized capability helpers (`canViewDrafts()`, `canViewArchived()`, `canViewAdminOnlyNodes()`, `canEditContent()`, `canSubmitForReview()`, `canPublish()`, `canDeleteContent()`, `canRestoreTrash()`, `canManageStructure()`, `canUsePostbox()`, `canViewActivityLog()`, `isAdmin()`). `twoFactorPolicy === 'required_admins'` remains scoped strictly to `admin`.
- **Role-Scoped Lifecycle & Discovery Filtering (`lib/Core/Navigation.php`, `api/search.php`, `api/feed.php`, `lib/Core/LlmAccess.php`, `assets/extensions/tool-wiki-chat/WikiChatService.php`)**: Updated `Navigation::isChapterVisibleForStatus()`, search, RSS feeds, and WikiChat filtering so `creator` sees `draft`, `review`, and `published` pages, `reviewer`/`editor` additionally see `archived` pages, and `admin_only` nodes remain strictly hidden from all non-admins.
- **API & Field-Level Enforcement (`api/admin.php`)**: Replaced binary `Auth::isAdmin()` checks with per-action capability guards and field-level checks. Enforces forced `status = 'draft'` on creation for `creator`, blocks `creator` from publishing, archiving, or unpublishing `published` documents (while allowing in-place edits on `published` docs), preserves hidden `admin_only` nodes during `editor` `reorder_tree`, restricts hyperlink management to `canManageStructure()`, and enforces `admin_only`, `archived`, and `readOnly` (including `shareKey` and `folder`-path) protections.
- **Extension Capability Gating (`lib/Core/ExtensionManager.php`, `assets/extensions/`)**: Added `ExtensionManager::canAccessUtility()` supporting `requiredCapability` / `allowedRoles` with `adminOnly` fallback. Enabled `tool-postbox` for `editor` + `admin` (redacting tokens/settings/CLI download and `readOnly` escalation from `editor`), `tool-activity-log` read/export for `reviewer`/`editor` (keeping purge/privacy settings `admin`-only), `tool-revisions`/`page-form`/`page-html`/`tool-gallery`/`tool-ai-visuals`/`tool-gemini-assistant` content actions for `canEditContent()`, and `tool-comments`/`tool-talk` moderation for `canPublish()`.
- **Scoped Action Menu, Sidebar, Modals & Localization (`index.php`, `templates/modals/`, `assets/js/app.js`, `assets/extensions/tool-language/locales/`)**: Split **Content Management** (`Trash Bin` restore) from `admin`-only **Administration** (`Settings`, `Users`, `LLM & API Access`, `Subwikis`, `Updates`), scoped sidebar/chapter-header/modal controls via `window.QWIKI_CAPS`, added Afrikaans (`af.json`) and Italian (`it.json`) translations for all new role/menu keys, and added comprehensive RBAC test suites (`tests/rbac_*_test.php`).

---

## [1.20.34] - Responsive Content Header - 2026-12-03

### 🎨 UI & Responsive Layout
- **Container-Aware Content Header (`assets/css/qwiki.css`)**: Added `container-type: inline-size` (`content-pane`) on `.app-content` and a `@container content-pane (max-width: 780px)` rule (with `@media (max-width: 768px)` fallback) so `.content-header` automatically stacks `.content-header-left` and `.content-actions` onto separate rows whenever the center pane narrows (such as when both sidebars are maximized on desktop or on small screens), and allows `#read-actions` / `#edit-actions` to wrap cleanly.
- **Breadcrumb Word Wrapping (`assets/css/qwiki.css`)**: Switched `.breadcrumbs` from `overflow-wrap: anywhere` to `overflow-wrap: break-word` so breadcrumb segments wrap at word boundaries instead of breaking mid-letter.

## [1.20.33] - Browser Translation Guardrails - 2026-11-29

### 🌐 Localization & Browser Translation Compatibility
- **UI vs. Content Language Scoping (`index.php`)**: Separated `<html lang>` and `#content-body` (`lang` set to the document's source language, defaulting to `en`, with `translate="yes"`) from the active UI locale (`af`, `it`, `en`), preventing browser translation heuristics from skipping English content when the UI is switched to another language.
- **UI Chrome & Editor Protection (`index.php`)**: Added `translate="no"` and `lang="<?= $activeLang ?>"` to the auth gateway, app header, sidebar, content header, inline editor container, chapter pager, table of contents sidebar, and modal wrapper so SSR UI translations and editable Markdown are never mutated by browser translation.
- **Code, Math & Diagram Guardrails (`lib/Core/QwikiParsedown.php`, `assets/js/app.js`)**: Marked fenced/indented code blocks, inline code, KaTeX math containers, Mermaid diagrams, and Svgbob diagrams with `translate="no"` to preserve technical syntax during browser-native page translation.

## [1.20.32] - Governance & Public Share Flow - 2026-11-28

### 🛡️ Content Responsibility & Subwiki Governance
- **Governance Core & Config Defaults (`lib/Core/Governance.php`, `lib/Core/Config.php`, `tests/governance_test.php`)**: Added `Qwiki\Core\Governance` to resolve site and subwiki content responsibility notices, enforce root domain policies across subwikis, sanitize `mailto:` / `https://` abuse report links (rejecting unsafe `javascript:` / `data:` URIs), and track editor terms acceptance versions.
- **Content Responsibility Footer & Page Attribution (`index.php`, `assets/css/qwiki.css`)**: Added `.content-responsibility-footer` displaying the responsibility badge (`Contributors' Content`, `Independent Subwiki`, or `Official Subwiki`), notice text, optional last-editor/update-date attribution, and **Report content** / **Report to domain admin** links.
- **Settings, Subwiki Deployment & Editor Terms (`templates/modals/settings.php`, `templates/modals/subwikis.php`, `templates/modals/editor_terms.php`, `api/admin.php`)**: Added Governance settings in **Qwiki Settings**, `maintainerName` and `responsibilityMode` options when deploying subwikis, and an **Editor Content Responsibility Agreement** modal (`accept_editor_terms` action with audit logging).
- **Subwiki Suspension & Restoration (`lib/Core/SubwikiManager.php`, `api/admin.php`, `assets/js/app.js`, `index.php`)**: Added non-destructive subwiki suspension (`toggle_subwiki_suspension`), **Suspend** / **Restore** controls and **Suspended** status badges in the Subwikis manager, and a clean suspended notice screen for visitors.

### 🔗 Public Share Link Generation & Modal UX
- **Guest Share Key Generation & Visibility Enforcement (`api/admin.php`, `tests/share_rights_test.php`)**: Updated `get_or_create_share_key` to validate `Auth::canView($config)` and `Navigation::findChapterAndPath()`, allowing guests to generate `?share=` links for public, published, shareable chapters while blocking `publicShareable: false` and `logged_in`-only chapters.
- **Disabled Public Share Fallback (`assets/js/app.js`)**: Updated the Share modal to fall back to the current page URL, social links, and QR preview when public sharing is disabled on a chapter.

### 🌐 Localization
- **Afrikaans & Italian Locale Parity (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`)**: Added `af` and `it` translations for all new `governance.*`, `settings.gov_*`, and `subwikis.*` keys.

## [1.20.31] - Print Isolation & QR Decals - 2026-11-27

### 🖨️ Print & PDF Dark-Mode Isolation
- **Theme-Independent Print Variables (`assets/css/qwiki.css`)**: Overrode `:root`, `[data-theme="dark"]`, and `[data-theme="light"]` CSS custom properties inside `@media print` with light, print-safe colors and `color-scheme: light !important`, ensuring active dark mode never leaks into printed pages or PDF exports.
- **Inline Code, Header & Diagram Contrast (`assets/css/qwiki.css`)**: Styled inline `.content-body code` with light background and high-contrast dark text (while keeping `.content-body pre code` borderless), hid `.content-header` and `.sidebar-resizer` in `@media print` to eliminate the dark top bar, and forced dark print fills/strokes on Svgbob SVG diagrams.

### 🏷️ Equipment QR Decals & A4 Decal Sheet
- **Share Modal QR Preview & Decal Actions (`templates/modals/share.php`, `assets/js/app.js`, `assets/js/qrcode.min.js`, `assets/css/qwiki.css`)**: Added a live Level-H SVG QR code preview to the Share modal with **Download SVG** and **Print Decal** actions for chassis, control panels, and offline printouts.
- **Printable A4 QR Decal Sheet (`templates/qr-sheet.php`, `index.php`)**: Added the `?qr_sheet=1` route and printable A4 decal sheet template for generating batch QR decals across all shareable chapters, linked directly from the Share modal admin controls.

### 📊 Mermaid ELK Layout & Diagram Wrapping
- **Mermaid v11 + ELK Layout Engine (`index.php`, `assets/js/app.js`)**: Upgraded Mermaid initialization to load `mermaid@11` alongside `@mermaid-js/layout-elk` with `lineHops: true`, `wrappingWidth: 160`, and async `ensureMermaidReady()` synchronization.

### 🌐 Localization
- **Afrikaans & Italian Locale Parity (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`)**: Added `af` and `it` translations for all new `share.*` QR decal and A4 decal sheet keys.

## [1.20.30] - Talk & Comments Access - 2026-11-27

### 💬 Signed-In Viewer Access for Talk Pages & Comments
- **Non-Admin Chapter Context Resolution (`index.php`, `docs/index.php`, `tool-comments/script.js`, `tool-talk/script.js`)**: Attached `data-slug` and `data-book` attributes directly to `#content-body` for active, non-share, viewable chapters and updated both `tool-comments` and `tool-talk` client scripts to read from `#content-body` first (falling back to admin-only toolbar buttons). Signed-in users without edit rights (`viewer` role) can now view and participate in both Document Comments and Talk Pages.
- **Authenticated Talk Retrieval Guard (`assets/extensions/tool-talk/handler.php`, `docs/assets/extensions/tool-talk/handler.php`)**: Enforced `Auth::isLoggedIn()` (`401 Unauthorized` for unauthenticated guests) on `ext_talk_get`, aligning Talk Pages with Document Comments so discussions are consistently accessible to all signed-in users while keeping raw Markdown editing (`ext_talk_save_raw`) restricted to `editor` and `admin` roles.

## [1.20.29] - ChatFlow Stability - 2026-11-24

### 🛠️ Wiki AI Chat Reliability & Synthesis Fixes
- **IPv4-First cURL & Timeout Protection (`assets/extensions/tool-wiki-chat/WikiChatService.php`, `handler.php`)**: Switched `WikiChatService::callGeminiHttp()` to prefer `CURL_IPRESOLVE_V4` first (`CURLOPT_CONNECTTIMEOUT => 6`, `CURLOPT_TIMEOUT => 25`) with default fallback, avoiding 45s IPv6 stalls that caused PHP/proxy `504` timeouts during multi-step tool calls, and added `@set_time_limit(60)` for `ext_wiki_chat_ask`.
- **Protobuf Empty `functionCall.args` Serialization Fix (`WikiChatService.php`, `tests/test_wiki_chat.php`)**: Normalized `functionCall['args']` and `functionResponse['response']` to `(object)` when echoing model turns back to Gemini so parameterless tool calls (`qwiki_list_tree()`) serialize as `{}` instead of `[]`.
- **User-Directive Priority & Synthesis Prompting (`WikiChatService.php`)**: Updated `buildSystemPrompt()` with explicit synthesis rules (distilling key takeaways rather than paraphrasing every section/bullet, omitting `---` dividers and trailing source footers, and wrapping the active chapter in `<open_chapter>` reference tags with pagination hints).
- **Transparent HTTP Error Reporting (`assets/extensions/tool-wiki-chat/script.js`)**: Updated `ext_wiki_chat_ask` response parsing to read raw text before `JSON.parse()` so non-JSON server responses surface their actual HTTP status code instead of a generic network error.

## [1.20.28] - ChatFlow - 2026-11-23

### 💬 Wiki AI Chat Extension (`tool-wiki-chat`)
- **Conversational Wiki Interrogation (`assets/extensions/tool-wiki-chat/WikiChatService.php`, `handler.php`)**: Added the `tool-wiki-chat` utility extension (`id: "wiki_chat"`) powered by a hybrid architecture combining the scoped `llms.txt` document tree index (with canonical web URLs), focused active chapter context, `/api/llm.php` schema metadata, and multi-step Gemini `functionDeclarations` (`qwiki_list_tree`, `qwiki_search_documents`, `qwiki_get_document`) backed by `LlmAccess` (capped at `MAX_TOOL_STEPS = 4`).
- **Slide-Over Chat Drawer & Rich Response UX (`widget.html.php`, `modal.html.php`, `style.css`, `script.js`)**: Added a header toolbar **Ask Wiki** button (`#btn-open-wiki-chat`, shortcut `Ctrl+Shift+K`) and an expandable right-docked chat drawer (`#wiki-chat-drawer`) with `sessionStorage` history, full safe Markdown rendering (`<ol>`, `<ul>`, `<hr>`, headings, code blocks, single-line bold/italic, canonical links), clickable source citation pills (including `qwiki_search_documents` matches), collapsible lookup chips, starter prompt pills, a 1-click **Copy** button, animated typing indicator, and an in-drawer Admin Settings tab.

### 🔐 Activation Gate, Audience Access Control & Gemini API Resilience
- **Hard Site API Key Gate & Instant Toggle Unlock (`lib/Core/Config.php`, `lib/Core/ExtensionManager.php`, `templates/modals/settings.php`, `api/admin.php`, `assets/extensions/tool-gemini-assistant/script.js`)**: Added `Config::hasSiteGeminiApiKey()` and `requiresSiteApiKey` / `defaultEnabled` manifest enforcement so `wiki_chat` defaults to disabled, cannot be enabled without a Site Default Gemini API Key (`qwiki.json` or `GEMINI_API_KEY` / `QWIKI_GEMINI_API_KEY`), automatically deactivates if the site key is removed, and unlocks immediately in **Qwiki Settings ➔ Extensions** when a site key is saved.
- **Three-Tier Audience Policy & Published-Only Visibility Filtering (`WikiChatService.php`)**: Added admin-selectable `accessMode` (`public`, `logged_in`, `admin_only`), auto-provisioned or admin-pinned `qwk_llm_...` scoped keys, and strict published-only + caller-aware filtering (`filterDocsForCaller()`) so `draft`, `archived`, `admin_only`, and `logged_in` chapters are never exposed to unauthorized callers.
- **Two-Tier BYOK & Viewer Modal Access (`index.php`, `lib/Core/ExtensionManager.php`)**: Updated `renderUtilityModals($isAdmin)` to render non-`adminOnly` utility modals for authorized readers so signed-in Viewers can configure their personal `geminiApiKey` (`users.json`) to override the Site Default Key.
- **Gemini `3.8-flash` Default & Network/503 Resilience (`tool-gemini-assistant/handler.php`, `modal.html.php`, `WikiChatService.php`)**: Updated the default Gemini model to `gemini-3.8-flash`, forced HTTP/1.1 with automatic IPv4 fallback (`CURL_IPRESOLVE_V4`) on connection/timeout errors, and added automatic model fallback across `gemini-3.8-flash` ➔ `gemini-3.5-flash` ➔ `gemini-2.5-flash-lite` ➔ `gemini-2.5-flash` ➔ `gemini-2.5-pro` on `404`, deprecated-model, `429`, and `503` high-demand responses.

### 🌐 Localization, Documentation & Tests
- **Afrikaans & Italian Locale Parity (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`)**: Added Afrikaans (`af`) and Italian (`it`) translations for all new `ext.wiki_chat.*`, `ext_chat.*`, and `settings.ext_requires_api_key` keys.
- **Documentation & Test Suite (`demo-data/content/`, `tests/test_wiki_chat.php`)**: Documented `tool-wiki-chat` in `features.md` and `site-settings-users.md`, and added `tests/test_wiki_chat.php` covering activation gating, audience modes, BYOK precedence, key provisioning/revocation, caller visibility filtering, and multi-step tool execution.

## [1.20.27] - AuditFlow - 2026-11-23

### 🔍 Direct Document Read Audit Logging
- **Authenticated & Direct Read Tracking (`lib/Core/AuditLogger.php`, `index.php`, `tests/activity_log_test.php`)**: Added `AuditLogger::logDocAccess()` to record `doc_read` events in the `content` category whenever a document is viewed directly (HTML or non-iframe raw view), resolving and storing the signed-in user's configured email alongside `username` and `docId` while skipping `Sec-Fetch-Dest: iframe` raw requests to prevent double-logging embedded HTML documents.
- **Activity Log Search & Actor Email Display (`lib/Core/AuditLogger.php`, `assets/extensions/tool-activity-log/script.js`)**: Indexed `docId` and `user_email` in `AuditLogger::queryLogs()` search queries and displayed the user's email in the Activity & Access Log actor column.

### 🐛 Subwiki & Header Toolbar Fixes
- **Symlinked Doc-Mirror Path Resolution (`lib/Core/Config.php`, `tests/sync_docs_test.php`)**: Updated `Config::safePath()` to use directory-boundary prefix checks and allowlist the canonical `../demo-data/content` target when `<subwiki>/content` is a symlink to it and the requested path enters via `content/`, resolving 404/file-not-found errors for HTML, PDF, and Form pages in symlinked documentation mirrors while preserving traversal protection.
- **Right Sidebar Toggle Alignment (`index.php`)**: Moved `#btn-toggle-right-toc` to the extreme right of `#read-actions` in the document header toolbar for visual symmetry with the left sidebar toggle.

## [1.20.26] - CanvasFlow - 2026-11-22

### ✍️ Fullscreen Markdown Editor Mode
- **Distraction-Free Fullscreen Editing (`index.php`, `assets/js/app.js`, `assets/css/qwiki.css`)**: Added a **Fullscreen** toggle button (`#btn-editor-fullscreen`) in the edit action bar and a matching fullscreen button in the Toast UI Editor toolbar, complete with `F11` toggle and `Esc` exit shortcuts and dynamic viewport height syncing (`syncFullscreenEditorHeight()`).

### 📊 Mermaid Diagram Fit-to-Screen & Viewport
- **Auto-Fit & Interactive Diagram Viewport (`assets/js/app.js`, `assets/css/qwiki.css`)**: Wrapped rendered `.mermaid` SVGs in a scrollable viewport that automatically computes an initial fit-to-screen scale when diagrams exceed available container dimensions, and added a **Fit** toolbar button (`js.diagram_fit` / `js.diagram_fit_title`) alongside zoom, reset, expand, and SVG download controls.

### 📱 Mobile Header & Language Widget Refinements
- **Responsive Mobile Wiki Context Strip (`index.php`, `assets/js/core/modals.js`, `assets/css/qwiki.css`)**: Added `#mobile-wiki-context-bar` below the header on narrow viewports (`<= 640px`) and automatically relocated `.brand-wiki-selector` / `.brand-subwiki-badge` into it so the primary header remains clean on small screens.
- **Compact Mobile Login & Language Selector (`index.php`, `assets/extensions/tool-language/widget.html.php`, `assets/extensions/tool-language/style.css`)**: Added an icon + `.login-btn-label` structure to `#btn-login` for compact mobile rendering, and added a short language badge (`.qwiki-lang-short`) and caret (`.qwiki-lang-caret`) to the `tool-language` header widget.

### 🌐 Localization & Release Workflow
- **Afrikaans & Italian Locale Parity (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`)**: Added Afrikaans (`af`) and Italian (`it`) translations for all new fullscreen editor and diagram fit-to-screen UI keys.
- **Automated Tests & Release Guidelines (`tests/test_editor_fullscreen.js`, `tests/test_mermaid_toolbar.js`, `AGENTS.md`)**: Added regression tests for fullscreen editor toggling and Mermaid toolbar controls, and added mandatory pre-release i18n parity checks to `AGENTS.md`.

## [1.20.25] - CompactFlow - 2026-11-21

### 📱 Mobile & Narrow-Screen Header Layout Hardening
- **Flexbox Overflow & Header Collision Fix (`assets/css/qwiki.css`)**: Added `flex: 1 1 0%; min-width: 0;` to `.brand-container` and `.brand-header-group`, `min-width: 0; flex-shrink: 1; overflow: hidden;` to `.brand-subwiki-badge`, `max-width: 100%;` to `.brand-wiki-selector` / `.brand-wiki-selector-toggle`, and `flex-shrink: 0;` to `.header-actions` and `.mobile-toggle` so the wiki badge truncates cleanly inside its pill and never spills over the right-side header action controls on narrow viewports (`360px` / `320px`).
- **Compact Single-Row Mobile Controls (`index.php`, `assets/css/qwiki.css`, `assets/extensions/tool-language/style.css`)**: Wrapped the `#theme-toggle` text label in `.theme-btn-label` and hid it on `<= 640px` for icon-only (`🌙`) mobile display, scaled `.brand-logo img` height down to `28px` (`<= 640px`) and `24px` (`<= 420px`), tightened header paddings/gaps and `.qwiki-lang-select` widths, capped `#user-dropdown-toggle .doc-badge` width with ellipsis, and anchored `.brand-wiki-selector-menu` as a viewport-aligned fixed card (`left: 0.65rem; right: 0.65rem;`) on mobile screens.

### 🚀 Headless Form Publishing, Submission Monitoring & Tree Discovery API
- **Headless JSON Form Publishing & Submission Endpoints (`api/publish.php`, `lib/Core/LlmAccess.php`, `assets/extensions/page-form/handler.php`)**: Added `type="form"` (`.form.json`) publishing and schema updating to `api/publish.php` with automatic companion `.submissions.json` initialization and migration across category moves/renames. Added `action=list_forms` (`get_forms`), `action=get_form_submissions` (`ext_form_get_submissions`, `export_form_csv`, with `since_id`, `since`, `limit`, and `format=csv` / `raw_csv` export), `action=delete_form_submission`, and `action=clear_form_submissions`, and registered `'form'` in `LlmAccess::VALID_DOC_TYPES`.
- **Recursive Tree Discovery & Immutable `docId` Move/Rename Reconciliation (`api/publish.php`, `lib/Core/Navigation.php`)**: Upgraded `list_categories` and `list_chapters` (`get_tree` / `sync_tree`) to return recursive subcategory hierarchies (`parent`, `depth`, `folder`) and chapter `docId`, `status`, `sha256`, `mtime`, `dateModified`, and `sizeBytes`. Added `Navigation::findChapterByDocId()` and `docId`-based lookup in `get_doc` and chapter upsert so headless clients can rename slugs or move documents across categories by immutable `docId` without leaving duplicate nodes behind.
- **Subwiki Core Sync & Regression Tests (`docs/`, `tests/test_publish_pull_and_concurrency.php`, `tests/test_wiki_selector.js`)**: Cascaded v1.20.24–v1.20.25 core and extension updates to `docs/` and expanded automated test coverage for `get_tree`, `docId` category moves, headless form publishing/submission polling, and responsive mobile header protections.

## [1.20.24] - PolyglotFlow - 2026-11-21

### 📚 GitHub-Style Header Wiki Selector & Unified Wiki Name Badges
- **Always-Visible Header Wiki Name Badge (`index.php`, `assets/css/qwiki.css`)**: Both parent wikis and subwikis now render a `[Logo] / [📚 Wiki Name]` breadcrumb in `.brand-header-group` (and in `.share-bar-brand` during share mode), ensuring every wiki and subwiki is clearly identifiable by name even when a custom brand logo image replaces the logo text, while reserving the `🌐` globe icon exclusively for the UI language selector.
- **GitHub-Style Header Context Switcher & Live Search (`lib/Core/SubwikiManager.php`, `index.php`, `assets/js/core/modals.js`, `assets/css/qwiki.css`, `templates/modals/settings.php`)**: Moved the per-wiki subwiki selector (`showSubwikisInSidebar`, **"Show Subwikis Selector in Header Bar"**) from the left sidebar accordion into the header bar, replacing the static wiki name badge with an interactive dropdown switcher (`#brand-wiki-selector`). Added `SubwikiManager::getWikiSelectorItems()` to resolve the complete wiki list (Parent Wiki + all Subwikis) from either a parent or child context, complete with a real-time **"Find a wiki..."** search filter (`#wiki-selector-search`), document count badges, active checkmark indicator, empty-state feedback, and keyboard navigation (`ArrowDown`/`ArrowUp`/`Enter`/`Escape`).

### 🌐 Multi-Language UI & Internationalization (`tool-language`)
- **Translation Engine & Extension (`lib/Core/Translator.php`, `assets/js/core/i18n.js`, `assets/extensions/tool-language/`)**: Added a zero-database UI localization system with server-side `__(...)` and client-side `window.__t(...)` helpers, `localStorage` and `qwiki_lang` cookie synchronization, Toast UI Editor locale mapping (`en-US`, `af`, `it-IT`), and a toggleable `language` utility extension rendering a `🌐` selector in the header, authentication gateway, and share bar.
- **English, Afrikaans & Italian Language Packs (`assets/extensions/tool-language/locales/af.json`, `assets/extensions/tool-language/locales/it.json`, `bin/check-i18n.php`)**: Localized core templates, modals, administration dialogs, and extension views into Afrikaans (`af`) and Italian (`it`) with zero-overhead English fallback when disabled.

### 🐛 Fixes & Regression Tests
- **Non-Empty Category Deletion Fix (`lib/Core/Navigation.php`)**: Fixed a fatal argument error when deleting non-empty categories.
- **Test Suites (`tests/test_wiki_selector.js`, `tests/sidebar_subwikis_test.php`, `tests/subwiki_header_breadcrumb_test.php`, `tests/test_language_i18n.php`, `tests/test_language_i18n.js`)**: Added automated unit and JSDOM integration tests for the GitHub-style header wiki selector, live search filtering, unified header badges, and multi-language UI translation engine.

## [1.20.23] - LicenseFlow - 2026-11-20

### 📜 Licensing & Third-Party Attributions
- **MIT License File (`LICENSE`)**: Added the standard MIT License file in the repository root (`Copyright (c) 2026 Franco Benedetti`) to formalize the open-source license declared in `README.md` and enable automated license detection.
- **Third-Party Attributions (`THIRD_PARTY_LICENSES.md`)**: Documented upstream MIT copyright and permission notices for bundled libraries (`lib/Parsedown.php`, `lib/simple_html_dom.php`, and `assets/js/qrcode.min.js`).
- **Package Metadata (`package.json`)**: Added `"private": true` and `"license": "MIT"` to `package.json`.

## [1.20.22] - LumenFlow - 2026-11-18

### 🎨 SVG Brand Logo Sizing & Light-Mode Code/Diagram Styling
- **Flex-Container SVG Brand Logo Fix (`assets/css/qwiki.css`, `docs/assets/css/qwiki.css`)**: Assigned explicit target heights (`42px` for `.brand-logo img`, `24px` for `.share-bar-brand img`, and `36px` for `.auth-gateway-brand img`) alongside `width: auto; max-width: 100%; object-fit: contain;` so percentage-sized SVGs (`width="100%" height="100%"` with only a `viewBox`) no longer collapse to `0px × 0px` inside shrink-to-fit `display: flex` containers while preserving aspect ratios and compact spacing next to subwiki separators.
- **Light-Mode Preformatted Blocks & Box-Drawing Diagrams (`assets/css/qwiki.css`, `assets/js/app.js`)**: Introduced `--code-bg` and `--code-text` CSS variables so `.content-body pre` and `.content-body pre code` adapt cleanly between dark (`#0d1117` / `#e6edf3`) and light (`#f1f5f9` / `#0f172a`) themes, added a light-mode surface for `.qwiki-frontmatter-raw pre`, and styled Unicode box-drawing tables and Svgbob fallback blocks via `.pre-diagram` on `--bg-secondary` with a subtle shadow.

## [1.20.21] - ThemeFlow - 2026-11-17

### 🎨 Publish API Theme Management & Social Metadata
- **Headless Theme API (`api/publish.php`, `tests/test_publish_theme_api.php`)**: Added `list_themes`, `get_theme`, `save_theme` (`upload_theme`), and `set_site_theme` actions with strict `theme-*.css` filename validation and category-scope permission checks.
- **Custom Social Media Title & Meta Description (`lib/Core/MetadataManager.php`, `lib/Core/Navigation.php`, `api/admin.php`, `templates/modals/edit_chapter.php`, `index.php`, `assets/js/app.js`, `tests/test_og_metadata.php`)**: Added optional `ogTitle` ("Social Media Title") support across the chapter edit modal, admin API, and navigation tree, and rendered `<meta name="description">` alongside OpenGraph tags in `MetadataManager::renderTags()`.

## [1.20.20] - MetaFlow - 2026-11-17

### 🌐 OpenGraph Metadata & 404 Routing Fixes
- **Clean Markdown OG Snippet Extraction (`lib/Core/MetadataManager.php`)**: Added `MetadataManager::extractMarkdownSnippet()` to strip Markdown syntax (fenced code blocks, images, links, horizontal rules, tables, blockquotes, lists, inline code, and leading H1 when body text follows) without stripping intra-word hyphens or underscores (e.g. `mobile-first`, `DOC_PORTAL_2026`).
- **Explicit 404 Handling for Unknown Routes & Static Files (`index.php`, `.htaccess`)**: Returned HTTP `404` and a `Document Not Found` state when an explicit top-level book/route does not match any allowed folder instead of falling back to the homepage, and extended the `.htaccess` missing-asset 404 rule to include `.txt` and `.xml` requests.
- **Regression Coverage (`tests/test_og_metadata.php`)**: Added automated tests verifying `extractMarkdownSnippet()` formatting/hyphen preservation and `Document Not Found` rendering for unknown 1-segment routes.

## [1.20.19] - RelayFlow - 2026-11-16

### ✉️ Form Notification & PHP `mail()` Reliability
- **Unified Form Notification Dispatch (`assets/extensions/page-form/handler.php`)**: Routed contact/form submission email notifications through `Qwiki\Core\Mailer::send()` instead of an isolated inline `mail()` call, respecting `smtp.fromEmail` / `smtp.fromName` settings, falling back cleanly to native PHP `mail()` when SMTP is disabled, and preserving `Reply-To` from submitted email fields.
- **Native PHP `mail()` Header & Error Hardening (`lib/Core/Mailer.php`)**: Removed the trailing newline in `$headersStr` (`implode(PHP_EOL, ...)`) that caused premature header termination on Unix `sendmail` / MTAs, removed `Auto-Submitted: auto-generated` to prevent silent mail-server filtering, deduplicated case-insensitive custom headers (e.g. `Reply-To`, `X-Mailer`), added RFC 5322 address quoting and UTF-8 MIME subject encoding, fixed `:port` stripping in `Mailer::getDefaultFromEmail()`, and added `error_get_last()` capture/logging when `mail()` fails.

## [1.20.18] - PrismFlow - 2026-11-16

### 🎨 Interactive Form Light/Dark Theme & Modal Fixes
- **Theme Token Alignment (`assets/extensions/page-form/style.css`, `docs/assets/extensions/page-form/style.css`)**: Replaced undefined `--card-bg`, `--bg-color`, and `--border-color-hover` references with Qwiki's standard `--bg-card`, `--bg-primary`, `--bg-secondary`, `--text-primary`, `--text-secondary`, and `--border-color` tokens. Eliminated dark-on-dark unreadable text in light mode and harmonized dark mode surfaces with Qwiki's slate palette.
- **Native UI Adaptation & WCAG Contrast (`assets/extensions/page-form/style.css`)**: Scoped `color-scheme: dark` and `[data-theme="light"]` `color-scheme: light` so native checkboxes, radio buttons, and `<select>` dropdowns match the active theme. Raised secondary text, placeholders, required indicators, light/dark alert variants, danger buttons (`.form-btn-danger`), and input borders (`>= 3:1` non-text contrast) to WCAG AA standards, added `@media (forced-colors: active)` and `:focus-visible` outlines, and shielded `.form-title` from content-theme heading overrides.
- **Admin Modal Overlay Wiring (`assets/extensions/page-form/renderer.php`, `assets/extensions/page-form/script.js`)**: Switched `#modal-form-submissions` and `#modal-edit-form-schema` from unstyled `.modal` / `.modal-content` classes to Qwiki's `.modal-overlay` / `.modal-card` and `QwikiApp.modals` lifecycle (enabling backdrop click, `Esc` dismissal, and `aria-live="polite"` submission feedback), with synced `docs/` assets and automated theme/contrast tests (`tests/test_form_styling_themes.php`).

### 🔄 Headless Publish API Pull & Optimistic Concurrency
- **Document Pull Endpoint (`api/publish.php`)**: Added `action=get_doc` (and `pull_doc` / `get_chapter` aliases) supporting category/slug or `shareKey` lookup, returning current content, status, SHA-256 hash, lock state, comments, and talk page data while respecting scoped LLM key category boundaries.
- **Optimistic Concurrency & Lock Guard (`api/publish.php`, `tests/test_publish_pull_and_concurrency.php`)**: Added `expectedSha256` verification returning `CONFLICT_SHA256_MISMATCH` (`actualSha256`) on stale writes, plus active UI lock enforcement returning HTTP 423 (`LOCKED_BY_OTHER`) unless `force=1` is supplied.

---

## [1.20.17] - BeaconFlow - 2026-11-14

### 🔍 Search Reliability & In-Document Highlighting
- **Search API Namespace Fix (`api/search.php`)**: Added the missing `use Qwiki\Core\Navigation;` import so `Navigation::isChapterVisibleForStatus()` resolves cleanly without throwing a fatal `Class "Navigation" not found` error during sidebar search queries.
- **Cross-Navigation Search Term Highlighting (`assets/js/core/search.js`, `assets/css/qwiki.css`)**: Carried active search queries across internal `.sidebar-nav` navigation via path-scoped `sessionStorage` (30-minute TTL) to keep canonical URLs clean and preserve the filtered sidebar across result clicks. Highlights visible matches inside `#content-body` using the non-mutating CSS Custom Highlight API (`CSS.highlights`) with a `textContent`-safe `<mark>` fallback, skipping KaTeX math, Mermaid/Svgbob diagrams, scripts, inputs, and hidden nodes.
- **Floating Match Navigation Bar & Accessibility (`assets/js/core/search.js`, `assets/css/qwiki.css`)**: Added a bottom-right `.search-highlight-bar` with match counters (`"term" • current / total`), Previous/Next/Dismiss controls, `Enter` / `Shift+Enter` keyboard stepping, automatic scroll-to-first-match on result navigation, inline-edit cleanup, high-contrast underline styling, `@media (forced-colors: active)` system colors, and `@media print` suppression.
- **Automated Search Highlight Tests (`tests/test_search_highlight.js`)**: Added JSDOM unit tests covering CSS rules, both highlighting engines, DOM restoration, ignored containers, and `sessionStorage` handoff/invalidation.

### 🎨 Universal Brand Identity & Subwiki Logo Inheritance
- **Universal Qwiki Logo & Favicon Suite (`assets/images/`, `favicon.ico`, `.htaccess`, `index.php`, `demo-data/qwiki-default.json`)**: Added theme-agnostic `logo-qwiki.svg`/`.png` and multi-format favicons (`favicon.svg`, `favicon-16x16.png`, `favicon-32x32.png`, `apple-touch-icon.png`, and multi-resolution `favicon.ico`), wired `<link rel="icon">` / `apple-touch-icon` tags via `$assetsUrl`, and configured `assets/images/logo-qwiki.svg` as the default logo.
- **Subwiki Parent-Logo Inheritance (`lib/Core/SubwikiManager.php`, `index.php`, `assets/css/qwiki.css`)**: Added `SubwikiManager::resolveBrandLogoUrl()` so subwikis inherit the parent wiki's brand logo across the app header, share bar, and auth gateway unless explicitly overridden, with refined `.brand-logo img` and `.share-bar-brand img` sizing and automated verification (`tests/logo_and_favicon_test.php`).

---

## [1.20.16] - VaultFlow - 2026-11-14

### 🛡️ Document Lifecycle Enforcement, Safe Deletion & Revision Tracking
- **Non-Admin Status Visibility Gating (`lib/Core/Navigation.php`, `index.php`, `api/feed.php`, `api/search.php`, `api/admin.php`, `lib/Core/LlmAccess.php`)**: Enforced `Navigation::isChapterVisibleForStatus()` across sidebar navigation, front-controller direct routing (returning 404 for hidden drafts/archived pages instead of falling back), sequential chapter pagers, search results, RSS/Atom feeds, share-link generation/access, and LLM API retrieval so `draft` and `archived` documents remain hidden from non-admins.
- **Immutable `docId` Identity & Unified `DocumentService` (`lib/Core/DocumentService.php`, `lib/Core/Navigation.php`, `lib/Core/LockManager.php`)**: Added lazy `docId` assignment (`Navigation::ensureDocIdForChapter()`) to preserve document identity across moves and renames, routed UI edits, file replacements, form/HTML saves, revision restores, and headless `api/publish.php` overwrites through `DocumentService::replaceContent()` with SHA-256 change detection (skipping duplicate snapshots when content is unchanged), centralized HTML `data-qwiki-status` synchronization, and active soft-lock migration on file relocation.
- **Reversible Trash Bin & Safe Category Deletion (`lib/Core/TrashManager.php`, `templates/modals/trash.php`, `templates/modals/delete_category_confirm.php`, `api/admin.php`, `api/publish.php`)**: Added `data/trash/` soft-deletion for chapters (including `.submissions.json` companions for forms) and non-empty categories via a confirmation modal (`Move category & contents to Trash` or `Move contents to another category first`). Added the admin **🗑️ Trash Bin** modal with collision-checked restore, individual purge, and `Empty Trash Permanently` actions, plus ancestor lock enforcement. Headless `api/publish.php` `delete_chapter` now soft-deletes via `TrashManager` by default unless `permanent=true` is passed.
- **Document Revision History Extension (`assets/extensions/tool-revisions/`, `templates/modals/settings.php`)**: Added the optional `tool-revisions` utility extension (`placement: document_toolbar`, **🕒 Revision History**) keyed by `docId`, capturing pre-write `.bak` + `.json` snapshots in `data/revisions/{docId}/`. Supports text preview, binary metadata inspection, raw `.bak` download, 1-click lock-verified restore, automatic purge on permanent deletion or trash emptying, and configurable retention (`revisions.maxPerDoc` / `revisionsMaxPerDoc`, default 20, range 1–200) in **Settings ➔ General**.
- **`data/` Isolation, Backups & Extension Placement Cleanup (`index.php`, `lib/Core/ExtensionManager.php`, `assets/extensions/tool-backup/`, `lib/Core/DemoManager.php`)**: Protected `data/` subdirectories with dual Apache 2.2/2.4 `.htaccess` guards and `index.php` direct-routing blocks, excluded `data/` during self-updates while including it in full backups, cleared `data/trash` and `data/revisions` on demo resets, and filtered `ExtensionManager::renderHeaderUtilityButtons()` to `dropdown` / `header_menu` placements (keeping `content_footer`, `content_tabs`, and `document_toolbar` tools out of the user dropdown).

---

## [1.20.15] - CanvasFlow - 2026-11-13

### ✨ Reading Canvas, Navigation & Authoring UX Enhancements
- **Collapsible Left & Right Sidebars (`index.php`, `assets/js/core/sidebar.js`, `assets/css/qwiki.css`)**: Added symmetrical sidebar toggle buttons (`#btn-toggle-left-sidebar` and `#btn-toggle-right-toc`) in the document toolbar, smooth animated collapsing on desktop (`>= 769px`), `localStorage` state persistence, and keyboard shortcuts (`[` and `]`) safely guarded against active inputs/editors. Centered `.app-content` (`margin: 0 auto`) and dynamically expanded reading width (`1180px` / `1360px`) when sidebars are collapsed while keeping mobile drawer navigation unaffected.
- **Chapter Navigation Pagers & Header Arrows (`index.php`, `assets/css/qwiki.css`)**: Removed `.toc-nav-buttons` from the Table of Contents sidebar to eliminate section-vs-chapter confusion, replacing them with responsive bottom-of-page **Previous / Next Chapter** pager cards (`.chapter-pager`) and compact quick-flip arrows (`.header-chapter-nav`) in the document header toolbar.
- **Unified Add Document & Add Category Modals (`templates/modals/create_chapter.php`, `create_category.php`, `assets/js/app.js`)**: Promoted **Target Category / Folder** (`#chapter-modal-category`) above the `.modal-tabs` bar with automatic synchronization across all document type tabs (`syncChapterModalCategory()`), plus a dedicated **Place at Top Level (Sidebar Root)** override for Web Links (`#link-root-override`).
- **Interactive Mermaid Diagram Lightbox, Print Rules & AI Directives (`assets/js/app.js`, `assets/css/qwiki.css`, `AGENTS.md`)**: Added a floating diagram toolbar (`.diagram-toolbar`) on Mermaid diagrams with inline Zoom (`+`/`−`/`100%`), SVG Download, and **Expand** to `#mermaid-lightbox-modal` (pan, mouse-wheel zoom, and `Esc` dismissal). Added `@media print` page-break protection (`page-break-inside: avoid`) and documented `flowchart TD` authoring directives in `AGENTS.md`.
- **Native GFM Markdown Alert Callouts (`lib/Core/QwikiParsedown.php`, `assets/css/qwiki.css`)**: Extended `QwikiParsedown` (`blockQuote`, `blockQuoteComplete`) to natively render `[!NOTE]`, `[!TIP]`, `[!IMPORTANT]`, `[!WARNING]`, `[!CAUTION]`, and aliases (`[!INFO]`, `[!HINT]`, `[!SUCCESS]`, `[!DANGER]`, `[!ALERT]`, `[!FAIL]`) into semantic `.markdown-alert` blocks with SVG icons and theme-adaptive styling.

---

## [1.20.14] - ModalFlow - 2026-11-13

### 🗂️ Settings Modals Redesign & Extension Awareness
- **Tabbed Document / Chapter Settings Modal (`templates/modals/edit_chapter.php`)**: Restructured the monolithic document metadata dialog into 4 logically grouped tabs: **General** (title, category placement, type selector, source/file path, replacement upload, and slug), **Display & SEO** (theme, short description, and social share image preview URL), **Sharing & Access** (public sharing, unique share key with one-click regeneration, and document lock protection), and **Collaboration** (conditional tab containing comments and talk policies).
- **Tabbed Category / Folder Settings Modal (`templates/modals/edit_category.php`)**: Reorganized the category settings dialog into 3 clean, focused tabs: **General** (title, description tooltip, and theme), **Access & Security** (visibility permissions, category lock against deletion, and danger zone delete actions), and **Feeds & Features** (category RSS feed URL with copy tool, comments toggle, and talk page toggle).
- **Dynamic Extension Suppression**: Controls for optional extensions (comments via `tool-comments`, talk pages via `tool-talk`, and custom page types via `page-html`/`page-form`) only render when their respective extension is enabled in `qwiki.json`. If neither `comments` nor `talk` is active, the Collaboration tab is omitted completely from the Document modal.
- **Creation Modals Extension Alignment (`create_chapter.php` & `create_category.php`)**: Synchronized new document and category creation dialogs to similarly hide comments and talk page settings when the respective extension is disabled.
- **Category Extension Flag Preservation (`api/admin.php`)**: Defaulted `allowComments` and `allowTalk` parameters to `null` when omitted from form submissions, preventing accidental resets of category-level discussion and commenting settings during routine metadata edits with extensions disabled.
- **Fixed Header & Footer Layout (`assets/css/qwiki.css`)**: Styled both modal cards with responsive flex-column containers (`max-height: 90vh`), an internal `.modal-tab-scroll` container for pane content, and pinned action footers ensuring the "Save" button remains visible regardless of screen height or scroll position.
- **Client-Side Tab State Reset (`assets/js/app.js`)**: Updated modal initialization handlers to automatically reset tabs to the primary General tab upon opening, and added ARIA attribute synchronization (`aria-selected`) across tab clicks.
- **Regression Test Suite (`tests/test_settings_modals_redesign.js`)**: Added automated regression tests verifying tab presence, element persistence, and extension suppression across various toggle configurations.

---

## [1.20.13] - TalkFlow - 2026-11-12

### 🗣️ Wikipedia-Style Editorial Talk Pages Extension
- **Zero-Database Companion Discussions (`assets/extensions/tool-talk/`)**: Built-in utility extension (`tool-talk`) providing companion editorial discussion documents for chapters. Persists topics as flat Markdown files in `data/talk/`, protected by `.htaccess` against direct web access and atomic `flock` locking.
- **Interactive Header Tab Switcher (`assets/extensions/tool-talk/script.js` & `style.css`)**: Injects an accessible `[ 📄 Document | 🗣️ Discussion (N) ]` tab switcher above the content body, keeping public reference reading clean while allowing contributors to switch seamlessly into the discussion workspace.
- **Topic-Based Organization & Quick Replies**: Discussions are structured into topics under standard `## Subject` headings with one-click reply forms, author initials avatars, role badges (`admin`, `editor`, `viewer`), and timestamps.
- **Raw Markdown Editing & Archiving**: Authorized editors and administrators can toggle into full raw Markdown editing mode to refactor discussions, resolve proposals, or archive completed debates.
- **Opt-In Cascading Enablement (Disabled by Default)**: Categories default to disabled (`allowTalk: false`). When an administrator enables Talk Pages on a category, all documents in that category display the Discussion tab unless explicitly disabled per document (`Inherit from category (Default)`, `Enabled`, `Disabled`).
- **LLM Token Discussion Retrieval (`api/llm.php` & `lib/Core/LlmAccess.php`)**: Added dedicated `mode=talk` and `mode=doc&include_talk=1` endpoints allowing AI agents and LLMs to retrieve discussions via LLM Access Tokens in structured JSON or clean Markdown transcripts (`format=markdown`).
- **Automated Test Suite (`tests/talk_test.php` & `tests/test_talk_ui.js`)**: Comprehensive unit and DOM test suites covering directory security, inheritance cascading truth table, topic addition, indented replies, raw markdown saving, XSS stripping, ExtensionManager routing, and LLM token retrieval.

### 🧩 Per-Wiki Extension Management & Tabbed Settings Modal
- **Per-Wiki Extension Toggles & Persistence (`lib/Core/ExtensionManager.php` & `api/admin.php`)**: Added fine-grained enablement checks in `ExtensionManager` with state saved to `extensions` in `qwiki.json`. Maintained full default-on backward compatibility for existing installations while giving subwiki administrators independent authority over their active extension suites.
- **Frontend Asset Stripping & Action Interception**: Disabled extensions automatically have their client scripts and stylesheets excluded from `getFrontendAssets()` (stripping heavy bundles like SunEditor on lean wikis), and backend mutation actions return HTTP 403 Forbidden.
- **Soft Read-Only Protection for Page Types**: Disabling a custom page type (such as HTML or Form) safely hides document creation from the "Add Document" dialog and blocks edit actions while existing documents continue to render safely in read-only mode with an advisory notice banner.
- **Tabbed Settings Modal Redesign (`templates/modals/settings.php` & `assets/css/qwiki.css`)**: Restructured the monolithic Wiki Settings dialog into 5 accessible tabs: General (with native Theme Editor button integration), Access & Security, Extensions (with grouped card switch toggles for Page Types and Tools & Utilities), Email (SMTP), and Feeds & Integrations.
- **Automated Test Suite (`tests/test_extension_management.php` & `tests/test_settings_modal_tabs.js`)**: Comprehensive unit and DOM test suites covering extension resolution, asset stripping, action interception, read-only document rendering, settings persistence, subwiki isolation, and modal tab interactions.

---

## [1.20.12] - CollabFlow - 2026-11-11

### 💬 Chapter & Category Comments Extension
- **Zero-Database Discussion Engine (`assets/extensions/tool-comments/`)**: Built-in utility extension (`tool-comments`) enabling signed-in users (`viewer` and `admin`) to participate in chapter discussions. Stores threads as atomic JSON flat files in `data/comments/`, protected by `.htaccess` against direct web access.
- **Cascading Comment Enablement Hierarchy (`lib/Core/Navigation.php` & `api/admin.php`)**: Commenting can be enabled globally in `qwiki.json`, at the category level via Category Settings (`allowComments: true`), or overridden per chapter (`Inherit from category`, `Enabled`, `Disabled`).
- **1-Level Threaded Discussions**: Supports root chapter comments and single-level indented replies, preventing deep nested indentation while enabling clear, structured discussion.
- **Restricted Markdown & XSS Protection (`assets/extensions/tool-comments/CommentService.php`)**: Parses GitHub-Flavored Markdown (bold, italic, code, blockquotes, lists, links) with real-time preview, while strictly stripping `<script>`, `<iframe>`, inline event handlers, and `javascript:` URIs.
- **Reactive UI & View/Hide Preferences (`assets/extensions/tool-comments/script.js` & `style.css`)**: Injects a theme-styled, accessible comments section below `#content-body`. Users can hide/show comments with single-click toggle and persistence via `localStorage`.
- **Author Identity, Timestamps & Moderation**: Cards display avatar initials, commenter usernames, role badges (`Admin` / `Viewer`), relative time calculation with full ISO hover tooltips, inline author editing with `(edited)` indicators, and soft-delete tombstones when parent comments have replies.
- **LLM Token Discussion Retrieval (`api/llm.php` & `lib/Core/LlmAccess.php`)**: Added dedicated `mode=comments` and `mode=doc&include_comments=1` endpoints allowing AI agents and LLMs to retrieve discussions via LLM Access Tokens in JSON or formatted Markdown transcripts (`format=markdown`). Extension action `ext_comments_get` also validates Bearer tokens while strictly disallowing mutation actions (`403 Forbidden`).
- **Audit Logging Integration**: Actions (`comment_add`, `comment_edit`, `comment_delete`) are logged to `AuditLogger` with actor identity and document slug.
- **Automated Test Suite (`tests/comments_test.php`)**: Comprehensive test suite with 66 assertions covering directory security, inheritance cascading, restricted markdown parsing, threading, edit authorization, tombstoning, ExtensionManager routing, and LLM token retrieval.

### 🌐 Subwiki Documentation Mirroring & Data Loss Protection
- **Decoupled System Docs Mirroring (`lib/Core/SubwikiManager.php`)**: Decoupled documentation synchronization from the folder slug `docs`. Any subwiki can now be designated as an official Qwiki Documentation Mirror via an explicit `isDocSubwiki: true` flag, while regular subwikis named `docs` for company-internal documentation remain completely independent and protected.
- **Anti-Overwrite Protection Guard**: If a subwiki directory already contains user-authored documentation and has not been explicitly marked as a system docs mirror, synchronization is immediately blocked (`requiresForce = true`) to prevent accidental overwriting of custom user content. Overwrite requires explicit confirmation (`force=1` or `--force`).
- **Safe Auto-Updater Integration (`api/admin.php`)**: During one-click system updates (`install_update`), Qwiki automatically re-synchronizes documentation subwikis **only** if they are explicitly flagged with `isDocSubwiki: true`. User-created subwikis (including any custom `/docs/` folders) are skipped and kept intact.
- **Terminal-Free Web Synchronization (`sync-docs.php`)**: Added a web-accessible utility script at the site root allowing administrators on shared hosting without SSH access (e.g., Xneelo Volume plans) to synchronize documentation via a single browser click or scheduled konsoleH cron jobs using `feedAccessToken`.
- **UI Subwiki Alignment (`templates/modals/subwikis.php` & `assets/js/app.js`)**: Added a dedicated option in the "Deploy New Subwiki" modal to designate whether a new subwiki mirrors official Qwiki documentation. Standard subwikis do not render documentation sync triggers, preventing accidental clicks on internal company documentation.
- **Automated Test Suite (`tests/sync_docs_test.php`)**: Added end-to-end tests covering documentation synchronization, symlink-to-copy fallback, token authorization, API dispatch, and anti-overwrite protection of custom user documentation.

---

## [1.20.11] - FormulaFlow - 2026-11-10

### 📐 LaTeX Math Protection & Editor Integrity
- **Intelligent LaTeX Math Detection (`assets/js/app.js`)**: Implemented `containsLatexMath()` to detect mathematical expressions including centered display blocks (`$$...$$`), standard LaTeX bracket delimiters (`\[...\]`, `\(...\)`), inline equations (`$...$`, excluding pure currency amounts), and recognized TeX commands (`\frac`, `\sum`, `\int`, `\sqrt`, `\Delta`, `\to`, `\approx`, etc.) outside of fenced and inline code blocks.
- **WYSIWYG Corruption Shield (`assets/js/app.js`)**: Extended editor protected mode to encompass documents containing LaTeX math expressions. Because ProseMirror-based WYSIWYG serializers lack native LaTeX parsing and escape TeX syntax upon serialization (e.g. escaping underscores `_` to `\_`, doubling backslashes `\` to `\\`, or inserting spaces in macro names), documents with math are automatically initialized in **Markdown Mode (Live Preview)** with a `[LATEX / MATH]` notice banner. Mode switching to WYSIWYG is safely blocked with actionable user feedback.
- **User Guide Documentation (`content/user-guide/managing-content.md` & `demo-data/content/user-guide/managing-content.md`)**: Updated the LaTeX and mathematical notation documentation to detail the WYSIWYG mode shield and automatic Markdown mode enforcement.

### 🖨️ Print & PDF Layout Optimization & Dynamic Scaling
- **Print Typography & Ink Optimization (`assets/css/qwiki.css`)**: Configured `@page` margins (`12mm 15mm 15mm 15mm`) and reduced base print font size to 10pt (1.45 line height) with proportionally scaled headings. Resets all text to solid dark contrast (`#0f172a`) and forces clean white backgrounds regardless of active screen theme, preventing washed-out text and toner-heavy dark backgrounds on printouts.
- **Table & Diagram Width Constraints (`assets/css/qwiki.css`)**: Constrained tables to 100% width with automatic table layouts, wrapping cells, and repeating `<thead>` page breaks. Constrained Mermaid and Svgbob SVGs to `max-width: 100%; height: auto` so visual architecture diagrams shrink naturally to fit printable page widths.
- **Dynamic Monospace & Table Scaling (`assets/js/app.js`)**: Integrated dynamic scaling hooks into the toolbar print handler and browser `beforeprint`/`afterprint` lifecycle events. Monospace `<pre>` code blocks with long lines (>96 characters) are scaled down proportionally between 7.7pt and 4.5pt, while oversized data tables exceeding printable bounds are scaled via CSS transforms, preventing ASCII matrices and wide data tables from clipping off the page edge. Original styles are seamlessly restored post-print.
- **Embedded HTML Document Alignment (`assets/extensions/page-html/script.js`)**: Injected matching print stylesheets and scaling hooks into embedded iframe HTML documents, ensuring consistent typography, contrast, and diagram constraints when printing via the HTML viewer toolbar.

### 🧪 Automated Test Suite Enhancements
- **Print Scaling & Pre Downscaling Suite (`tests/test_print_scaling.js`)**: Added automated headless tests verifying CSS print media rules, monospace font-size scaling on wide ASCII blocks, diagram SVG max-width constraints, and clean style restoration post-print.
- **LaTeX Math Preservation Suite (`tests/test_math_preservation.js`)**: Added automated unit tests verifying safe handling of currency numbers (`$50`, `$1,000`, `$4.99`), fenced code blocks containing math examples, and exact detection of single-line, multi-line, inline, and macro-based LaTeX expressions.

---

## [1.20.10] - AccessFlow - 2026-11-10

### 🔐 Authentication Gateway & Self-Service Account Recovery
- **Dedicated Frontend Recovery Views (`index.php`)**: Built-in recovery card interfaces for `action=reset_password` and `action=verify_email`. When users navigate with valid reset or verification tokens, Qwiki presents purpose-built gateway cards for password reset (with confirmation fields and inline status indicators) or email verification confirmations without rendering the default login form or exposing sidebar navigation.
- **Zero-Leakage Private Wiki Gateway Routing (`index.php`)**: Password reset and email verification workflows remain accessible on private portals without requiring guest authentication or bypassing boundary protection, ensuring seamless user recovery across locked and open wikis.

### 📐 Mathematical Notation & Parser Stability
- **Immediate Single-Line Display Math Termination (`lib/Core/QwikiParsedown.php`)**: Explicitly mark single-line display math blocks (`$$ formula $$`) with `'closed' => true` in `QwikiParsedown::blockMath()`. Prevents Parsedown from continuable line consumption into the math element's `data-tex` attribute, ensuring subsequent paragraphs, lists, and equations render cleanly in document flow without KaTeX syntax failures.

### 🧪 Automated Test Suite Enhancements
- **LaTeX Display Math Preservation (`tests/test_latex_rendering.php`)**: Regression tests verifying single-line display equations close immediately and do not swallow following prose, lists, or consecutive equations.
- **Gateway Recovery Flow Tests (`tests/test_privacy_and_access_restrictions.php`)**: Added coverage for `reset_password` and `verify_email` gateway rendering, verifying proper form presentation, error messaging on invalid tokens, and strict omission of the login form and sidebar on private portals.
- **Modular JS Storage Suite Alignment (`tests/test_sidebar_scroll_persistence.js` & `tests/test_sidebar_search_clear.js`)**: Aligned DOM evaluation in automated headless tests to inspect `assets/js/core/sidebar.js` and `assets/js/core/search.js` following the modular JavaScript refactoring.

---

## [1.20.9] - MetaFlow - 2026-11-04

### 📑 YAML Frontmatter Parsing & Interactive Metadata Widget
- **Pure-PHP Zero-Dependency Frontmatter Parser (`lib/Core/MetadataManager.php`)**: Built-in parser (`MetadataManager::parseFrontmatter`) extracting YAML frontmatter delimited by `---` blocks. Reliably parses scalar types (strings, single/double quotes, booleans, integers, floats, nulls), inline arrays (`[tag1, tag2]`), multiline lists (`- item`), nested mappings, and comments while cleanly separating document body content.
- **Interactive Metadata Presentation Widget (`lib/Core/MetadataManager.php` & `assets/css/qwiki.css`)**: In markdown documents with frontmatter, renders an accessible, theme-aware `<details class="qwiki-frontmatter">` widget above the document content. Features property count badges, key-value table presentation, specialized value formatters (boolean pills, tag chips, code spans, URLs), and a nested raw YAML disclosure.
- **Configurable Display Modes (`lib/Core/ExtensionManager.php`)**: Supports global display configuration via `frontmatter` in `qwiki.json`:
  - `collapse` (default): Rendered in a sleek collapsed `<details>` accordion.
  - `expand`: Rendered pre-expanded.
  - `hidden`: Frontmatter is stripped completely from view while preserving clean markdown rendering.
- **Metadata-Safe SEO & OpenGraph Resolution (`lib/Core/MetadataManager.php`)**: `MetadataManager::resolveArticleMetadata()` now strips frontmatter blocks when extracting document paragraphs for descriptions, preventing raw YAML leakage (e.g. `title: ...`) into social share cards and meta descriptions. Dynamically falls back to frontmatter `tags` and `keywords` for article SEO tags.
- **Remote Content & WYSIWYG Editor Preservation (`lib/Core/RemoteContentManager.php` & `assets/js/app.js`)**:
  - Remote federated document caches sanitize frontmatter headers to avoid nested frontmatter widgets during transclusion.
  - Inline Toast UI editor maintains frontmatter integrity when switching between Markdown and WYSIWYG editing tabs.

### 🧪 Automated Test Suite Enhancements
- **Frontmatter & Metadata Test Suite**: Added `tests/test_frontmatter.php` with 33 unit tests validating parsing accuracy, types, multiline arrays, widget rendering, SEO description fallbacks, and extension config modes.

---

## [1.20.8] - MediaFlow - 2026-11-03

### 🎬 Video & Media Asset Ingestion in Publishing API
- **Direct Video Asset Uploads (`api/publish.php`)**: Expanded publishing API asset ingestion to support video formats (`mp4`, `webm`, `ogg`, `ogv`, `mov`) in addition to web images (`png`, `jpg`, `jpeg`, `gif`, `svg`, `webp`). Video uploads are automatically partitioned into dedicated `uploads/videos/` storage, while image assets are routed to `uploads/images/`.
- **Multi-Alias Action & Key Flexibility (`api/publish.php`)**: Handlers now accept `action=upload_asset`, `upload_media`, and `upload_image`, dynamically recognizing `file`, `asset`, or `image` multi-part file keys.
- **Canonical Media URL Resolution (`api/publish.php`)**: Upload responses return relative asset paths, full canonical URLs resolved via `Config::getBaseUrl()`, safe sanitized filenames, and media labels for immediate embedding in markdown (`[Caption](uploads/videos/...)` / `![Alt](uploads/images/...)`) or HTML documents.
- **Brand Logo & Share Bar Image Aspect Sizing (`assets/css/qwiki.css`)**: Added responsive image scaling rules for `.brand-logo img` and `.share-bar-brand img` (`width: 100%; height: auto; object-fit: contain; display: block;`), ensuring crisp rendering without distorted aspect ratios across diverse custom logos.

### 🧪 Automated Test Suite Enhancements
- **Media Asset Upload Integration Tests (`tests/test_subwiki_templates_deployment.php`)**: Added test assertions verifying `action=upload_asset` uploads for MP4 video assets, ensuring proper routing to `uploads/videos/`, disk persistence, and URL generation.

---

## [1.20.7] - SlugFlow - 2026-10-31

### 📁 Category Creation UX & Intelligent Slug Management
- **True Optionality & Fallback (`api/admin.php`)**: Resolved an issue where empty string submissions for optional category slugs triggered a misleading validation failure (`Category title is required`). Category creation now gracefully falls back to generating a URL-safe slug from the category title via `Config::makeSlug()`.
- **Intelligent Collision Auto-Incrementation (`api/admin.php` & `lib/Core/Navigation.php`)**: When auto-generating category slugs, collisions with existing categories or documents automatically resolve with numeric incrementation (e.g. `category-1`, `category-2`) via `Navigation::generateUniqueSlug()`, preventing accidental creation failures.
- **Reserved Directory Name Shielding (`api/admin.php`)**: System-reserved routes (`api`, `content`, `assets`, etc.) are automatically prefixed (e.g. `cat-api`) during auto-generation or rejected with actionable feedback if submitted as explicit custom slugs.
- **Real-Time Slug Auto-Generation & Decoupled Customization (`assets/js/app.js` & `templates/modals/create_category.php`)**:
  - Typing a category title dynamically auto-populates the slug in real time with an active mode indicator (`(Auto-generated)`).
  - Editing the slug input switches to `(Custom)` mode and uncouples auto-generation to protect user overrides; clearing the input recouples back to title synchronization.
  - Dynamically updates storage folder previews (e.g. `Storage folder: content/parent/new-category/`) in real time based on parent category selection and current slug.
- **Pre-Submission Availability Feedback (`api/admin.php` & `assets/js/app.js`)**: Added `check_category_slug` endpoint providing instant debounced validation hints (`✓ Slug is available`, `⚠️ Slug is in use; will auto-save with increment`, or `✗ Slug unavailable`).
- **Sidebar State Preservation (`assets/js/app.js`)**: Automatically expands newly created categories and their parent folders in the sidebar upon creation.
- **Dialog Layout Reorganization (`templates/modals/create_category.php`)**: Restructured the category creation modal to follow a logical hierarchy: Title ➔ Parent Category ➔ Folder / URL Slug with live path preview ➔ Category Description.

### 🧪 Automated Test Suite Enhancements
- **Category Creation UX Test Suite**: Added `tests/test_category_creation_ux.php` verifying empty slug creation, auto-increment collision resolution, custom slug collision enforcement, reserved word shielding, live `check_category_slug` validation, and nested category provisioning.

---

## [1.20.6] - ShieldFlow - 2026-10-30

### 🛡️ Document Access Control & Secure Raw View Pipeline
- **Web Server Document Repository Lockdown (`.htaccess` & `content/.htaccess`)**: Added root `.htaccess` rewrite rule `RewriteRule (^|/)content(/|$) - [F,L]` and provisioned `content/.htaccess` (`Require all denied` / `Deny from all`) to permanently prevent unauthenticated direct static file serving of `.html`, `.pdf`, `.md`, and `.json` documents from disk across standalone roots, subwikis, and multitenant subfolder instances.
- **Multi-Tenant Static Asset Bypass (`.htaccess`)**: Added `RewriteCond %{QUERY_STRING} !view=raw [NC]` to prevent false-positive 404 static asset errors when requesting document raw views (e.g. clean URLs ending in `.pdf?view=raw`), allowing legitimate document requests to route through the front-controller.
- **Auto-Provisioned Content Protection (`lib/Core/Config.php`, `lib/Core/DemoManager.php`, & `lib/Core/SubwikiManager.php`)**: Added `demo-data/htaccess-content` ensuring fresh installations, subwikis, and existing deployments automatically self-heal and place `content/.htaccess` if absent. Updated `SubwikiManager::deploySubwiki()` and `SubwikiManager::cascadeUpdates()` to automatically copy and provision `content/.htaccess` and `.htaccess` with multi-tenant core fallbacks.
- **Application Front-Controller Interception & API Delegation (`index.php`)**: Directly intercepts any front-controller path matching `(^|/)content(/|$)` with `403 Forbidden` (`Access denied.`), providing defense-in-depth across non-Apache environments (Nginx, Caddy, and PHP dev server) across subwikis and tenant prefixes. Added fallback request path parsing from `PATH_INFO` and `REQUEST_URI` ensuring reliable front-controller API delegation and path routing in hosted multi-tenant environments.
- **Authorized Raw View Document Streaming (`lib/Core/DocumentService.php` & `index.php`)**:
  - Implemented `DocumentService::streamDocumentRaw()` for authenticated document delivery via `?view=raw`.
  - **Share Mode**: Validates secret `shareKey` integrity before streaming shared documents; rejects invalid or revoked tokens with `404 Not Found` or `403 Forbidden`.
  - **Standard Wiki Mode**: Enforces site-level (`requireLoginToView`) and granular document/category permissions (`logged_in`, `admin_only`) prior to serving content.
  - **Runtime Base URL Normalization & Multi-Tenant Asset Rewriting**: Dynamically injects/normalizes `<base href="...">` to match the application's base URL, ensuring relative assets (`uploads/`) and print styles render accurately in isolated browser tabs and iframes. In hosted multi-tenant mode (`QWIKI_ASSETS_URL`), automatically rewrites relative `assets/` references to point to the shared central core assets directory.
- **Secure Full-Tab & Embed Routing (`assets/extensions/page-html/renderer.php` & `lib/Core/ExtensionManager.php`)**:
  - Refactored the HTML "Open in Full Tab ↗" button and iframe `src` to route via authorized endpoints (`?share=...&view=raw` or `/category/slug?view=raw`) instead of exposing raw `content/` filesystem paths.
  - Aligned PDF viewer iframe and download button to route through the authenticated `?view=raw` pipeline.

### 🧪 Automated Test Suite Enhancements
- **Repository Access & Raw View Security Test Suite**: Added `tests/test_raw_view_security.php` verifying web server `.htaccess` rules, front-controller `content/` blocking, private wiki gateway enforcement on raw views, valid vs. invalid share token handling, runtime base href injection, and renderer URL generation.

---

## [1.20.5] - ThemeFlow - 2026-10-28

### 🎨 Multi-Tenant Theme Engine & Centralized Customization
- **Multi-Source Theme Discovery (`api/admin.php`)**: `list_themes` now aggregates central core predefined themes (`_core/assets/css/`), local instance themes, and tenant-specific custom themes (`uploads/themes/`), ensuring predefined themes are immediately accessible for inspection and selection across subwikis and shared-core deployments.
- **Core-Safe Theme Inspection & Loading (`api/admin.php`)**: `get_theme` dynamically resolves requested stylesheets across tenant uploads and central core directories, allowing administrators to inspect and use core predefined themes as starting templates without permission errors.
- **Isolated Customization Persistence (`api/admin.php`)**: Saving custom themes in multi-tenant mode (`QWIKI_BASE_DIR`) writes directly to the tenant's private storage (`$baseDir/uploads/themes/`), preserving central core stylesheets and preventing cross-tenant contamination.
- **Dynamic Theme URL Routing (`lib/Core/Config.php` & `index.php`)**: Introduced `Config::getThemeUrl()` to seamlessly route tenant custom themes (`uploads/themes/theme-*.css`) through tenant-relative URLs while serving central predefined themes via `QWIKI_ASSETS_URL` (`/_core/assets/css/theme-*.css`).

### 🧪 Automated Test Suite Enhancements
- **Multi-Tenant Theme Test Suite**: Added `tests/test_theme_multitenant.php` covering theme aggregation, core theme reading, tenant custom theme persistence, and two-tier URL resolution.

---

## [1.20.4] - AuditFlow - 2026-10-25

### 📜 Activity & Access Log Extension & Audit Engine
- **Non-Blocking Append-Only JSON Lines Engine (`lib/Core/AuditLogger.php`)**: Built-in audit logging engine writing structured JSON Lines events to monthly partitioned files (`content/.logs/activity-YYYY-MM.jsonl`) protected by Apache `.htaccess` (`Order allow,deny\nDeny from all\n`).
- **Administrative Audit Dashboard (`tool-activity-log`)**: Header menu utility extension providing an interactive audit modal with metric summary cards, real-time event filtering (by category, event action, user, and date range), full-text detail searching, and top shared document analytics.
- **GDPR-Compliant IP Privacy Modes**: Configurable client IP capture modes (`hash` for 12-char SHA-256 hashes, `masked` for subnet masks, or `raw` for internal telemetry) configurable in Site Settings.
- **Compliance CSV Export & Retention Pruning**: 1-click CSV log export for external security audits and SIEM ingestion, paired with automated retention pruning (default 30 days) and manual purge controls.
- **Comprehensive Lifecycle Event Tracking**: Automatically logs authentication (logins, logouts, 2FA challenges/failures, password resets), document and category operations (create, edit, move, delete, soft locks/takeovers), share link visits (document slugs, share keys, referrers), and system operations.

### 🧪 Automated Test Suite Enhancements
- **Activity Log Test Suite**: Added `tests/activity_log_test.php` verifying log directory security, IP anonymization modes, share access and auth event recording, log querying, statistical aggregations, and ExtensionManager integration.
- **Clean Release Verification**: Added `AuditLogger.php` and `tool-activity-log` manifest checks to `tests/clean_release_test.php`.

---

## [1.20.3] - PrivacyFlow - 2026-10-23

### 🛡️ Full-Page Authentication Gateway & Privacy Scoping
- **Dedicated Full-Page Authentication Gateway**: When `requireLoginToView` is active, unauthenticated guests are greeted with a dedicated, distraction-free authentication gateway (`.auth-gateway-wrapper` and `.auth-gateway-card`). All application chrome—sidebar navigation, search bar, breadcrumbs, table of contents, action toolbars, and administrative modals—is completely omitted to prevent metadata and hierarchy disclosure.
- **Search Engine & Crawl Protection**: Automatically injects `<meta name="robots" content="noindex, nofollow">` and standardizes the page title to `— Sign In` when the gateway is active.
- **Search API Privacy Shield**: `api/search.php` now strictly denies search queries for guests when `requireLoginToView` is enabled, returning an empty result set without querying backend indexes.
- **Granular Document-Level Visibility & Silent Omission**:
  - `lib/Core/Navigation.php`: Implemented strict silent omission for documents configured with `visibility: 'logged_in'` or `visibility: 'admin_only'` across sidebar rendering, sequential reader links (`flattenNavTree`), category hierarchies (`getCategoriesHierarchy`), and document lookups (`findChapterAndPath`).
  - `api/search.php`: Search results now filter out restricted documents and categories for guests and viewers in real-time.
- **Direct Route Access Guarding**: Directly navigating via URL to a restricted document or category inside a public wiki renders a clean "Access Restricted" gate while preserving layout security and preventing category or sidebar structure leakage.

### 🧪 Automated Test Suite Enhancements
- **Privacy & Access Restrictions Test Suite**: Added `tests/test_privacy_and_access_restrictions.php` asserting gateway DOM suppression, robots meta enforcement, search API privacy shields, granular document silent omission, and direct route guarding.

---

## [1.20.2] - FocusFlow - 2026-10-20

### 🎯 Drag-Safe Modal Backdrop & Focus Interactions
- **Prevent Accidental Backdrop Dismissal**: Resolved an issue where selecting text inside inputs or dragging elements inside modal dialogs and releasing the mouse outside on the backdrop triggered an unintended modal close. The core modal controller (`assets/js/core/modals.js`) now tracks mousedown origins, ensuring backdrop dismissals only fire on intentional clicks initiated directly on the backdrop.
- **Extension Modal Hardening**: Applied the drag-safe backdrop dismissal pattern across utility extensions including Backup (`tool-backup`), Media Gallery (`tool-gallery`), and Gemini AI Assistant (`tool-gemini-assistant`).
- **Modal Lifecycle Normalization**: Hardened `close()` and `closeAll()` in `assets/js/core/modals.js` to clear both `.open` and `.active` classes and reset inline `display: flex` styles across all core and extension dialogs.

### 🧪 Automated Test Suite Enhancements
- **Modal Backdrop Dismissal Test Suite**: Added `tests/test_modal_backdrop_dismissal.js` validating that text selection and drag-and-release outside modal cards do not dismiss dialogs, while genuine backdrop clicks, close buttons, and Escape key presses behave correctly across core and extension modals.
- **Gemini Dialog Open Tests**: Updated `tests/test_gemini_dialog_open.js` to target extracted template partials (`templates/modals/settings.php` and `templates/modals/llm_keys.php`).

---

## [1.20.1] - DeployFlow - 2026-10-15

### 🩹 Subwiki Deployment & Template Resolution Fix
- **Resilient Subwiki Template Fallback**: In `index.php`, modal template inclusion now dynamically resolves `$templatesDir = is_dir(__DIR__ . '/templates') ? (__DIR__ . '/templates') : (dirname(__DIR__) . '/templates');`. If a subwiki is deployed without a local `templates/` directory, it automatically and seamlessly falls back to the parent wiki's template partials without breaking modal dialog rendering.
- **Subwiki Provisioning & Update Cascade Hardening**: Updated `SubwikiManager::deploySubwiki` and `SubwikiManager::cascadeUpdates` in `lib/Core/SubwikiManager.php` to include the `templates/` directory during standalone subwiki provisioning and cascading update propagation.
- **Publish API Image Upload Action**: Added `upload_image` action handler in `api/publish.php` supporting authorized image uploads (`png`, `jpg`, `jpeg`, `gif`, `svg`, `webp`), canonical base URL derivation via `Config::getBaseUrl()`, and safe disk persistence in `uploads/images/`.

### 🧪 Automated Test Suite Hardening
- **Subwiki Templates Deployment Test Suite**: Added `tests/test_subwiki_templates_deployment.php` asserting standalone subwiki template deployment, parent template fallback resolution, cascading update restoration, and API image upload validation.
- **Anchor & Contrast Test Suite**: Updated `tests/anchor_and_contrast_test.php` to directly load decoupled `lib/Core/QwikiParsedown.php`.

---

## [1.20.0] - ModularFlow - 2026-10-15

### 🏗️ Separation of Concerns & Core Decoupling
- **Decoupled Markdown Engine (`lib/Core/QwikiParsedown.php`)**: Extracted the 450-line inline Parsedown extension out of `index.php` into `\Qwiki\Core\QwikiParsedown` (with backward-compatible root alias `QwikiParsedown`). Cleanly encapsulates LaTeX inline math (`$...$`), KaTeX display math (`$$...$$`), Unicode symbol replacements (`\to`, `\alpha`, `\degree`, etc.), and anchor heading IDs.
- **Dedicated SEO & Metadata Manager (`lib/Core/MetadataManager.php`)**: Extracted OpenGraph, Twitter Cards, canonical URL derivation, and metadata parsing into `MetadataManager::resolveArticleMetadata()` and `renderTags()`.
- **Dedicated Document Lifecycle Service (`lib/Core/DocumentService.php`)**: Extracted document status badge and review docket sanitization into `DocumentService::sanitizeHtmlDocumentStatus()`.
- **Canonical Tree Manipulation Service (`lib/Core/Navigation.php`)**: Consolidated tree mutations (`insertChapterIntoNode`, `updateChapterInNode`, `deleteChapterFromNode`, `upsertChapterIntoNode`, `updateNodeMeta`, `deleteNodeRecursive`, `findTargetFolder`, `isSafeUrl`) into `Navigation`, eliminating duplicate recursive implementations across `api/admin.php` and `api/publish.php`.
- **Harmonized URL & Session Bootstrapping**: Standardized `Auth::getBaseUrl()` to delegate to `rtrim(Config::getBaseUrl(), '/')` and standardized `api/feed.php` to use `Config::load()` and `Auth::startSession()`.

### 🪟 View Layer Deconstruction (Modals to Partials)
- **Extracted 17 Modal Partials (`templates/modals/*.php`)**: Modularized all inline modal dialogs from `index.php` into dedicated template partials (`login.php`, `forgot_password.php`, `share.php`, `users.php`, `llm_keys.php`, `create_category.php`, `edit_category.php`, `edit_link.php`, `create_chapter.php`, `edit_chapter.php`, `replace_document.php`, `upload_conflict.php`, `settings.php`, `subwikis.php`, `user_profile.php`, `theme_editor.php`, `update_available.php`).
- **Dramatic Template Reduction**: Reduced `index.php` by over 56% (from 2,137 lines down to 940 lines).
- **Viewer Profile & 2FA Access Bug Fix**: Fixed conditional nesting logic so non-admin viewer users can now open and manage their user profile, email verification, and 2FA TOTP authentication.

### ⚡ Modular Frontend Subsystems (`assets/js/core/`)
- **Theme Subsystem (`assets/js/core/theme.js`)**: Isolated theme toggling, cookie/localStorage persistence, and Mermaid/Toast UI synchronizers into `window.QwikiApp.theme`.
- **Sidebar Subsystem (`assets/js/core/sidebar.js`)**: Isolated mobile drawer toggle, draggable resize engine, accordion state collapse/expand persistence, and scroll position restoration into `window.QwikiApp.sidebar`.
- **Search Subsystem (`assets/js/core/search.js`)**: Isolated debounced sidebar search, dynamic document filtering, and category auto-expansion into `window.QwikiApp.search`.
- **Modals Subsystem (`assets/js/core/modals.js`)**: Isolated modal open/close lifecycles, backdrop click dismissals, escape key dismissal, and user dropdown toggling into `window.QwikiApp.modals`.
- **Zero-Build Vanilla Architecture**: All frontend modules operate cleanly in the browser without build steps, bundlers, or transpilations while preserving global helper aliases.

### 🧪 Automated Test Suite Enhancements
- **Clean Release Verification**: Added new modular core classes (`QwikiParsedown.php`, `MetadataManager.php`, `DocumentService.php`), frontend modules (`assets/js/core/theme.js`), and modal partials (`templates/modals/*.php`) to `tests/clean_release_test.php`.
- **Direct Test Imports**: Updated `tests/test_latex_rendering.php` to directly import `lib/Core/QwikiParsedown.php` rather than executing regex `eval()` extractions from `index.php`.
- **Full Suite Green**: 100% pass rate maintained across all 25+ unit and integration test suites.

---

## [1.19.4] - BrandFlow - 2026-10-14

### 🌐 Subwiki Header Breadcrumbs & Brand Wayfinding
- **Dual-Level Brand Header Breadcrumb**: In subwikis, the top-left header brand transforms into a parent/subwiki breadcrumb group. The company logo links directly back to the parent wiki (`parentUrl` with dynamic parent title fallback), followed by a `/` separator and an interactive subwiki badge (`.brand-subwiki-badge`) linking to the subwiki's own root.
- **Share Mode Provenance Indicators**: When viewing shared documents (`?share=...`) within a subwiki, the top reader bar displays a complementary subwiki context badge (`.brand-subwiki-badge-share`) next to the brand logo.
- **Responsive Mobile Scaling**: Subwiki brand badges gracefully scale with text ellipsis and tooltips on mobile viewports (`max-width: 130px`, down to `max-width: 95px` on small devices).

### 👥 Dual Sign-in & Administrative Email Verification
- **Dual Sign-in (Username or Email)**: Users and administrators can now authenticate using either their account username or their configured email address with case-insensitive resolution. Seamlessly hands off to 2FA TOTP challenges and preserves the canonical username in the active session.
- **Instant Admin Email Verification**: Administrators can now directly mark user email addresses as verified by clicking **`✓ Verify`** next to unverified accounts in the **`👥 Users`** modal, calling `action=update_user_email` with `markVerified=1` without requiring outbound SMTP tokens or manual email roundtrips.

### 🧪 Automated Test Coverage
- `tests/subwiki_header_breadcrumb_test.php`: Automated test suite verifying parent wiki logo rendering, subwiki header breadcrumb generation, parent return link, subwiki badge root link, and share mode subwiki badge.
- `tests/password_reset_test.php`: Added Test 10 verifying dual sign-in by username and email (case-insensitive), role establishment, invalid credential rejection, and TOTP 2FA challenge handoff.

---

## [1.19.3] - MailFlow - 2026-10-13

### 📧 SMTP Credential Retention & Outbound Reset Diagnostics
- **SMTP Password Retention on Update**: In `api/admin.php` (`save_smtp`), saving server settings without providing a new password automatically retains the existing configured password, preventing accidental relay disconnection when updating ports, hostnames, or sender names.
- **Detailed Password Reset Diagnostics**: In `lib/Core/Auth.php` (`requestPasswordReset`), added targeted server error logging for outbound delivery failures, missing emails, unverified email accounts, and non-existent users, while maintaining identical generic responses to the client for enumeration security.

### 🧪 Automated Test Coverage
- `tests/password_reset_test.php`: Added Test 9 validating SMTP password retention across configuration updates and non-blocking diagnostic logging for unconfigured or unknown user identifiers.

---

## [1.19.2] - CleanFlow - 2026-10-12

### 🧹 Multi-Stage Source Sanitization & Review Docket Cleaning
- **Comment Boundary Stripping**: Enhanced `Navigation::sanitizeHtmlDocumentStatus` to cleanly remove explicit boundary blocks (`<!-- QWIKI_DRAFT_START -->...<!-- QWIKI_DRAFT_END -->`) during release publishing.
- **Review Docket Banner & Table Removal**: Added targeted regex cleaning to permanently strip audit docket banners (`review-docket-banner`, `qwiki-review-docket`, `#gerhard-review-docket`), orphan docket tables (`docket-table`), checklist blocks, and feedback boxes when publishing with `clean_source=true`.
- **Refined Watermark & Marker Patterns**: Broadened container tag matching across `<aside>`, `<header>`, `<footer>`, and `<article>` to eliminate nested draft watermarks while preserving valid document content.

### 🧪 Automated Test Coverage
- `tests/test_lifecycle_status.php`: Added automated assertions verifying multi-stage boundary comment, docket banner, checklist, and table purging under `cleanSource` (33/33 passing).

---

## [1.19.1] - 2026-10-11

### 🎨 Accessible UI Contrast & Legibility
- **WCAG AA Status Dropdown Contrast**: Enhanced typography, borders, and hover backgrounds in the document header lifecycle status dropdown to satisfy WCAG AA contrast (13.98:1 on dark mode `#1e293b`).
- **Active Status Checkmarks**: Added active indicators (`✓`) in the status dropdown menu to reflect the currently assigned lifecycle state.
- **Resilient CSS Variables**: Added `--text-color: var(--text-primary)` compatibility alias in `qwiki.css` to prevent unstyled text in custom theme extensions.

---

## [1.19.0] - LifecycleFlow - 2026-10-11

### 🏷️ Document Lifecycle Status Architecture & Release Workflow
- **Four-Stage Document Lifecycle**: Added native workflow status management across documents (`draft`, `review`, `published`, `archived`) with schema validation (`Navigation::VALID_STATUSES`) and default `published` fallback.
- **Interactive Document Status Controls**: Document headers feature an administrative status dropdown menu enabling instant state changes with real-time UI badge updates (`badge-status-draft`, `badge-status-review`, `badge-status-published`, `badge-status-archived`).
- **Accessible Dropdown Contrast & Legibility**: Polished lifecycle dropdown typography, hover states, and theme variable inheritance to satisfy WCAG AA contrast (13.98:1 on dark mode `#1e293b`), adding dynamic active indicators (`✓`).
- **Sidebar Status Indicators**: Administrators see subtle status indicators (`●`) on draft, in-review, and archived documents in the navigation tree for rapid discovery of pending content.
- **Automated Source Cleaning & Watermark Removal**: Transitioning a document to `published` with `clean_source=true` automatically strips draft watermarks, review dockets, and temporary notes (`[data-qwiki-draft]`, `.qwiki-draft`, `.qwiki-watermark`, `.watermark-draft`) from HTML files on disk while updating root `<html data-qwiki-status="published">`.
- **Administrative Lifecycle Endpoint (`action=set_chapter_status`)**: Integrated into `api/admin.php` with role enforcement, document protection safeguards, and updater tracking (`statusUpdatedAt`, `statusUpdatedBy`, `approver`, `note`).

### 🚀 Extended Headless Publishing API
- **Lifecycle Status Endpoint (`action=set_status` / `update_status`)**: Programmatically set document states with approver tracking and clean source options via `api/publish.php`.
- **Status Payload Integration**: Standard `publish_doc` requests now accept `status`, `approver`, `approverNote`, and `clean_source`.
- **Chapter Discovery & Listing (`action=list_chapters` / `get_chapters`)**: Discover chapters by category or globally, returning metadata, formats, share keys, and companion translations.
- **Safe Document Deletion (`action=delete_chapter` / `remove_chapter`)**: Programmatically remove chapters from `qwiki.json` and purge associated files from disk with strict path traversal validation.
- **Share Key Resolution Endpoint (`action=resolve_share_key`)**: Resolve 16-hex `shareKey` tokens to canonical chapter slugs, categories, and direct URLs.
- **Share Key Stability & Idempotency**: Document updates strictly preserve existing cryptographic `shareKey` tokens unless explicitly overridden.

### 🧪 Automated Test Coverage
- `tests/test_lifecycle_status.php`: 27 automated assertions testing chapter status updates, metadata retention, HTML DOM sanitization, clean-source watermark purging, and publish API endpoints.
- `tests/test_headless_html_publish.php`: Extended test suite with 12 new assertions covering chapter listing, chapter deletion, disk cleanup, and share key resolution (69/69 passing).

---

## [1.18.2] - DocUpdateFlow - 2026-10-10

### 🔄 Idempotent Document Publishing & Slug Stability
- **In-Place Document Updates (`update=true` / `overwrite=true`)**: External automation pipelines and CLI publishing tools can now update existing documents in place without incrementing numeric suffixes (`-1`, `-2`). Reuses and preserves existing `shareKey` so external references and bookmarks never break.
- **Explicit Document Slug Parameter (`slug`)**: `api/publish.php` now accepts an explicit `slug` parameter in POST payloads, honoring caller-provided slugs directly instead of strictly deriving them from document titles.
- **Automated Orphaned File Deletion on Chapter Removal**: In `api/admin.php`, deleting a document chapter now purges the corresponding file from disk under `content/`, preventing orphaned file collisions during subsequent publishing.

### 🧪 Automated Test Coverage
- `tests/test_headless_html_publish.php`: Extended test suite with 9 new automated assertions verifying document update idempotency, slug preservation, share key stability, and disk content synchronization (57/57 passing).

---

## [1.18.1] - PublishFlow - 2026-10-10

### 🚀 Headless Publishing Category Management & Dual Authentication
- **Multi-Token Authorization Pipeline**: `api/publish.php` now accepts requests authenticated either with the site-wide `publishApiKey` or any active LLM access key (`qwk_llm_...`) configured in `qwiki.json`. Automatically tracks usage via `LlmAccess::updateLastUsed()`.
- **Dynamic Category Provisioning (`action=create_category` / `add_book`)**: External automation pipelines, AI agents, and CI/CD tools can programmatically create top-level or nested documentation categories on the fly, automatically generating directories on disk and registering nodes in `qwiki.json`.
- **Idempotent Category Metadata Synchronization**: When creating a category whose slug is already taken, or updating an existing category (`action=update_category` / `edit_category`), category titles and descriptions are dynamically updated in `qwiki.json` without duplicating tree nodes or filesystem paths.
- **Category Discovery Endpoint (`action=list_categories` / `get_books`)**: Headless callers can discover available categories, titles, descriptions, and relative folder paths.
- **Parent Category Resolution**: Safely resolves nested folder paths via `parentId` with path-traversal validation and automatic recursive directory provisioning.

### 🧪 Automated Test Coverage
- `tests/test_headless_html_publish.php`: Extended test suite with 7 new automated assertions verifying LLM key authentication, automated category provisioning, nested folder creation, category listing, and idempotency guarantees.

---

## [1.18.0] - AuthFlow - 2026-10-08

### 🛡️ Native RFC 6238 Two-Factor Authentication (2FA / TOTP)
- **Zero-Dependency Pure PHP Implementation**: Full RFC 6238 TOTP engine (`lib/Core/Totp.php`) implemented natively in pure PHP with RFC 4226 HMAC counter math and Base32 encoding/decoding.
- **Broad Authenticator App Compatibility**: Works out of the box with Google Authenticator, Bitwarden, 1Password, Microsoft Authenticator, Aegis, Raivo, and Apple Passwords.
- **Offline Client-Side QR Codes**: Generates standard `otpauth://` QR codes directly in the browser as crisp SVG vectors (`assets/js/qrcode.min.js`), ensuring zero data leaks to third-party image generation APIs.
- **8 Emergency Recovery Codes**: Users receive eight 10-character single-use recovery codes upon 2FA enrollment. Codes are BCrypt-hashed in `users.json` and consumed on first use.
- **Wiki-Wide 2FA Enforcement Policies**: Configurable in **`⚙️ Site Settings`** (`Optional`, `Required for Admins`, `Required for All`, or `Disabled`).
- **Emergency CLI Recovery Tool**: Administrators who lose access to both their authenticator device and recovery codes can instantly reset 2FA via the server terminal (`php bin/reset-2fa.php <username>`).

### 🔑 Stateless Self-Service Password Reset & Outbound SMTP Client
- **Stateless HMAC-SHA256 Token Design**: Password reset links utilize mathematically signed stateless tokens (`action=reset_password&token=...`) incorporating a cryptographic slice of the user's current password hash. Guarantees **0 disk writes** during request generation and **immediate, automatic invalidation** once a password is changed.
- **Air-Gapped & Offline Admin Reset Links**: For environments without outbound email or SMTP, administrators can click **`🔗 Reset Link`** next to any user in the **`👥 Users`** modal to copy a 24-hour offline reset link directly to their clipboard.
- **Pure Socket Outbound SMTP Client**: Lightweight socket client (`lib/Core/Mailer.php`) supporting STARTTLS (port 587) and SSL (port 465) with `AUTH LOGIN` authentication, an interactive "Test Connection" tool in Site Settings, and native PHP `mail()` fallback with `-f` envelope sender alignment.
- **Self-Service Account & Security Portal**: Added **`👤 Account & Security`** modal accessible to all signed-in users for managing verified email addresses, password updates, and 2FA enrollment.

### 🤖 Two-Tier Bring Your Own Key (BYOK) for Gemini AI Assistant
- **Hierarchical Key Resolution**: Implemented a flexible two-tier API key resolution hierarchy: Tier 1 Personal User Key Override (`users.json`) > Tier 2 Site Default Key (`qwiki.json` or `GEMINI_API_KEY` environment variable).
- **Free Tier & Shared Key Flexibility**: Experimental and hobbyist wiki installations can now permit users to bring their own free Gemini API keys without exhausting the site's shared quota or budget, while professional deployments can provide a single paid site-wide key.
- **Role-Based Assistant Access**:
  - Signed-in Viewers can now access the Gemini Assistant modal from the header utility bar (`renderHeaderUtilityButtons`), test models, chat, summarize content, and preview OpenGraph cards using either the site key or their personal key override.
  - Document metadata application (`ext_gemini_apply_meta`) and site default configuration changes (`siteApiKey`, `siteModel`) are strictly restricted to administrators with 403 Forbidden enforcement.
- **Header Utility Filtering by Role**: Added `adminOnly` attribute to extension manifests (such as `tool-backup` and `tool-postbox`), allowing ExtensionManager to selectively display user-safe utilities to viewers while keeping administrative maintenance tools restricted to admins.
- **Redesigned Settings Tab in AI Assistant UI**:
  - Live **Active Key Status Banner** showing the currently active key source (Personal User Override vs. Site Default Key), active model, and quota tier status.
  - **Tier 1: Personal Key Override Card** for all signed-in users with show/hide password toggle, personal model selector, and 1-click **"Revert to Site Key"** action.
  - **Tier 2: Site Default Key Card** displaying editable inputs for administrators and a masked read-only status box for viewers.

### 📌 Sidebar Scroll & Category State Persistence
- **Stateful Navigation**: Seamlessly preserves left sidebar expanded/collapsed folder states (`data-category-id`) and exact vertical scroll position across document navigation and page refreshes.
- **Active Document Preservation**: Automatically expands parent categories for the active document while restoring previously opened folders.

### 🧪 Automated Test Coverage
- `tests/totp_test.php`: 5 test suites validating Base32 encoding/decoding, RFC 6238 test vectors, time-drift tolerance windows, recovery code consumption, and `otpauth://` URI generation.
- `tests/password_reset_test.php`: 8 test suites validating user record schema normalization, stateless HMAC token lifecycle, offline admin links, password reset invalidation, email verification, 2FA challenge flows, recovery codes, and administrative resets.
- `tests/gemini_assistant_test.php`: 63 automated assertions testing personal key overrides, site key inheritance, key clearing, multi-user independence, viewer role protections, admin-only tool filtering, and demo mode safeguards.
- `tests/test_sidebar_scroll_persistence.js`: 5 headless tests verifying accordion persistence, storage keys, and scroll retention.
- `tests/clean_release_test.php`: 30 automated assertions ensuring release archives exclude test suites, developer configs, and internal tooling.

---

## [1.17.0] - FederaFlow - 2026-10-06

### 🌐 Federated Remote Documents & Cross-Wiki Transclusion
- **Single Source of Truth Architecture**: Link and transclude documents hosted on other Qwiki instances using public `?share=...` sharelinks (`type: "remote"`). Remote documents render natively with standard wiki typography while remaining locked against local modifications to prevent content divergence.
- **JSON Content Negotiation for Sharelinks**: Enhanced reader route (`index.php`) with automated content negotiation (`?format=json` or `Accept: application/json`), serving structured document JSON (`title`, `slug`, `type`, `description`, `content`, `origin`, `lastModified`, `readOnly: true`).
- **Resilient Caching Engine & Offline Fallback**: Real-time fetching paired with filesystem caching (`RemoteContentManager::fetchRemoteDocument`), configurable cache TTL (default 1 hour), stale cache fallback with advisory warning banners when the origin wiki is unreachable, and a 1-click admin **`🔄 Refresh`** button in the document header.
- **Enterprise SSRF Protection**: `RemoteContentManager::validateUrlSafety` guards against Server-Side Request Forgery by blocking IPv4 loopback (`127.0.0.1`), link-local and cloud metadata endpoints (`169.254.169.254`), RFC 1918 private subnets (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), local domains (`.local`), and unauthorized protocols.
- **Dynamic Relative Asset & Image URL Rewriting**: Automatically rewrites relative image paths in Markdown (`![alt](images/...)`) and HTML (`<img src="...">`) to point to the origin wiki's canonical base URL.
- **Provenance & Status Banners**: Displays origin wiki links, live sync timestamps, and Single Source of Truth indicators directly in the reading interface.
- **Unified Search Integration & Eager Cache Warming**: Search indexer (`api/search.php`) warms remote document caches and extracts plain text for full-text search discovery.
- **Dedicated Admin UI Tab**: Added **`🌐 Remote Sharelink`** tab to the **New Document** modal for 1-click document federation.

### 🚀 Headless HTML & Markdown Publishing API with Automated Share Keys
- **Headless Publishing Endpoint (`api/publish.php`)**: Programmatically publish self-contained HTML dossiers, grower guides, and Markdown articles via `POST` requests authenticated with `HTTP_X_API_KEY`.
- **HTML Sanitization & Style Preservation**: Added `Config::sanitizeHtml` to safely allow `<style>`, `@media print`, `<meta>`, SVG graphics, tables, and custom styling while stripping active executable vectors (`<script>`, inline event handlers, `javascript:`, `data:text/html`).
- **Automated Cryptographic Share Key Generation**: Generates 16-character cryptographic tokens and returns working `shareUrl` and `shareKey` immediately upon document creation (across both `api/publish.php` and `assets/extensions/page-html/handler.php`), eliminating manual web UI interactions for external pipelines.
- **Automatic `<base href>` Path Resolution**: Injected `Config::ensureHtmlBaseHref` automatically resolves relative paths based on document folder depth.
- **Multilingual Companion Metadata**: Supports `translations` dictionary in document nodes, enabling localized companion document resolution.
- **OpenGraph & Metadata Auto-Extraction**: Automatically extracts `<meta name="description">` and `<meta property="og:image">` tags into `qwiki.json` node metadata.

### 🧪 Automated Test Coverage
- `tests/test_remote_sharelink.php`: 39 automated assertions validating SSRF protection, relative asset rewriting, cache management, offline fallback, search extraction, JSON content negotiation, and save guards.
- `tests/test_headless_html_publish.php`: 41 automated assertions verifying API authentication, Markdown compatibility, headless HTML publishing, XSS neutralization, nested category targeting, and share link resolution.
- `tests/test_html_page_extension.php`: 20 assertions covering HTML extension actions and automated share key generation.

---

## [1.16.0] - MathFlow - 2026-10-04

### 📐 LaTeX / KaTeX Mathematical Formula & Symbol Rendering Architecture
- **Markdown Math Shielding (`QwikiParsedown`)**: Extended backend Markdown parser with dedicated inline math (`$...$`) and display math (`$$...$$`) parsers. Bypasses Markdown emphasis formatting, preventing subscripts (`$x_1 + x_2$`) and asterisks (`$a * b$`) from being mangled into `<em>` tags.
- **Publication-Grade KaTeX Display**: Integrated KaTeX v0.16.11 stylesheet and client-side rendering pipeline (`renderMathExpressions`), rendering both inline formulas and centered multi-line block equations with responsive horizontal scrolling (`overflow-x: auto`) and dark/light theme awareness.
- **Seamless Mermaid Diagram Math Integration**:
  - Pre-processes diagram code (`normalizeLatexSymbols`) before `mermaid.run()`, converting shorthand symbols (like `$to$`, `\to`, `\approx`, `\alpha`, `\le`) into native Unicode glyphs. This eliminates Mermaid parser crashes when users write `A --> |$to$| B` or `[x \to y]`.
  - Preserves complex `$$...$$` blocks intact so Mermaid 10's native KaTeX engine can render equations inside node labels (e.g. `["$$\frac{a}{b}$$"]`).
- **Comprehensive Symbol Shorthand Normalizer**: Built-in support for converting standard LaTeX commands and dollar shorthands to Unicode across arrows (`to`, `gets`, `implies`, `iff`), comparison operators (`approx`, `le`, `ge`, `ne`, `equiv`), operators/sets (`pm`, `times`, `div`, `infty`, `in`, `sum`, `partial`), and Greek alphabet (`alpha` through `Omega`).
- **Strict Currency Protection**: Automatically distinguishes real math from standard prices and currency amounts (`$50`, `$1,000`, `$4.99`), preserving them as literal text.

### 🧪 Automated Test Coverage
- `tests/test_latex_rendering.php`: Automated PHP test suite verifying `QwikiParsedown` math block parsing, inline math shielding, symbol normalization, prose macros, and currency protection.
- `tests/test_mermaid_latex.js`: JSDOM test suite verifying Mermaid diagram pre-processing, flowchart edge/node symbol conversion, and `$$...$$` formula preservation.

---

## [1.15.0] - DiagramFlow - 2026-10-03

### 📊 Mermaid & Visual Diagram Scaling Architecture
- **Natural Dimension Preservation**: Configured `useMaxWidth: false` across all Mermaid diagram types (`flowchart`, `sequence`, `gantt`, `journey`, `class`, `state`, `er`, `pie`, `quadrantChart`, `xyChart`, `requirement`, `mindmap`, `timeline`, `gitGraph`, `c4`, `sankey`, `block`), preventing wide diagrams from being squished down to the article column width.
- **Responsive Horizontal Scrolling (`overflow-x: auto`)**: Diagrams wider than the viewport or article container now retain their full, sharp readability and allow smooth touch- and mouse-driven horizontal scrolling with start-aligned positioning (`scrollLeft = 0`), eliminating left-edge clipping.
- **Dynamic Dimension Normalization (`normalizeMermaidSvgs`)**: Added automatic post-render SVG normalization that extracts intrinsic `viewBox` width and removes restrictive `max-width` inline constraints during both initial page render and live theme toggling (`reRenderMermaidDiagrams`).
- **Flexible Container Centering**: Redesigned `.mermaid-diagram-container` as a block element with `text-align: center` and `.mermaid` as an `inline-flex` wrapper (`min-width: 100%`, `width: max-content`), allowing narrow diagrams to center naturally without distortion while removing the previous arbitrary `min-width: 680px` constraint.
- **Dark & Light Mode Adaptation**: Ensured seamless live re-rendering on theme switches, maintaining full scaling and scrolling consistency.

### 📬 Editorial Postbox CLI Proxy Enhancements
- **Proxy Compatibility**: Added `james` proxy integration for `sani` across `qwiki-postbox.py` and installation scripts.

### 🧪 Automated Test Coverage
- `tests/test_mermaid_scaling.js`: Automated test suite verifying `qwiki.css` rules, Mermaid initialization options, and DOM SVG dimension normalization.

---

## [1.14.0] - IntegrityFlow - 2026-09-30

### 🛡️ Category Hierarchy Integrity & Drag-and-Drop Safety Guards
- **Automated Book Normalization (`Config::normalizeBooks`)**: Prevents navigation tree corruption by auto-rescuing stranded non-link documents dropped at root level into their appropriate parent categories based on content paths or the first available category folder. Prunes empty phantom categories that lack both an ID and document items.
- **Root Reorder Interception**: Updated `api/admin.php` tree merge logic to prevent documents from being mistakenly dropped as top-level categories, maintaining clean folder structures during drag-and-drop operations.
- **Corrupt & Phantom Category Deletion**: Added fallback in `delete_book` to allow administrators to remove corrupt or phantom categories lacking an ID by title.
- **Sidebar Node Guard**: Hardened `Navigation::renderSidebarNode` to silently skip un-categorized non-link documents, preventing them from rendering as broken folder nodes in the sidebar.

### ✉️ Form Page Extension: RFC-Compliant Email Deliverability & Anti-Spam Hardening
- **RFC 2822 Anti-Spam Headers**: Added RFC-compliant headers to form notification emails, including `Date:` (`date('r')`), unique `Message-ID: <timestamp.random@domain>`, `MIME-Version: 1.0`, `Content-Transfer-Encoding: 8bit`, `X-Mailer: Qwiki Form Notifications`, and `Auto-Submitted: auto-generated` (preventing auto-responder loops and classifying automated alerts correctly).
- **Envelope Sender (`-f`) Alignment**: Injected the envelope sender parameter `-f <senderEmail>` in PHP `mail()` calls to eliminate the mismatch between the `From:` header and the MTA's `Return-Path` (which previously defaulted to `www-data` or `apache` and triggered spam bucket routing).
- **Dynamic `Reply-To:` Detection**: Automatically extracts the submitter's email address from submitted form fields and sets it as the `Reply-To` header, enabling administrators to directly reply to respondents from their email clients.
- **Configurable Sender Email**: Added support for `"systemEmail"` or `"senderEmail"` in `qwiki.json`, cleanly falling back to `noreply@<clean-host>`.
- **Delivery Error Diagnostics & Resilient Fallback**: Replaced silent error suppression with automated parameter fallback and error logging (`error_log`) when server MTA dispatch encounters issues.
- **UI Label Clarification**: Updated the Form Builder modal to explicitly denote `Notification Email (optional, alerts on new response)`.

### 🌐 Open Graph & Social Sharing Metadata Enhancements
- **HTML Document OG Metadata Extraction**: Added automatic extraction of `<meta name="description">` or `<meta property="og:description">` and `<meta property="og:image">` from interactive HTML documents (`.html`), falling back to clean visible body text without scripts or styling.
- **Markdown Snippet Cleaning**: Strips markdown code blocks/fences (```` ``` ````) from auto-generated social share summaries, preventing raw code syntax from leaking into link previews.
- **Chapter Property Preservation**: Fixed `update_chapter_in_node` during share-key generation to preserve chapter descriptions, themes, and images.

### 🔐 Security & Form Autofill Hardening
- **Explicit Autocomplete Attributes**: Added appropriate `autocomplete` attributes (`username`, `current-password`, `new-password`, `off`) across the main login dialog, user management creation modal, and subwiki creation form to prevent browser password managers from auto-filling administrator credentials into administrative creation inputs.
- **Viewer / Admin Modal Guard**: Restricts the login modal markup from rendering in the DOM when a user is already authenticated.

### 🧪 Automated Test Coverage
- `tests/test_og_metadata.php`: Unit and integration tests for chapter property preservation, HTML document Open Graph description/image extraction, and share-key generation safety.
- `tests/tree_drag_root_protection_test.php`: Complete test suite covering document rescuing, phantom category pruning, root reorder interception, and phantom deletion.
- `tests/test_form_page_extension.php`: Added Test 8 verifying form submission notifications with anti-spam headers and envelope sender dispatch.

---

## [1.13.1] - AssistFlow - 2026-09-23

### 🤖 Gemini AI Assistant: Dynamic Model Discovery & Fallback
- **Active Model Auto-Detection (`ext_gemini_list_models`)**: Added real-time query mechanism to discover models supporting `generateContent` directly from Google's `v1beta/models` endpoint for the configured API key.
- **Interactive UI Auto-Detect Button**: Added "🔍 Auto-Detect Models" button in the assistant settings tab to dynamically query and populate the model dropdown with active models.
- **Resilient Multi-Version API Fallback**: Handles seamless fallback between API versions (`v1beta` and `v1`) and candidate models (`gemini-2.5-flash`, `gemini-2.5-pro`, `gemini-2.5-flash-lite`, `gemini-3.5-flash`) to prevent 404 Model Not Found errors.
- **Enhanced Upstream Error Diagnostics**: Immediate detection of `RESOURCE_EXHAUSTED` (quota limits) and `INVALID_ARGUMENT` (bad API key) with descriptive resolution prompts.
- **Cross-Modal Navigation**: Integrated direct access buttons within **⚙️ Settings** (`#btn-open-gemini-from-settings`) and **🤖 LLM Keys** (`#btn-open-gemini-from-llm`) modals to jump straight to the Gemini AI Assistant settings tab with auto-closing of parent dialogs.
- **Dialog Modal Display & State Fixes**: Resolved CSS modal display issues with explicit `.open` and `.active` flex styling, backdrop click closing, and improved active chapter detection across toolbar edit states.

### 📬 Editorial Postbox & Desktop Transfer Hardening
- **Document, Category & Bulk Selection Architecture**: Fixed broken DOM scraping in outbound transfers by migrating document and category population to authoritative API payloads (`ext_postbox_peers`). Outbound transfers now support grouped `<optgroup>` single document selection, interactive bulk checklist selection with category section headers, "Select All" / "Clear All" convenience toggles, and live selection counters.
- **Hierarchical Sub-Category Navigation & Resolution**: Enhanced both outbound package creation and inbound staging/ingestion dialogs with full multi-level category hierarchies (`Navigation::getCategoriesHierarchy()`) displaying `↳` visual depth indentation and live document counts. Implemented `Envelope::resolveCategoryFolder()` to resolve nested sub-directory filesystem paths (e.g. `content/parent/sub/`) and insert ingested documents into their corresponding nested JSON hierarchy.
- **Recursive Category Packaging & Disambiguation**: Added recursive document collection for parent categories in category transfer mode and unambiguous category identification (`bookId`) in single and bulk transfer modes.
- **HTML Document Integrity in Staging & Ingestion**: Preserved full HTML document structures (including `<script>`, `<meta>`, `<form>`, and inline event handlers) during Postbox ingestion, ensuring interactive HTML applications and dashboards remain fully intact within their isolated sandboxed iframes.
- **Automatic `<base href>` Injection**: Injects depth-aware `<base href="...">` tags into imported HTML documents so relative assets (`uploads/images/...`) resolve cleanly within iframe contexts.
- **Media Asset Link Remapping**: Upgraded asset replacement logic to support trimmed and relative path formats (`./img/...` and `img/...`).
- **Desktop Postbox CLI Enhancements (`qwiki-postbox.py`)**:
  - Expanded asset discovery patterns to package `<video>`, `<audio>`, `<source src="...">`, and `<a href="...">` local file references alongside images.
  - Added robust character encoding detection supporting UTF-8 with BOM (`utf-8-sig`) and `latin-1` fallback.
  - Implemented automated title extraction from `<title>` tags in HTML documents and `# H1` headers in Markdown documents when explicit titles are omitted.

### 🧪 Automated Test Coverage
- `tests/test_gemini_dialog_open.js`: Comprehensive JSDOM functional suite verifying modal open/close lifecycle, settings modal transitions, LLM modal switches, backdrop clicks, and Escape key dismissal.
- `tests/gemini_assistant_test.php`: Added test cases for `ext_gemini_list_models`, demo mode model synthesis, and clean configuration restoration.
- `tests/postbox_test.php`: Added Test 6 (HTML document preservation, script retention, base href injection), Test 7 (nested sub-category folder resolution and ingestion), Test 8 (recursive category packaging), and Test 9 (bulk selection with category disambiguation).
- `tests/cli_postbox_test.php`: Added Test 6 verifying HTML title extraction, media asset parsing, and BOM handling in desktop CLI transfers.

---

## [1.13.0] - AgentFlow - 2026-09-22

### 🤖 Controlled LLM & AI Agent Access Pipeline
- **Dedicated Key-Authenticated REST API (`/api/llm.php`)**: Built-in endpoint engineered specifically for Large Language Models, autonomous coding agents (Claude Desktop, Cursor IDE, Gemini CLI, OpenAI GPTs), and local RAG ingestion pipelines.
- **Granular Category & Scope Control**: Confine individual API keys to a specific folder or category branch (with automatic recursive subcategory access) or permit full-wiki exploration.
- **Document Format Filtering**: Authorize keys to access Markdown documents only (`markdown`), or permit binary and structured formats (`pdf`, `html`, `text`, `all`).
- **Lifecycle, Expiration & Revocation**: Set optional expiration dates with 1-click renewal extensions, or immediately revoke/reactivate keys without deleting audit entries.
- **4 Operational Retrieval Modes**:
  - **Document Tree Mode** (`?mode=tree`): Structured catalog with titles, slugs, URLs, byte sizes, word counts, token estimates, and direct API endpoints. Supports standard [llms.txt](https://llmstxt.org) Markdown format (`format=llms.txt`).
  - **Document Content Mode** (`?mode=doc&slug=<slug>`): Clean Markdown and plain-text extraction with absolute canonical link and image rewriting, token counts, and byte-range truncation (`max_bytes`) for context window optimization.
  - **Live Search Mode** (`?mode=search&q=<query>`): Fast keyword and semantic relevance search across authorized documents with calculated relevance scoring and contextual excerpts.
  - **OpenAPI 3.0 Tool Schema** (`?mode=schema`): Auto-generated OpenAPI 3.0 specification for 1-click import into OpenAI Custom GPT Actions, LangChain, or Claude Custom Tools.
- **In-App Key Management UI**: Dedicated administration modal accessible via **Admin Dropdown ➔ 🤖 LLM & API Access** and **⚙️ Settings ➔ LLM & AI Agent Access** for generating, copying, inspecting, and managing API keys.

### ✨ Native Gemini AI Assistant Extension
- **Google Gemini API Integration (`tool-gemini-assistant`)**: Built-in utility extension leveraging Google's Gemini models (`gemini-2.5-pro`, `gemini-2.5-flash`, or custom models) to provide real-time editorial assistance.
- **Automated Metadata & SEO Synthesis**: Analyzes active document content with 1 click to extract concise meta descriptions and semantic topic tags.
- **Interactive OpenGraph / Social Card Simulator**: Real-time interactive preview card demonstrating exactly how the document title, description, domain, and tags will unfurl across social networks (𝕏, LinkedIn, Facebook, Slack, Telegram).
- **1-Click Metadata Application**: Seamlessly writes synthesized descriptions and tags directly to the active document in `qwiki.json`.
- **In-App Key & Model Management**: Configurable Gemini API key input and model selector with real-time connection testing. Built with native demo-mode safeguards to prevent saving API keys in public sandboxes while providing realistic simulated metadata.

### 🔄 Smart Upload Conflict Resolution & In-Place Document Replacement
- **Automated Collision Interception**: Automatically detects when an uploaded Markdown, HTML, PDF, or media file shares an existing document title or slug in the wiki.
- **Conflict Resolution Modal**:
  - **Option 1: In-Place Document Replacement**: Overwrites physical file contents on disk with the uploaded version while preserving the document's URL slug, parent category, custom CSS themes, read-only protection status, and public share keys.
  - **Option 2: Upload as Copy (Auto-Incremented Slug)**: Automatically increments numeric suffixes (`doc-1`, `doc-2`) or accepts a custom slug, verifying uniqueness against both the navigation tree and physical files on disk before saving.
- **Direct "Replace Document Content" Action**: Dedicated action bar button (`btn-replace-document`) and properties modal control allowing administrators to swap out Markdown or PDF document files on disk directly.
- **Single-Item Deletion Resilience**: Ensures duplicate or renamed files are tracked independently without accidental cross-document deletion corruption.

### 🧪 Automated Test Coverage
- `tests/llm_access_test.php`: 32 assertions verifying key generation, authorization channels (Bearer headers, query params), revocation, expiry extension, category scoping, type filtering, `llms.txt` formatting, OpenAPI schema dispatch, and search ranking.
- `tests/gemini_assistant_test.php`: 31 assertions covering extension registration, frontend assets, modal rendering, social card preview, admin authentication, settings storage, metadata persistence to `qwiki.json`, and demo-mode protection.
- `tests/upload_duplicate_replacement_test.php`: Unit and integration assertions verifying `Navigation::isSlugTaken`, `Navigation::generateUniqueSlug`, conflict detection, in-place replacement, copy renaming with auto-incremented slugs, protected document safeguards, and deletion resilience.

---

## [1.12.1] - FormFlow - 2026-09-22

### 📝 Native Form Extension Tracking & Release Restoration
- **Restored Flat-File Form Extension (`page-form`)**: Tracked and committed the native `page-form` extension across repository history and production archives. Includes drag-and-drop field builder, submission storage, anti-spam honeypot, webhook dispatch, and CSV export.
- **Root-Scoped Scratch Test Rules**: Updated `.gitignore` from `test_*` to `/test_*`, ensuring root-level scratch files remain ignored while preventing test suites inside `tests/` (`tests/test_form_page_extension.php`) from being masked.
- **Nested Category Hierarchy in Extension Modals**: Upgraded `ExtensionManager::renderAddDocumentForms` and extension creation modals (`page-form` and `page-html`) to support `$categoryHierarchy` with visual depth indentation (`↳ Subfolder`) and active folder preselection, bringing full subfolder authoring parity with built-in document types.
- **Clean URL Redirection on Form Creation**: Form creation now seamlessly redirects using clean route paths (`category/slug`) matching the rest of the application.
- **Editorial Postbox Form Support**: Added `form` (`.form.json`) to `ALLOWED_DOC_TYPES` in `Envelope.php` and added the Interactive Form format option to the Postbox Ingestion modal for asynchronous cross-wiki transfers.
- **Sample Feedback Survey**: Bundled a clean, professional Community Feedback Survey in `demo-data/` and default configuration.

---

## [1.12.0] - PathNest - 2026-09-20

### 🗂️ Category Prefilling & Hierarchy Preservation
- **Immediate Parent Category Detection (`Navigation::findChapterParentId`)**: Added recursive category resolution to accurately determine the immediate containing folder for any document slug across nested folder hierarchies.
- **Accurate Category Prefilling in Edit Details**: In the document properties modal (`⚙️ Edit Details`), the "Category / Folder" dropdown is now accurately prefilled with the document's immediate parent category (both in initial server-side HTML rendering and JavaScript modal population), preventing nested documents from defaulting to the root category.
- **Accidental Relocation Prevention**: Modifying document properties (such as title, custom slug, or theme) without explicitly changing the category dropdown now reliably preserves the document's original parent category in `qwiki.json` and on disk, eliminating unintentional moves to the root folder.
- **Subfolder Direct Routing & Fallback Resolution**: Direct clean URLs and query requests to subfolder paths (e.g. `/subfolder/document` or `?chapter=slug`) now resolve cleanly across all allowed books without falling back to the wiki root.
- **Add Document Subfolder Context**: When browsing inside a subfolder, opening the Add New Document tabs (`✏️ New Markdown`, `📁 Upload File`, `🌐 Google Doc`, `🔗 Web Link`) now preselects the active subfolder as the target destination.

### 🔗 Document Sharing & Social Shortcuts
- **Telegram & Slack Sharing**: Added 1-click sharing to **Telegram** (`https://t.me/share/url`) and **Slack** (`#️⃣ Share on Slack`) across both the Share Document modal and the floating Zen reader dropdown. The Slack action automatically copies the share URL to the clipboard, displays confirmation (`✅ Copied for Slack!`), and opens the Slack client ready for pasting with full Open Graph unfurling.

### 🛠️ Split Admin Authoring & UI Ergonomics
- **Contextual Split Authoring**: Added prominent **`New Document`** and **`+ Cat`** buttons to the top of the sidebar navigation for instant access to authoring workflows, while streamlining the header profile dropdown to focus on Tools, Administration, and Account actions.
- **Theme Editor & Contrast Accessibility**: Enhanced contrast and dark/light mode readability across interactive modals and toolbars.

### 📦 Clean Release Packaging & Updater Hardening
- **Native Archive Filtering (`.gitattributes`)**: Configured `export-ignore` rules for `tests/`, `AGENTS.md`, `package.json`, `demo-reload.php`, and build tools so GitHub release archives (`zipball_url` and Source code zips) automatically omit internal tests and dev artifacts.
- **In-App Updater Defense-in-Depth**: Hardened `api/admin.php` (`install_update`) to exclude test suites, dev files, and git metadata from extraction, preventing production instances from being polluted during updates. Added release asset prioritization in `check_updates`.
- **Distribution Build Script (`tools/build-release.sh`)**: Added 1-command release packaging script that compiles and verifies clean `dist/standalone-qwiki-v*.zip` production archives.

### 🧪 Automated Test Coverage
- `tests/edit_chapter_category_test.php`: 18 assertions covering `Navigation::findChapterParentId`, server-side modal rendering for root and nested categories, dropdown selection validation, and API category preservation on metadata update.
- `tests/anchor_and_contrast_test.php`: 30 assertions verifying in-page heading ID generation, WCAG AA contrast compliance for links in dark and light modes, and smooth scroll offsets.
- `tests/clean_release_test.php`: 30 assertions verifying `.gitattributes` export-ignore coverage, `git archive` production cleanliness, updater exclusions, and release asset resolution.
- Updated `tests/share_rights_test.php` covering Telegram and Slack sharing buttons in the share modal and Zen reader floating bar.

---

## [1.11.0] - PostFlow - 2026-09-18

### 📬 Editorial Postbox & Asynchronous Document Transfer
- **Non-Destructive Postbox Service**: Asynchronously transfer single documents, entire categories, or bulk pages between standalone wikis, subwikis, and multitenant instances via token-authenticated webhooks. Source documents remain completely untouched.
- **Mandatory Editorial Review & Staging Queue**: Inbound document transfers land safely in a `.htaccess`-protected staging inbox (`uploads/.postbox/inbox/`). Documents are never published or overwritten automatically.
- **Category Hint & Destination Mapping**: Senders can attach a suggested category hint; recipients preview the document in the Inbound Review queue, see suggested categories with 1-click adoption, or designate an alternative target category and customize metadata (title, slug, theme) before committing to the wiki tree.
- **Automated Local Asset Packaging & Link Remapping**: Automatically scans and bundles referenced local images into a self-contained schema 1.0 JSON envelope, extracts them safely to `uploads/images/`, and dynamically rewires Markdown and HTML links without broken paths.
- **Slug Collision Resolution**: Automatically detects slug collisions in target categories and resolves them cleanly using numeric suffixes (`-2`, `-3`).
- **Chapter-Level Quick Trigger**: Quick action `[📬]` button added directly alongside document options in the navigation sidebar for instant single-document dispatch.

### 🖥️ Desktop CLI & Native OS Context Menu Integrations
- **Zero-Dependency Python 3 CLI (`qwiki-postbox.py`)**: Standalone CLI utilizing Python standard libraries only (no external pip dependencies). Supports `send` (single files or directories), `--category` hint, `--all-assets` for unreferenced media, `--dry-run`, and `--json` envelope export.
- **1-Click In-App Bundle Download**: Administrators can download pre-configured desktop tools with their wiki's URL and access token pre-filled in `config.sample.json` directly from **Qwiki Postbox ➔ Peers & Settings**.
- **Linux Context Menu (GNOME Files / Nautilus, Nemo, Caja)**: Native `desktop/linux/install-nautilus.sh` installer adding **Right-click ➔ Scripts ➔ Send to Qwiki** with desktop notifications (`notify-send`) and error dialogs (`zenity`), complete with auto-reload (`nautilus -q`) on install.
- **Windows Context Menu (File Explorer)**: Native `desktop/windows/setup-sendto.bat` installer enabling **Right-click ➔ Send to ➔ Send to Qwiki**.
- **macOS Context Menu (Finder)**: Native `desktop/macos/install-quickaction.sh` Automator Quick Action installer enabling **Right-click ➔ Quick Actions ➔ Send to Qwiki**.

### 🧪 Automated Test Coverage
- `tests/postbox_test.php`: Packaging, asset extraction, staging, category mapping, overrides, slug collisions, and rejection.
- `tests/postbox_multitenant_test.php`: Intra-tenant subwiki transfers, cross-tenant boundary isolation enforcement, and token staging.
- `tests/cli_postbox_test.php`: CLI dry-runs, directory scanning, asset resolution, `--json` payload export, and ZIP download tool generation.

### 📚 Documentation
- Updated `demo-data/content/getting-started/features.md` and `content/getting-started/features.md` with Section 14 covering Postbox transfers and desktop tools.
- Updated `demo-data/content/user-guide/managing-content.md` and `content/user-guide/managing-content.md` with complete usage guides.
- Added comprehensive `tools/README.md` and bundled `README.txt` for desktop users.

---

## [1.10.0] - MultiGuard - 2026-09-17

### 🏠 Multitenant Hosted Mode
- **Shared Core Architecture**: Subwikis can now share a single central Qwiki installation. Define `QWIKI_BASE_DIR` and `QWIKI_ASSETS_URL` constants before including the central `index.php`; each subwiki uses a lightweight two-line bootstrap instead of duplicating `lib/`, `assets/`, and `api/`.
- **Automatic Bootstrap Generation**: When provisioning a new subwiki in hosted mode, `SubwikiManager` generates the per-subwiki `index.php` bootstrap and copies the parent `.htaccess` automatically — no manual setup required.
- **Shared Extension Fallback**: `ExtensionManager` now falls back to the shared central extensions directory when local per-subwiki extensions are not found, ensuring full extension parity across all hosted subwikis.
- **Dynamic Asset URL Routing**: `index.php` reads `$assetsUrl` from `QWIKI_ASSETS_URL` when defined, routing all CSS/JS asset references through the central core path.
- **Automatic Update Propagation**: In hosted mode, `SubwikiManager::pushUpdatesToSubwikis()` short-circuits — a single core update applies to every subwiki immediately without per-subwiki copy runs.
- **Reserved Name Expansion**: `_core` and `admin` added to `Config::getReservedNames()` to prevent subwiki slugs from shadowing core system paths.
- **New Test Suite**: `tests/multitenant_mode_test.php` covers hosted mode bootstrap generation, asset URL injection, and extension fallback scenarios.

### 🔒 Document-Level Protection & Ancestor Inheritance
- **UI Lock Toggle**: Administrators can now lock or unlock individual documents directly from the **Edit Details** modal (`⚙️`) without editing `qwiki.json` by hand. Locking immediately hides the edit and delete controls and displays a **Protected Document** badge; unchecking restores full capabilities.
- **`Config::isChapterDirectlyProtected()`**: New method to check whether a document has a direct `readOnly`, `editable: false`, or `locked` flag set on its own node, independent of any parent category state.
- **`Config::isChapterAncestorProtected()`**: New method to determine whether a document is locked via inheritance from an ancestor category, enabling the UI to display appropriate explanatory notices and disable the individual toggle.
- **Inheritance-Aware UI**: When a document's lock is inherited from a parent category, the Edit Details toggle is disabled with a notice: "Inherited from parent category." Individual document unlocking is blocked while the containing category is locked.
- **Demo Mode Safeguards**: In native demo mode (`Config::isDemoMode()`), protected demo documents cannot be unlocked by visitors — the unlock API endpoint validates demo mode state before applying any changes.
- **API Guards**: `api/admin.php` enforces lock checks on save, rename, move, and delete operations for both direct and ancestor-protected documents.
- **Expanded Test Coverage**: `tests/category_lock_test.php` extended with three new suites covering `isChapterDirectlyProtected`, `isChapterAncestorProtected`, and API guard validation for locked documents.

### 🔍 Clear Search Button
- **`×` Clear Button**: A clear button now appears inline in the sidebar search field when text is present. Clicking it empties the query, hides itself, restores the pre-search category collapse state, and returns focus to the search input.
- **Escape Key Shortcut**: Pressing `Escape` while the search input is focused and non-empty triggers the same clear action as the `×` button.
- **Pre-Search State Restoration**: The sidebar remembers which categories were collapsed before the search began and reinstates that exact state when the search is cleared.

### 📦 Backup & Export Extension
- **1-Click Full Backup**: Administrators can export a complete snapshot of the wiki into a standalone portable ZIP archive containing all document content (`content/`), uploaded media (`uploads/`), master navigation config (`qwiki.json`), and optional user credentials (`users.json`) or child subwiki bundles.
- **Interactive Selective Export**: Granular directory tree explorer with collapsible folder nodes, file type icons, live selection counters, and calculated byte totals.
- **Export Presets & Tree Filtering**: Quick presets for "Select All", "Content Only (No Media)", "Media Only", and "Clear All", alongside a real-time text filter to quickly isolate specific files or folders.
- **Security & Path Validation**: Strict directory traversal safeguards (`backupIsSafePath`) blocking sensitive files (`.env`, `.git`) and unauthorized path breakouts.
- **Asset Cache Busting**: `ExtensionManager::getFrontendAssets()` automatically appends `?v=<filemtime>` version hashes to all local extension stylesheets and scripts, ensuring browsers never serve stale client code.
- **Automated Test Suite**: Added `tests/backup_test.php` with 27 unit and integration tests covering extension registration, authentication enforcement, traversal defenses, and ZIP archive integrity.

### ⚙️ SVGbob WASM Refactor
- Replaced automatic WASM loading with manual `WebAssembly.instantiateStreaming` instantiation for the svgbob diagram renderer, improving cross-environment reliability and eliminating edge-case initialization failures.

### 📚 Documentation
- Updated `demo-data/content/getting-started/features.md` and `demo-data/content/user-guide/managing-content.md` to document multitenant hosted mode, the document lock UI toggle, ancestor inheritance, and the clear search button.
- Synchronized all changes into live `content/` documentation.

---

## [1.9.8] - TreeGuard - 2026-09-12

### 🛡️ Category Lock & Deletion Protection
- **Cascading Category Deletion Protection**:
  - Categories containing protected documents (`"readOnly": true` or `"editable": false`) now automatically inherit deletion protection, preventing documents from being accidentally deleted through the deletion of parent folders.
  - Multi-level nested folder hierarchies are fully protected: ancestor folders cannot be removed if any nested subfolder contains a protected document.
- **Direct Category Lock**:
  - Categories can now be directly configured with `"readOnly": true`, `"editable": false`, or `"locked": true` in `qwiki.json` to prevent category deletion.
  - Child documents within directly locked categories inherit read-only protection against modification and deletion.
  - Added `Config::isCategoryProtected($categoryId)` and `Config::isCategoryDirectlyProtected($categoryId)`.
  - Added `is_category_protected($categoryId)` backward-compatibility helper in `api/admin.php`.
- **UI & Administrative Controls**:
  - Added visual lock indicators (`🔒`) in the sidebar for protected categories.
  - In the Edit Category modal, the "Delete Category" button is automatically hidden and replaced with a `Protected Category` status badge when a category or its contents are protected.
  - Added a "Lock Category (Prevent Deletion)" toggle to the Edit Category modal (`#edit-book-modal`).
  - Hardened `save_tree` / `reorder_tree` to preserve category lock attributes and prevent accidental omission of protected categories or documents during menu reordering.

### 🔒 Interactive Document Lock & Unlock in UI
- **Administrative Lock/Unlock Toggle**:
  - Administrators can now lock or unlock documents directly from the user interface via the Edit Details modal (`#edit-chapter-modal`).
  - Added a "Lock Document (Prevent Deletion & Edits)" toggle with contextual status helper text.
  - Locking a document immediately hides content editing (`#btn-edit-markdown`) and document deletion (`#btn-delete-chapter`), displaying the Protected Document badge.
  - Unchecking the toggle cleanly unlocks the document and restores editing and deletion capabilities.
- **Hierarchy & Inheritance Enforcement**:
  - Documents located within a directly locked category inherit the category lock; the document lock toggle is disabled with a notice indicating the lock is inherited from the parent category.
  - Added `Config::isChapterDirectlyProtected()` and `Config::isChapterAncestorProtected()` to differentiate direct document locks from ancestor category inheritance.
- **Demo Mode Safeguards**:
  - In native demo mode (`Config::isDemoMode()`), protected demo documents cannot be unlocked by visitors; the Edit Details button remains hidden or protected against unlocking.

### 🌐 Sidebar Subwiki Navigation & Discovery
- **Configurable Subwiki Sidebar Section**:
  - Added a new administrative toggle in Site Settings (`#settings-modal`): **"Show Subwikis in Left Sidebar Navigation"** (`showSubwikisInSidebar`).
  - Renders a clean, collapsible accordion group in the sidebar navigation displaying all deployed subwikis with their custom titles and document counts (`<N> docs`).
- **Bi-Directional Cross-Wiki Discovery**:
  - Implemented `SubwikiManager::getSidebarSubwikis()` supporting both parent and child wiki contexts.
  - In the parent wiki, lists all deployed child subwikis.
  - In a child subwiki, automatically inspects the parent directory to discover sibling subwikis, generates relative `../slug/` navigation paths, and excludes the active wiki.
- **Visual Integration**:
  - Styled subwiki navigation items with responsive count badges (`.badge-subwiki-count`) and distinct globe icons (`🌐`).

### 🧪 Test Automation
- Added `tests/category_lock_test.php` verifying direct category locks, transitive protection from child documents, multi-level folder cascades, deletion prevention via `delete_node_recursive`, document direct/ancestor protection detection, document locking/unlocking via `find_chapter_and_update`, and API security guards against unlocking protected demo docs or documents in locked categories.
- Added `tests/sidebar_subwikis_test.php` verifying subwiki discovery in parent and child contexts, settings persistence, and sidebar accordion rendering.

## [1.9.7] - OmniShare - 2026-09-10

### 🔗 Full-Screen Secure Sharing & Reader Rights

- **Universal Reader Share Modal Access**:
  - Moved `#share-modal` out of admin-only enclosing blocks in `index.php`, granting all authenticated readers (including users with the `viewer` role) direct access to the secure full-screen sharing modal.
  - Viewers on private portals requiring sign-in can now generate and distribute unguessable reader links (`?share=...`), allowing external recipients without portal accounts to view the document without hitting the sign-in barrier.
- **Admin Access Controls Isolation**:
  - Preserved strict role-based access for administrative share toggles (**Allow Public Sharing** and **Reset Key**), cleanly hiding them from read-only viewers while rendering the copy input and social sharing shortcuts.
- **Preloaded Share URL & Fallback Integrity**:
  - Embedded `data-share-url` directly on the document share button (`#btn-share-chapter`) to immediately populate the share input upon opening the modal without waiting for background API calls.
  - Native clipboard fallback now prefers the secure public share URL (`?share=...`) over standard internal URLs (`window.location.href`).
- **Public Share Key Retrieval**:
  - Updated `api/admin.php?action=get_or_create_share_key` to permit public/guest retrieval of existing share keys when public sharing is enabled (`publicShareable: true`), while requiring authentication to generate new keys or view restricted documents.

### 🌐 Social Share Menus & Open Graph Metadata

- **Open Graph & Twitter Card Integration**:
  - Added dynamic Open Graph (`og:title`, `og:description`, `og:image`, `og:url`, `og:type`, `og:site_name`) and Twitter Card (`twitter:card`, `twitter:title`, `twitter:description`, `twitter:image`) meta tags to `<head>`.
  - Social networks and messaging platforms (𝕏, LinkedIn, Facebook, WhatsApp, Slack, Discord) now generate rich visual card previews when sharing documentation links.
- **Floating Bar Social Dropdown**:
  - Added a dedicated social share dropdown menu (`#share-social-dropdown`) to the Zen reader's floating action bar, providing instant 1-click sharing to 𝕏 (Twitter), LinkedIn, Facebook, WhatsApp, and a direct "Copy Share Link" action.
- **Document-Level & Global Social Metadata**:
  - Added custom **Short Description** and **Social Share Image URL** fields to the document **Edit Details** modal (`edit-chapter-modal`).
  - Added global fallback **Global Social Share Description** and **Global Social Share Image URL** configuration in Site Settings (`settings-modal`), cascading smoothly down to article introductions when custom fields are blank.

### 🛡️ HTML Extension & Environment Fixes

- **HTML Page Sandbox Popup Permission**:
  - Added `allow-popups` and `allow-popups-to-escape-sandbox` to the page-html extension iframe sandbox, permitting external links and references inside custom HTML pages to open reliably in new tabs without console security warnings.
- **Base URL CLI Normalization**:
  - Normalized empty script path handling in `Config::getBaseUrl()` to prevent `/./` artifacts when executing in CLI or automated testing environments.

### 🧪 Test Automation

- Added `tests/share_rights_test.php` covering:
  - Viewer role session authentication (`viewer != admin`).
  - Modal rendering for viewers without exposing admin-only controls.
  - Presence of `data-share-url` attributes on the chapter share button.
  - API share key retrieval and generation across both authenticated viewers and unauthenticated visitors.

---

## [1.9.6] - DocFlow - 2026-09-08

### 🗂️ Document Relocation & Hierarchy Organization

- **Hierarchical Category Selector**:
  - Added `Navigation::getCategoriesHierarchy()` to display parent-child category tree paths with visual nesting (`↳`) in the Edit Details modal and Settings default category selector.
- **Dynamic Category Relocation**:
  - Administrators can now move documents between categories/folders directly in **`⚙️ Edit Details`**.
  - Qwiki automatically relocates the physical file on disk (`relocate_document_file`), cleans up empty directories, resolves filename collisions with incremental numeric suffixes (`-1`, `-2`), and updates tree paths in `qwiki.json`.
- **Drag-and-Drop Disk Relocation**:
  - Dropping documents into different categories in the sidebar navigation automatically relocates physical files on disk to match the destination category directory, returning updated file mappings to sync DOM attributes.
- **Slug Renaming & Collision Safeguards**:
  - Changing a document's slug in the Edit Details modal automatically renames the underlying file on disk while preventing collisions against existing documents, categories, and physical folders.

### 🖼️ Active Editor Media Gallery Integration

- **Toast UI Toolbar Integration**:
  - Added a dedicated **`🖼️`** gallery button to the Markdown editor toolbar and edit actions bar (`#btn-editor-gallery`).
- **Context-Aware Editor Detection**:
  - When the gallery modal is opened while editing an article, an "Article Editor Active" status banner and mode badge (`Markdown` or `HTML`) are displayed.
- **1-Click Direct Insertion**:
  - Added prominent **`✓ Select`** buttons on cards and card thumbnail hover overlays. Clicking Select immediately generates the corresponding Markdown (`![alt](url)`) or HTML (`<img ...>`) tag, inserts it at the cursor position in the active editor, and automatically closes the gallery modal.
- **Preview Modal Insertion**:
  - The full preview modal supports direct insertion into active editors with customizable alt text.

### ⚡ HTML Editor & Asset Enhancements

- **SunEditor Code View Synchronization**:
  - Two-way synchronization automatically synchronizes changes made in raw HTML Code View mode back into the WYSIWYG editor DOM and form submission buffer, eliminating lost edits on save.
- **Quick Save Shortcut**:
  - Added **`Ctrl+S`** / **`Cmd+S`** keyboard shortcut to save HTML documents directly from the modal.
- **WAF / ModSecurity Protection**:
  - HTML content submissions are Base64-encoded to prevent false positives from strict web server firewalls.
- **Relative Asset Normalization**:
  - Sandboxed iframes automatically resolve relative asset URLs (e.g. `uploads/images/...`) against the application base URL.
- **Refined Protected HTML Mode**:
  - Markdown editor recognizes benign line break tags (`<br>`, `<br/>`) without inappropriately triggering strict protected HTML mode.

### 🌐 Dynamic Subwiki Navigation

- **Live Parent Title Resolution**:
  - `SubwikiManager::getParentTitle()` dynamically reads the parent wiki's `qwiki.json` so renames to the parent wiki title immediately reflect on child subwiki sidebar banners without hardcoded stale values.
- **Subwiki Site Settings**:
  - Subwiki administrators can customize the parent title and parent URL directly in Site Settings.

### 🧪 Test Automation

- Added comprehensive test suites:
  - `tests/document_management_test.php`: 43 assertions covering slug renaming, category relocation, numeric clash resolution, node mutation, and drag-and-drop file movement.
  - `tests/category_hierarchy_test.php`: 33 assertions covering nested tree traversal, indentation paths, multi-level folder creation, and hierarchy resolution.
  - `tests/test_gallery_workflow.php`: 17 assertions covering image upload, direct Markdown/HTML insertion, and multi-format usage tracking.
  - `tests/test_html_page_extension.php`: 16 assertions covering base href injection, HTML creation, saving, and error handling.

### 📚 Documentation

- Updated `features.md`, `managing-content.md`, and `site-settings-users.md` across both `demo-data/content/` and `content/`.

---

## [1.9.5] - SubwikiShield - 2026-09-07

### 🌐 Subwiki Management & Collision Protection

- **Bi-Directional Slug Collision Prevention**:
  - Implemented comprehensive bi-directional namespace validation in `SubwikiManager::validateSlug()`.
  * Prevents creating or renaming categories in parent wikis that match physical directories, deployed subwiki folders, or reserved system paths (`api`, `assets`, `content`, `uploads`, `lib`, `tests`, `demo-data`, `wikis`).
  * Prevents deploying subwikis whose slug matches an existing parent category, physical directory, or reserved route.
  * Real-time slug validation endpoint (`api/admin.php?action=check_subwiki_slug`) provides instant live feedback in the admin deployment UI.
- **Single-Level Subwiki Depth Enforcement**:
  - Subwikis are marked with `"isSubwiki": true` in `qwiki.json` and a filesystem `.subwiki` marker.
  - Subwikis cannot deploy nested child wikis (`deploySubwiki` strictly enforces a 1-level limit).
  - Multi-team hierarchies are structured using dashed naming at the parent level (e.g., `engineering-electrical`, `engineering-mechanical`).
  - Child subwikis automatically render a prominent **`← Back to [Parent Title]`** navigation banner in the sidebar.
  - In-app update prompts and deployment controls are cleanly suppressed in subwikis (`managed_by_parent: true`).
- **Parent Subwiki Deployment UI**:
  - Added dedicated **`🌐 Subwikis`** management modal in the admin interface with real-time slug verification, active subwiki listing, direct link shortcuts, and safe de-registration/deletion controls.
- **Automated Cascading Updates**:
  - The parent in-app updater (`install_update`) dynamically excludes all registered subwiki folders during zip extraction to protect child documentation and media uploads.
  - Cascades core engine updates (`index.php`, `lib/`, `assets/`, `api/`) to all child subwikis automatically upon parent update, eliminating the need for individual subwiki update button clicks.
- **Upgrade Migration Engine**:
  - Automated migration during upgrades detects un-registered legacy subwikis, registers them in `qwiki.json`, flattens any deeper nested folders ($\ge 2$ levels) into 1-level dashed subwikis, and normalizes article image paths to clean relative paths (`uploads/images/...`).

### 🧪 Test Automation

- **Subwiki Test Suite** (`tests/subwiki_collision_test.php`):
  - Comprehensive automated tests covering reserved word rejection, path traversal prevention, bi-directional category-vs-subwiki collision checks, dashed slug acceptance, subwiki deployment, single-depth restriction, cascading updates without data loss, and migration image path normalization.

### 📚 Documentation

- Synchronized `features.md` and `site-settings-users.md` across both `content/` and `demo-data/content/`.

---

## [1.9.4] - PrintFix - 2026-09-06

### 🖨️ HTML Document Print & PDF

- **Sandbox Print Permission Restored**: Added `allow-modals` to the `<iframe>` sandbox attribute in the HTML page extension renderer. Without this token, browsers silently block `window.print()` regardless of whether it is called from inside the iframe (`onclick="window.print()"`) or from the parent via `contentWindow.print()`, causing all three print buttons to fail in embedded view with no error feedback.
- **Smart Print Button Deduplication**: When an HTML document is active in embedded view, the redundant outer header/share-bar printer icon (`#btn-print-chapter`) is now automatically hidden by the HTML extension script. Only the HTML viewer toolbar's **`🖨️ Print / Save as PDF`** button remains visible — the appropriate entry point for iframe-scoped printing.
- **Context-Aware In-Document Action Bar**: HTML documents that embed their own `Document Options` / `Print / Save as PDF` action bar now detect whether they are running inside a Qwiki iframe (`window.self !== window.top`) and hide the bar automatically when embedded. The bar continues to display normally when the document is opened in a full browser tab or via a share link.

### 📚 Documentation

- **Features & System Capabilities** (`getting-started/features.md`): Added **Smart Print / Save as PDF** bullet under HTML Documents describing the unified, context-aware print behavior across all three access modes.
- **Managing Content** (`user-guide/managing-content.md`): Expanded the **Print & Social Share** section to distinguish Markdown / standard document printing from HTML document printing and updated the Share description to reflect the modal-based share workflow.
- Both `content/` and `demo-data/content/` documentation copies synchronized.

---

## [1.9.3] - FormatGuard - 2026-09-05


### 🛡️ Markdown & HTML Content Preservation
- **Protected Markdown + HTML Mode**:
  - Automatically analyzes Markdown documents (`containsHtmlMarkup`) for raw HTML blocks, inline styling (`style="..."`), CSS classes (`class="..."`), custom grids, flexboxes, and status badges before editor initialization.
  - Locks Toast UI Editor into Markdown mode (`initialEditType: 'markdown'`) with synchronized vertical live preview (`previewStyle: 'vertical'`) and hides mode switcher tabs (`hideModeSwitch: true`).
  - Completely eliminates silent HTML tag stripping, attribute erasure, and paragraph flattening caused by Toast UI's ProseMirror WYSIWYG schema.
  - Reads directly from the raw CodeMirror buffer on save, ensuring 100% byte-for-byte preservation of complex HTML layouts and custom styling without modification.
- **Visual Protection Badge**:
  - Displays a dedicated status banner above the editor (`⚡ Markdown + HTML Mode (Live Preview) [PROTECTED HTML]`) clearly informing authors that formatting and styles are protected.
- **Mode Switch Guarding**:
  - Intercepts internal mode switch events (`needChangeMode`) for pure Markdown documents, preventing accidental transitions to WYSIWYG mode if raw HTML markup or inline styling has been added.
- **Clean State Reset**:
  - Canceling an inline edit session now properly clears notice banners and reverts editor state to the original document content.

### 🧪 Test Automation
- **HTML Preservation Test Suite**:
  - Added comprehensive automated test coverage (`tests/test_markdown_html_preservation.js`) verifying markup detection across pure Markdown, code blocks containing HTML, inline tags, and real-world complex landing page fixtures.

---

## [1.9.2] - DemoShield - 2026-09-05

### 🛡️ Document Protection & Access Control
- **Universal Read-Only Document Protection**:
  - Documents configured with `"readOnly": true` or `"editable": false` in `qwiki.json` are globally locked against inline editing, metadata modifications (`edit_chapter`), deletion (`delete_chapter`), and HTML page saves (`page-html`).
  - Added `Config::isChapterProtected($slugOrFile)` to provide centralized recursive document protection checks across all core handlers and extensions.
  - Displays a visual status badge (`Protected Document` in standard mode, `Protected Demo Page` in demo mode) on locked articles.
  - Automatically suppresses inline editing toolbars, Toast UI editors, and drag-and-drop eviction for protected articles.

### 🔄 Native Demo Engine & Updater Safeguards
- **First-Class Demo Mode Activation**:
  - Added `Config::isDemoMode()` supporting three activation methods: `"demoMode": true` in `qwiki.json`, environment variable `QWIKI_DEMO_MODE=1`, or a `.demo` marker file in the installation root.
  - **Auto-Updater Protection**: Automatically disables GitHub update checks (`has_update: false`) and blocks `install_update` when running in demo mode, protecting public sandboxes from being overwritten by visitors.
  - **Scoped Demo Controls**: Displays the `Reload Demo Package` button in Admin Settings exclusively when demo mode is active. Standard installations remain clean.
- **DemoManager & Reload Engine**:
  - Integrated `Qwiki\Core\DemoManager` and `demo-reload.php` directly into core to provide clean zero-divergence branch alignment between production releases and demo sandboxes.
  - Safely resets visitor content additions, uploads, active locks, and user stores via CLI cron (`php demo-reload.php --quiet`) or authenticated web requests.

### 📚 Documentation & Guidelines
- **System Features**: Added Document Protection & Sandbox Safeguards documentation to `getting-started/features.md`.
- **Release Guidelines**: Formalized the downstream synchronization workflow (`main` ➔ `demo`) and release origin rules in `AGENTS.md`.

---

## [1.9.1] - SecureScope - 2026-09-05

### 🔒 Security & Authentication
- **Multi-Instance Session Isolation**:
  - Automatically derives instance-unique session names (`QWIKISESSID_<hash>`) based on a SHA-256 fingerprint of each installation's canonical base directory.
  - Prevents session collision and privilege leakage across multiple Qwiki instances or nested subfolder installations hosted on the same domain or server.
  - Scopes session cookie paths directly to the application's URL subfolder rather than global `/`.
  - Enforces instance ownership validation (`$_SESSION['qwiki_instance']`) to immediately reject foreign sessions stored on shared temporary storage.
  - Implements clean session and cookie expiration on logout.

### 🛡️ Reliability & Hardening
- **Toast UI Editor Fallback**: Implemented robust initialization fallback handling to ensure graceful editor degradation when external assets or complex raw HTML blocks are encountered.
- **Protocol Enforcement & Content Guidelines**: Integrated markdown authoring guidelines in project specifications (`AGENTS.md`) to maintain clean parsing and ensure editor stability.

---

## [1.9.0] - OmniNav - 2026-09-04

### 🌐 Added
- **Navigation Hyperlinks**: Custom hyperlinks can now be added directly to the sidebar navigation tree at any level—either at the root alongside category headers or nested inside any category folder.
- **Smart Target Routing**:
  - Automatically routes external domain URLs to open in a new tab with secure `target="_blank" rel="noopener noreferrer"`.
  - Automatically routes same-domain and relative URLs to open in the same tab (`target="_self"`).
  - Visual status badges indicate external (`badge-link`) vs. internal (`badge-internal-link`) destinations.
- **Top-Level Pixel-Perfect Alignment**:
  - Root-level hyperlinks match category headers in padding (`0.65rem 1.25rem`), typography (uppercase, bold, letter-spacing), drag handles (`⣿`), and right-aligned actions.
  - Automatically prefixes a `🔗` emoji matching category folder icons (`📂`) with identical character spacing and baseline alignment.
- **Unified Drag & Drop Engine**:
  - Reorder hyperlinks anywhere in the menu hierarchy with instant backend sync to `qwiki.json`.
  - Live DOM updating dynamically toggles top-level vs. nested styling and icons without requiring a page reload.
- **Search Integration**: Real-time filtering and server-side search seamlessly indexes hyperlink titles and descriptions.
- **Protocol Security Validation**: Blocks potentially unsafe or malicious protocol schemes (`javascript:`, `data:`, `vbscript:`).
- **Admin Management Modals**: Dedicated forms in the Add Item modal (`tab-link`) and Edit Hyperlink modal (`#edit-link-modal`) with full edit and delete support.

### 📚 Documentation & Demo Data
- **User Guide Updates**: Documented hyperlink creation, smart tab routing, and management in `content/user-guide/managing-content.md` and `demo-data/content/user-guide/managing-content.md`.
- **Features Guide**: Documented Navigation Hyperlinks in `content/getting-started/features.md` and `demo-data/content/getting-started/features.md`.
- **Default Config Alignment**: Added official GitHub repository hyperlink sample to `demo-data/qwiki-default.json`.

---

## [1.8.1] - 2026-09-04

### 📚 Documentation & Demo Data
- **Demo Data Alignment**: Fully synchronized `demo-data/content/getting-started/` and `demo-data/content/user-guide/` with up-to-date documentation on video embedding, advisory soft locks, image gallery extension, chart generator, and PDF/share tools.
- **Default Configuration Cleanup**: Updated `demo-data/qwiki-default.json` with standardized category types, syndication settings, and cleaned default structure excluding test pages.
- **Agent Guidelines**: Added `AGENTS.md` project rules to enforce automatic alignment of demo data, navigation configs, and release procedures for all future releases.

---

## [1.8.0] - OmniPlay - 2026-09-04

### 🎬 Added
- **Auto-Embedded Playable Videos**: Automatically transforms standalone video URLs and video Markdown links into responsive, interactive video players inside the Markdown viewer.
- **YouTube Embed Engine**: Supports standard watch links (`youtube.com/watch?v=...`), short links (`youtu.be/...`), YouTube Shorts (`youtube.com/shorts/...`), and start timestamps (`?t=1m30s`, `?start=90`). Uses privacy-friendly `youtube-nocookie.com`.
- **Vimeo Player Integration**: Supports standard and player links (`vimeo.com/...`, `player.vimeo.com/video/...`) with automatic Do Not Track (`dnt=1`) privacy protection.
- **Loom Screencast Integration**: Renders clean, full-featured Loom video players directly from share links (`loom.com/share/...`) and embed links (`loom.com/embed/...`).
- **Native HTML5 Video Player**: Seamlessly plays direct video files (`.mp4`, `.webm`, `.ogg`, `.mov`) hosted locally in `uploads/` or externally, equipped with native playback controls, preload metadata, and fallback download links.
- **Custom Video Captions**: Automatically extracts subtitles from Markdown link text (e.g. `[Tutorial Overview](https://...)`) or image syntax (`![Demo Clip](video.mp4)`) and renders an elegant italicized caption beneath the player.
- **Smart Inline Link Preservation**: Intelligent detection ensures that links inside sentences remain standard clickable hyperlinks and are never erroneously converted into embeds.
- **Responsive Video Styling**: Added `.qwiki-video-wrapper`, `.qwiki-video-container` (fluid 16:9 aspect ratio, rounded corners, soft box shadow), `.qwiki-video-player`, and `.qwiki-video-caption` matching dark and light themes.

---

## [1.7.0] - SafeSync - 2026-09-02

### 🔒 Added
- **Advisory Soft Lock System**: Prevents simultaneous editing and silent overwrite collisions when a document is edited by different users or in multiple browser tabs.
- **Ephemeral Tab UUID Tracking**: Distinctly identifies browser tabs using `sessionStorage`, allowing the system to differentiate multiple tabs opened by the same logged-in user.
- **Zero-Latency Cross-Tab Sync**: Integrated the browser `BroadcastChannel` API (`qwiki_doc_locks`) to immediately notify sibling tabs in the same browser when a document enters or exits edit mode without waiting for network polling.
- **Lease-Based Expiration & Heartbeats**: Configured a 60-second lease TTL with a 20-second active heartbeat ping, ensuring locks auto-expire cleanly if a tab or connection drops.
- **Unload Beacon Teardown**: Uses `navigator.sendBeacon` and `pagehide` listeners to promptly release locks upon navigating away or closing the tab.
- **Non-Blocking PHP Sessions**: Heartbeat endpoints immediately invoke `session_write_close()`, ensuring background lease renewal never blocks concurrent page requests from the user.
- **Tab Inactivity & Visibility Recovery**: Pauses renewal after 15 minutes of idle time and immediately resynchronizes lock status upon `visibilitychange` or window focus.
- **Atomic Save Protection**: Server-side write validation rejects save attempts (`LOCKED_BY_OTHER`) if another session holds or broke the lock.
- **Automatic Draft Safety Net**: Automatically mirrors typed changes to `localStorage` (`qwiki_draft_{file}`) to ensure no content is lost if an eviction occurs.
- **Conflict Modal & Takeover Action**: Displays clear dialogs detailing who currently holds the lock, with an option for authorized users to break/take over the lock.
- **Multi-Editor Support**: Full locking parity across both the inline Toast UI Markdown editor and the SunEditor HTML page extension (`assets/extensions/page-html`).

---

## [1.6.3] - 2026-08-29

### 🛡️ Fixed
- **ModSecurity / WAF Bypass**: Encoded HTML editor payloads as Base64 during save operations to prevent `403 Forbidden` errors triggered by strict web application firewalls on production Apache and Nginx servers.

---

## [1.6.2] - 2026-08-29

### 🧩 Added
- **Image Gallery Extension**: Dedicated media and image gallery viewer for uploaded documents and assets.

### 🐛 Fixed
- **HTML Editor & Visual Chart Bugfixes**: Fixed editor toggle persistence, script tag stripping prevention, and visual chart rendering edge cases.

---

## [1.6.1] - 2026-08-29

### 🐛 Fixed
- **Auto-Updater Filter**: Removed `assets/extensions` from the auto-updater exclude list to ensure core extension assets update reliably.

---

## [1.6.0] - 2026-08-29

### 🌟 Added
- **Self-Contained Extension Architecture**: Modular system supporting custom page types and admin utility tools under `assets/extensions/`.
- **WYSIWYG HTML Page Editor**: Built-in SunEditor integration with visual/code toggles for `.html` documents.
- **Agentic Visual & Chart Generator**: Integrated tool generating vector charts, diagrams, and process flows.

---

## [1.5.0] - 2026-08-26

### 🌟 Added
- **Print & PDF Export**: Native print-friendly stylesheet and PDF export trigger.
- **Social Sharing**: 1-click share menu supporting native Web Share API and clipboard copy.
- **Modern SVG Icons**: Replaced legacy text buttons with clean, responsive SVG icons across article action bars.

---

## [1.4.0] - 2026-08-26

### 🌟 Added
- **1-Click Auto Updates**: One-click core upgrade workflow checking against GitHub releases.
- **Dynamic Release Notes**: Render GitHub Markdown release notes directly within the admin update modal.
