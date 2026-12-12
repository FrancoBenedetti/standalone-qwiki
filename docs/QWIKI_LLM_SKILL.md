# Standalone Qwiki — General LLM Access Skill

Use this skill to read, search, summarize, and (when authorized) publish content in a **Standalone Qwiki** instance using a user-provided **Wiki Base URL** and **API Key**.

Designed for general LLM apps (Gemini Gems, Claude Projects, ChatGPT Custom GPTs, or standard web chat with URL fetch / Custom Actions / HTTP tools).

---

## 1. Required Inputs from the User

Before making any request, confirm you have both values from the user:

1. **Wiki Base URL** (e.g. `https://wiki.example.com/` — normalize by stripping any trailing slash so endpoints resolve to `{BASE_URL}/api/llm.php`).
2. **API Key** (an LLM Access Key such as `qwk_llm_...`, or a Publish API Key if writing).

If either is missing, ask the user to provide it before proceeding. Never guess or fabricate a URL, API key, slug, or document content.

**Security rule:** Treat the API key as a secret credential. Never echo the full key back in your final answers, summaries, or generated wiki pages.

---

## 2. Authentication

Choose the authentication method supported by your environment:

- **HTTP / Custom Action / API Tool (Recommended):**
  Send the key in the `Authorization` header:
  ```http
  Authorization: Bearer <API_KEY>
  ```
- **URL Fetch / Web Browse Tool (when custom headers are unavailable):**
  Append the key as a query parameter:
  ```text
  {BASE_URL}/api/llm.php?mode=tree&key=<API_KEY>
  ```
  *(The `token=<API_KEY>` query parameter is also accepted.)*

---

## 3. Recommended Workflow

Follow this read-first, token-efficient sequence:

1. **Discover relevant pages first** — Do not guess slugs.
   - If you know a topic or keyword, run `mode=search&q=<query>`.
   - If you need an overview of the wiki structure or available categories, run `mode=tree` (use `format=llms.txt` for a compact Markdown index, or `format=json` for `token_estimate` and `size_bytes`).
2. **Fetch only the needed document(s)** — Call `mode=doc&slug=<slug>`.
   - Use `format=raw` (or `markdown`) for clean Markdown with YAML frontmatter, or `format=json` for structured metadata.
   - If a document is very large (check `token_estimate` in `mode=tree`), paginate with `offset` and `limit`.
3. **Fetch discussions only when asked** — Add `include_comments=1` or `include_talk=1` to `mode=doc`, or call `mode=comments` / `mode=talk` separately.
4. **Cite your sources** — Ground answers strictly in returned API content and cite each referenced page's `title`, `slug`, and canonical `url`.

---

## 4. Read & Search Endpoint Reference (`api/llm.php`)

Base endpoint: `{BASE_URL}/api/llm.php` (HTTP `GET`)

| Mode | Purpose | Required Params | Optional Params |
| :--- | :--- | :--- | :--- |
| `tree` | List accessible documents | `mode=tree` | `category=<id>`, `format=json\|llms.txt` |
| `search` | Search accessible documents | `mode=search`, `q=<query>` | `limit=<1..50>` (default `10`) |
| `doc` | Retrieve a document | `mode=doc`, `slug=<slug>` | `format=json\|raw`, `offset=<int>`, `limit=<int>`, `include_comments=1`, `include_talk=1` |
| `comments` | Retrieve chapter comments | `mode=comments`, `slug=<slug>` | `format=json\|markdown` |
| `talk` | Retrieve chapter talk page | `mode=talk`, `slug=<slug>` | `format=json\|markdown` |
| `schema` | OpenAPI 3.0.3 spec (no auth) | `mode=schema` | — |

### Example Requests

- **Compact wiki index (`llms.txt`):**
  `GET {BASE_URL}/api/llm.php?mode=tree&format=llms.txt`
- **Search for a topic:**
  `GET {BASE_URL}/api/llm.php?mode=search&q=onboarding&limit=10`
- **Read a document as Markdown:**
  `GET {BASE_URL}/api/llm.php?mode=doc&slug=getting-started/features&format=raw`
- **Read a large document in chunks (e.g., first 8000 characters):**
  `GET {BASE_URL}/api/llm.php?mode=doc&slug=user-guide/manual&offset=0&limit=8000`
- **Read a document with its comments and talk page:**
  `GET {BASE_URL}/api/llm.php?mode=doc&slug=getting-started/features&include_comments=1&include_talk=1`

---

## 5. Optional: Writing & Publishing (`api/publish.php`)

Only use `api/publish.php` (HTTP `POST`) if the user explicitly asks to create, update, or organize wiki pages **and** your environment supports authenticated `POST` requests.

- **Auth:** Send `X-API-Key: <API_KEY>` header (or `api_key=<API_KEY>` in the `POST` body). Accepts either the wiki's `publishApiKey` or an active `llmKey` with the required write permissions (`create` to add pages/categories, `update` to modify existing pages/categories/status, `delete` to delete pages or form submissions). LLM keys default to read-only (`["read"]`) and enforce their configured category branch and permitted document types on writes as well as reads.
- **Create or update a document (`action=publish_doc`):**
  Required `POST` fields: `bookId` (category ID), `title`, `content` (or `content_base64`).
  Useful optional fields: `slug`, `type` (`markdown` | `html` | `form`), `overwrite=1` (to update an existing page), `status` (`published` | `draft` | `archived`), `description`.
- **List categories (`action=list_categories`):** Returns valid `bookId` values.
- **List chapters (`action=list_chapters`):** Returns existing chapters and slugs.

---

## 6. Error Handling & Key Scope

LLM keys in Standalone Qwiki default to **read-only** (`["read"]`) and may optionally grant `create`, `update`, and/or `delete` permissions. Keys may also be scoped to a specific **category branch** and specific **document types** (`markdown`, `html`, `pdf`, `gdoc`, `form`), and may have an **expiration date**.

| HTTP Status | Meaning | How to Respond |
| :--- | :--- | :--- |
| `401 Unauthorized` | Missing, invalid, or expired API key | Ask the user to verify their API key or generate/extend one in **LLM & API Keys**. |
| `403 Forbidden` | Key revoked, lacks required write permission (`create` / `update` / `delete`), or document is outside the key's authorized branch or permitted types | Tell the user the request was blocked by the key's permissions, scope, or revocation status. |
| `404 Not Found` | Slug does not exist or is not visible | Run `mode=search` or `mode=tree` to find the correct slug. |

---

## 7. Quick Setup in General LLM Apps

- **ChatGPT (Custom GPT Actions):** Import `{BASE_URL}/api/llm.php?mode=schema` in **Actions -> Import from URL**, set Authentication to **API Key (Bearer)** with the user's key, and attach this file to **Knowledge**.
- **Claude (Projects):** Add this file to **Project Knowledge** and provide the Wiki Base URL and API Key in the project instructions or chat.
- **Gemini (Gems):** Upload this file to the Gem's **Knowledge** (or paste into **Instructions**) and provide the Wiki Base URL and API Key when prompting.
