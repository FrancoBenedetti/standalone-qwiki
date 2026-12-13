# ⚡ Standalone Qwiki

[![Website](https://img.shields.io/badge/Website-qwiki.wiki-2563eb?style=flat&logo=googlechrome&logoColor=white)](https://qwiki.wiki)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20Online-10b981?style=flat&logo=rocket&logoColor=white)](https://qwiki.wiki/demo/)
[![Documentation](https://img.shields.io/badge/Docs-home.qwiki.wiki-8b5cf6?style=flat&logo=gitbook&logoColor=white)](https://home.qwiki.wiki/docs)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D%207.4-777bb4?style=flat&logo=php&logoColor=white)](https://www.php.net/)
[![Latest Release](https://img.shields.io/github/v/release/FrancoBenedetti/standalone-qwiki?style=flat&color=f59e0b)](https://github.com/FrancoBenedetti/standalone-qwiki/releases/latest)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg?style=flat)](https://opensource.org/licenses/MIT)

**[🌐 Website](https://qwiki.wiki)** &nbsp;•&nbsp; **[🚀 Live Demo](https://qwiki.wiki/demo/)** &nbsp;•&nbsp; **[📖 Documentation](https://home.qwiki.wiki/docs)** &nbsp;•&nbsp; **[⚡ Quick Start](#-quick-start--installation)** &nbsp;•&nbsp; **[📦 Releases](https://github.com/FrancoBenedetti/standalone-qwiki/releases)**

---

**Standalone Qwiki** is a modern, fast, zero-database documentation portal and wiki system written in PHP, Vanilla JavaScript, and CSS. It supports local Markdown files (`.md`), rich HTML documents (`.html`), embedded PDF documents (`.pdf`), and published Google Docs (`gdoc`) within a unified, responsive interface featuring dynamic search, zero-flicker dark/light themes, drag-and-drop menu reordering, resizable sidebar, and role-based user management.

---

## 🎬 See Standalone Qwiki in Action

Watch Standalone Qwiki in action:

https://github.com/user-attachments/assets/22c6bf1b-c2e9-41f4-bc37-7317d839771a

> 💡 **Try it live**: Test features firsthand in the [**Interactive Live Demo**](https://qwiki.wiki/demo/) *(Log in as Admin: `admin` / `admin`)* or explore complete setup guides in the [**Official Documentation**](https://home.qwiki.wiki/docs).

---

## 🌐 Sub-Folder & Sub-Domain Deployment

Standalone Qwiki is **100% location-agnostic**:
- It can be deployed in **any sub-folder** of your server root (e.g. `/help`, `/documentation`, `/docs/v1`, `/wiki`) or as a root domain.
- **Zero Hardcoded Paths**: All web assets, navigation links, and API requests use relative paths (`index.php?`, `assets/css/`, `api/admin.php`).
- **Zero Configuration Required**: Simply place the `standalone-qwiki` folder into your desired directory on your server; no rewrite rules or configuration changes are needed!


---

## 🔒 Public vs. Private Access Modes

Admins can control whether documentation is publicly readable or requires authentication:

1. Open **`⚙️ Settings`** in the header as Admin.
2. Select **Access Mode**:
   - **Public Access (Default)**: Anyone can view and search documentation without logging in. Authentication is only required for editing, uploading, reordering, and user management.
   - **Private Portal**: Authentication (as Viewer or Admin) is strictly required to view documentation content. Unauthenticated visitors see a secure login prompt.

---

## 🌟 Key Features

- **Zero Database Requirement**: Operates completely standalone using file-based JSON configuration (`qwiki.json`) and user store (`users.json`). No MySQL or MariaDB setup needed!
- **🗣️ Wikipedia-Style Editorial Talk Pages**: Zero-database companion discussions (`tool-talk`) providing dedicated editorial talk pages for chapters, accessible header tab switching (`[ 📄 Document | 🗣️ Discussion (N) ]`), structured topics, raw Markdown refactoring and archiving, opt-in cascading enablement, and scoped LLM Access Token retrieval.
- **🧩 Per-Wiki Extension Management & Tabbed Settings**: Restructured administration, document, and category settings modals with categorized tabs, dynamic extension suppression, and fine-grained extension toggles. Administrators can curate active page types and utilities per wiki or subwiki with frontend asset stripping (including heavy CDN scripts like SunEditor) and soft read-only protection for legacy documents.
- **💬 Chapter & Category Threaded Discussions**: Zero-database commenting extension (`tool-comments`) enabling authenticated users to participate in 1-level threaded chapter discussions with restricted Markdown formatting, live preview, XSS sanitization, author editability, and LLM Access Token retrieval.
- **🌐 Documentation Subwiki Mirroring & Sync**: Seamlessly mirror and update official Qwiki documentation in a designated subwiki (`/docs/` or custom slug) with automatic terminal-free web synchronization and strict anti-overwrite data guards protecting custom user documentation.
- **🧩 Self-Contained Extension System**: Easily extend Qwiki with custom page types (such as raw HTML, interactive dashboards, or custom widgets) and agentic backend utilities (such as AI diagram & chart generators) packaged self-contained in `assets/extensions/`.
- **Multi-Format Support**:
  - **Markdown (`.md`)**: Server-side parsing via Parsedown with an inline Toast UI editor (featuring automatic protected mode for raw HTML blocks and LaTeX math). Supports native GitHub-style alert callouts (`[!NOTE]`, `[!TIP]`, `[!IMPORTANT]`, `[!WARNING]`, `[!CAUTION]`), mathematical formulas and LaTeX/KaTeX equations (`$...$`, `$$...$$`), automatic symbol shorthand normalization (`$to$`, `\to`, `\approx`, `\alpha`), direct image uploading, importing existing local Markdown files, auto-embedded playable videos, and native Mermaid diagram flowcharts with inline zoom, SVG download, and an interactive pan/zoom lightbox.
  - **HTML Pages (`.html`)**: Native sandboxed HTML embedding with built-in **SunEditor WYSIWYG visual editor** and raw code view toggle for creating and in-place editing of `.html` pages.
  - **Interactive Forms (`.form.json`)**: Native flat-file surveys, feedback forms, and event RSVPs with a visual drag-and-drop builder, file upload attachments (emailed directly with submissions), field presets, email alerts, webhooks, anti-spam honeypots, and CSV submission exports.
  - **Google Docs (`gdoc`)**: Embed published Google Docs URLs with automatic HTML cleaning and theme integration. Automatically appends `?embedded=true` if omitted.
  - **PDF Manuals (`.pdf`)**: Embedded responsive iframe PDF viewer with download links.
- **🎬 Playable Video Auto-Embedding**: Seamlessly embed responsive video players by pasting standalone video URLs on their own line. Natively supports YouTube (including timestamps and Shorts via `youtube-nocookie.com`), Vimeo (with Do Not Track), Loom screencasts, and direct video files (`.mp4`, `.webm`, `.ogg`, `.mov`) with custom caption formatting.
- **✨ Agentic Visual & Chart Generator**: Integrated visual generator producing vector Bar Charts, Line Trends, Pie/Donut Charts, Process Flows, and Status Badges. Generates standalone SVG files saved directly to `uploads/` and inserts Markdown snippets with 1 click.
- **🔍 Advanced Search & In-Document Highlighting**: Real-time server-side search across document titles, descriptions, and file contents across all registered page types (Markdown, HTML, Forms, etc.), respecting category visibility and lifecycle rules, with cross-navigation in-document term highlighting (`CSS.highlights` + `<mark>` fallback) and a floating match navigator.
- **🌓 Instant Zero-Flicker Theming**: Server-side cookie sync paired with immediate synchronous head script execution eliminates all flash-of-unstyled-theme (FOUC) when switching pages in light or dark mode.
- **📑 Collapsible Reading Canvas & Table of Contents**: Markdown pages automatically generate a responsive Table of Contents sidebar with scroll tracking. Both the left navigation sidebar (`[`) and right TOC (`]`) collapse smoothly with `localStorage` persistence, dynamically centering and widening the reading canvas (`1180px` / `1360px`).
- **🧭 Seamless Chapter Navigation**: Bottom-of-page **Previous / Next Chapter** pager cards and compact header quick-flip arrows let readers move sequentially through categories without returning to the sidebar.
- **🔗 Universal Clean URLs & SEO Routing**: Utilizes beautiful, SEO-friendly clean URLs (e.g., `/category/document`) that resolve automatically across Apache (`mod_rewrite` enabled or disabled), Nginx, and PHP CLI dev server.
- **🔗 Full-Screen Secure Sharing & Social Cards**: Generate unguessable 16-hexadecimal share links (`?share=...`) to share any document directly in distraction-free full-screen reader mode (even from private portals). Supports 1-click social sharing (𝕏, LinkedIn, Facebook, WhatsApp, Telegram, Slack), rich Open Graph / Twitter Card previews, document-specific descriptions and banners, and instant admin revocation.
- **🌐 Navigation Hyperlinks & Smart Tab Routing**: Embed external and internal hyperlinks directly into the navigation tree at root level or nested inside categories. Features automatic tab routing (`target="_blank" rel="noopener noreferrer"` for external domains, `target="_self"` for same-domain), status indicator badges, drag-and-drop reordering, and search integration.
- **🖐️ Drag-and-Drop Menu Reordering**: Authenticated Admins can drag items using visual handles (`⣿`) to reorder documents, nest items into categories/sub-folders, or reorder top-level categories. Changes sync instantly to `qwiki.json`.
- **↔️ Resizable Sidebar Menu**: Click and drag the right border of the sidebar menu to adjust width (`200px` to `550px`). Preferred width is saved in `localStorage`.
- **👥 Multi-User Management & Granular RBAC**:
  - **Admin**: Full rights to edit categories, create/publish documents, manage users, LLM/API keys, settings, themes, subwikis, backups, updates, and destructive Trash purging.
  - **Editor**: Combines Creator + Reviewer rights, plus adding/editing categories, moving chapters across categories (`reorder_tree`), managing navigation links, and using **Postbox**.
  - **Reviewer**: View all lifecycle states (`draft`, `review`, `published`, `archived`), edit content, approve/publish/archive documents, view revisions and read-only Activity Log, and restore from Trash.
  - **Creator**: Author new documents (created as `draft`), edit/replace `draft`, `review`, and `published` documents, upload media, view revisions, and submit pages for `review`.
  - **Viewer**: Read-only documentation access.
  - **Dual Sign-in**: Authenticate seamlessly using either account username or registered email address.
  - Passwords encrypted using native PHP Bcrypt (`password_hash()`).
- **🎨 Cascading Themes & Built-in UI Editor**: Assign different CSS themes across the site, specific categories, or individual documents. Write and preview themes via a live CSS editor directly in the browser!
- **👁️ Granular Visibility Controls & Auth Gateway**: Restrict documents or categories to logged-in users or admins only with strict silent omission across sidebar navigation, sequential links, and search indexing. Private wikis (`requireLoginToView`) feature a dedicated, full-page authentication gateway with zero application chrome or title leakage for unauthenticated visitors. Restrict document type badges (MD, PDF, GDOC, HTML, FORM) to admin users.
- **📡 RSS Feed Syndication**: Automatically generates full-text RSS feeds per category (e.g. `/api/feed.php?category=blog`), perfectly compatible with RSSHub integrations.
- **🎉 1-Click Auto Updates**: Built-in update checker securely polls for new releases. Admins can download and install new core updates directly from the UI with a single click, without risking any user data or installed extensions.
- **🔒 Multi-Tab & Collaborative Document Soft Locks**: Protects documents against simultaneous editing and overwrite collisions across different users and multiple browser tabs. Powered by an advisory lease engine, background heartbeats, immediate `BroadcastChannel` tab synchronization, automatic local draft preservation, and takeover controls.
- **🛡️ Category Lock & Cascading Deletion Protection**: Lock categories directly (`readOnly: true`, `locked: true`) or inherit deletion protection whenever a category holds protected documents. Visual lock indicators (`🔒`) and smart suppression of deletion actions prevent accidental data loss across deep folder hierarchies.
- **📚 Subwiki Navigation, GitHub-Style Header Wiki Selector & Brand Wayfinding**: Every wiki and subwiki is clearly identifiable by its header title badge (`[Logo] / [📚 Wiki Name]`). When enabled per wiki (`showSubwikisInSidebar`), the header badge transforms into a GitHub-style context switcher dropdown with a live **"Find a wiki..."** search filter, real-time document count badges, and keyboard navigation across the parent wiki and all subwikis.
- **🌐 Multi-Language UI & Internationalization (`tool-language`)**: Toggleable UI translation engine (`Qwiki\Core\Translator` + `assets/js/core/i18n.js`) shipping with English (`en`), Afrikaans (`af`), and Italian (`it`) language packs, a header/auth/share toolbar selector (`🌐`), Toast UI Editor locale synchronization, and zero-overhead English fallback.
- **📬 Editorial Postbox & Desktop Transfer System**: Asynchronously transfer documents and folders across independent wikis or directly from your workstation (Linux, Windows, macOS) with non-destructive, reviewer-controlled staging. Includes zero-dependency Python 3 CLI tools, native OS file manager integrations (`Send to Qwiki`), automated asset packaging, and category mapping without in-place overwrites.
- **🤖 Controlled LLM & AI Agent Access Pipeline**: Dedicated, key-authenticated REST API (`/api/llm.php`) tailored for Large Language Models, autonomous coding agents (Claude Desktop, Cursor, Gemini CLI), and local RAG pipelines. Features per-key granular access permissions (`read` by default, with optional `create`, `update`, and `delete` editable inline without rotating keys), category branch scoping, permitted format filtering (`markdown`, `html`, `pdf`, `gdoc`, `form`), token estimation, live search, standard `llms.txt` Markdown export, and OpenAPI 3.0 tool schemas.
- **✨ Native Gemini AI Assistant & Two-Tier BYOK**: Built-in utility extension (`tool-gemini-assistant`) leveraging Google's Gemini models (with automated model discovery & API version fallback) to analyze active document content, synthesize concise descriptions, generate discovery tags, and preview interactive OpenGraph / Social Share cards. Features a flexible two-tier Bring-Your-Own-Key (BYOK) architecture: administrators can configure a shared site default key, while signed-in users (viewers and admins) can provide personal key overrides stored in `users.json` to leverage free-tier keys without exhausting site-wide quotas.
- **🔄 Smart Upload Conflict Resolution & In-Place Replacement**: Automatically intercepts filename and slug collisions during file uploads, providing 1-click options to either replace document content in-place (preserving URLs, categories, custom themes, and share tokens) or upload as a copy with auto-incremented slugs. Features a dedicated "Replace Document Content" toolbar button.
- **🌐 Federated Remote Documents & Cross-Wiki Transclusion**: Transclude and render documents hosted on external Qwiki instances via public sharelinks (`type: "remote"`). Enforces Single Source of Truth read-only protection against local divergence, provides enterprise SSRF defense, automatically rewrites relative asset paths to origin canonical URLs, caches payloads locally with offline stale fallback, and features an instant admin sync button.
- **🚀 Headless Publishing API, Form Submission Monitoring, Tree Sync & Media Uploads**: External automation pipelines and AI agents can programmatically publish and synchronize self-contained HTML reports, Markdown articles, and interactive JSON Forms (`type="form"`, `.form.json`) headlessly via `api/publish.php` (including WAF-safe `content_base64` payloads) using either site-wide API keys or scoped LLM access keys (`qwk_llm_...`) granted `create`, `update`, and/or `delete` permissions (strictly bounded by each key's category branch and permitted document types). Supports recursive tree and category discovery (`action=get_tree`, `sync_tree`, `list_categories`, `create_category`), immutable `docId`-based document renaming and cross-category moves, and headless form response management (`list_forms`, `get_form_submissions` with incremental `since_id`/`since` polling and UTF-8 CSV export, `delete_form_submission`, `clear_form_submissions`). Includes authorized multi-media asset uploads (`upload_asset`, `upload_media`, `upload_image`) partitioning web images into `uploads/images/` and video files (`mp4`, `webm`, `mov`, etc.) into `uploads/videos/`. Safely preserves `<style>`, `@media print`, SVG, and meta tags while neutralizing XSS vectors, automatically generates cryptographic 16-character share keys with ready-to-use share URLs, resolves `<base href>` path depths, and binds multilingual companion translations.
- **🏷️ Document Lifecycle Status Architecture & Visibility Gating**: Manage documentation through distinct workflow states (`Draft`, `In Review`, `Published`, `Archived`) with interactive status controls, sidebar status indicators, and strict non-admin gating that hides `Draft` and `Archived` documents across navigation, direct URLs (returning 404), search, RSS feeds, share links, and LLM retrieval. Features automated source sanitization (`clean_source`) on release, HTML `data-qwiki-status` synchronization, immutable `docId` tracking, and headless API lifecycle endpoints (`set_status`, `list_chapters`, `delete_chapter`, `resolve_share_key`).
- **🗑️ Reversible Trash Bin & Safe Category Deletion**: Deletions from the UI or headless API move documents (including form `.submissions.json` companions) and non-empty categories safely into `.htaccess`-protected `data/trash/` storage by default. Non-empty category deletions prompt admins to either move contents to Trash or relocate them to another category first, while the **Trash Bin** modal provides collision-checked restoration and permanent purging.
- **🕒 Document Revision History (`tool-revisions`)**: Automatic pre-write `.bak` snapshotting keyed by persistent `docId` across inline edits, HTML/form saves, file replacements, and headless `api/publish.php` overwrites (with SHA-256 deduplication). Admins can preview text revisions, inspect binary metadata, download raw snapshots, perform lock-verified 1-click restores, and configure per-document retention (`revisionsMaxPerDoc`) in Settings.
- **🛡️ Native Two-Factor Authentication (2FA / RFC 6238 TOTP)**: Zero-dependency pure PHP TOTP engine compatible with Google Authenticator, Bitwarden, 1Password, and Aegis. Features client-side SVG QR codes (`assets/js/qrcode.min.js`), 8 single-use hashed recovery codes, configurable wiki policies (`Optional`, `Required for Admins`, `Required for All`, `Disabled`), and an emergency CLI recovery tool (`bin/reset-2fa.php`).
- **🔑 Stateless Password Reset & Pure Socket SMTP**: Secure self-service account recovery via mathematically signed stateless HMAC-SHA256 tokens (0 disk writes, auto-invalidated on password change), 24-hour offline admin reset links, robust server diagnostic logging, and a pure socket SMTP client supporting STARTTLS/SSL with credential retention and interactive test tooling.
- **📜 Activity & Access Log Engine & Audit Dashboard**: Built-in non-blocking append-only JSON Lines logging (`content/.logs/activity-YYYY-MM.jsonl` protected by `.htaccess`) tracking authentication, share link visits, document and category mutations, and administrative operations. Features an interactive admin audit modal (`📜 Activity & Access Log`) with metric overview cards, real-time event filtering, full-text search, top shared document analytics, configurable GDPR IP privacy modes (`hash`, `masked`, `raw`), automated log retention pruning, and 1-click CSV export.
- **📑 YAML Frontmatter & Interactive Metadata Widget**: Automatically parses YAML frontmatter blocks (`---`) in Markdown documents using a pure PHP zero-dependency parser. Renders a theme-aware, collapsible metadata widget (`<details class="qwiki-frontmatter">`) with property counts, typed badges (boolean pills, tag lists, code spans), and nested raw YAML disclosure. Strips frontmatter from SEO/OpenGraph paragraph extraction to prevent YAML leaks, falls back to frontmatter tags for discovery, and supports configurable global display modes (`collapse`, `expand`, `hidden`).
- **📌 Sidebar Scroll & Accordion State Persistence**: Remembers sidebar expansion states (`data-category-id`) and exact vertical scroll positions across document navigations and page reloads.
- **🛡️ Security Hardening**:
  - `.htaccess` blocks direct browser downloads of `.json` configuration and user store files.
  - Strict path traversal prevention (`realpath` + project root boundary checks).
  - Sanitized filenames and extension whitelisting.

---

## 🧩 Building Extensions for Qwiki

Extensions live in `assets/extensions/{extension-id}/` and require zero core modification.

### 1. Custom Page Type (`manifest.json`):
```json
{
  "id": "html",
  "type": "page_type",
  "title": "HTML Document",
  "icon": "🌐",
  "badge": { "label": "HTML", "class": "badge-html" },
  "renderer": "renderer.php",
  "modal": "modal.html.php",
  "handler": "handler.php",
  "styles": ["style.css"],
  "scripts": ["script.js"]
}
```

### 2. Agentic Utility / Admin Tool (`manifest.json`):
```json
{
  "id": "ai_visuals",
  "type": "utility",
  "title": "Generate Visual / Chart",
  "icon": "✨",
  "placement": "header_menu",
  "modal": "modal.html.php",
  "handler": "handler.php"
}
```

---

## 📋 System Requirements

- **PHP**: PHP 7.4 or PHP 8.x
- **PHP Extensions**: `json`, `session`, `mbstring`, `fileinfo`, `zip` (for 1-click updates)
- **Web Server**: Apache, Nginx, or Caddy (or built-in PHP CLI dev server for local testing).

---

## 🚀 Quick Start & Installation

> 📘 **Looking for full documentation?** Comprehensive configuration guides, server recipes (Apache, Nginx, Caddy, Docker), and advanced customization options are available at **[home.qwiki.wiki/docs](https://home.qwiki.wiki/docs)**.

1. **Download the Latest Release**:
   Download the latest `.zip` file from the [GitHub Releases page](https://github.com/FrancoBenedetti/standalone-qwiki/releases/latest) and extract it to your web server root or subfolder.

2. **Set File Permissions**:
   Ensure PHP has write access to the directory so it can run the auto-setup:
   ```bash
   chmod -R 775 /path/to/your/qwiki-folder
   chown -R www-data:www-data /path/to/your/qwiki-folder
   ```

3. **Run Auto-Setup**:
   Simply open your deployment URL (e.g. `http://your-domain.com/` or `http://your-domain.com/your-subfolder/`) in your browser. 
   Qwiki will automatically detect that it's a new installation, create your `qwiki.json` and `users.json` files, and generate the `content/` and `uploads/` directories using the included demo data.

### Upgrading Qwiki
Because Qwiki uses a safe separation of logic and data, updating is incredibly simple:
- **1-Click Auto Update**: When logged in as Admin, click the "Update Available" button in your header to automatically fetch and apply the latest release.
- **Manual Zip Update**: Download the newest Release `.zip` and extract it over your existing installation. Your live `qwiki.json`, `users.json`, `content/`, `uploads/`, and custom `assets/extensions/` are completely ignored by the update ZIP and will remain perfectly intact.

---

## 🔑 Default Credentials & Admin Suite

When accessing for the first time, click **Login** in the top right header:

- **Username**: `admin`
- **Password**: `admin`

*(You can also use these credentials right now to explore the [Interactive Live Demo](https://qwiki.wiki/demo/)).*

---

## 📁 Directory Structure

```
standalone-qwiki/
├── .htaccess                  # Security rules blocking .json downloads & script execution
├── .gitignore                 # Ignores live user data (qwiki.json, content, users.json)
├── api/
│   ├── admin.php              # REST API endpoint delegating to Core & Extensions
│   ├── feed.php               # RSS / JSON feed syndication endpoint
│   ├── llm.php                # Authenticated AI Agent & LLM document access endpoint
│   ├── search.php             # Search endpoint querying all registered page types
│   └── publish.php            # External publishing endpoint
├── assets/
│   ├── css/
│   │   └── qwiki.css          # Design system, dark/light theme, responsive styles
│   ├── js/
│   │   └── app.js             # Theme toggle, search, DND engine, sidebar resizer
│   └── extensions/            # Self-contained drop-in extensions
│       ├── page-html/         # HTML Page Type (SunEditor WYSIWYG)
│       ├── page-form/         # Interactive Flat-File Forms & Surveys
│       ├── tool-activity-log/ # Audit & Access Log Viewer
│       ├── tool-ai-visuals/   # AI Visual & Chart Generator Utility
│       ├── tool-backup/       # Full & Selective Backup Archive Exporter
│       ├── tool-comments/     # Threaded Chapter Comments
│       ├── tool-gallery/      # Media & Image Assets Gallery
│       ├── tool-gemini-assistant/ # Gemini AI Assistant & Social Card Generator
│       ├── tool-postbox/      # Editorial Document Transfer & Desktop Pipeline
│       ├── tool-revisions/    # Per-Document Version History & 1-Click Restore
│       └── tool-talk/         # Wikipedia-Style Editorial Talk Pages
├── demo-data/                 # Auto-Setup templates for fresh installs
│   ├── content/               # Demo documentation files
│   └── qwiki-default.json     # Demo wiki tree structure
├── lib/
│   ├── Core/
│   │   ├── AuditLogger.php    # Append-only JSONL security & mutation audit log
│   │   ├── Auth.php           # Session, authentication, and RBAC
│   │   ├── Config.php         # Config persistence and path validation
│   │   ├── DocumentService.php # Unified atomic write, hash tracking & pre-write hooks
│   │   ├── LlmAccess.php      # LLM tree indexing, token estimation, and scope guard
│   │   ├── Navigation.php     # Tree traversal, breadcrumbs, status gating, next/prev links
│   │   ├── RemoteContentManager.php # Federated cross-wiki document caching & SSRF guard
│   │   ├── TrashManager.php   # Soft-deletion, collision-checked restore & purge engine
│   │   └── ExtensionManager.php # Dynamic discovery and hook registry
│   ├── Parsedown.php          # Markdown parser
│   └── simple_html_dom.php    # HTML DOM cleaner for Google Docs
├── index.php                  # Application router, front controller & layout view
└── README.md                  # System documentation

(Generated after first run)
├── content/                   # Live documentation content store
├── data/                      # Protected runtime data (trash/, revisions/, comments/, talk/)
├── uploads/                   # Live uploaded media & generated visuals
├── qwiki.json                 # Live wiki tree structure configuration
└── users.json                 # Live file-based user store & Bcrypt password hashes
```

---

## 📄 License & Credits

Built with Parsedown, KaTeX, simple_html_dom, and Toast UI Editor. Free and open-source software under the MIT License.
