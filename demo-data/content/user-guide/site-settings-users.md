# Site Settings, Users & Updates

Standalone Qwiki provides a comprehensive Admin Suite to configure site access, theme styling, syndication, and user accounts.

---

## ⚙️ Access Modes & Privacy

To change site visibility and settings:
1. Click **`⚙️ Settings`** in the header menu to open the tabbed administration dialog.
2. Navigate between the dedicated configuration tabs:
   - **🌐 General**: Portal title, logo text/image, default theme, theme editor, default landing category, revision history retention (`revisionsMaxPerDoc`, 1–200 snapshots per document, default 20), and navigation badges.
   - **🔒 Access & Security**: Portal visibility (Public vs. Private) and Two-Factor Authentication policy.
   - **🧩 Extensions**: Enable or disable page types and utilities for this wiki.
   - **📧 Email (SMTP)**: Outbound socket SMTP credentials and test connection dispatch.
   - **📡 Feeds & Integrations**: RSS syndication, API access tokens, and LLM / Gemini shortcuts.
3. In **Access & Security**, choose your preferred **Access Mode**:
   - **Public Access**: Anyone on the internet can read and search your documentation.
   - **Private Portal**: Visitors must log in to view any documentation.
4. Click **Save Settings**.

---

## 🧩 Extension Management

Standalone Qwiki enables administrators to manage which extensions are active on a per-wiki and per-subwiki basis:

1. Click **`⚙️ Settings` ➔ `🧩 Extensions`**.
2. Toggle individual extensions on or off:
   - **Page Type Extensions** (`HTML Document`, `Interactive Form`): Custom document creation and specialized viewer renderers.
   - **Tools & Utilities** (`Document Comments`, `Talk Pages`, `Revision History`, `Image Gallery`, `Document Postbox`, `Backup & Export`, `Activity Log`, `Gemini Assistant`, `Wiki AI Chat`, `Visual Chart`): Productive workflow tools and background utilities. When optional collaboration extensions (`Document Comments`, `Talk Pages`) are disabled, their controls are automatically hidden from document and category modals while preserving existing category settings. Extensions that require a Site API Key (such as **Wiki AI Chat**) remain locked off until a Site Default Gemini API key is configured.
3. **Optimized Frontend Assets**: Disabling unused extensions prevents their client scripts and stylesheets (such as SunEditor or Gemini assistants) from loading on pages, keeping your portal lightweight and fast.
4. **Soft Read-Only Protection for Page Types**: If an administrator disables a page type extension (like HTML or Form) on a wiki with existing documents:
   - Existing documents remain fully viewable in **read-only mode** with an advisory notice.
   - Creating new documents of that type is hidden from the "Add Document" dialog.
   - Content editing actions are locked to prevent desynchronization, while administrators retain the right to delete legacy documents if no longer needed.
5. **Subwiki Independence**: Each subwiki administrator has full, unrestricted authority to tailor their active extension set in their own subwiki settings without altering parent or sibling wikis.

---

## 👥 Managing Users (RBAC)

1. Click **`👥 Users`** in the header menu.
2. **Add User**: Enter a username, optional email address, password, and select a role:
   - **Admin**: Full rights to manage content, categories, users, settings, LLM/API keys, themes, subwikis, backups, updates, and destructive Trash purging.
   - **Editor**: Combines Creator + Reviewer rights, plus adding/editing categories, moving chapters between categories, managing navigation links, and using **Postbox**.
   - **Reviewer**: View all lifecycle states (`draft`, `review`, `published`, `archived`), edit content, publish/archive documents, view revisions and read-only Activity Log, and restore items from Trash.
   - **Creator**: Author new documents (created as `draft`), edit/replace `draft`, `review`, and `published` documents, upload media, view revisions, and submit pages for `review`.
   - **Viewer**: Read-only documentation access.
   - Users can subsequently sign in using either their account username or their configured email address.
3. **1-Click Email Verification**: Click the **`✓ Verify`** button next to any unverified user email to immediately mark it as verified without waiting for outbound SMTP confirmation links.
4. **Offline Reset Link**: In air-gapped setups or environments without SMTP, click the **`🔗 Reset Link`** icon next to any user account to copy a 24-hour single-use password reset link directly to your clipboard.
5. **Delete User**: Click the trash icon next to an account to remove it. (Note: You cannot delete your own active account).

---

## 🔒 Account & Security (Self-Service)

Any signed-in user (Viewers and Admins) can manage their personal security profile:
1. Click your username in the upper-right corner and select **`👤 Account & Security`**.
2. **Email Address**: Set or update your notification email. Standalone Qwiki dispatches a verification link to ensure address validity.
3. **Change Password**: Update your login credentials at any time.
4. **Two-Factor Authentication (2FA)**:
   - Click **Enable 2FA** to launch the interactive setup wizard.
   - Scan the client-side SVG QR code with Google Authenticator, Bitwarden, 1Password, or Aegis, or manually copy the Base32 secret key.
   - Enter the 6-digit verification code from your authenticator app to activate protection.
   - Securely save the eight single-use 10-character emergency recovery codes provided.

---

## 🛡️ Wiki 2FA Policy & Outbound SMTP

Administrators can configure global authentication security and email delivery in **`⚙️ Site Settings`**:

### Two-Factor Authentication Policy
- **Optional**: Users can decide individually whether to activate 2FA on their profile.
- **Required for Admins**: All administrators must enroll in 2FA before accessing site configuration or editorial features.
- **Required for All**: Enforces 2FA for all registered accounts across the wiki.
- **Disabled**: Turns off 2FA enforcement site-wide.

### Outbound SMTP Email Configuration
Configure outgoing mail for automated password resets and email verification links:
- **Enable SMTP**: Check to route email via dedicated mail server instead of local PHP `mail()`.
- **Host & Port**: Supports standard submission ports (`587` with STARTTLS or `465` with SSL/TLS).
- **Authentication**: Enter your SMTP username and password.
- **Sender Profile**: Customize the "From Email" address and "From Name".
- **Test Connection**: Click **`🧪 Test SMTP Connection`** to dispatch a live test message and verify handshake and credentials immediately.

---

## 🎨 Theme Editor & Brand Settings

- **Default Theme**: Select the global theme from the Settings dialog.
- **Custom Logo & Subwiki Inheritance**: Ships with a theme-agnostic default Qwiki logo and multi-format favicon suite; enter a custom logo image URL to replace it, and subwikis automatically inherit the parent portal's brand logo unless explicitly overridden.
- **Global Social Share Metadata**: Configure a fallback **Global Social Share Description** and **Global Social Share Image URL** in Site Settings to represent your portal with rich cards across social platforms and messaging apps.
- **Live Theme Editor**: Launch the Theme Editor to create or customize CSS files directly in the browser with instant preview.

---

## 📡 RSS Feeds & Syndication

- Category-level RSS and JSON feeds are automatically generated (e.g. `/api/feed.php?category=getting-started`).
- For private portals, generate an **RSS Access Token** in Settings to securely subscribe via RSS readers (compatible with RSSHub).
- Configure the number of syndicated items per feed directly in Settings.

---

## 🤖 Controlled LLM & AI Agent Access

Standalone Qwiki provides a key-authenticated, scoped API for Large Language Models, autonomous coding agents (such as Claude Desktop, Cursor IDE, OpenAI GPTs), and local RAG pipelines to safely explore your wiki tree and retrieve document contents:

- **Dedicated Key Management**: Generate multiple named API keys from **Admin Dropdown ➔ 🤖 LLM & API Access**.
- **Scope Restriction**: Confine a key to a specific branch or category (with recursive subcategory access) or allow full-wiki exploration.
- **Permitted Document Types**: Filter access by document type (`markdown`, `html`, `pdf`, `gdoc`).
- **Configurable Expiry & Revocation**: Set optional expiration dates with 1-click extension, or instantly revoke keys without deleting audit history.
- **Operational Modes**:
  1. **Document Tree Mode** (`/api/llm.php?mode=tree`): Returns document hierarchy, URLs, and metadata in JSON or standard [llms.txt](https://llmstxt.org) Markdown format (`format=llms.txt`).
  2. **Document Access Mode** (`/api/llm.php?mode=doc&slug=<slug>`): Retrieves document contents with absolute canonical link and image rewriting, token estimation, and pagination support.
  3. **Search Mode** (`/api/llm.php?mode=search&q=<query>`): Enables agents to locate relevant documents quickly without retrieving the entire tree.
  4. **OpenAPI Tool Schema** (`/api/llm.php?mode=schema`): Provides an OpenAPI 3.0 specification for 1-click import into ChatGPT Custom Actions and Claude Custom Tools.

---

## 🎉 1-Click Auto Updates

- When a new version of Qwiki is released, an **`🎉 Update Available!`** button appears in the admin menu.
- Click to view the release notes directly from GitHub and install core updates with one click.
- User data (`content/`, `data/`, `uploads/`, `qwiki.json`, `users.json`) and custom extensions (`assets/extensions/`) are always safely preserved.

---

## 🗑️ Trash Bin & Deleted Item Recovery

1. Click **`🗑️ Trash Bin`** in the header administration menu.
2. Inspect soft-deleted documents and categories (including original folder paths, deletion timestamps, and form submission companions).
3. Click **Restore** to reinstate an item into the navigation tree (blocked automatically if a category or file path collision exists), **Purge** to remove an individual entry permanently, or **Empty Trash Permanently** to clear all trashed items and their associated revision histories.

---

## 📚 Subwikis Management

Standalone Qwiki supports single-level nested wikis (subwikis) deployed and managed directly from the parent wiki:
1. Click **`📚 Subwikis`** in the user menu.
2. **Deploy Subwiki**: Enter the title, slug, and initial admin credentials.
   - **Dashed Grouping**: Use hyphens to group departments or topics cleanly (e.g. `engineering-electrical`, `engineering-mechanical`).
   - **Bi-Directional Collision Protection**: Subwiki slugs and parent category names are protected against clashing.
   - **Single-Level Depth**: Subwikis cannot deploy further child wikis.
3. **Dynamic Parent Title & Navigation**: Subwikis display a prominent **`← Back to [Parent Title]`** banner in the sidebar. This title dynamically tracks renames made to the parent wiki in real-time, or can be customized along with the parent URL in the subwiki's Site Settings.
4. **Automated Cascading Updates**: When updating the parent wiki, all deployed subwikis receive code updates automatically without requiring separate updater clicks.
5. **GitHub-Style Header Wiki Selector & Search**: In **Site Settings**, enable **"Show Subwikis Selector in Header Bar"** on a per-wiki basis to transform the header wiki name badge into an interactive context switcher dropdown. Readers can filter long subwiki lists in real time using the built-in **"Find a wiki..."** search input and switch directly between the parent wiki and any subwiki.
6. **Header Breadcrumbs & Brand Wayfinding**: Every wiki and subwiki clearly displays its name badge next to the brand logo and `/` separator in the top header bar (and in the share mode top bar). In subwikis, the company logo links directly back to the parent wiki while the wiki badge identifies or switches the active subwiki.

---

## 📜 Activity & Access Log (Auditing)

Standalone Qwiki provides administrators with native activity logging and audit inspection:

1. Click **`📜 Activity & Access Log`** in the header menu.
2. **Real-Time Audit Metrics**: Review total events, today's failed login count, share link visits, and top accessed shared documents.
3. **Multi-Filter Inspection**: Narrow down event logs by category (`Authentication`, `Documents`, `Categories`, `Share Links`, `System Operations`), user, action, or date range.
4. **IP Privacy Configuration**: In **`⚙️ Site Settings`**, configure client IP address recording modes:
   - **Hashed (Default)**: GDPR-compliant 12-character SHA-256 hash.
   - **Masked**: Subnet-masked IP (`/24` for IPv4).
   - **Raw**: Unmasked IP address.
5. **CSV Export & Log Pruning**: Download complete audit trails via **`Export CSV`** or configure automated retention periods (default 30 days).

