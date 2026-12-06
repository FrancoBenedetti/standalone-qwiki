# Granular RBAC Roles Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add `creator`, `reviewer`, and `editor` roles to Standalone Qwiki with capability-based enforcement across `Auth`, navigation/search/feeds/WikiChat, `api/admin.php`, extensions, and the UI.

**Architecture:** Replace binary `Auth::isAdmin()` checks with a centralized role-to-capability map and explicit capability helpers in `lib/Core/Auth.php`. Propagate capabilities through `Navigation`, `ExtensionManager`, `api/admin.php`, extension handlers, `index.php`, modal templates, and `assets/js/app.js` while keeping `admin` and `viewer` behavior backward-compatible.

**Tech Stack:** PHP 8+, Vanilla JavaScript, JSON file storage (`users.json`, `qwiki.json`), PHP CLI & Node.js test scripts.

**Spec:** [docs/superpowers/specs/2026-12-06-granular-rbac-roles-design.md](file:///home/franco/Projects/standalone-qwiki/docs/superpowers/specs/2026-12-06-granular-rbac-roles-design.md)

## Global Constraints

- Existing `viewer` and `admin` entries in `users.json` must continue working with zero migration.
- `Config::isDemoMode()` and `readOnly` / `editable: false` / `locked` flags must still block edits and deletions for `creator`, `reviewer`, and `editor` just as they do for `admin`.
- UI-only hiding without backend enforcement in `api/admin.php` and extension `handler.php` files is prohibited.
- `twoFactorPolicy === 'required_admins'` remains strictly scoped to `role === 'admin'`.
- All new UI strings must be localized across all locale packs in `assets/extensions/tool-language/locales/` and pass `php bin/check-i18n.php`, `php tests/test_language_i18n.php`, and `node tests/test_language_i18n.js`.

## Review Focus

- **Creator bypassing review via `edit_chapter` or `set_chapter_status`:** A `creator` sends `status=published` or `status=archived` directly in `POST api/admin.php?action=edit_chapter` or `set_chapter_status` — must be rejected (`403` / `success: false`). *(Pinned in Task 3)*
- **Creator editing or viewing an `archived` document:** A `creator` requests an `archived` slug or calls `save_markdown` / `replace_document_file` on an `archived` doc — must be denied because `!Auth::canViewArchived()`. *(Pinned in Task 2 & Task 3)*
- **Creator or Reviewer moving chapters across categories or toggling `readOnly`:** A `creator` or `reviewer` submits a changed `bookId`/`categoryId` or `readOnly=0` in `edit_chapter` / `reorder_tree` — must be rejected. *(Pinned in Task 3)*
- **Reviewer or Editor purging/emptying Trash:** A `reviewer` or `editor` calls `trash_purge` or `trash_empty` — must be rejected (`isAdmin()` only), while `trash_list` and `trash_restore` succeed. *(Pinned in Task 3)*
- **Extension handler direct-POST bypass:** A `creator` POSTs directly to `tool-postbox/handler.php` or `tool-backup/handler.php`, or a `viewer` POSTs to `tool-revisions/handler.php` — must return unauthorized. *(Pinned in Task 4)*

---

### Task 1: Core Role & Capability Layer (`lib/Core/Auth.php`)

**Files:**
- Modify: `lib/Core/Auth.php:67-96`, `lib/Core/Auth.php:842-875`
- Test: `tests/rbac_roles_test.php` (create)

**Interfaces:**
- Produces in `Qwiki\Core\Auth`:
  - `Auth::VALID_ROLES = ['viewer', 'creator', 'reviewer', 'editor', 'admin']`
  - `Auth::getUserRole(): string` (returns `'public'` when unauthenticated)
  - `Auth::hasCapability(string $cap): bool`
  - `Auth::getCapabilities(): array` (assoc array of all boolean capability flags for current session)
  - `Auth::canViewDrafts(): bool`
  - `Auth::canViewArchived(): bool`
  - `Auth::canViewAdminOnlyNodes(): bool`
  - `Auth::canEditContent(): bool`
  - `Auth::canSubmitForReview(): bool`
  - `Auth::canPublish(): bool`
  - `Auth::canDeleteContent(): bool`
  - `Auth::canRestoreTrash(): bool`
  - `Auth::canManageStructure(): bool`
  - `Auth::canUsePostbox(): bool`
  - `Auth::canViewActivityLog(): bool`

- [ ] **Step 1: Write the failing test**

Create `tests/rbac_roles_test.php` testing `Auth::getUserRole()`, `Auth::hasCapability()`, all `Auth::can*()` helpers across `public`, `viewer`, `creator`, `reviewer`, `editor`, and `admin` session states, and `Auth::addUser()` accepting all 5 roles (defaulting unknown roles to `'viewer'`).

```php
<?php
require_once __DIR__ . '/../lib/Core/Auth.php';
use Qwiki\Core\Auth;

function assertRoleCaps(string $role, array $expected): void {
    $_SESSION['qwiki_user'] = $role === 'public' ? null : ['username' => 'test_' . $role, 'role' => $role];
    $_SESSION['qwiki_admin'] = ($role === 'admin');
    foreach ($expected as $method => $val) {
        $actual = Auth::$method();
        if ($actual !== $val) {
            fwrite(STDERR, "FAIL: role={$role} {$method}() expected " . var_export($val, true) . ", got " . var_export($actual, true) . "\n");
            exit(1);
        }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/rbac_roles_test.php`  
Expected: FAIL with undefined method `Auth::canEditContent()` / `Auth::getUserRole()`.

- [ ] **Step 3: Implement capability matrix & helpers in `lib/Core/Auth.php`**

Define `public const VALID_ROLES = ['viewer', 'creator', 'reviewer', 'editor', 'admin'];` and `private const ROLE_CAPABILITIES = [...]` mapping each role to the exact capability table in Spec §5.1. Implement `getUserRole(): string`, `hasCapability(string $cap): bool`, `getCapabilities(): array`, and the `can*()` static methods. Update `addUser()` (`lib/Core/Auth.php:847`) to validate against `self::VALID_ROLES`. Keep `twoFactorPolicy === 'required_admins'` (`lib/Core/Auth.php:185`) strictly checking `$matchedUser['role'] === 'admin'`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/rbac_roles_test.php`  
Expected: PASS (exit code 0).

- [ ] **Step 5: Commit**

```bash
git add lib/Core/Auth.php tests/rbac_roles_test.php
git commit -m "feat(auth): add creator, reviewer, editor roles and capability matrix"
```

---

### Task 2: Lifecycle Visibility, Search, Feed & WikiChat Filtering

**Files:**
- Modify: `lib/Core/Navigation.php:10-21`, `lib/Core/Navigation.php:55-120`, `lib/Core/Navigation.php:140-325`, `lib/Core/Navigation.php:1037-1047`
- Modify: `api/search.php:17-110`
- Modify: `api/feed.php:38-45`, `api/feed.php:152-265`
- Modify: `lib/Core/LlmAccess.php:355-465`
- Modify: `assets/extensions/tool-wiki-chat/WikiChatService.php:205-245`, `assets/extensions/tool-wiki-chat/WikiChatService.php:510-550`
- Test: `tests/rbac_visibility_test.php` (create)

**Interfaces:**
- Consumes: `Auth::canViewDrafts()`, `Auth::canViewArchived()`, `Auth::canViewAdminOnlyNodes()`, `Auth::canManageStructure()`, `Auth::canEditContent()`, `Auth::isViewer()`, `Auth::isAdmin()`
- Produces:
  - `Navigation::isChapterVisibleForStatus(array $chapter, bool $isAdmin = false, bool $canViewDrafts = false, bool $canViewArchived = false): bool`
  - `WikiChatService::filterDocsForCaller(array $docs, bool $isAdmin, bool $isViewer, bool $canViewDrafts = false, bool $canViewArchived = false): array`

- [ ] **Step 1: Write the failing test**

Create `tests/rbac_visibility_test.php` asserting:
- `Navigation::isChapterVisibleForStatus()` for `draft`, `review`, `published`, `archived`:
  - `public`/`viewer`: `published` & `review` visible; `draft` & `archived` hidden.
  - `creator` (`canViewDrafts=true, canViewArchived=false`): `draft`, `review`, `published` visible; `archived` hidden.
  - `reviewer`/`editor`/`admin` (`canViewDrafts=true, canViewArchived=true`): all 4 visible.
- `admin_only` visibility nodes remain hidden from `creator`, `reviewer`, and `editor`.
- `WikiChatService::filterDocsForCaller()` exposes `draft` to `creator` and `archived` to `reviewer`/`editor`, while hiding `draft`/`archived` from `viewer`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/rbac_visibility_test.php`  
Expected: FAIL because `isChapterVisibleForStatus()` ignores `$canViewDrafts` / `$canViewArchived` and `WikiChatService` only checks `$isAdmin || $isViewer`.

- [ ] **Step 3: Implement capability-aware status & visibility filtering**

1. Update `Navigation::isChapterVisibleForStatus()` (keeping `$isAdmin` default behavior backward-compatible: if `$isAdmin` is true, return `true`; otherwise allow `draft` when `$canViewDrafts`, allow `archived` when `$canViewArchived`, and always allow `published`/`review`).
2. Thread `$canViewDrafts`, `$canViewArchived`, and `$canManageStructure` (for category edit icons and `draggable` attributes in `renderSidebarNode()`) through `Navigation`, `api/search.php`, `api/feed.php`, and `index.php`.
3. Update `LlmAccess::searchDocuments()` and `WikiChatService` to accept and apply `$canViewDrafts` and `$canViewArchived`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/rbac_visibility_test.php && php tests/test_lifecycle_status.php && php tests/test_privacy_and_access_restrictions.php`  
Expected: PASS on all three suites.

- [ ] **Step 5: Commit**

```bash
git add lib/Core/Navigation.php api/search.php api/feed.php lib/Core/LlmAccess.php assets/extensions/tool-wiki-chat/WikiChatService.php tests/rbac_visibility_test.php
git commit -m "feat(rbac): apply role-based draft/archived visibility across navigation, search, feed, and WikiChat"
```

---

### Task 3: `api/admin.php` Endpoint & Field-Level Guards

**Files:**
- Modify: `api/admin.php` (action guards across lines 284–2895)
- Test: `tests/rbac_admin_api_test.php` (create)

**Interfaces:**
- Consumes: `Auth::canEditContent()`, `Auth::canPublish()`, `Auth::canDeleteContent()`, `Auth::canRestoreTrash()`, `Auth::canManageStructure()`, `Auth::isAdmin()`, `Auth::canViewArchived()`
- Produces: Per-action capability enforcement and field-level guards in `api/admin.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/rbac_admin_api_test.php` testing:
1. `creator` creating a doc via `create_markdown` / `upload_file` forces `status = 'draft'` even if `status=published` is posted.
2. `creator` calling `set_chapter_status` or `edit_chapter` with `status=published` or `status=archived` is rejected; `draft` ↔ `review` succeeds.
3. `creator` editing/saving a `published` doc via `save_markdown` succeeds, while editing an `archived` doc is rejected (`!Auth::canViewArchived()`).
4. `creator` and `reviewer` calling `edit_chapter` with a changed `bookId`/`categoryId`, or calling `reorder_tree`, `add_book`, `edit_book`, `delete_book` are rejected; `editor` succeeds on `add_book`, `edit_book`, `reorder_tree`, and category reassignment, but is rejected on `delete_book` and toggling `readOnly`/`locked`.
5. `reviewer` and `editor` calling `trash_list` / `trash_restore` succeed, but `trash_purge` / `trash_empty` are rejected (`isAdmin()` only).
6. `creator`, `reviewer`, and `editor` calling `list_users`, `add_user`, `create_llm_key`, `update_settings`, `save_theme`, `install_update`, `deploy_subwiki` are all rejected.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/rbac_admin_api_test.php`  
Expected: FAIL with `Unauthorized` for `creator`/`reviewer`/`editor` on allowed actions.

- [ ] **Step 3: Implement capability & field-level guards in `api/admin.php`**

Map every `case` in `api/admin.php` to its capability per Spec §5.3:
- **Content creation (`create_markdown`, `upload_file`, `add_gdoc`, `add_remote`):** require `Auth::canEditContent()`; if `!Auth::canPublish()`, force `status = 'draft'`.
- **Content mutation (`save_markdown`, `replace_document_file`, `upload_image`, `refresh_remote_cache`, `lock_*`, `accept_editor_terms`):** require `Auth::canEditContent()`, and block if target chapter status is `'archived'` and `!Auth::canViewArchived()`.
- **`edit_chapter`:** require `Auth::canEditContent()`; reject `archived` targets for `!Auth::canViewArchived()`; reject status changes to `published`/`archived` unless `Auth::canPublish()`; reject category/folder move unless `Auth::canManageStructure()`; reject `readOnly`/`locked` changes unless `Auth::isAdmin()`.
- **`set_chapter_status`:** require `Auth::canEditContent()`; if `!Auth::canPublish()`, allow only `draft` ↔ `review` (reject `published`/`archived`).
- **Structure (`add_book`, `edit_book`, `add_link`, `reorder_tree`):** require `Auth::canManageStructure()`; in `edit_book`, ignore/reject `readOnly`/`locked` changes unless `Auth::isAdmin()`.
- **Soft-delete & Trash:** `delete_chapter` requires `Auth::canDeleteContent()`; `trash_list` & `trash_restore` require `Auth::canRestoreTrash()`; `trash_purge` & `trash_empty` remain `Auth::isAdmin()`.
- **System Admin (`*_user*`, `*_llm_key*`, `delete_book`, `update_settings`, `*_theme*`, `*_updates`, `*_subwiki*`, `reload_demo`, `update_share_settings`):** remain strictly `Auth::isAdmin()`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/rbac_admin_api_test.php && php tests/test_lifecycle_hardening.php && php tests/lock_test.php`  
Expected: PASS on all three suites.

- [ ] **Step 5: Commit**

```bash
git add api/admin.php tests/rbac_admin_api_test.php
git commit -m "feat(api): enforce role capabilities and field-level guards in admin.php"
```

---

### Task 4: Extension Capability Gating (`ExtensionManager` & Handlers)

**Files:**
- Modify: `lib/Core/ExtensionManager.php:280-290`, `lib/Core/ExtensionManager.php:470-535`
- Modify: `assets/extensions/tool-postbox/manifest.json`, `assets/extensions/tool-postbox/handler.php:79`
- Modify: `assets/extensions/tool-activity-log/manifest.json`, `assets/extensions/tool-activity-log/handler.php:10`
- Modify: `assets/extensions/tool-revisions/manifest.json`, `assets/extensions/tool-revisions/handler.php:18`
- Modify: `assets/extensions/page-form/renderer.php:32`, `assets/extensions/page-form/handler.php:287`
- Modify: `assets/extensions/page-html/renderer.php:33`, `assets/extensions/page-html/handler.php:32`
- Modify: `assets/extensions/tool-gallery/handler.php:11`
- Modify: `assets/extensions/tool-ai-visuals/handler.php:8`
- Modify: `assets/extensions/tool-gemini-assistant/handler.php:102-810`, `assets/extensions/tool-gemini-assistant/modal.html.php:132-295`
- Modify: `assets/extensions/tool-comments/handler.php:71`, `assets/extensions/tool-talk/handler.php:39-166`
- Test: `tests/rbac_extensions_test.php` (create)

**Interfaces:**
- Consumes: `Auth::hasCapability()`, `Auth::canEditContent()`, `Auth::canPublish()`, `Auth::canUsePostbox()`, `Auth::canViewActivityLog()`, `Auth::isAdmin()`
- Produces: `ExtensionManager::canAccessUtility(array $util): bool`

- [ ] **Step 1: Write the failing test**

Create `tests/rbac_extensions_test.php` verifying:
- `ExtensionManager::canAccessUtility()` checks `requiredCapability` / `allowedRoles` (falling back to `adminOnly => ['admin']`):
  - `tool-postbox` allowed for `editor` and `admin`, denied for `creator`, `reviewer`, `viewer`.
  - `tool-activity-log` allowed for `reviewer`, `editor`, `admin`, denied for `creator`, `viewer`.
  - `tool-revisions` allowed for `creator`, `reviewer`, `editor`, `admin`, denied for `viewer`.
  - `tool-backup` allowed for `admin` only.
- Handler endpoints (`tool-postbox/handler.php`, `tool-activity-log/handler.php`, `tool-revisions/handler.php`, `tool-backup/handler.php`, `page-form/handler.php`, `page-html/handler.php`) reject unauthorized roles.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/rbac_extensions_test.php`  
Expected: FAIL because `ExtensionManager::canAccessUtility()` does not exist and handlers check `Auth::isAdmin()`.

- [ ] **Step 3: Implement `ExtensionManager::canAccessUtility()` and update manifests/handlers**

1. Add `canAccessUtility(array $util): bool` in `lib/Core/ExtensionManager.php` and call it in `renderUtilityModals()`, `renderHeaderUtilityButtons()`, `renderChapterHeaderUtilityButtons()`, and `renderToolbarUtilityWidgets()`.
2. Update manifests with `requiredCapability`:
   - `tool-postbox`: `"requiredCapability": "canUsePostbox"`
   - `tool-activity-log`: `"requiredCapability": "canViewActivityLog"`
   - `tool-revisions`: `"requiredCapability": "canEditContent"`
   - `tool-backup`: keep `"adminOnly": true`
3. Update `handler.php` / `renderer.php` files listed above to check `Auth::canEditContent()` (content/AI authoring), `Auth::canPublish()` (comment/talk moderation), `Auth::canUsePostbox()`, or `Auth::canViewActivityLog()` as specified, keeping `tool-gemini-assistant` site-wide API key/model settings `Auth::isAdmin()`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/rbac_extensions_test.php && php tests/postbox_test.php && php tests/activity_log_test.php`  
Expected: PASS on all three suites.

- [ ] **Step 5: Commit**

```bash
git add lib/Core/ExtensionManager.php assets/extensions/ tests/rbac_extensions_test.php
git commit -m "feat(extensions): gate utility menus and handlers by role capabilities"
```

---

### Task 5: UI Action Menu, Sidebar, Chapter Header, Modals & JS

**Files:**
- Modify: `index.php:906-965`, `index.php:1056-1072`, `index.php:1239-1292`, `index.php:1450-1482`
- Modify: `templates/modals/users.php:25-29`
- Modify: `templates/modals/create_chapter.php`
- Modify: `templates/modals/edit_chapter.php`
- Modify: `templates/modals/edit_category.php`
- Modify: `templates/modals/trash.php`
- Modify: `assets/js/app.js:310-325` (plus role badges, `QWIKI_CAPS` checks, trash purge button hiding, category/chapter modal field gating)
- Test: `tests/rbac_ui_test.php` (create)

**Interfaces:**
- Consumes: `Auth::getCapabilities()`, `Auth::getUserRole()`, `Auth::can*()`
- Produces: `window.QWIKI_CAPS` and `window.QWIKI_ROLE` in `index.php` for client-side UI gating.

- [ ] **Step 1: Write the failing test**

Create `tests/rbac_ui_test.php` (rendering/asserting `index.php` template sections or helper output for each role) checking:
- `creator`: sees `#btn-add-chapter`, `#btn-edit-markdown`, `#btn-replace-document`, `#btn-chapter-revisions`, `#btn-edit-chapter-meta`; does NOT see `#btn-add-book`, `#btn-delete-chapter`, `#btn-send-to-postbox`, `#btn-trash-bin`, `#btn-settings`, `#btn-users`, `#btn-llm-keys`, `#btn-subwikis`.
- `reviewer`: additionally sees `#btn-trash-bin`, `#btn-delete-chapter`, `tool-activity-log`; still does NOT see `#btn-add-book`, `#btn-send-to-postbox`, `#btn-settings`, `#btn-users`, `#btn-llm-keys`.
- `editor`: additionally sees `#btn-add-book`, `#btn-send-to-postbox`, `tool-postbox`; still does NOT see `#btn-settings`, `#btn-users`, `#btn-llm-keys`, `#btn-subwikis`, `tool-backup`.
- `users.php` modal `<select name="role">` includes `viewer`, `creator`, `reviewer`, `editor`, `admin`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php tests/rbac_ui_test.php`  
Expected: FAIL because `index.php` gates everything on `$isAdmin` and `users.php` only lists `viewer` and `admin`.

- [ ] **Step 3: Implement UI gating across `index.php`, modals, and `assets/js/app.js`**

1. In `index.php`:
   - Compute `$caps = Auth::getCapabilities();` and `$userRole = Auth::getUserRole();` alongside `$isAdmin`.
   - User Dropdown: show role label/badge for all 5 roles; add **Content Management** section (`#btn-trash-bin` when `$caps['canRestoreTrash']`); keep **Administration** (`#btn-settings`, `#btn-users`, `#btn-llm-keys`, `#btn-subwikis`, `#btn-update-available`) strictly `$isAdmin`.
   - Sidebar & Chapter Header: gate `#btn-add-chapter`, `#btn-add-book`, `#btn-edit-markdown`, `#btn-edit-chapter-meta`, `#btn-replace-document`, `#btn-chapter-revisions`, `#btn-delete-chapter`, `#btn-send-to-postbox` using `$caps`.
   - Modals: gate modal includes by `$caps` (and `editor_terms.php` on `$caps['canEditContent']`).
   - Output `window.QWIKI_CAPS = <?= json_encode($caps) ?>;` for `assets/js/app.js`.
2. In `templates/modals/`:
   - `users.php`: add `creator`, `reviewer`, `editor` `<option>` entries.
   - `edit_chapter.php`: restrict status `<option>`s to `draft`/`review` when `!$caps['canPublish']`; disable/hide category selector when `!$caps['canManageStructure']`; hide `readOnly`/lock controls when `!$isAdmin`.
   - `edit_category.php`: hide `readOnly`/protected & Delete Category controls when `!$isAdmin`.
   - `trash.php` & `assets/js/app.js`: hide Purge / Empty Trash buttons when `!QWIKI_CAPS.isAdmin`.
3. In `assets/js/app.js`: update role badge rendering (`u.role`) for `creator`, `reviewer`, `editor`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php tests/rbac_ui_test.php && php tests/test_contextual_admin_ui.php && php tests/governance_test.php`  
Expected: PASS on all three suites.

- [ ] **Step 5: Commit**

```bash
git add index.php templates/modals/ assets/js/app.js tests/rbac_ui_test.php
git commit -m "feat(ui): scope action menu, sidebar, chapter header, and modals by role capabilities"
```

---

### Task 6: Localization & Full Regression Verification

**Files:**
- Modify: `assets/extensions/tool-language/locales/af.json`
- Modify: `assets/extensions/tool-language/locales/it.json`
- Modify: `index.php`, `templates/modals/users.php` (if any new `__()` keys are introduced)

**Interfaces:**
- Consumes: New i18n keys (`role.creator`, `role.creator_badge`, `role.reviewer`, `role.reviewer_badge`, `role.editor`, `role.editor_badge`, `menu.content_management`, `users.role_creator`, `users.role_reviewer`, `users.role_editor`)

- [ ] **Step 1: Audit all new UI strings and update locale packs**

Add translations for every new `role.*`, `menu.*`, and `users.role_*` key in `assets/extensions/tool-language/locales/af.json` and `assets/extensions/tool-language/locales/it.json`.

- [ ] **Step 2: Run i18n parity checks**

Run: `php bin/check-i18n.php && php tests/test_language_i18n.php && node tests/test_language_i18n.js`  
Expected: PASS with 0 missing keys.

- [ ] **Step 3: Run full RBAC and regression test suite**

Run:
```bash
php tests/rbac_roles_test.php && \
php tests/rbac_visibility_test.php && \
php tests/rbac_admin_api_test.php && \
php tests/rbac_extensions_test.php && \
php tests/rbac_ui_test.php && \
php tests/test_lifecycle_status.php && \
php tests/test_lifecycle_hardening.php && \
php tests/test_privacy_and_access_restrictions.php && \
php tests/postbox_test.php && \
php tests/activity_log_test.php && \
php tests/governance_test.php && \
php tests/lock_test.php
```
Expected: All suites PASS.

- [ ] **Step 4: Commit**

```bash
git add assets/extensions/tool-language/locales/
git commit -m "i18n: add role labels and content management translations across locales"
```
