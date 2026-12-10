# Brand Compliance AI (MAM-DBS Platform)

> **VNU-IS Capstone Project 1 (INS3281 — Group 6)**  
> Enterprise WordPress CMS Marketing Asset Governance, Maker–Checker Workflow, and Multimodal AI Compliance Pre-Screening Platform.

**Live Production URL:** https://brand-compliance-ai-web-production.up.railway.app/

---

## Key Features

### 1. Campaign & Asset Version Governance
- Campaign management with attached Brand Guideline & Regulatory PDFs (`Northstar_Brand_Guidelines_2026.pdf`, `MAS_Financial_Advertising_Rules_SG.pdf`).
- Private artwork storage isolated **outside the web root** (`/var/www/data/bcai-private-artwork`), served only through authenticated PHP gateways with CSRF nonces and `no-store` headers.
- Immutable version tracking (`v1 → v2 → ...`) — rejected drafts are never overwritten.
- **Side-by-Side Version Comparison (`v(n-1)` vs `v(n)`)** with artwork previews, score deltas (`+100`), and Checker feedback history.

### 2. Google Gemini Multimodal AI Pre-Screening (Async + Fail-Safe)
- Live integration with **Google Gemini (`gemini-3.5-flash-lite`)** via REST (`includes/class-bcai-gemini-adapter.php`).
- Sends artwork + official campaign/reference PDFs as multimodal `inline_data` and enforces a strict JSON schema across 3 mandatory checks:
  1. **Foreign Logos**
  2. **Brand and Compliance Documents**
  3. **MAS Advertising Rules**
- **Prompt-Injection Defense:** Untrusted artwork metadata is isolated inside `<untrusted_asset_metadata>` tags with system-level rules treating embedded artwork instructions as untrusted data.
- **Non-Blocking Async Queue:** Jobs execute in the background via WP-Cron + AJAX poller (`includes/class-bcai-workflow-extensions.php`) with 3-attempt automatic retry on transient `429/5xx` errors.
- **Manual Review Fallback:** If AI scoring fails, authorized Checkers can record a documented manual review (mandatory confirmation checkbox + written justification) so campaigns never deadlock.

### 3. Strict Maker–Checker–Admin Segregation of Duties (RBAC)
- Three isolated roles (`ADMIN`, `maker`, `checker`) with automatic role-based workspace redirects and white-labeled UI (`includes/class-bcai-ui-polish.php`).
- Server-side enforcement prevents Makers from approving their own uploads and blocks Admin release without an independent Checker approval.
- Append-only individual check overrides with mandatory written justification.
- Private **Reference Library** (System Library for MAS regulations + Campaign Library for Brand Guidelines) stored outside the web root (`/var/www/data/bcai-private-references`).

### 4. Print Release Receipt, Protected Export & Immutable Audit Trail
- Admin print release generates a unique **Release ID (`REL-YYYYMMDD-XXXXXX`)** and cryptographic **SHA-256 integrity digest** of the locked artwork.
- Protected **Export Locked Release File** download endpoint (`admin-post.php?action=bcai_download_released_asset`) + `wp_mail()` Campaign Owner notification.
- Append-only **Audit Trail** recording uploads, submissions, AI scores, overrides, rejections, approvals, releases, and exports.

### 5. Technical SEO, Security Hardening & Performance (INS3281 Lecture 08)
- **Yoast SEO (`wordpress-seo`)** with XML Sitemap (`/sitemap_index.xml`), SEO Titles, Meta Descriptions, Open Graph, and Canonical URLs.
- **JSON-LD Schema** (`SoftwareApplication` + `Organization`) and semantic static Homepage (`includes/class-bcai-seo-security.php`).
- Smart `robots.txt` + `X-Robots-Tag: noindex, nofollow` protecting `/wp-admin/`, `/campaign-reference-documents/`, and private compliance endpoints.
- Built-in **Limit Login Attempts** (15-minute lockout after 5 failed attempts), disabled `XML-RPC`, HTTP Security Headers, Apache Gzip (`mod_deflate`), and Browser Caching (`mod_expires`).

---

## Repository Structure

```text
.
├── Dockerfile                          # Production WordPress (PHP 8.2 + Apache) + WP-CLI + Yoast SEO
├── railway.toml                        # Railway build & healthcheck configuration
├── entrypoint.sh                       # Idempotent boot, DB seed, Yoast SEO setup & 15s WP-Cron loop
├── wp-config.php                       # Railway MySQL + HTTPS proxy + env-based Gemini API config
├── htaccess                            # Apache security hardening, Gzip compression & Browser caching
├── plugins/brand-compliance-ai/        # Core custom WordPress plugin (9 InnoDB tables + modules)
│   ├── brand-compliance-ai.php
│   ├── includes/
│   │   ├── class-bcai-gemini-adapter.php
│   │   ├── class-bcai-workflow-extensions.php
│   │   ├── class-bcai-seo-security.php
│   │   ├── class-bcai-ui-polish.php
│   │   ├── class-bcai-reference-library.php
│   │   └── class-bcai-private-reference-storage.php
│   └── assets/
├── demo-assets/                        # Sample PDF guidelines & test PNG artworks (v1 FAIL, v2 PASS, Prompt Injection)
├── seed/                               # Initial database seed & sample media files
├── DEMO-GUIDE-FINAL.md                 # Step-by-step presentation & live demo script
└── .env.example                        # Required environment variables template (no secrets committed)
```

---

## Deployment on Railway

1. Create a Railway project with a **MySQL** service and a **Web** service linked to this repository.
2. Attach a persistent volume to the Web service mounted at `/var/www/data`.
3. Set the required environment variables (see `.env.example`):
   - `PORT=8080`
   - `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`, `MYSQLDATABASE`, `MYSQL_URL` (referenced from Railway MySQL)
   - `BCAI_GEMINI_API_KEY` (your Google Gemini API key)
   - `BCAI_GEMINI_MODEL=gemini-3.5-flash-lite`
4. Generate a public domain on port `8080` and deploy.

See [DEMO-GUIDE-FINAL.md](./DEMO-GUIDE-FINAL.md) for demo accounts and the full walkthrough script.
