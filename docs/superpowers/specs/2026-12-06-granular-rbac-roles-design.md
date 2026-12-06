# Design Document: Granular Editorial & Reviewer Roles (`creator`, `reviewer`, `editor`)

**Date:** 2026-12-06  
**Status:** Draft (Pending Review)  
**Target Codebase:** Standalone Qwiki

---

## 1. Intent & Why

Standalone Qwiki currently has three effective access levels: unauthenticated `public` visitors, authenticated `viewer` users, and `admin` users. While `lib/Core/Navigation.php` already defines a four-stage document lifecycle (`draft`, `review`, `published`, `archived`), `lib/Core/Auth.php`, `api/admin.php`, `index.php`, and extensions collapse every non-viewer capability into a single binary `Auth::isAdmin()` check.

This forces organizations to choose between giving writers/reviewers full administrative power (managing users, LLM keys, site settings, themes, backups, updates, subwikis) or bottlenecking all content updates through a single administrator.

Adding **`creator`**, **`reviewer`**, and **`editor`** roles separates **content authoring**, **content approval**, **structural curation**, and **system administration** while preserving backward compatibility with existing `viewer` and `admin` accounts.

---

## 2. Goals, Non-Goals, and Anti-Goals

### Goals
- Introduce three new user roles: `creator`, `reviewer`, and `editor` alongside `viewer` and `admin`.
- Gate UI surfaces (User Action Menu, Sidebar actions, Chapter Header buttons, Modals, Extension utilities) and backend endpoints (`api/admin.php`, extension handlers) via explicit capabilities rather than binary `Auth::isAdmin()`.
- Enforce editorial workflow boundaries:
  - `creator` can author new documents (forced to initial status `draft`), edit/replace `draft`, `review`, and `published` documents in place, upload media, and move `draft` ↔ `review`, without being able to publish new documents, archive, view `archived` docs, manage categories, or access admin tools.
  - `reviewer` can view all lifecycle states (`draft`, `review`, `archived`, `published`), edit/refine content, approve/publish/archive documents, view revisions/activity log, and restore soft-deleted items from Trash.
  - `editor` combines `creator` + `reviewer` rights, plus the ability to add/edit categories, move any chapter between any categories (reorder tree), and use **Postbox** (`tool-postbox`).
  - `admin` retains exclusive access to Users, Settings, LLM & API Keys, Subwikis, Themes, Updates, Backup, destructive Trash purge/empty, and `readOnly`/document locking.
- Keep `viewer` and `public` behavior unchanged.

### Non-Goals
- Per-category or per-document ACLs (e.g., "User X can only edit Category Y"). Roles apply site-wide within a wiki/subwiki instance.
- Custom user-defined roles or dynamic role-permission builders in the UI.
- Changing headless API token (`api/publish.php`, `api/llm.php`) authentication models; those remain scoped by API key permissions.

### Anti-Goals
- **UI-only security:** Hiding an action menu button without enforcing the capability check in `api/admin.php` and extension `handler.php` files is unacceptable.
- **Role string scattering:** Sprinkling `in_array($role, ['admin', 'editor', ...])` across dozens of files instead of centralizing capability helpers in `Auth`.

---

## 3. Constraints

- **Data Storage:** Users are stored in JSON (`users.json` via `Config::loadUsers()` / `Config::saveUsers()`). No database migration is required; existing `viewer` and `admin` entries must continue working with zero migration.
- **Localization:** Any new UI strings (role labels, badges, error messages) must be added across all locale packs in `assets/extensions/tool-language/locales/` and pass `php bin/check-i18n.php`, `php tests/test_language_i18n.php`, and `node tests/test_language_i18n.js`.
- **Governance / Terms:** `Governance::hasAcceptedTerms()` (and `modals/editor_terms.php`) currently gates on `$isAdmin`; any role with content-editing rights (`creator`, `reviewer`, `editor`, `admin`) should be subject to editor terms if enabled.
- **Demo Mode & Protected Docs:** `Config::isDemoMode()` and document/category `readOnly` / `editable: false` / `locked` flags must still block edits and deletions for `creator`, `reviewer`, and `editor` just as they do for `admin`.

---

## 4. Approaches Considered

### Approach A: Central Capability Methods on `Auth` + Declarative Extension Capabilities (Recommended)
Add a static role-to-capability map and explicit helper methods in `lib/Core/Auth.php` (e.g., `Auth::canViewDrafts()`, `Auth::canEditContent()`, `Auth::canPublish()`, `Auth::canManageStructure()`, `Auth::canRestoreTrash()`, `Auth::canUsePostbox()`, `Auth::canViewActivityLog()`, `Auth::isAdmin()`). Update `ExtensionManager` manifests from `"adminOnly": true|false` to `"allowedRoles": [...]` or `"requiredCapability": "..."` (with `adminOnly: true` retained as a fallback default for `['admin']`).

- **Pros:** Minimal churn to existing PHP architecture; crystal-clear, auditable mapping in one place (`Auth.php`); backward-compatible with third-party extensions that only set `adminOnly`.
- **Cons:** Requires updating `Auth::isAdmin()` call sites across `api/admin.php`, `index.php`, `Navigation.php`, and extension handlers to the appropriate capability method.

### Approach B: Role-Check Helpers (`Auth::hasAnyRole(['admin', 'editor'])`) Inline at Call Sites
Keep `Auth::isAdmin()` as-is and add `Auth::hasAnyRole(array $roles)` called directly at each endpoint and template check.

- **Pros:** Slightly less upfront design in `Auth.php`.
- **Cons:** Duplicates role lists across 50+ `api/admin.php` cases, `index.php`, and extension handlers; easy to miss a role when permissions evolve.

### Approach C: External `permissions.json` Config File
Store a configurable role-permission matrix in `qwiki.json` or a separate JSON file.

- **Pros:** Admin-customizable permissions.
- **Cons:** Over-engineered for a fixed 5-role editorial model; introduces misconfiguration risk and UI/validation complexity (explicitly a non-goal).

**Decision:** **Approach A** is selected. It matches Qwiki's static-helper style (`Auth::isAdmin()`, `Auth::isViewer()`), keeps the permission matrix in a single source of truth, and preserves backward compatibility for existing extensions.

---

## 5. Detailed Design

### 5.1 Role & Capability Matrix

| Capability Method (`Auth::...`) | `viewer` | `creator` | `reviewer` | `editor` | `admin` |
| :--- | :---: | :---: | :---: | :---: | :---: |
| `isLoggedIn()` / `isViewer()` | Yes | Yes | Yes | Yes | Yes |
| `canViewDrafts()` (`draft`, `review`) | No (`review` visible as today) | Yes | Yes | Yes | Yes |
| `canViewArchived()` (`archived`) | No | No | Yes | Yes | Yes |
| `canViewAdminOnlyNodes()` (`admin_only` visibility) | No | No | No | No | Yes |
| `canEditContent()` (create/edit MD, HTML, Forms, Gallery, AI Visuals, Gemini Apply, replace doc, upload image/file, locks, revisions) | No | Yes | Yes | Yes | Yes |
| `canSubmitForReview()` (`draft` ↔ `review`) | No | Yes | Yes | Yes | Yes |
| `canPublish()` (`draft`/`review` ↔ `published`/`archived`) | No | No | Yes | Yes | Yes |
| `canDeleteContent()` (soft-delete chapters to Trash) | No | No* | Yes | Yes | Yes |
| `canRestoreTrash()` (`trash_list`, `trash_restore`) | No | No | Yes | Yes | Yes |
| `canManageStructure()` (add/edit categories, `reorder_tree`, move chapters between categories, edit links) | No | No | No | Yes | Yes |
| `canUsePostbox()` (`tool-postbox`, `#btn-send-to-postbox`) | No | No | No | Yes | Yes |
| `canViewActivityLog()` (`tool-activity-log`) | No | No | Yes | Yes | Yes |
| `isAdmin()` (Users, Settings, LLM Keys, Themes, Updates, Subwikis, Backup, `trash_purge`/`trash_empty`, `readOnly`/lock toggles, `delete_book`) | No | No | No | No | Yes |

*\*Note on `creator` delete:* `creator` cannot soft-delete documents (they can move a draft out of `review` back to `draft` or edit it; `reviewer`, `editor`, and `admin` handle soft-deletion to Trash).

---

### 5.2 Action Menu & UI Visibility (`index.php` & `ExtensionManager.php`)

1. **User Dropdown (`index.php`):**
   - Display localized role label and badge (`role.creator`, `role.reviewer`, `role.editor`, `role.administrator`, `role.viewer`).
   - **Tools & Utilities** (`ExtensionManager::renderHeaderUtilityButtons`): filter each utility by `requiredCapability` / `allowedRoles`:
     - `tool-language`, `tool-wiki-chat`: all logged-in/allowed users (unchanged).
     - `tool-activity-log`: `canViewActivityLog()` (`reviewer`, `editor`, `admin`).
     - `tool-postbox`: `canUsePostbox()` (`editor`, `admin`).
     - `tool-backup`: `isAdmin()` (`admin` only).
   - **Content Management section** (new section header when `canRestoreTrash()` is true, or grouped cleanly):
     - `#btn-trash-bin` (Trash Bin): visible to `reviewer`, `editor`, `admin`. Inside `modals/trash.php` and `assets/js/app.js`, hide/disable **Purge** and **Empty Trash** buttons unless `isAdmin()`.
   - **Administration section** (strictly `isAdmin()`):
     - `#btn-settings`, `#btn-users`, `#btn-llm-keys`, `#btn-subwikis`, `#btn-update-available`.
   - **Personal section** (all authenticated users):
     - `#btn-user-profile`, `#btn-logout`.

2. **Sidebar (`index.php` & `Navigation.php`):**
   - `#btn-add-chapter` (New Document): visible when `canEditContent()` (`creator`, `reviewer`, `editor`, `admin`).
   - `#btn-add-book` (+ Cat): visible when `canManageStructure()` (`editor`, `admin`).
   - Category edit icon (`.btn-edit-cat-icon`), link edit icon (`.btn-edit-link-icon`), and drag-and-drop `draggable='true'` attributes: enabled when `canManageStructure()` (`editor`, `admin`).
   - Inside `modals/edit_category.php`: hide/disable `readOnly`/protected toggle and `Delete Category` button unless `isAdmin()`.

3. **Chapter Header (`index.php`):**
   - `#btn-edit-markdown`, `#btn-replace-document`, `#btn-chapter-revisions`: visible when `canEditContent()` (respecting `$isPageReadOnly`).
   - `#btn-edit-chapter-meta`: visible when `canEditContent()`, with fields scoped by capability:
     - Status dropdown: `creator` only sees `draft` and `review`; `reviewer`, `editor`, `admin` see all `VALID_STATUSES`.
     - Category / parent folder selector: enabled for `canManageStructure()` (`editor`, `admin`); read-only/hidden for `creator` and `reviewer`.
     - `readOnly` / lock toggle: `isAdmin()` only.
   - `#btn-delete-chapter`: visible when `canDeleteContent()` (`reviewer`, `editor`, `admin`), respecting `$isPageReadOnly`.
   - `#btn-send-to-postbox`: visible when `canUsePostbox()` (`editor`, `admin`).

4. **Modals (`index.php`):**
   - `users.php`, `llm_keys.php`, `settings.php`, `subwikis.php`, `theme_editor.php`, `update_available.php`: `isAdmin()` only.
   - `create_category.php`, `edit_category.php`, `edit_link.php`: `canManageStructure()` (`editor`, `admin`).
   - `delete_category_confirm.php`: `isAdmin()` only.
   - `trash.php`: `canRestoreTrash()` (`reviewer`, `editor`, `admin`).
   - `create_chapter.php`, `edit_chapter.php`, `replace_document.php`, `upload_conflict.php`: `canEditContent()`.
   - `editor_terms.php`: `canEditContent()` (when `!Governance::hasAcceptedTerms(...)`).

---

### 5.3 Backend & API Enforcement

1. **`lib/Core/Auth.php`:**
   - Update `addUser()` to accept `['admin', 'editor', 'reviewer', 'creator', 'viewer']`.
   - Implement `getUserRole(): string` (returning `'public'` when unauthenticated, or the user's normalized role) and the capability helpers listed in Section 5.1.
   - **[Builder Call] 2FA Policy Scope:** Keep `twoFactorPolicy === 'required_admins'` strictly scoped to `role === 'admin'`.
   - Expose current user capabilities in `index.php` JS config (e.g., `window.QWIKI_CAPS` alongside `isAdmin`) so `assets/js/app.js` can conditionally render controls cleanly.

2. **`lib/Core/Navigation.php`, `api/search.php`, `api/feed.php`, and `WikiChatService`:**
   - Update `isChapterVisibleForStatus()` to check `$canViewDrafts` and `$canViewArchived` (or pass role/capabilities) so `creator` sees `draft` + `review` + `published`, while `reviewer`/`editor`/`admin` see all four statuses.
   - **[Builder Call] WikiChat Filtering:** Update `WikiChatService::filterDocsForCaller()`, `isSlugAccessibleForCaller()`, and `LlmAccess::searchDocuments()` to respect the caller's `canViewDrafts()` and `canViewArchived()` capabilities rather than branching only on `$isAdmin || $isViewer`.
   - Keep `admin_only` node visibility restricted to `isAdmin()`.

3. **`api/admin.php`:**
   - Replace `Auth::isAdmin()` per action:
     - `canEditContent()`: `create_markdown`, `save_markdown`, `upload_file`, `replace_document_file`, `upload_image`, `add_gdoc`, `add_remote`, `refresh_remote_cache`, `lock_status`, `lock_acquire`, `lock_heartbeat`, `lock_release`, `accept_editor_terms`, `check_category_slug`.
     - **Initial Document Status:** Document creation endpoints (`create_markdown`, `upload_file`, `add_gdoc`, `add_remote`, and `page-form`/`page-html` creation handlers) must force `status = 'draft'` when `!Auth::canPublish()` (i.e. `creator`), while keeping `Navigation::DEFAULT_STATUS` (`'published'`) for `reviewer`, `editor`, and `admin`.
     - **Editing Existing Documents:** `creator` may edit or replace `draft`, `review`, and `published` documents in place without status demotion; `archived` documents remain inaccessible/non-editable to `creator` (`!Auth::canViewArchived()`).
     - `canEditContent()` + field-level guards: `edit_chapter` (enforce status transition rules, block category change unless `canManageStructure()`, block `readOnly`/`locked` changes unless `isAdmin()`).
     - `set_chapter_status`: allow `creator` only for `draft` ↔ `review`; allow `reviewer`/`editor`/`admin` for any `VALID_STATUSES`.
     - `canDeleteContent()`: `delete_chapter`.
     - `canRestoreTrash()`: `trash_list`, `trash_restore`.
     - `canManageStructure()`: `add_book`, `edit_book` (block `readOnly`/lock changes unless `isAdmin()`), `add_link`, `reorder_tree`.
     - `isAdmin()` **only**: `list_users`, `add_user`, `delete_user`, `update_user_password`, `list_llm_keys`, `create_llm_key`, `revoke_llm_key`, `delete_llm_key`, `update_llm_key_expiry`, `delete_book`, `update_settings`, `trash_purge`, `trash_empty`, `list_themes`, `get_theme`, `save_theme`, `check_updates`, `install_update`, `check_subwiki_slug`, `list_subwikis`, `deploy_subwiki`, `delete_subwiki`, `toggle_subwiki_suspension`, `sync_subwiki_docs`, `reload_demo`, `update_share_settings` (or allow `canPublish()` for `update_share_settings` if desired—left to builder/config).

4. **Extensions (`assets/extensions/*/handler.php`, `renderer.php`, `manifest.json`):**
   - `tool-postbox`: allow `canUsePostbox()` (`editor`, `admin`).
   - `tool-activity-log`: allow `canViewActivityLog()` (`reviewer`, `editor`, `admin`).
   - `tool-revisions`: allow `canEditContent()` (`creator`, `reviewer`, `editor`, `admin`).
   - `page-form`, `page-html`, `tool-gallery`, `tool-ai-visuals`: allow `canEditContent()`.
   - `tool-gemini-assistant`: allow `canEditContent()` for applying document metadata/content; keep site-wide API key/model settings `isAdmin()` only.
   - `tool-talk` / `tool-comments`: allow `canPublish()` (`reviewer`, `editor`, `admin`) or keep moderation consistent with `isAdmin` / `editor` as already partially present in `tool-talk/handler.php`.
   - `tool-backup`: keep strictly `isAdmin()`.

---

## 6. What Is Left to the Builder

- Exact PHP method signatures and whether `Auth::isAdmin()` remains a separate helper alongside `Auth::hasCapability(string $cap)`.
- Exact UI styling/colors for the new role badges (`creator`, `reviewer`, `editor`) in CSS and `assets/js/app.js`.
- Adding a `role` edit capability or keeping user role selection in `modals/users.php` and `assets/js/app.js` synchronized with the 5 roles.
- Adding unit/integration tests for role-based `set_chapter_status`, `edit_chapter`, `reorder_tree`, `trash_purge`, and extension handler access checks.
- Updating `assets/extensions/tool-language/locales/` and running `php bin/check-i18n.php`, `php tests/test_language_i18n.php`, and `node tests/test_language_i18n.js`.
