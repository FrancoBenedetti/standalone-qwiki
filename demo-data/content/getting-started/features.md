# Features & System Capabilities

**Standalone Qwiki** is a modern, fast, zero-database documentation web application. It combines local Markdown, rich HTML pages, embedded PDFs, and live Google Docs into a unified documentation portal.

---

## 📄 1. Multi-Format Rendering Engine

### A. Local Markdown Files (`.md`)
- Server-side GitHub-Flavored Markdown parsing via `lib/Parsedown.php`.
- Full online visual/code editor (`✏️ Edit Content`) for real-time document editing.
- **In-Editor Image Uploader & Gallery Browser**: Click **`📷 Insert Image`** to upload `.png`, `.jpg`, `.svg`, or `.webp` files directly to `uploads/images/`, or click the dedicated **`🖼️`** toolbar icon to browse the full media gallery. When an editor is active, the gallery displays an "Article Editor Active" banner and **`✓ Select`** buttons to instantly insert image Markdown tags (`![alt](url)`) or HTML tags directly at your cursor position and automatically close the modal.
- **Auto-Embedded Playable Videos**: Paste standalone video links on their own line to automatically render responsive, theme-styled video players:
  - **YouTube**: Standard watch URLs, short `youtu.be` links, and Shorts with timestamp support (`?t=1m30s`), served via privacy-friendly `youtube-nocookie.com`.
  - **Vimeo**: Direct embeds with Do Not Track (`dnt=1`) privacy.
  - **Loom**: Instant screencast video playback directly from share links.
  - **HTML5 Direct Video**: Native player for `.mp4`, `.webm`, `.ogg`, and `.mov` files with controls and download links.
  - **Subtitles & Captions**: Add a custom title using Markdown link syntax `[Video Title](https://...)` or image syntax `![Video Title](video.mp4)` to display an italicized caption below the player.
- **Native Mermaid & Diagram Flowcharts**: Embed responsive flowcharts, sequence diagrams, state machines, class diagrams, entity-relationship diagrams, mindmaps, and timelines directly using standard fenced code blocks (` ```mermaid `). Wide diagrams preserve full natural legibility with responsive horizontal scrolling and include a floating diagram toolbar for inline zoom (`+`/`−`/`100%`), SVG download, and an **Expand** lightbox supporting pan, mouse-wheel zoom, and `Esc` dismissal.
- **Native GFM Markdown Alert Callouts**: Render GitHub-style blockquotes (`[!NOTE]`, `[!TIP]`, `[!IMPORTANT]`, `[!WARNING]`, `[!CAUTION]`, plus aliases `[!INFO]`, `[!HINT]`, `[!SUCCESS]`, `[!DANGER]`, `[!ALERT]`, `[!FAIL]`) with crisp SVG icons, optional custom labels, and theme-adaptive styling.
- **📐 Mathematical Formulas & LaTeX/KaTeX Rendering**: Natively format inline math (`$x_1 + x_2$`), display equation blocks (`$$...$$`), and convert LaTeX shorthand symbols (`$to$`, `\to`, `\approx`, `\alpha`, `\le`) seamlessly across both Markdown content and Mermaid diagrams with dark/light mode adaptation and responsive horizontal scrolling.
- **Protected Markdown + HTML / Math Mode**: Automatically detects raw HTML blocks, inline styling, CSS grids, custom badges, and LaTeX math expressions. Locks the editor into Markdown mode with synchronized live preview to prevent WYSIWYG tag sanitization, style loss, and TeX escaping (while allowing benign line breaks like `<br>`).

### B. HTML Documents (`.html`)
- Native sandboxed HTML embedding with interactive JavaScript execution and isolated styling.
- **SunEditor WYSIWYG Editor**: Create and visually format HTML documents with headings, font sizes, tables, lists, colors, links, and media.
- **1-Click Raw Code View & Auto-Sync**: Seamlessly toggle between visual WYSIWYG editing and raw HTML code editing. Edits made in raw Code View mode are automatically synchronized back to the WYSIWYG editor DOM and preserved byte-for-byte upon saving.
- **Hotkeys & WAF Protection**: Press **`Ctrl+S`** / **`Cmd+S`** inside the HTML editor to save instantly. Content submissions are safely Base64-encoded to bypass restrictive Apache ModSecurity and Web Application Firewall (WAF) filters.
- **Asset URL Normalization**: Media tags (`<img>`, `<video>`, `<audio>`) with relative paths (such as `uploads/images/...`) automatically resolve against the wiki base URL inside sandboxed iframes.
- **In-Place Editing**: Admins can click **`✏️ Edit HTML`** directly from the viewer toolbar to edit and update `.html` files in real-time.
- **File Loader**: Upload existing `.html` files directly into the editor.
- **Smart Print / Save as PDF**: All print buttons (toolbar, header icon, and any in-document button) delegate to the sandboxed iframe and trigger the browser print dialog. When viewed embedded in Qwiki, redundant print controls are automatically hidden — the HTML viewer toolbar button is the single entry point. In the full-tab expanded view or share mode, only the in-document button is shown.


### C. Interactive Forms (`.form.json`)
- Native flat-file interactive forms, surveys, and event RSVPs without any SQL database.
- **Visual Field Builder**: Add, configure, and reorder text inputs, textareas, email fields, select dropdowns, radio buttons, checkboxes, and file upload fields (supporting 1–2 attachments such as PDFs, docs, and images) with customized labels, placeholders, and validation rules.
- **Starter Templates**: Rapidly initialize forms from presets including **Feedback Survey**, **Contact Us**, **Event RSVP**, or start from a blank canvas.
- **Submission Management & Alerts**: Collect visitor submissions into append-only flat-file JSON storage (`.submissions.json`). Authenticated Admins can inspect submissions in a responsive data table, delete individual entries, or clear all responses.
- **Anti-Spam Defenses**: Built-in silent honeypot fields deceive automated spam bots without impeding real visitors, paired with timestamp token verification.
- **CSV Export**: Export all collected responses with 1 click to Excel/UTF-8 formatted `.csv` spreadsheets.
- **Outgoing Notifications & Webhooks**: Optionally configure email alerts and webhook URLs (Slack, Discord, Zapier) to receive real-time POST payloads on every new submission.

### D. Published Google Docs (`gdoc`)
- Embed published Google Doc URLs directly into your wiki tree.
- Automatic formatting: automatically appends `?embedded=true` if omitted.
- HTML cleaning & extraction via `lib/simple_html_dom.php` to match dark/light theme styling seamlessly.

### E. PDF Documents (`.pdf`)
- Embedded PDF viewer container with zoom, page navigation, and download links.

---

## 🧩 2. Self-Contained Extension System

- Extend Qwiki with custom page types and tools packaged in `assets/extensions/` without touching core logic.
- Auto-discovery via `manifest.json` enables dynamic tab injection, custom badge rendering, backend action routing, and search text extraction.
- Completely isolated and protected against 1-click core updates.

---

## ✨ 3. Agentic Visual & Chart Generator

- Create professional vector graphics directly from natural directives:
  - **📊 Bar Charts**: Metrics, quarterly reports, and comparisons.
  - **📈 Line Charts**: Trends and time-series data.
  - **🥧 Pie / Donut Charts**: Proportions with automated color legends.
  - **🔀 Process & Flow Diagrams**: Multi-stage connected node workflows.
  - **🏷️ Status Badges**: Architecture and system status pills.
- Saves generated SVG files permanently to `uploads/` and offers 1-click insertion into the Markdown editor.

---

## 🖐️ 4. Drag & Drop Navigation & Category Relocation

When logged in as an **Admin**, drag handles (`⣿`) appear next to every menu item in the sidebar:
- **Reorder Documents**: Drag pages up or down within a section.
- **Nest Items into Categories**: Drag a document into a category or sub-folder. Physical files on disk are automatically moved to the new category folder without broken links.
- **Reorder Categories**: Drag category headers to re-arrange main sections.
- **Document Relocation & Pre-filled Category Hierarchy**: In **`⚙️ Edit Details`**, administrators can change a document's parent category/folder via a hierarchical category selector (`↳`), or edit its slug. The document's active category is always accurately prefilled—even when deeply nested in multi-level subfolders—ensuring folder placement is never accidentally reset when updating titles or metadata. Qwiki automatically moves the physical file on disk to the destination folder, renames it, resolves any filename clashes with numeric suffixes, and updates `qwiki.json`.
- **Instant Backend Sync**: Menu changes and physical file moves automatically save to `qwiki.json`.

---

## ↔️ 5. Resizable Sidebars, Collapsible Reading Canvas & Chapter Pagers

- **Resizable Left Sidebar**: Drag the **right edge of the sidebar** to widen or narrow the navigation panel (between `200px` and `550px`). Your preferred width is saved in `localStorage`.
- **Collapsible Left & Right Sidebars**: Toggle the left navigation sidebar (`[`) and right Table of Contents (`]`) from the document header toolbar or via keyboard shortcuts. Collapse states persist in `localStorage`, centering and widening the reading canvas (`1180px` / `1360px`) for distraction-free reading.
- **Chapter Navigation Pagers & Header Arrows**: Dedicated bottom-of-page **Previous / Next Chapter** cards and compact quick-flip arrows in the document header toolbar provide sequential category reading without cluttering the Table of Contents.

---

## 🌓 6. Instant Zero-Flicker Theming

- Server-side cookie sync paired with synchronous head script execution eliminates dark/light mode flashing (FOUC) when clicking between pages.
- **Cascading Themes**: Apply different CSS themes to the entire site, to specific categories, or to individual documents.
- **Live Theme Editor**: Open the Theme Editor from the Settings modal to write, edit, and save new CSS themes directly in the browser.

---

## 👥 7. Multi-User Access Control (RBAC)

- Lightweight user store in `users.json` with PHP Bcrypt password encryption.
- **Admin**: Full creation, editing, publishing, file uploading, drag-and-drop menu reordering, user management, settings, LLM/API keys, backups, subwikis, updates, and 1-click administrative email verification directly in the Users modal.
- **Editor**: Combines Creator + Reviewer rights, plus adding/editing categories, moving chapters between any categories, managing navigation links, and using **Postbox**.
- **Reviewer**: View `draft`, `review`, `published`, and `archived` pages, edit content, approve/publish/archive documents, view revisions and read-only Activity Log, and restore soft-deleted items from Trash.
- **Creator**: Author new documents (starting in `draft`), edit/replace `draft`, `review`, and `published` documents, upload media, view revisions, and submit pages for `review`.
- **Viewer**: Read-only documentation access.
- **Dual Sign-in (Username or Email)**: Users and administrators can authenticate seamlessly using either their account username or their registered email address, with case-insensitive resolution and automatic 2FA TOTP handoff.

---

## 👁️ 8. Visibility Controls & Search

- **Full-Page Authentication Gateway**: When `requireLoginToView` is active, unauthenticated guests are greeted with a dedicated, distraction-free authentication gateway. Application chrome (sidebar, search bar, breadcrumbs, table of contents, and administrative dialogs) is completely omitted to prevent metadata and structure disclosure.
- **Granular Visibility & Silent Omission**: Assign visibility to categories or individual documents as `Public`, `Logged In Users`, or `Admins Only`. Restricted items are silently omitted from sidebar menus, sequential reading links, and search results for unauthorized visitors.
- **UI Customization**: Restrict document type badges (`MD`, `PDF`, `GDOC`, `HTML`, `FORM`) to admin users.
- **Full-Text Search**: Real-time search across titles, descriptions, Markdown content, HTML documents, and interactive forms with automatic privacy filtering.
- **In-Document Search Highlighting**: Clicking a search result carries your query across navigation via `sessionStorage` (keeping URLs clean), highlights visible matches in the document body using the CSS Custom Highlight API (with a `<mark>` fallback), scrolls to the first match, and displays a floating match navigator (`Previous` / `Next` / `Dismiss`).
- **Clear Search Button**: A `×` clear button appears in the sidebar search bar when text is present, instantly resetting the search and restoring the pre-search navigation state. Press `Escape` to achieve the same result with keyboard.

---

## 🔗 9. Navigation Hyperlinks & Tab Routing

- **Sidebar Hyperlinks**: Place custom links directly into the navigation tree at any level—either at the top level alongside category headers or nested inside any category folder.
- **Smart Target Routing**:
  - **External Links**: Automatically open in a new tab (`target="_blank" rel="noopener noreferrer"`) and display an external link badge.
  - **Internal Links**: Same-domain and relative links open in the same tab (`target="_self"`) with an internal link badge.
- **Drag-and-Drop Reordering**: Move links freely between top-level navigation and nested category folders with drag handles (`⣿`).
- **Search Integration**: Hyperlinks are fully indexed and searchable by title and description.

---

## 🛡️ 10. Document Protection & Sandbox Safeguards

- **UI Lock Toggle (Document & Category Locking)**: Lock or unlock individual documents directly from the **Edit Details** modal (`⚙️`) without editing `qwiki.json` by hand. Locking prevents content modifications, inline markdown edits, and deletions — the edit and delete buttons are hidden and replaced with a **Protected Document** badge.
- **Ancestor Inheritance**: Documents inside a directly locked category automatically inherit read-only protection. The lock toggle in Edit Details is disabled with a notice explaining that the lock is inherited from a parent category — individual documents cannot be unlocked while their containing category is locked.
- **Cascading Category Deletion Protection**: Categories containing protected documents automatically inherit deletion protection at all hierarchy levels, preventing documents from being accidentally removed by deleting a parent folder.
- **Visual Lock Indicators**: Protected pages and categories display visual lock indicators (`🔒`), hide inline editor actions, and suppress deletion controls.
- **Native Demo Mode & Auto-Updater Safeguards**: Activate sandbox mode via `"demoMode": true` in `qwiki.json`, environment variable `QWIKI_DEMO_MODE=1`, or a `.demo` marker file. Automatically suppresses the in-app auto-updater to prevent sandboxes from being overwritten, blocks visitors from unlocking protected demo content, and surfaces the `Reload Demo Package` reset engine.
- **Multi-Instance Session Isolation**: Generates unique `QWIKISESSID_<hash>` session names and subfolder cookie paths derived from each installation's filesystem path, preventing session bleed across adjacent sites or nested subfolders.

---

## 🔗 11. Secure Full-Screen Document Sharing & Social Metadata

- **Unguessable Unique Share Keys**: Signed-in users with view rights (both Viewers and Administrators) can generate a secure share link for any document. Links use a cryptographically random 16-hexadecimal key (`?share=...`), completely masking internal category structures, folder paths, and slugs from recipients.
- **Role-Agnostic Sharing from Private Portals**: Viewers on private portals requiring sign-in can generate and distribute public full-screen share links, allowing recipients without accounts to view shared documents without encountering the portal login gate.
- **Distraction-Free Zen Reader**: Shared documents open in full-screen reader mode with the sidebar, brand header, search bar, and previous/next buttons hidden. Features a centered reading canvas and a floating glassmorphic bar with theme toggle, print/PDF button, social sharing dropdown, and an "Open in Wiki" exit link for authenticated users.
- **Dynamic Social Sharing & Rich Previews**: Built-in 1-click sharing to 𝕏 (Twitter), LinkedIn, Facebook, WhatsApp, Telegram, and Slack from both the share modal and the floating Zen reader dropdown. Complete Open Graph (`og:title`, `og:description`, `og:image`, `og:url`) and Twitter Card meta tag integration ensures rich link previews across social networks and messaging platforms.
- **Custom Social Metadata & Fallback Chain**: Authors can set document-specific social descriptions and image URLs in **Edit Details**, with automatic fallback to site-wide social settings in Settings (`Global Social Share Description`, `Global Social Share Image URL`), portal defaults, or article intros.
- **Admin Access Controls & Instant Revocation**: Documents are publicly shareable by default. Administrators can disable public sharing for any document (`publicShareable: false`) or click **Reset Key** to immediately invalidate all previously distributed links.

---

## 📚 12. Subwiki Management, Header Wiki Selector & Collision Protection

- **Single-Level Subwiki Deployments**: Administrators in parent wikis can provision independent, single-level subwikis with dedicated admin accounts directly from the UI (`📚 Subwikis`).
- **Bi-Directional Slug Collision Prevention**: Real-time validation ensures that new subwikis cannot shadow parent categories, and parent categories cannot share names with subwiki folders or reserved system directories.
- **Logical Dashed Grouping**: Subwikis cannot deploy nested child wikis; hierarchical multi-team structures are grouped using dashed slugs (e.g. `engineering-electrical`, `engineering-mechanical`).
- **Live Dynamic Parent Wiki Title**: Subwikis dynamically inspect the parent wiki's `qwiki.json` to reflect live parent wiki title renames on the sidebar "← Back to..." banner, eliminating stale names. Subwiki administrators can also configure custom parent titles and target URLs in Settings.
- **Always-Visible Header Wiki Name & GitHub-Style Wiki Selector**: Every wiki and subwiki clearly displays its title badge (`📚 [Wiki Name]`) next to the brand logo and `/` separator in the top header bar (and in distraction-free share mode). When **"Show Subwikis Selector in Header Bar"** (`showSubwikisInSidebar`) is enabled for a wiki, the header badge becomes an interactive GitHub-style context switcher dropdown featuring a real-time **"Find a wiki..."** search filter, document count badges, checkmark indicator for the active wiki, and keyboard navigation (`ArrowDown`/`ArrowUp`/`Enter`/`Escape`).
- **Automated Cascading Updates**: When the parent wiki installs core updates, code changes (`lib/`, `assets/`, `api/`, `index.php`) are automatically pushed to all child subwikis while preserving child content, uploads, and accounts.
- **Zero Broken Links & Image Normalization**: Background migration safely flattens any legacy nested subwikis and normalizes article image references.

---

## 🏠 13. Multitenant Hosted Mode

For managed hosting environments where many subwikis should share a single central Qwiki core:

- **Shared Core Architecture**: Define `QWIKI_BASE_DIR` and `QWIKI_ASSETS_URL` constants before including the central `index.php`. Each subwiki gets a lightweight two-line bootstrap file instead of duplicating the entire `lib/`, `assets/`, and `api/` tree.
- **Lightweight Subwiki Bootstraps**: When provisioning a new subwiki in hosted mode, SubwikiManager generates an `index.php` bootstrap automatically pointing to the central core — no manual setup required.
- **Shared Extension Fallback**: ExtensionManager automatically falls back to the central shared extensions directory when local per-subwiki extensions are not present, ensuring all subwikis have access to core extensions.
- **Automatic Update Propagation**: In hosted mode, a single core update rolls out to every subwiki simultaneously — no per-subwiki update runs needed.
- **Reserved Name Expansion**: `_core` and `admin` are added to the reserved slug list to prevent subwikis from accidentally shadowing core system paths.

---

## 📬 14. Editorial Postbox Document Transfer & Desktop Integration

Asynchronously transfer documents and folders across independent wikis or directly from your local workstation with non-destructive, reviewer-controlled staging:

- **Peer-to-Peer & Multitenant Transfers**: Copy single documents, entire categories, or bulk document sets between standalone wikis and subwikis, or across separate hosted tenants via token-authenticated webhooks.
- **Zero In-Place Overwrites (Mandatory Editorial Review)**: Inbound transfers land safely in a `.htaccess`-protected staging inbox queue. The recipient reviews the incoming document, sees category suggestions, selects the target category, customizes the title or slug, and confirms the import.
- **Desktop & Server CLI (`qwiki-postbox.py`)**: Zero-dependency Python 3 CLI tool to transmit local `.md` and `.html` files or entire folders from local computers, CI/CD pipelines, or servers directly to any Qwiki instance.
- **Automated Local Asset Packaging**: Automatically detects and bundles referenced local images into a self-contained envelope, unpacks them to the destination `uploads/images/`, and remaps Markdown and HTML links without broken paths.
- **Native OS File Manager Integrations**:
  - **Linux (Nautilus, Nemo, Caja)**: Right-click any document or folder ➔ `Scripts` ➔ `Send to Qwiki`.
  - **Windows (File Explorer)**: Right-click any document or folder ➔ `Send to` ➔ `Send to Qwiki`.
  - **macOS (Finder Quick Actions)**: Right-click any document or folder ➔ `Quick Actions` ➔ `Send to Qwiki`.
- **1-Click Desktop Bundle Download**: Download pre-configured desktop tools directly from the Postbox modal in Qwiki with pre-populated URL and access token.

---

## 🤖 15. Controlled LLM & AI Agent Access Pipeline

Standalone Qwiki provides a dedicated, key-authenticated API endpoint (`api/llm.php`) engineered specifically for Large Language Models, autonomous coding agents (Claude Desktop, Cursor IDE, Gemini CLI, OpenAI GPT Actions), and Retrieval-Augmented Generation (RAG) pipelines:

- **Token-Authenticated API (`qwk_llm_...`)**: Generate granular API keys from **⚙️ Settings ➔ 🤖 LLM & AI Agent Access** or the Admin menu. Authenticate requests via standard `Authorization: Bearer <key>` header or query parameter (`?key=<key>`).
- **Granular Category Scoping**: Confine an agent key to a specific folder branch (with recursive subcategory access) or grant full-wiki visibility.
- **Per-Key Read / Write Permissions**: Keys default to **Read-only** (`read`) and can optionally be granted `Add Pages` (`create`), `Update Pages` (`update`), and/or `Delete Pages` (`delete`) permissions — editable inline at any time without rotating the key. All write actions in `api/publish.php` strictly enforce the key's permissions, category branch scope, and permitted document types.
- **Document Type Filtering**: Restrict keys to Markdown only (`markdown`), or permit binary and structured formats (`pdf`, `html`, `gdoc`, `form`).
- **Lifecycle & Expiration Controls**: Configure optional expiration dates with 1-click renewal extensions, or instantly revoke keys without deleting audit entries.
- **Multiple Operational Retrieval Modes**:
  - **Document Tree Mode** (`/api/llm.php?mode=tree`): Returns structured document catalog including document titles, URL slugs, byte sizes, word counts, token estimates, and API retrieval endpoints. Supports standard [llms.txt](https://llmstxt.org) Markdown format (`format=llms.txt`).
  - **Document Content Mode** (`/api/llm.php?mode=doc&slug=<slug>`): Retrieves clean document content with absolute canonical link and image rewriting, word counts, token estimation, and byte-range truncation (`max_bytes`) for context window management.
  - **Live Search Mode** (`/api/llm.php?mode=search&q=<query>`): Fast keyword and semantic relevance search across authorized documents with calculated scoring and contextual excerpts.
  - **OpenAPI 3.0 Schema** (`/api/llm.php?mode=schema`): Provides an auto-generated OpenAPI 3.0 specification for 1-click import into OpenAI Custom GPT Actions, LangChain, or Claude Custom Tools.

---

## ✨ 16. Native Gemini AI Assistant Extension & Two-Tier BYOK

Standalone Qwiki bundles a native AI assistant utility extension (`tool-gemini-assistant`) powered by Google's Gemini models (`gemini-2.5-flash`, `gemini-2.5-pro`, `gemini-3.5-flash`, or custom models) with real-time model auto-detection and a flexible two-tier Bring-Your-Own-Key (BYOK) architecture:

- **Automated Metadata & SEO Synthesis**: Analyzes active document content with 1 click to generate concise meta descriptions and relevant topic tags.
- **Live OpenGraph / Social Share Simulator**: Renders an interactive social preview card showing how the title, generated description, URL, and tag pills will unfurl when shared on social networks or messaging apps.
- **1-Click Metadata Application**: Apply generated descriptions and tags directly to the active document in `qwiki.json` without leaving the viewer (restricted to administrators).
- **Two-Tier BYOK Key Architecture**:
  - **Tier 2: Site Default Key**: Site administrators can configure a shared Gemini API key (via `qwiki.json` or server environment variable `GEMINI_API_KEY`) and default model for immediate site-wide team access.
  - **Tier 1: Personal User Key Override**: Any signed-in user (Viewers and Admins) can provide their own personal Gemini API key and preferred model in the Assistant settings, stored securely in `users.json`. When set, personal keys take immediate precedence over the site default. Users can revert to the site key at any time with 1 click.
  - **Free & Paid Tier Coexistence**: Allows experimental, hobbyist, or community installations to let users bring their own free-tier API keys without overburdening the shared site key, while professional installations can provide a single paid site-wide key.
- **Role-Based Permissions & Safeguards**: Signed-in viewers can launch the assistant from the header utility bar to summarize content, test models, and inspect social preview cards using either the site key or their personal key. Direct document updates and site configuration changes remain strictly restricted to administrators.
- **Interactive Model Discovery & Key Management**: Query Google's API to auto-detect active models supported by your API key, or choose from high-performance presets with automated version fallback and connection testing. Keys are securely stored and masked in the UI; in demo mode, simulated responses are provided safely.
- **Wiki AI Chat (`tool-wiki-chat`)**: An optional slide-over conversational assistant (`💬 Ask Wiki`, shortcut `Ctrl+Shift+K`) that lets permitted readers interrogate wiki contents via `LlmAccess` (`llms.txt` index + active chapter context + multi-step `search`/`doc` tool calls):
  - **Hard Site API Key Gate**: Disabled by default and can only be enabled when a Site Default Gemini API key is configured (`qwiki.json` or `GEMINI_API_KEY` / `QWIKI_GEMINI_API_KEY`). Automatically deactivates if the site key is removed.
  - **Three-Tier Audience Access Control**: Administrators configure who can see and use the chat drawer: **All Visitors** (`public`), **Viewers & Admins Only** (`logged_in`), or **Admins Only** (`admin_only`), with automatic caller visibility filtering so `logged_in` and `admin_only` chapters are never exposed to anonymous visitors.
  - **Two-Tier BYOK & Scoped `qwk_llm_...` Key**: Uses a signed-in user's personal Gemini API key when set (falling back to the Site Default Key) and scopes document retrieval to an auto-provisioned or admin-selected `qwk_llm_...` key.

---

## 📁 17. Upload Conflict Resolution & In-Place Document Replacement

Intelligent conflict detection and in-place replacement safeguards streamline document uploads and media asset maintenance:

- **Automated Collision Detection**: When uploading a Markdown, HTML, PDF, or media file whose identifier already exists in the wiki, Qwiki detects the collision and displays an interactive resolution modal.
- **Option 1: In-Place Document Replacement**: Overwrites physical file contents on disk with the uploaded version while preserving the document's URL slug, parent category, custom CSS themes, read-only protection status, and public share keys.
- **Option 2: Upload as Copy (Auto-Incremented Slug)**: Automatically increments numeric suffixes (`my-doc-1`, `my-doc-2`) or accepts a custom slug, verifying uniqueness against both the navigation tree and physical files on disk before saving.
- **Direct "Replace File" Action**: In the document toolbar (`btn-replace-document`) and document properties modal (`⚙️ Edit Details`), administrators can upload a new file directly to replace the active document without deleting or recreating the navigation node.

---

## 🌐 18. Federated Remote Documents & Cross-Wiki Transclusion

Standalone Qwiki enables multiple independent wikis to federate and transclude documents across separate domains and instances while maintaining strict Single Source of Truth authority:

- **Single Source of Truth Architecture**: Link and transclude documents hosted on other Qwiki instances using public `?share=...` sharelinks (`type: "remote"`). Remote documents are rendered natively with standard wiki typography while remaining locked against local modifications to prevent content divergence.
- **Machine-Readable Content Negotiation**: Sharelinks support clean JSON content negotiation (`?format=json` or `Accept: application/json`), serving structured document JSON (`title`, `slug`, `type`, `description`, `content`, `origin`, `lastModified`, `readOnly: true`).
- **Resilient Caching Engine & Offline Fallback**: Real-time fetching paired with filesystem caching (`RemoteContentManager::fetchRemoteDocument`), configurable cache TTL (default 1 hour), stale cache fallback with advisory warning banners when the origin wiki is unreachable, and a 1-click admin **`🔄 Refresh`** button in the document header.
- **Enterprise SSRF Protection**: `RemoteContentManager::validateUrlSafety` guards against Server-Side Request Forgery by blocking IPv4 loopback (`127.0.0.1`), link-local and cloud metadata endpoints (`169.254.169.254`), RFC 1918 private subnets (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), local domains (`.local`), and unauthorized protocols.
- **Dynamic Relative Asset & Image URL Rewriting**: Automatically rewrites relative image paths in Markdown (`![alt](images/...)`) and HTML (`<img src="...">`) to point to the origin wiki's canonical base URL.
- **Provenance & Status Banners**: Displays origin wiki links, live sync timestamps, and Single Source of Truth indicators directly in the reading interface.
- **Unified Search Integration & Eager Cache Warming**: Search indexer warms remote document caches and extracts plain text for full-text search discovery.
- **Dedicated Admin UI Tab**: Added **`🌐 Remote Sharelink`** tab to the **New Document** modal for 1-click document federation.

---

## 🚀 19. Headless HTML, Markdown & Form Publishing API, Tree Sync & Dual Auth

External automation pipelines, CI/CD runners, and AI agents can publish self-contained dossiers, reports, interactive forms, and guides directly into Qwiki without manual web UI interaction:

- **Headless Publishing Endpoint (`api/publish.php`)**: Programmatically publish self-contained HTML dossiers, grower guides, Markdown articles, and interactive JSON Forms (`type="form"`, `.form.json`) via `POST` requests authenticated with `HTTP_X_API_KEY` or active LLM access keys (`qwk_llm_...`) granted `create`, `update`, and/or `delete` permissions (strictly bounded by each key's category branch and permitted document types).
- **Recursive Tree Discovery & Immutable `docId` Move/Rename**: Query the full recursive category and chapter hierarchy (`action=get_tree`, `sync_tree`, `list_categories`, `list_chapters`) complete with `docId`, `sha256`, `mtime`, and `sizeBytes`. Pass `docId` when publishing or pulling (`action=get_doc`) to rename slugs or relocate documents across categories while automatically removing the old node from its previous category.
- **Headless Form Submission Monitoring & CSV Export**: Monitor and manage interactive form responses remotely via `action=list_forms` (reporting `fieldsCount`, `submissionsCount`, and `latestSubmissionAt`), `action=get_form_submissions` (supporting incremental `since_id`, `since`, `limit`, and UTF-8 `format=csv` / `raw_csv` exports), `action=delete_form_submission`, and `action=clear_form_submissions`.
- **Dynamic Category Provisioning & Management**: Dynamically create categories and nested sub-folders (`action=create_category`), update metadata idempotently, and list available categories (`action=list_categories`) directly through the API.
- **HTML Sanitization & Style Preservation**: `Config::sanitizeHtml` safely preserves `<style>`, `@media print`, `<meta>`, SVG graphics, tables, and custom styling while stripping active executable vectors (`<script>`, inline event handlers, `javascript:`, `data:text/html`).
- **Automated Cryptographic Share Key Generation**: Generates 16-character cryptographic tokens and returns working `shareUrl` and `shareKey` immediately upon document creation (across both `api/publish.php` and `assets/extensions/page-html/handler.php`), eliminating manual web UI interactions for external pipelines.
- **OpenGraph & Metadata Auto-Extraction**: Automatically extracts `<meta name="description">` and `<meta property="og:image">` tags into `qwiki.json` node metadata.
- **Image & Video Asset Ingestion**: Headless endpoints (`action=upload_asset`, `upload_media`, `upload_image`) accept web graphics (`png`, `jpg`, `jpeg`, `gif`, `svg`, `webp` routed to `uploads/images/`) and video files (`mp4`, `webm`, `ogg`, `ogv`, `mov` routed to `uploads/videos/`), returning canonical URLs for direct embedding in markdown and HTML documents.
- **Lifecycle, Safe Deletion & Revision Integration**: Overwrites route through `DocumentService::replaceContent()` (preserving approval metadata and capturing pre-write snapshots), while `action=delete_chapter` soft-deletes into `data/trash/` by default unless `permanent=true` is specified.

---

## 🔒 20. Self-Service Password Reset & Two-Factor Authentication (2FA)

Comprehensive account security and self-service recovery engineered without external databases or third-party Composer dependencies:

- **Self-Service Password Reset**: Users with a verified email address can request secure password reset links directly from the login dialog.
- **Stateless HMAC-SHA256 Token Design**: Password reset links use mathematically signed stateless HMAC tokens that incorporate a cryptographic slice of the user's password hash. This ensures **0 disk writes** during request generation and **immediate, automatic invalidation** once a password is changed.
- **Air-Gapped & Offline Fallback**: In environments without outbound email or SMTP, administrators can click **`🔗 Reset Link`** next to any user in the **`👥 Users`** management modal to copy a 24-hour offline reset link directly to their clipboard.
- **Native RFC 6238 TOTP (Two-Factor Authentication)**: Full standard Time-Based One-Time Password support compatible with Google Authenticator, Bitwarden, 1Password, Microsoft Authenticator, and Aegis.
- **Offline Client-Side QR Codes**: Secret keys render as pure SVG vector graphics generated locally in the browser (`assets/js/qrcode.min.js`), ensuring zero data leaks to third-party image generation APIs.
- **8 Emergency Recovery Codes**: Users receive eight single-use 10-character recovery codes upon enrollment. Codes are BCrypt-hashed in `users.json` and consumed on first use.
- **Wiki-Wide 2FA Policies**: Configurable in **`⚙️ Site Settings`** (`Optional`, `Required for Admins`, `Required for All`, or `Disabled`).
- **Emergency CLI Recovery Tool**: Administrators who lose access to both their authenticator device and recovery codes can instantly reset 2FA via the server terminal (`php bin/reset-2fa.php <username>`).
- **Pure Socket Outbound SMTP Client & Deliverability Diagnostics**: Standalone Qwiki includes a lightweight socket SMTP client supporting STARTTLS (port 587) and SSL (port 465) with interactive connection testing, password retention on setting updates, detailed server diagnostic logging for password resets, and native PHP `mail()` fallback.

---

## 🏷️ 21. Document Lifecycle Management & Workflow States

Standalone Qwiki includes a comprehensive document lifecycle management architecture designed for editorial teams, regulatory compliance, and headless publishing pipelines:

- **Four Lifecycle States**: Documents advance through `Draft` (📝), `In Review` (🔍), `Published` (🚀), and `Archived` (📦) states, tracked in `qwiki.json` with timestamp and updater audit trails.
- **Strict Non-Admin Visibility Gating**: `Draft` and `Archived` documents are automatically hidden from non-admin visitors and viewers across sidebar navigation, direct URL routing (returning `404` instead of falling back), sequential chapter pagers, search results, RSS/Atom feeds, public share link generation/viewing, and LLM API retrieval.
- **Interactive Modal & Toolbar Controls**: Administrators can transition document status directly in **Edit Document Entry Details ➔ General** (within the tabbed, extension-aware Document and Category settings modals) or via status dropdown controls, with live sidebar status indicators (`●`) for non-published documents.
- **Immutable `docId` Identity & Unified `DocumentService`**: Documents receive a persistent `docId` identifier preserved across category moves, renames, and tree reordering. All UI edits, file replacements, form/HTML saves, and headless `api/publish.php` overwrites route through `DocumentService::replaceContent()` with SHA-256 change tracking and atomic HTML `data-qwiki-status` metadata synchronization.
- **Automated Source Sanitization (`clean_source`)**: Transitioning an HTML or Markdown document to `Published` can automatically and permanently strip draft watermarks, review dockets, boundary comment blocks (`<!-- QWIKI_DRAFT_START -->...<!-- QWIKI_DRAFT_END -->`), checklists, and internal notes (`[data-qwiki-draft]`, `.qwiki-draft`, `.qwiki-watermark`, `.watermark-draft`) from disk while updating `<html data-qwiki-status="published">`.
- **Headless Status Transitions**: Automation pipelines and AI agents can manage document statuses programmatically via `action=set_status` (in `api/publish.php`) or `action=set_chapter_status` (in `api/admin.php`).

---

## 📜 22. Audit & Access Logging Engine

Standalone Qwiki includes a native, non-blocking audit logging architecture for enterprise security, compliance review, and reader analytics:

- **Append-Only JSON Lines Logging**: Records security events, share link hits, document mutations, and administrative operations to monthly partitioned files in `content/.logs/activity-YYYY-MM.jsonl`, protected by Apache `.htaccess` (`Order allow,deny\nDeny from all`).
- **Interactive Admin Audit Dashboard**: Launch the **`📜 Activity & Access Log`** modal from the header menu to view live event feeds, statistical overview cards (total events, failed logins, share visits, document mutations), and top shared document analytics.
- **Granular Multi-Dimensional Filtering**: Filter audit records in real-time by event category (`auth`, `document`, `category`, `share`, `system`), specific action, username, or custom date range, with full-text search across event detail payloads.
- **GDPR-Compliant IP Privacy Modes**: Configurable client IP capture modes (`hash` for 12-char SHA-256 hashes, `masked` for subnet masks, or `raw` for internal telemetry) managed directly in Site Settings.
- **Automated Retention Management & CSV Export**: Automated log pruning based on configurable retention limits (default 30 days), manual purge controls, and 1-click CSV export for external compliance auditing and SIEM integration.

---

## 📑 23. YAML Frontmatter & Metadata Widget

Standalone Qwiki natively parses and presents YAML frontmatter in Markdown documents without external parser libraries:

- **Zero-Dependency YAML Parsing**: Built-in extraction parses standard YAML frontmatter blocks (`--- ... ---`) at the top of markdown documents, supporting strings, booleans, numeric types, inline arrays (`[item1, item2]`), multiline lists (`- item`), nested keys, and comments.
- **Interactive Metadata Presentation Widget**: Displays frontmatter in an accessible, theme-styled `<details class="qwiki-frontmatter">` accordion above document content, complete with property count badges, key-value table presentation, specialized formatters (boolean pills, tag chips, code spans, URLs), and nested raw YAML disclosure.
- **Clean SEO & OpenGraph Descriptions**: Strips frontmatter headers when deriving article meta descriptions from body text, preventing YAML syntax leakage into search engine snippets and social share cards.
- **Flexible Display Configuration**: Configure display behavior globally in `qwiki.json` via the `"frontmatter"` setting (`"collapse"` for collapsed accordion, `"expand"` for pre-expanded, or `"hidden"` for completely suppressed widget).
- **Editor & Federation Safe**: WYSIWYG editing preserves frontmatter blocks across tab switches, and remote document transclusion sanitizes frontmatter headers to maintain clean rendering.

---

## 💬 24. Document & Category Discussion Comments

Standalone Qwiki includes a privacy-respecting, zero-database discussion engine allowing signed-in users (viewers and administrators) to collaborate, review, and comment on documentation:

- **Cascading Category & Document Policies**: Comments are disabled by default. Administrators can activate comments per Category, which automatically enables comments on all documents within that category. Individual documents default to `Inherit from category (Default)`, with granular `Enabled` and `Disabled` overrides available in document settings.
- **1-Level Threaded Discussions**: Supports root chapter comments and direct single-level replies to facilitate focused documentation reviews without recursive indentation clutter.
- **Restricted Markdown Formatting**: Authors can format comments using safe GitHub-Flavored Markdown (bold, italics, inline code, code blocks, blockquotes, lists, and links) with real-time composer preview and strict XSS sanitization.
- **Zero-Database JSON Storage**: Comments are stored in isolated, `.htaccess`-protected flat files under `data/comments/` using atomic file locking (`flock`) to eliminate database dependencies.
- **Client-Side Hide/Show Toggle**: Readers can toggle the comments section with a single click, with preference persistence stored across browser sessions in `localStorage`.
- **Identity, Timestamps & Moderation**: Cards display commenter avatar initials, username, role badges (`Admin` / `Viewer`), relative timestamps with ISO date tooltips, and inline author editing or administrative moderation. Soft-deletion ("tombstoning") preserves reply threads when parent comments are removed.
- **LLM & AI Agent Token Retrieval**: Autonomous AI agents and LLMs can retrieve chapter discussions using scoped LLM access tokens via `api/llm.php?mode=comments&slug=<slug>` (available in structured JSON or clean Markdown transcripts) or embedded into document payloads with `mode=doc&include_comments=1`. Direct action calls to `ext_comments_get` also validate Bearer tokens, with strict read-only enforcement preventing token-based comment mutation.

---

## 🗣️ 25. Wikipedia-Style Editorial Talk Pages

Standalone Qwiki includes a Wikipedia-inspired Talk Pages extension (`tool-talk`) that provides a companion editorial discussion document for any chapter, separated from the primary reading experience:

- **Document vs. Discussion Tab Switcher**: An interactive `[ 📄 Document | 🗣️ Discussion (N) ]` tab switcher is neatly placed at the top of the article header, allowing readers to view pristine documentation while editors switch to the discussion tab for drafting, debate, and consensus.
- **Topic-Based Organization & Quick Replies**: Discussions are structured into topics under standard `## Subject` headings. Contributors can start new topics or post indented replies with one click, automatically stamped with user badges, roles, and timestamps.
- **Raw Markdown Editing & Archiving**: Authorized editors and administrators can toggle into full raw Markdown editing mode to refactor discussions, resolve proposals, or archive completed debates.
- **Opt-in Cascading Enablement (Disabled by Default)**: Talk pages are opt-in per Category (disabled by default). When an admin activates Talk Pages on a category, all documents in that category gain a discussion page, while individual documents can explicitly override to `Inherit from category (Default)`, `Enabled`, or `Disabled`.
- **Zero-Database Flat-File Markdown**: Discussions are stored in isolated, `.htaccess`-protected flat Markdown files under `data/talk/` using atomic file locking (`flock(..., LOCK_EX)`) to guarantee zero-ops portability and Git backup compatibility.
- **LLM & AI Agent Token Retrieval**: Autonomous AI agents can query chapter discussion pages via `api/llm.php?mode=talk&slug=<slug>` (in structured JSON or Markdown transcripts) or embedded into document payloads with `mode=doc&include_talk=1`.

---

## 🗑️ 26. Reversible Trash Bin & Safe Deletion

Standalone Qwiki protects against accidental content loss with a flat-file soft-delete and recovery engine (`TrashManager`):

- **Non-Destructive Document & Form Deletion**: Deleting a document in the UI or via headless `api/publish.php` (unless `permanent=true` is specified) archives its metadata and physical files—including interactive form `.submissions.json` companions—into `.htaccess`-protected `data/trash/` storage rather than permanently erasing them.
- **Safe Non-Empty Category Deletion**: Deleting a category that contains documents or subcategories opens an interactive confirmation dialog offering two safe options: **Move category & contents to Trash** or **Move contents to another category first** (relocating files, subdirectories, and active edit locks before removing the empty folder).
- **Admin Trash Bin Modal**: Open **🗑️ Trash Bin** from the header administration dropdown to inspect deleted items, **Restore** documents or categories back to the wiki tree (with automatic collision checks preventing overwrites of existing categories or files), **Purge** individual entries permanently, or **Empty Trash Permanently**.
- **Protected Ancestor Enforcement**: Locked documents and categories containing protected descendants cannot be trashed or deleted.

---

## 🕒 27. Document Revision History (`tool-revisions`)

Standalone Qwiki includes an optional per-document version history extension (`tool-revisions`) keyed by immutable `docId`:

- **Automatic Pre-Write Snapshots**: Whenever an existing Markdown, HTML, PDF, or Form document is modified via inline editing, file replacement, form/HTML saving, or headless `api/publish.php` overwrites, `DocumentService` captures a `.bak` snapshot and metadata manifest under `.htaccess`-protected `data/revisions/{docId}/` (skipping redundant snapshots when content bytes are unchanged).
- **Preview, Binary Inspection & Raw Download**: Launch **🕒 Revision History** from the document toolbar or **Edit Document Entry Details ➔ General** to browse chronological snapshots with actor and source attribution, preview text diffs/contents, inspect binary file metadata (size and SHA-256 hash), or download raw `.bak` snapshots.
- **1-Click Lock-Verified Restore**: Revert any document to a previous snapshot with one click; Qwiki verifies active `LockManager` soft-locks and automatically snapshots the current state before restoring.
- **Configurable Retention & Cleanup**: Configure the maximum snapshots retained per document (`revisionsMaxPerDoc`, default `20`, range `1–200`) in **⚙️ Settings ➔ 🌐 General**. Revision histories are automatically purged when a document is permanently deleted or emptied from Trash.

---

## 🌐 28. Multi-Language UI & Internationalization (`tool-language`)

Standalone Qwiki includes a toggleable UI language and internationalization extension (`tool-language`) powered by `Qwiki\Core\Translator` and `assets/js/core/i18n.js`:

- **Built-in Language Packs**: Ships with full interface translations for **English** (`en`), **Afrikaans** (`af`), and **Italian** (`it`) covering headers, navigation, authentication gateways, modals, extensions, and client-side notifications.
- **Header, Auth & Share Bar Language Selector**: Renders a compact `🌐` language picker in the top bar (and on the login gateway and share bar) with instant `localStorage` and cookie synchronization (`qwiki_lang`).
- **Toast UI Editor Locale Synchronization**: Automatically maps the active UI language to Toast UI Editor localization packs (`en-US`, `af`, `it-IT`) so Markdown toolbar tooltips and editor dialogs match the selected language.
- **Zero-Overhead English Default & Per-Wiki Toggle**: When English is active or the **UI Language Selector** extension is disabled in **⚙️ Settings ➔ 🧩 Extensions**, Qwiki emits an empty JS dictionary and falls back directly to inline English defaults with zero runtime overhead.
