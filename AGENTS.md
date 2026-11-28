# AGENTS.md — MusicLinkd

Instructions for any Codex session (chat, Codex, Cowork) working in this repo.

## Standing rule: ask before acting

Ask first. Do not substitute your own judgment for the user's about what's
worth doing next, and do not go investigate, build, or "improve" something
adjacent to what was asked without checking first — even if it seems useful,
even if it's arguably in scope, even mid-task.

This means, concretely:

- If the user points at a specific file, screen, or URL and says look at it
  or fix it, look at THAT — don't pivot to a different file, a deeper
  investigation, or a new deliverable because it seemed more informative.
- Before running exploratory commands (shell, JS-in-page, network probes)
  that go beyond directly answering what was asked, say what you're about to
  do and why in one line, or ask.
- Before editing, committing, or building anything not explicitly requested
  in the current message, ask.
- If the task turns out to be broader or different from what the user's
  wording literally said, stop and confirm the real target before proceeding
  — don't guess and run with it.
- When genuinely unsure whether an action is in scope, treat that
  uncertainty as the answer: ask.

This rule exists because on 2026-08-16 the user asked to look at a specific
mobile UI render in `webapp`'s `index.html` and instead got a detour into
unrelated CSS-cascade/JS-console forensics across multiple pages — real
investigative work, but not what was asked, and not confirmed first. The
user's own words: "add a governance rule - ask for everything." Read that
literally, not as a one-off complaint.

## Standing rule: docs and skills update in parallel with code

Whenever a change is made to structure, tooling, or behavior in this repo,
update the relevant documentation and skills **in the same session**, not as
a follow-up. This includes:

- This file (`AGENTS.md`)
- `README.md` (repo map, public addresses, backend summary)
- `frontend/guide/INDEX.md` and `gestalt-library.md` (guide/library manifest)
- Any skill files under `frontend/guide/skills/` that describe affected workflows
- Build scripts' own inline comments, if their behavior changes

Do not let documentation drift from reality. `README.md` was found stale on
2026-08-14 — it described a repo structure (`app/`, `website/`, `styleguide/`,
`brand/` at root) that does not exist; the real structure is `frontend/website`,
`frontend/guide`, `webapp/`. That drift is the reason this rule exists. Verify
claims against the actual filesystem before writing them into any doc — don't
propagate what a previous doc says without checking.

## Known-accurate facts as of 2026-08-14

- **Hosting:** single Firebase Hosting site (`musiclinkd-7ae30`). No Vercel
  anywhere in this stack. `musiclinkd.com` and `admin.musiclinkd.com` serve
  **identical** deployed content (Firebase Hosting can't route by hostname
  within one site) — admin's real pages live at paths like `/dashboard`,
  `/login`, not at the admin domain's root. See `infrastructure/firebase-hosting.md`.
- **Build:** `admin/` (Next.js, `output: "export"`) + `website/` are merged
  into a build-only `dist/` via `./scripts/build-hosting.sh`. `dist/` is
  gitignored, never edited directly.
- **`frontend/guide/`:** contains the original `styleguide.html` (old, has
  known issues — duplicate token systems, unenforced emoji-vs-icon rule,
  duplicated sections — not yet remediated) plus a newer, separate Gestalt
  installation:
  - `gestalt/` — full vendored clone of `pinterest/gestalt` (Apache-2.0,
    v177.0.13, verified current against upstream on 2026-08-14).
  - `musiclinkd-system/` — a live, interactive React app (real Gestalt
    components/tokens/icons, not a mockup) rendered under MusicLinkd's own
    title. **This is not yet MusicLinkd's actual brand system** — it shows
    Gestalt's raw Pinterest tokens as-is. Building MusicLinkd's own brand
    layer (colors, type, spacing decisions) on top of this is future work,
    explicitly deferred until the Gestalt compile was confirmed complete.
  - `gestalt-library.md` / `INDEX.md` — manifest of what's vendored and why.
  - `admin/package.json` has `gestalt` installed; `webapp/` and
    `frontend/website/` do not (no React runtime — Gestalt can't install
    there as-is; tokens/icons would need to be ported to static CSS/SVG).
- **`musiclinkd-system` has no dark mode** — removed 2026-08-14 per explicit
  instruction. Don't re-add a theme toggle without being asked.
- **Deployment status:** none of the Gestalt/`musiclinkd-system` work has
  been deployed. `dist/guide/` still only contains the old styleguide.
  Getting it live requires the real build (`npm run build` in
  `musiclinkd-system/`, then `./scripts/build-hosting.sh` +
  `firebase deploy`) — run from an actual terminal, which no chat-based
  Codex session in this project has access to (file read/write only).
- **WordPress Block Theme (2026-11-22):** The root repository now includes a
  standard Full Site Editing (FSE) block theme (`style.css`, `theme.json`,
  `index.php`, `templates/`, `parts/`, `patterns/`) mapped for Hostinger
  WordPress deployment (`musiclinkd.com`). Allows tenant visual editing via
  the WordPress Site Editor with canonical tokens. Includes the imported
  production design system (`assets/css/musiclinkd.css`, `main.css`, `tokens.css`),
  interactions (`assets/js/main.js` with GSAP & ScrollTrigger), complete 17-section
  landing pattern (`patterns/landing.php`), native nav header and footer parts,
  and branded 404 template.
- **WordPress CMS, Help Centre & Legal System (2026-11-22):** All 11 CMS and
  Help Centre guides from the mobile app repository have been mapped and imported
  with full design system fidelity into WordPress:
  - Help Centre Hub (`/help/`) with searchable category pills and direct support CTA.
  - 7 Deep Guides (`/profile-that-gets-booked/`, `/pricing-your-first-service/`,
    `/how-verification-works/`, `/booking-policies-explained/`, `/review-policy/`,
    `/community-guidelines/`, `/whats-new/`).
  - Ecosystem & Commercial Pages (`/about/`, `/pricing/`, `/cookies/`).
  - Legal Sync: `/privacy/` and `/terms/` updated with "Short Version" executive
    summary boxes and creator ownership guarantee ("Your work stays yours").
  - Mobile UX polish in `assets/css/enhance.css` (zero horizontal overflow,
    scaled orbit displays, touch-friendly navigation drawer, and micro-feeds).
- **Gutenberg Blocks, Media Gallery & Site Identity (2026-11-22):**
  - Converted all 13 pages from raw HTML chunks into native Gutenberg block markup
    (`<!-- wp:group -->`, `<!-- wp:heading -->`, `<!-- wp:paragraph -->`, `<!-- wp:list -->`,
    `<!-- wp:buttons -->`, `<!-- wp:columns -->`), enabling native visual drag-and-drop
    editing in WordPress Admin (`/wp-admin/post.php`).
  - 55 Media Library assets imported into WordPress (`wp_posts` attachments), including
    official vector brand assets (`assets/img/brand/`) and editorial/speaker portraits
    (`assets/img/gallery/`).
  - Set `site_icon` (Favicon mark, ID 37) and `custom_logo` (White lockup, ID 36) in WordPress.
  - Added SVG upload support and full Gutenberg Block Editor visual stylesheet parity
    via `add_theme_support('editor-styles')` and `enqueue_block_editor_assets` in `functions.php`.
- **FluentCRM & FluentSMTP Email Architecture (2026-11-22):**
  - Native FluentCRM block-based email template (`fc_template`, ID 106) configured with clean editorial styling (centered brand header, Inter typography, callout pro-tips, pink pill CTA, and canonical unsubscribe footer).
  - Responsive cross-client HTML email signature created in `templates/email/signature.html` for user-generated correspondence via FluentSMTP (`contact@musiclinkd.com`), styled with ultra-minimal Linear/Stripe typographic hierarchy (no emojis, subtle monochrome vector mark, clean single-line contact, and subtle social glyphs without link clutter).
  - Streamlined `templates/page.html` to eliminate duplicate generic post titles and synced all ecosystem links in `parts/footer.html`.
- **Ecosystem Plugin Synchronization & Form Design Parity (2026-11-22):**
  - FluentCRM initialized with official company profile (`MusicLinkd`), sender (`MusicLinkd Creator Desk <contact@musiclinkd.com>`), logo asset, and address.
  - Fluent Forms synchronized with branded Creator Application (Form ID 1) and Early Access Newsletter (Form ID 2) with full validation rules (required names/emails, URL validation, discipline dropdowns, empty-submission rejection), customized success confirmations, and inline error styling with fallbacks. Direct database lead capture enabled.
  - Native Fluent Forms CSS styling injected into `assets/css/enhance.css` with canonical `#FF005C` pill buttons, rounded inputs, and focus rings.
  - Rank Math SEO populated with canonical organization metadata, title separator (`·`), and social card defaults.
  - PWA for WP configured with brand tokens (`#FF005C` theme, `#0F0F14` background, vector favicon mark).
- **Headless WordPress REST API Bridge for App Ecosystem (2026-11-22):**
  - Connected `app.musiclinkd.com` (`musiclinkd-app` / `wugweb-git/musiclinkd-9e6ca875`, `src/lib/help.functions.ts`) to fetch live published pages and guides from `https://musiclinkd.com/wp-json/wp/v2/pages`.
  - Content parsing converts Gutenberg block markup into native app `ContentBlock[]` format, strictly inheriting the mobile app's native typography (`Inter`), colors (`--ink`, `--text-muted-foreground`), and card tokens (`--radius-lg`), preventing style clashes.
  - Built-in zero-downtime fallback to Supabase `cms_pages` table if network is offline.
- **Repository Consolidation & Cleanup (2026-11-22):**
  - Archived `toggleModule` schema and specs to `docs/06-Architecture/module-toggles.md`.
  - Consolidated documentation: moved `guide/docs/*` to `docs/handoff/`, moved `infrastructure/*.md` to `docs/06-Architecture/`.
  - Pruned obsolete empty folders (`backend/`, `guide/`, `infrastructure/`, `dist/`).
  - Added scratch outputs (`Claude outputs/`) to `.gitignore`.
- **Scheduled GitHub Action Workers & Ingest System (2026-11-22):**
  - Created WordPress service account `ingest` (User ID 2, administrator) with dedicated application password (`GitHub Worker Sync`) for automated REST API access and CMS ingestion.
  - Built `scripts/worker_content_sync.py` to audit, verify, and log live REST page responses across 14 canonical slugs, writing health telemetry to `docs/logs/sync-health.json`.
  - Configured GitHub Actions scheduled workflows:
    - `.github/workflows/content-sync-worker.yml` (runs every 6 hours to check health, audit Gutenberg blocks, and log sync status).
    - `.github/workflows/design-token-parity-worker.yml` (runs daily to verify JSON schema of `tokens.json` and theme token integrity).
- **Home Page Layout, Header Logo & Navigation Remediation (2026-11-22):**
  - Resolved empty white spaces and invisible headings on `musiclinkd.com`: reconciled `theme.json` to canonical light design system tokens (`#FCFCFD` background, `#141414` foreground/headings, `#FF005C` brand pink, `#FFFFFF` surfaces), eliminating dark mode theme tokens that rendered headings `#FFFFFF` on `#FCFCFD`.
  - Replaced inaccurate placeholder inline equalizer bars in `parts/header.html` and `parts/footer.html` with official MusicLinkd vector waveform mark and canonical `MusicLink<em style="color:#FF005C;font-style:normal">d</em>` branding.
  - Streamlined primary navigation from 10 cluttered anchor items down to 7 canonical destinations (`Platform`, `Features`, `Screens`, `Pricing`, `About`, `Help`, `Contact`) with desktop CTAs (`Log In`, `Join Early Access`) and verified external social targets.
  - Eliminated CSS conflict by dropping redundant `unified.css` enqueue from `functions.php` and dequeued unused Profile Builder plugin stylesheets (`wppb_stylesheet`, `wppb_block_themes_front_end_stylesheet`).
  - Added full-bleed `.entry-content` container reset, heading color safeguards, and `.pin-spacer` background matching with GSAP `ScrollTrigger.refresh()` on window load in `assets/js/main.js`.
- **Mobile UX & Responsive Polish (2026-11-22):**
  - Added fixed header clearance for all subpages (`calc(var(--nav-h) + 32px)` on desktop, `calc(64px + 24px)` on mobile) to eliminate title overlap under fixed navbar.
  - Aligned mobile drawer breakpoint to `@media (max-width: 900px)` with `overscroll-behavior: contain` and background body scroll lock (`body.nav-open`) to prevent background scroll chaining during navigation.
  - Enforced `16px` font size on all text/email/url inputs on mobile viewports to prevent iOS Safari auto-zooming.
  - Upgraded footer social touch targets to 44x44px circular pills meeting WCAG 2.5.5 touch target guidelines.
- **Database Mapping Strategy & Pending Backlog (2026-11-22):**
  - Created `docs/pending-issues.md` outlining pending engineering tasks and database architecture.
  - Established architectural principle: "Supabase as Operational Buffer, WordPress as CMS/CRM". Supabase PostgreSQL handles OLTP transactions (Auth, Bookings, Messaging, Collabs, Marketplace) without synchronous cross-database MySQL coupling; WordPress handles Headless CMS (`/wp-json/wp/v2/pages`), marketing forms (Fluent Forms), and CRM subscribers (FluentCRM) asynchronously via REST and scheduled GitHub Action workers (`scripts/worker_content_sync.py`).
- **App Ecosystem Hardening, Production Deployment & Infrastructure Audit (2026-11-23 / 2026-11-24):**
  - **Live Deployments Verified:**
    - `https://app.musiclinkd.com`: Live on Cloudflare Edge / Nitro / Lovable runtime (`musiclinkd-app`, remote: `wugweb-git/musiclinkd-9e6ca875`). Serves React 19 + TanStack Start SSR with responsive layout and Inter fonts (`HTTP/2 200 OK`).
    - `https://musiclinkd.com`: Live on Hostinger LiteSpeed + hCDN (WordPress FSE theme, `HTTP/2 200 OK`).
    - Headless CMS sync verified via `scripts/worker_content_sync.py`: all 14 canonical slugs returning 200 OK with Gutenberg block content (`docs/logs/sync-health.json`).
  - **Dynamic Identity QR Resolver (`/identity/q/$code`):**
    - Replaced static/hardcoded demo wireframe in `src/routes/identity.q.$code.tsx` with live database resolver `resolveDestination()` in `src/lib/qr.functions.ts`.
    - Resolves profiles by username and bookables by slug directly against Supabase with active/private/deactivated states, offline detection, and graceful fallback to demo codes (`ananya`, `octave-labs`) for test/Storybook resilience.
  - **PWA & Manifest Token Alignment:**
    - Synchronized `public/manifest.webmanifest` (`background_color`, `theme_color`) and `src/routes/__root.tsx` (`<meta name="theme-color">`) to the canonical `#F3F1EC` warm ground (from stale `#ECECF1` / `#F5F5F5`).
  - **Raw `<button>` Migration (Batch 2 Complete):**
    - Migrated bare buttons across `services.$id.index.tsx`, `marketplace/seller.$id.tsx`, `booking.$id.details.tsx`, `conversation.$id.tsx`, and `notifications.settings.tsx` to `<Btn>` / `<IconBtn>`.
    - Cumulative quality gates pass: 0 ESLint errors/warnings, 0 TypeScript errors, 0 design token drift (`check-token-drift.ts`), and clean client/SSR build.
  - **100% Database-Backed Server Function Verification:**
    - Verified all 44 server function modules in `src/lib/*.functions.ts`: 100% connected to live Supabase PostgreSQL tables; zero fake/mock stubs.
    - Spotify integration verified (OAuth callback + `spotify_connections` table + `SpotifyRow` UI); pending production client credentials.
    - Calendar integration verified (native Capacitor device calendar + universal `webcal://` `.ics` subscriptions).
    - Google Business sync + India Post directory (`api.postalpincode.in`) verified.
    - Payments confirmed deferred as an intentional peer-to-peer agreement model (no in-app payment gateway).
  - **Git Branch Cleanup & Non-Blocking Issue Parking:**
    - Pruned 79 merged local branches in `musiclinkd-app` (`musiclinkd-9e6ca875`).
    - Verified `p1/bookables` & `p1/facility-to-amenity` are fully contained within `main`.
    - Verified `feat/discover-businesses-feed` is obsolete and superseded by main navigation architecture.
    - Postponed non-blocking `collab_owner_guard` (Issue `SEC-COL-001`, branch `fix/collab-owner-guard`, migration `20261015120000_collab_owner_guard.sql`) into structured log `docs/logs/postponed-issues.json` until Lovable Cloud runs the database migration.
  - **Authenticated WordPress Ingestion Service Account & Visual WP-Admin Dashboard:**
    - Configured GitHub Secrets `WP_INGEST_USER` (`ingest`) and `WP_INGEST_PASS` (Application Password for "MusicLinkd Ingestion Engine", User ID 2).
    - Verified full REST API CRUD authorization (`GET, POST, PUT, PATCH, DELETE`) against `https://musiclinkd.com/wp-json/wp/v2/users/me`.
    - Automated worker (`content-sync-worker.yml` run 45431946729) verified with 100% success across all 14 canonical slugs authenticated as `ingest`.
    - Created `inc/engine-dashboard.php` registering:
      - REST endpoint `/wp-json/musiclinkd/v1/sync-health` to store worker telemetry in `wp_options`.
      - Native WordPress Dashboard Widget on `/wp-admin/index.php` ("⚡ MusicLinkd Engine & Ingestion Health").
      - Dedicated visual Admin Menu Page at `/wp-admin/admin.php?page=musiclinkd-engine` ("Engine Health") with real-time status pills, latency, and Gutenberg block edit links.
    - Updated `scripts/worker_content_sync.py` to push telemetry directly to the WordPress REST endpoint during scheduled runs.
  - **Ecosystem Brand Token Unification (`#EA4C89`):**
    - Aligned WordPress theme, tokens, and templates to `musiclinkd-app`'s canonical brand token `#EA4C89` (retiring marketing divergence `#FF005C`).
    - Synchronized `theme.json`, `assets/css/tokens.css`, `assets/css/enhance.css`, `parts/header.html`, `parts/footer.html`, `inc/engine-dashboard.php`, and email templates.
    - Standardized logo lockup: `#EA4C89` container with white vector waveform and canonical `MusicLink<em style="color:#EA4C89;font-style:normal">d</em>` wordmark.
  - **App-First Ingestion & Automated Parity Enforcement:**
    - Established strict rule: `musiclinkd` picks from `musiclinkd-app` as the single design system source of truth.
    - Created `scripts/sync_tokens_from_app.py` to extract tokens (`#ea4c89`, `#0d0d0d`, `#f3f1ec`, `#f5f5f5`, radius scale) from `musiclinkd-app/src/styles.css` (or remote repository) and map them into WordPress `tokens.css`, `theme.json`, and patterns.
    - Updated `scripts/worker_content_sync.py` to audit live WordPress pages against app token parity (`#EA4C89`), ContentBlock structure, and perform active REST auto-remediation for drifted pages.
    - Updated `.github/workflows/content-sync-worker.yml` and `design-token-parity-worker.yml` to automatically run token ingestion, commit theme updates, and reject any stale tokens (`#FF005C`).
    - Added Fluent Forms automatic token migration in `inc/engine-dashboard.php`.
  - **App Profile Directory, SCF (Secure Custom Fields) & Taxonomy Bridge (2026-11-24):**
    - Aligned entity model strictly to `musiclinkd-app`: Registered `profile` Custom Post Type (`/wp-json/wp/v2/profiles`).
    - Two canonical User Flows: `talent_user` (Talent: individual creatives, musicians, singers, producers) vs `business_user` (Businesses: studios, venues, booking agencies, labels).
    - Registered taxonomies: `user_flow`, `person_type` (37 taxonomy options matching app master data), `genre`, `city`, and `instrument`.
    - Registered SCF (Secure Custom Fields) group definitions (`group_profile_details`).
    - Registered authenticated batch ingestion endpoint `POST /wp-json/musiclinkd/v1/ingest-profiles`.
    - Created `scripts/sync_profiles_from_app.py` pulling all 149 profiles from Supabase and populating the WordPress Profile directory and FluentCRM.
  - **Architectural Law — Supabase as Buffer, WordPress as Canonical Home (2026-11-24):**
    - Established core rule: Supabase acts as the live operational buffer for `musiclinkd-app` (low-latency mobile transactions, JWT auth, and realtime events).
    - In the end, all data lands canonically in WordPress (`musiclinkd.com`): customer directory records (`profile` CPT + SCF), published CMS pages (`wp_posts`), and CRM marketing (`FluentCRM`).
    - Pinned administrative notice on `/wp-admin/edit.php?post_type=profile` to enforce clear distinction between customer app profiles and WordPress staff/administrator accounts.
  - **Information Architecture Remediation & Dedicated Page Splitting (2026-11-25):**
    - Streamlined monolithic 17-section home page in `patterns/landing.php` down to a high-converting 6-section core: Hero, Problem & 3 Pillars, Personas, Product Screens Showcase, Creator Rights Guarantee & Trust, and Final Waitlist CTA.
    - Created 4 dedicated Gutenberg pages via REST API with canonical `#EA4C89` token parity:
      - `/features/` (ID 396): Complete breakdown of all 6 platform modules, stems player, QR identity, and studio desk.
      - `/how-it-works/` (ID 397): Step-by-step interactive workflows for Talent, Studios, and Clients.
      - `/faq/` (ID 398): Categorized FAQ covering accounts, verification, bookings, escrow, and payments.
      - `/safety/` (ID 399): Trust, safety, double-blind reviews, and the "Your Work Stays Yours" creator guarantee.
    - Modernized `parts/header.html` and `parts/footer.html` to eliminate anchor hash jumping (`/#problem`, `/#modules`, `/#journeys`) and link to clean, indexable dedicated page routes.
    - Expanded scheduled content sync worker (`scripts/worker_content_sync.py`) from 14 to 18 canonical slugs. All 18 verified 100% 200 OK with Gutenberg block structure and `#EA4C89` token parity (`docs/logs/sync-health.json`).
    - Updated `inc/engine-dashboard.php` metrics to monitor all 18 canonical pages.
  - **FluentCRM Creator Profiling & Public Profile Architecture (2026-11-25):**
    - Established strict profile routing: Public creator profiles live solely on the web app at `https://app.musiclinkd.com/@username` (routed via TanStack Start `$handle.tsx`). Deleted deprecated WordPress single profile templates (`templates/single-profile.html`) and archive template (`templates/archive-profile.html`). Set `'public' => false` on `profile` CPT and added a 301 redirect from `/profiles/{username}` to `https://app.musiclinkd.com/@{username}`.
    - Vanilla FluentCRM Configuration (No Overrides):
      - Zero overrides to FluentCRM core: removed all DOM replacement scripts, gettext label filters, and custom widget hooks so FluentCRM operates 100% stock and native.
      - Native Custom Contact Fields (`CustomContactField::saveGlobalFields`) registered in `/settings/custom_contact_fields` and displayed in contact details:
        - Primary App & QR: `Profile URL` (`https://app.musiclinkd.com/@username`), `QR` (`https://app.musiclinkd.com/identity/q/username`).
        - Profile, Rates & Location: Headline / Bio, Session Rate (INR), Booking Availability, Community Rating, Disciplines, Genres, City, Spotify, Instagram.
    - Synchronized all 139 creators in FluentCRM (`wp_fc_subscribers` & `wp_fc_subscriber_meta`) with complete native custom values. Exported `fluentcrm_contacts_import.csv`.
  - **Full Ecosystem SEO, Rank Math, Google Site Kit & GA4 Architecture (2026-11-26):**
    - Built and enqueued `inc/class-musiclinkd-seo-analytics.php` with 100% PHP syntax parity.
    - Rank Math Filters: Injected canonical titles, meta descriptions, canonical URLs, and `MusicOrganization` JSON-LD schema into Rank Math's `@graph` across all 18 canonical pages.
    - Focus Keyphrases: Mapped focused keyphrases (`music talent network India`, `hire session musicians India`, `music collaboration tools India`, etc.) and focused keyword tags.
    - Google Site Kit: Wired `googlesitekit_gtag_opt` filter linking `musiclinkd.com` and `app.musiclinkd.com` for cross-domain visitor attribution.
    - GTM & GA4 Telemetry: Rendered dataLayer events in `wp_footer` tracking `app_handoff` clicks, CTA conversions, Fluent Forms submissions, and social profile outbound clicks.
    - AI Search Discovery: Dynamically serving `https://musiclinkd.com/llms.txt` and `https://app.musiclinkd.com/llms.txt` for LLM crawler discovery with `<link rel="alternate" type="text/plain" href="/llms.txt">`.
    - Synced enriched portfolio, services, and studio equipment schemas across Supabase, WordPress post meta, and FluentCRM contacts.
  - **Privacy Policy Canonicalization & Account/Data Deletion Architecture (2026-11-26):**
    - Canonical Privacy Policy URL established at `https://musiclinkd.com/privacy/` (pre-rendered WordPress legal page with DPDP/GDPR disclosures, Rank Math schema, and organization metadata for Google Play Console submission). Added fallback redirect route at `app.musiclinkd.com/privacy` (and `/terms`) pointing directly to `/legal/privacy` to guarantee zero 404s across subdomains.
    - Added direct "Delete account" and "Delete specific data" options under Settings > Privacy & security in `musiclinkd-app`.
    - Enhanced `/settings/delete-account` with dual persona awareness (`useRequireBusiness`): dynamically displaying distinct deletion consequences for Talent users (artist profile, tracks/stems, creative services) and Business users (studio profile, rooms, equipment catalog, amenities, and business media).
    - Verified Android Capacitor 8 build and signed release bundle (`app-release.aab`, 6.2MB) with official production upload key (`musiclinkd-upload.jks`).
  - **Comprehensive Multi-Repo SEO & Focus Keyphrase Enrichment (2026-11-26):**
    - Expanded `inc/class-musiclinkd-seo-analytics.php` route catalog to cover all 19 canonical routes including all 7 Help Centre deep guides (`profile-that-gets-booked`, `pricing-your-first-service`, `how-verification-works`, `booking-policies-explained`, `review-policy`, `community-guidelines`, `whats-new`).
    - Added double-buffered `<meta name="focus-keyphrase">`, OpenGraph, Twitter card, and geographic metadata tags (`geo.region: IN`) in `wp_head`.
    - Enriched all core routes across `musiclinkd-app` (`__root.tsx`, `discover`, `search`, `marketplace`, `services`, `bands`, `opportunities`, `home`, `portfolio`, `identity.q.$code`, `welcome`, `delete-account`, `help`, and `publicProfileHead` for creator handles) with specific focus keyphrases, long-tail keywords, canonical URLs, and OpenGraph metadata.
  - **Dual Ecosystem Sitemap Architecture (2026-11-26):**
    - Unified sitemaps across both properties (`musiclinkd.com` and `app.musiclinkd.com`):
      - **WordPress (`musiclinkd`):** Filtered Rank Math sitemap index (`rank_math/sitemap/index`) to inject `/app-sitemap.xml`, `/ecosystem-sitemap.xml`, and `https://app.musiclinkd.com/sitemap.xml`. Serving virtual XML routes `/app-sitemap.xml` (all web app routes + published `@username` creator profile handles + `/identity/q/:code` passes) and `/ecosystem-sitemap.xml` (single unified map of both website and app). Updated `robots_txt` declaring all ecosystem sitemaps.
      - **Web App (`musiclinkd-app`):** Built `src/lib/seo-feed.server.ts` and wired edge routing in `src/server.ts` so `/sitemap.xml`, `/robots.txt`, and `/llms.txt` deliver fast `HTTP 200 OK` responses at the Cloudflare edge mapping all web app and canonical website URLs. Kept `public/sitemap.xml`, `public/robots.txt`, and `public/llms.txt` in 100% sync.
  - **Ecosystem Plugin Hygiene & Zero-Commission Marketplace Configuration (2026-11-28):**
    - **Plugin Hygiene & CPT Consolidation:** Deactivated and purged redundant legacy plugins on Hostinger (`simple-cpt`, `custom-post-type-ui`, `ultimate-member`, `profile-builder`, `members`). Verified that `profile` CPT remains 100% stable via native theme registration (`inc/cpt-profiles.php`) + Secure Custom Fields (SCF).
    - **WooCommerce Base Setup:** Configured currency `INR` (₹), Maharashtra (IN:MH), 0 price decimals, guest checkout enabled, and disabled physical shipping methods. Seeded 4 canonical product categories matching the app: `Gear Rentals` (ID 271), `Gear Sales` (ID 272), `Studio Rooms & Spaces` (ID 273), and `Creative Audio Services` (ID 274).
    - **Dokan Multi-Vendor Configuration (0% Platform Fee):** Enforced canonical peer-to-peer agreement model via Dokan Settings API (`SettingsRepository` & legacy options): `commission_type` set to `fixed` with `admin_percentage` = `0` and `additional_fee` = `0` (100% vendor earnings, ₹0 platform cut). Configured vendor store URL slug to `/studio/`, enabled vendor registration, automated selling activation for new vendors, enabled one-page product creation, and restricted vendors from wp-admin.
    - **WPS Bookings Configuration (`mwb-bookings-for-woocommerce`):** Enabled booking functionality, enforced booking availability window (09:00 to 23:00 IST), set first day of week to Monday, disabled book-now on unselected dates, enabled totals and included service displays, and disabled auto-complete on processing orders so all bookings require creator/studio owner confirmation.
    - **Zero In-App Payments Strictly Enforced:** All payment gateways in WooCommerce (`cod`, `bacs`, `cheque`, `wps_paypal`) are strictly disabled (0 enabled payment methods). No payment checkout or gateway flow is active on `musiclinkd.com`. Listings and bookings operate purely as an inquiry / direct connection model where users connect directly to negotiate and settle peer-to-peer externally without any money handled on the platform.
    - **Business Profile Schema & Google Maps Synchronization:** Integrated the full `profile_business` schema from Supabase into WordPress and FluentCRM. Registered REST post meta and SCF fields (`maps_url`, `business_address`, `operating_hours`, `capacity`, `founded_year`, `legal_name`, `amenities`, `equipment_list`, `venue_features`, `policies`). Enriched `scripts/sync_profiles_from_app.py` to ingest 45 studio/venue records, populating verified Google Maps search/place URLs, studio address blocks, and operating hours across 140 live profile posts and corresponding FluentCRM contact records.
    - **Vercel Production Deployment Verification (`musiclinkd-app`):** Verified full Nitro build compatibility targeting Vercel (`NITRO_PRESET=vercel`). Both client assets and serverless SSR functions build cleanly to `.vercel/output` (Build Output API v3) with zero Lovable badge injection or dev script overhead. Added `.vercel/` to `.gitignore` and pushed to `origin/main` (`1f92fb2`).
    - **WooCommerce Catalog Bridge & Real-Time Webhook Engine:** Built `inc/wc-realtime-catalog-bridge.php` and `scripts/sync_catalog_to_woocommerce.py`. Ingested the complete Supabase catalog into WooCommerce products: 244 Creative Audio Services (Cat ID 274), 22 Bookable Studio Facilities (Cat ID 273 with WPS Bookings enabled), and 20 Gear Listings (Cat ID 271). Registered real-time webhook endpoint `POST /wp-json/musiclinkd/v1/webhook` allowing Supabase database webhooks (`booking_requests`, `profile_services`, `bookables`) to trigger real-time WooCommerce order and listing updates on Hostinger. Created comprehensive database schema mapping artifact `musiclinkd_database_schema_and_realtime_mapping.md`.
    - **Multi-Channel Notification Dispatcher Engine (Live Bookings & Service/Room Updates):**
      - Built and deployed `musiclinkd_dispatch_booking_notifications()` and `musiclinkd_dispatch_notification()` in `inc/wc-realtime-catalog-bridge.php`.
      - **Channel 1 — In-App (Supabase):** Automatically writes to `public.notifications` table (`booking_requested`, `booking_answered`, `enquiry_received`, `review_request`), updating the in-app bell notification counter. In addition, Supabase native trigger `notify_booking` runs on PostgreSQL `booking_requests` table.
      - **Channel 2 — Transactional HTML Email (FluentSMTP/wp_mail):** Dispatches responsive branded emails formatted with `#EA4C89` token hierarchy, clean typography, session/facility metadata boxes, CTA buttons (`https://app.musiclinkd.com/bookings` or `/marketplace`), and the canonical plain-text signature from `templates/email/signature.html`.
      - **Channel 3 — CRM Customer Timeline Note (FluentCRM):** Directly resolves contact via `supabase_uuid` in `wp_fc_subscriber_meta` and logs a structured timeline note into `wp_fc_subscriber_notes` on the contact card in WordPress Admin.
      - **Verified Flows:** Tested with live REST payloads for both `profile_services` updates and `booking_requests` (verified pending order creation, studio owner alerts, client confirmations, and CRM timeline logging).
    - **Dokan Multi-Vendor Account Provisioning (45 Studio Businesses):**
      - Built and executed `scripts/provision_dokan_vendors.php` on Hostinger.
      - Provisioned 45 dedicated WordPress vendor accounts (role: `seller`) for all studio businesses, with store names, slugs, verified addresses, and Google Maps locations mapped to Dokan.
      - Configured 0% platform commission (`dokan_admin_percentage: 0`, `dokan_admin_percentage_type: fixed`, `dokan_admin_additional_fee: 0`) and enabled vendor publishing.
      - Reassigned product authorship across WooCommerce so all 22 bookable studio rooms and 84 studio creative services are owned directly by their respective studio vendor user ID.
      - Generated live front-end vendor store portals at `https://musiclinkd.com/studio/{username}/` (HTTP 200 OK) and updated `_dokan_vendor_id` and `dokan_store_url` across profile CPTs and FluentCRM contact meta.
    - **Scheduled GitHub Actions Catalog Sync:**
      - Added `scripts/sync_catalog_to_woocommerce.py` into `.github/workflows/content-sync-worker.yml`.
      - Automatically reconciles all creative services, studio facilities, and gear listings into WooCommerce and Dokan every 6 hours alongside CMS page and profile sync.
    - **Comprehensive Schema Mapping & Sync (Services, Portfolio, Collabs, Bands & Reviews):**
      - Expanded `scripts/sync_profiles_from_app.py` to query, group, and attach relational data from Supabase:
        - `profile_services` (244 services with deliverables, turnaround, rates, and pricing models).
        - `portfolio_items` (249 works with tracks, covers, roles, release years, and kinds).
        - `collabs` & `collab_members` (4 collabs, 13 members with roles, instruments, and project slugs).
        - `bands` & `band_members` (4 bands, 13 members).
        - `reviews` (42 double-blind peer reviews with ratings, author names, project context, and quotes).
      - Updated `inc/cpt-profiles.php`:
        - Registered 4 new SCF fields in `group_profile_details`: `portfolio_summary`, `services_summary`, `collaborations_summary`, `reviews_summary`.
        - Structured JSON postmeta persisted: `profile_portfolio`, `profile_services`, `profile_collabs`, `profile_bands`, `profile_reviews`.
        - Native Gutenberg block generation for all 4 relations: renders responsive cards in `/wp-admin/post.php` for Creative Services, Portfolio Works & Tracks, Active Collaborations & Bands, and Verified Peer Reviews.
        - Synchronized FluentCRM native custom contact fields: registered `collaborations_summary` and `reviews_summary`, populating them across all 140 creator contacts in `wp_fc_subscriber_meta`.
    - **Studio Amenities & Booking Terms Architecture (2026-11-28):**
      - **Amenities Taxonomy & SCF Mapping:** Registered `amenity` taxonomy on `profile`, `product`, and `aw_listing`. Ingested 33 studio & facility amenities (Dolby Atmos, Vocal Booth, Live Room, 24x7 Access, Valet Parking, Rehearsal Room, AC, Fiber Internet, etc.) from Supabase `taxonomy_options` and mapped them across studio profiles and WooCommerce bookable room products.
      - **Booking Policies & Session Terms:** Mapped cancellation policies, advance notice hours, and minimum session hours from `bookables`, `profile_business`, and `profile_services` into postmeta (`cancellation_policy`, `notice_hours`, `min_session_hours`, `booking_policies`). Generated Gutenberg cards in profile `post_content` for *🎙️ Studio Amenities & Gear Specs* and *📅 Booking Policies & Session Terms*.
      - **FluentCRM Contact Fields:** Registered `amenities_summary` and `booking_policies` in `CustomContactField`, enriching all 140 creator contacts in `wp_fc_subscriber_meta`.
    - **DirectoryWeb (`aw_listing`) & Lease/Rental Taxonomy Integration (2026-11-28):**
      - **DirectoryWeb Integration (`aw_listing`):** Synchronized all 140 verified creator profiles and 45 studio businesses into DirectoryWeb's native `aw_listing` post type (`scripts/sync_directoryweb_listings.php`), making `https://musiclinkd.com/directory/` live with rich cards, verified badges (`aw_verified: 1`), Google Maps links, and category filters.
      - **Cross-Post-Type Taxonomies:** Bound `user_flow`, `person_type`, `genre`, `city`, `instrument`, `amenity`, `equipment_category`, and `listing_type` across `profile`, `product`, and `aw_listing` via `register_taxonomy_for_object_type`.
      - **Lease & Rental Taxonomies (`listing_type`):** Created hierarchical taxonomy `listing_type` with canonical terms for Rentals (`Hourly Studio Rental`, `Daily Studio Rental`, `Gear & Backline Rental`, `Weekly Rental`, `Rehearsal Jam Room Rental`), Leases (`Monthly Studio Lease`, `Commercial Studio Lockout Lease`, `Equipment & Console Lease`, `Beat & Stem License Lease`), Services (`Creative Audio Service`), and Sales (`Direct Gear Sale`).
      - **WooCommerce Categories for Leases & Rentals:** Created WooCommerce product categories: `Studio Leases` (ID 294), `Gear Leases` (ID 295), and `Beat & Music Licensing Leases` (ID 296) alongside `Studio Rooms & Spaces` (ID 273), `Gear Rentals` (ID 271), `Creative Audio Services` (ID 274), and `Gear Sales` (ID 272).
      - **DirectoryWeb Filter Hook:** Filtered `directoryweb_services` in `inc/cpt-profiles.php` to expose all MusicLinkd rentals, leases, and audio services in DirectoryWeb's native directory filters.
    - **Root Directory Reorganization & Architecture Alignment (2026-11-28):**
      - Archived `Claude outputs/` (7.2 MB historical AI scratch audits and plans from Sept 2026) into `archive/claude-outputs/`.
      - Moved manual contact import CSV `fluentcrm_contacts_import.csv` into `docs/logs/`.
      - Consolidated legacy Firebase root files (`firebase.json`, `firestore.indexes.json`, `firestore.rules`, `storage.rules`, `remoteconfig.template.json`, `.firebaserc`, `.firebase/`) into `archive/firebase/`.
      - Replaced stale 95-line `CLAUDE.md` with a direct pointer to authoritative `AGENTS.md`.
      - Updated `README.md` repository map and backend architecture documentation reflecting active Hostinger WP + Cloudflare/Supabase dual-repo architecture.
    - **App Ecosystem Bridge for Directory, Marketplace & Dokan (2026-11-28):**
      - **Public Storefront Access:** Disabled `woocommerce_coming_soon` mode on Hostinger production (`wp option set woocommerce_coming_soon no`), making `/shop/` (288 products) and `/product/:slug/` publicly accessible to visitors.
      - **REST API Read Endpoints for Web App:** Registered 3 public JSON endpoints in `inc/wc-realtime-catalog-bridge.php`:
        - `GET /wp-json/musiclinkd/v1/directory` (delivers 140 DirectoryWeb listings with city, amenities, categories, and app deep links).
        - `GET /wp-json/musiclinkd/v1/catalog` (delivers 288 WooCommerce products with prices, owner handles, booking flags, and app deep links).
        - `GET /wp-json/musiclinkd/v1/studios` (delivers 46 Dokan studio vendors with storefront URLs, room counts, and app links).
      - **Dynamic App Connect Cards on Frontend:**
        - Single WooCommerce Products: hooked `woocommerce_single_product_summary` to render the *Direct App Booking & Stems Audition* card linking to `https://app.musiclinkd.com/@{owner}` and `https://app.musiclinkd.com/identity/q/{owner}` with P2P 0% fee terms.
        - Single Directory Listings: filtered `the_content` on `aw_listing` to render the *Verified MusicLinkd Creator / Studio* connect card.
        - Dokan Storefronts: hooked `dokan_store_header_info_fields` injecting an "Open in MusicLinkd App" pill button into vendor headers.
      - **Web App Synchronization (`musiclinkd-app`):** Updated `src/lib/seo-feed.server.ts`, `public/sitemap.xml`, and `public/llms.txt` to index `/directory/`, `/shop/`, and `/studio/` across edge search engines and LLM crawlers.
    - **Frontend Repository Cleanup & Asset De-duplication (2026-11-28):**
      - Pruned empty directory `frontend/ux/`.
      - Removed obsolete staging directory `frontend/guide/_to_delete/` (`preview_bundle.tgz`).
      - Purged unreferenced browser scrape scrap `frontend/guide/_Music Genres and Categories on Apple Music_files/` (5.8 MB).
      - Removed 20.5 MB non-code presentation binary `frontend/guide/MusicLinkd.pptx`.
      - Purged 422 duplicate asset copies (`*copy*`) and 580 untracked reference videos/mockups in `frontend/website/assets/img/inspiration/`, reclaiming over **560 MB** of disk space while keeping all 27 referenced production assets intact.
      - Removed stale `node_modules` (136 MB) and `bundle.js.map` (4.3 MB) from `frontend/guide/musiclinkd-system/`, reducing `frontend/guide/` to 52 MB.
      - Overall `frontend/` directory reduced from **817 MB** down to **89 MB** (~728 MB reclaimed).
      - Cleaned `.DS_Store` macOS metadata files across `frontend/`.
    - **WooCommerce Catalog Enrichment, Dokan Vendors & Rank Math SEO (2026-11-28):**
      - **Image & Accessible ALT Text Enrichment:** Built and executed `scripts/enrich_woocommerce_and_seo.php`. Attached high-resolution photography thumbnails (`_thumbnail_id`) to all 288 WooCommerce products and set accessible, keyword-rich ALT descriptions (`_wp_attachment_image_alt`) e.g. `"{Title} — {Listing Type} on MusicLinkd India"`.
      - **Dokan Vendor Storefront Alignment:** Reconciled vendor authorship across all products and configured store profiles (`dokan_profile_settings`) for all 46 studio vendors with banner images, store icons, address details, and peer-to-peer 0% commission notices.
      - **Rank Math Dynamic SEO, OpenGraph & JSON-LD:** Updated `inc/class-musiclinkd-seo-analytics.php` to inject dynamic titles, descriptions, focus keyphrases, OpenGraph tags (`product`, `business.business`, `profile`), Twitter summary cards (`summary_large_image`), and JSON-LD schema (`Product`, `Offer`, `LocalBusiness`, `MusicVenue`) across all singular products, DirectoryWeb listings (`aw_listing`), and profiles.
      - **DirectoryWeb Single Listing Permalinks:** Added top-priority rewrite rule `^directory/([^/]+)/?$` -> `index.php?aw_listing=$matches[1]` in `inc/cpt-profiles.php` ensuring single directory URLs (`https://musiclinkd.com/directory/{slug}/`) resolve with 200 OK and complete metadata.
    - **Deep Repository Reorganization & Structure Streamlining (2026-11-28):**
      - **Archived Stale Surfaces:** Moved legacy Next.js 15 Firebase operations portal `admin/` &rarr; `archive/admin-nextjs/` and static reference prototype `webapp/` (188 HTML/JSON screens) &rarr; `archive/webapp-prototype/`, leaving the root repository focused purely on the WordPress production theme.
      - **Pruned Stale Scripts:** Permanently deleted 24 obsolete MJS/bash build and audit scripts in `scripts/` (including `scripts/migrations/` and `scripts/screens/`), leaving `scripts/` clean with only the 17 active Python and PHP automation and sync tools.
      - **Consolidated Historical Documentation:** Moved historical wireframe specs (`docs/04-Wireframes/`), design system rebuild roadmaps (`docs/09-Roadmap/`), native token handoffs (`docs/handoff/`), and legacy Firebase hosting guides (`docs/06-Architecture/firebase-hosting.md`) into `archive/docs/`.
      - **Pruned Empty Skeleton Folders:** Removed 8 empty `.gitkeep` placeholder directories in `docs/` (`01-PRD/`, `02-Research/`, `03-User-Flows/`, `05-Database/`, `07-API/`, `08-Monetization/`, `10-Meetings/`, `Assets/`), leaving `docs/` lean with active documents (`pending-issues.md`, `README.md`, `06-Architecture/domains.md`, `module-toggles.md`, and live sync logs in `docs/logs/`).
      - **Archived Legacy Design Guide (`frontend/guide`):** Moved all legacy Gestalt explorations, full vendored Pinterest repository clone (`gestalt/`, 3,949 files), loose SVG dumps (`icons-lucide/`, 2,010 files), Gestalt SVGs (`icons/`, 404 files), undeployed React browser (`musiclinkd-system/`), and compiled catalogue files (`index.html`, `styleguide.html`) into `archive/guide-legacy/` (reclaiming ~51 MB and 6,500+ files from the active tree). Retained `frontend/guide/tokens/tokens.json` as the active canonical source for `.github/workflows/design-token-parity-worker.yml`.




## Environment note

Chat-based Codex sessions in this repo (this one) have file read/write
access via a local Filesystem connector, but **no terminal/shell execution**.
Don't attempt to hand-copy large generated assets (bundles, compiled CSS,
icon sets) through chat — that's real build-script work; ask the user to run
the actual command instead of manually reconstructing its output.
