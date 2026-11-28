# MusicLinkd — Claude Code implementation brief

Repo `wugweb-git/musiclinkd-9e6ca875` · Lovable project `ace967d9…` · evidence taken at commit `29ff7bb`.
Every file:line below is from `29ff7bb`. Lines drift: **re-locate each one before editing**, and if the defect is already gone, say so in the commit message instead of "fixing" it.

Order is fixed. Do not start a phase until the one before it is merged to `main` and `lovable-sync` is clean.

**Governing rule: fix truth, data and functionality first; then architecture; then polish and verification.**

| Priority | Scope | Sections |
|---|---|---|
| **P0** | 1 rental data integrity + generated availability (P0-10) · media-player audit (P0-11) · 2 safety actions · 3 save persistence · 4 real playback/QR · 5 false states and fabricated data · 6 provider/application data integrity | P0 |
| **P1: canonicalization** | 7 replacement traceability (gate) · 8 canonical Block migration · 9 duplicate removal · 10 route-local classification · 11 data ownership · 12 route decoupling · 13 StudioCard migration · 14 token/brand cleanup | 1, 2, 3 |
| **P1.5: engineering hygiene** | 15 `tour.tsx` · 16 vendor primitives · 17 glyph/emoji · 18 font weight · 19 `DownloadCta` · 20 optional props · 21 Tailwind residue · 22 orphan gradient/stroke | 3.5 |
| **P2: verification** | 23 route coverage · 24 a11y/state matrix · 25 360/412/Android · 26 safe areas/keyboard/sheets · 27 Storybook coverage + local fixtures | 4, 5 |
| **Post-convergence** | 28 stale repo docs · 29 website/product-claim reconciliation | 7, 8 |

Notion reconciliation (section 6) follows each landed change and is not a phase of its own.

**Closed sources.** The 18 Sep 84-Block page is closed and is **not** a migration source. Neither is `/guide`'s 94-widget catalogue. The 127 inventory at `29ff7bb` is the only baseline.

**The six Android widgets that were never built have status "Classification required", not "Build required".** They are `RecommendedCollaboratorCard`, `ProfilePreviewSheet`, `NetworkingFeed`, `CollaboratorMatchWidget`, `PersistentAudioPlayer` and `HomeFeatureCard`. Classify each one:
1. Is there a current product requirement for it?
2. Does an existing canonical Block already cover its job? If so, map the widget to that Block.
3. Does any current route or screen need it? If not, retire it from the active inventory.
4. If there is a genuine current requirement and no Block covers it, record it as a future Block requirement.

**Do not build taxonomy-only widgets during convergence.** A widget appearing in the old directory is not evidence that it is needed.

---

## 0. Rules for every change

**Git (AGENTS.md is binding).**
- Branch per scope off a fresh `main` (`git pull --ff-only`). Merge forward with `--no-ff`. Never force-push, rebase, amend or squash anything pushed.
- Confirm the Lovable agent is idle before a push session. After every push: `git fetch origin && git branch -r | grep lovable-sync` — if it exists, merge it before continuing.
- The commit message describes the diff. `CHANGELOG.md` is updated in the same commit (Added / Changed / Fixed / Removed).
- The only trailer is the following. No other name or email goes in the trailer.
  ```
  Co-Authored-By: Wugweb <admin@wugweb.com>
  ```

**Code.**
- No `as any` on router links. Optional props are typed `x?: T | undefined` at the component definition.
- No emoji or glyph icons; use `lucide-react`. No Unsplash. No inline `style={{…var(--…)}}`. No logic keyed off display copy: key off a union type.
- A control with no working action is disabled and labelled with the reason. **Never** a silent no-op, and never a success message for something that did not happen.
- No new tables without asking. Schema changes go only through `supabase/migrations/`. Data access goes through `createServerFn` + `requireSupabaseAuth`, with no client-side Supabase writes.
- Every touched screen and Block ships loading, empty, error and offline states.

**Before calling anything done.** Run `bun install`, `bunx tsc --noEmit`, `bun run lint`, `bun run build`, and report the actual output. Update `roadmap.md` checkboxes to match reality.

---

## P0 — data integrity and false claims

Fix these before anything else. Each is a place where the product writes wrong data or tells the user something untrue.

| # | Defect | Evidence (`29ff7bb`) | Required outcome |
|---|---|---|---|
| P0-1 | Rental calendar is fixed at Aug 2026 with no navigation. The request route writes year 2026, month 7 to the live DB. Blocked dates match on day number only. | `ml/rental.tsx:191`, `:205`; `routes/marketplace/rent/request.$id.tsx:90–92` | The DB is the sole source of truth. Derive month and calendar from the requested rental date. Compare full ISO dates. No hard-coded month, no day-only matching, no past-month writes. |
| P0-2 | All seven profile "More" items, including Block, Restrict and Report, only close the sheet. The footer claims the trust team reviews reports. | `ml/profile.tsx:1963`, `:1976` | Wire each item to a real action. Where no backend exists, disable it with the reason and remove the trust-team claim. **Ask before adding any table.** |
| P0-3 | Listing-card saves are local-only. `ProductCard` and `ListingRow` hold state and no route passes a handler (only listing detail saves for real). | `ml/market.tsx:340`, `:538`; `routes/marketplace/l.$id.tsx:99` | Cards call the same persisted save as listing detail, with optimistic UI reconciled to the result and failure surfaced. Otherwise hide the save control. |
| P0-4a | Embed fallback says "Playing in MusicLinkd" with animated bars when nothing plays (4 screens). | `ml/media-embed.tsx:49–67` (claim at `:56–65`) | Honest fallback: "Open on {platform}" link. Take `VideoPlayer`'s link fallback (`portfolio.tsx:595–602`). |
| P0-4b | `AudioTrackCard` invents a duration ("3:42") and role ("Producer & Mix"). `FeaturedCard` hard-codes mastering copy on every profile. | `ml/profile.tsx:924`, `:1056`, `:1077` | Show only real fields; hide the ones that are missing. `FeaturedCard` is removed in phase 1. In P0, stop it rendering hard-coded copy. |
| P0-4c | **QR:** `QrBlock` draws a hash pattern labelled "Profile QR code". The share sheet says "Scan to open this profile". | `ml/profile.tsx:1838–1846`, `:1901` | Replace with `QrCode` (a real, scannable code of the real profile URL) + `QrIdentityCard`. Loading/error states where generation can fail. Delete `QrBlock` once no consumer remains. Verify by scanning. |
| P0-5 | Failures shown as false statements: see the list after this table. | See the list after this table | Each failure renders an error state with retry where retry makes sense. No success toast unless the operation succeeded. |
| P0-6 | Claims the system does not support: "Instant booking" and "Instant confirmation". | `ml/booking.tsx:237`; `data/booking.ts:246` | Remove the claims. |
| P0-7 | Data loss: a partly failed multi-photo upload discards the photos that did upload. `ReviewCard` "Helpful" count is local only. | `ml/listing-form.tsx:742`; `ml/profile.tsx:1605` | Keep successful uploads and report the failed ones. Remove the fake Helpful count, or persist it (ask first if that needs a table). |
| P0-8 | Android app icon and splash are Capacitor placeholders. | `android/app/src/main/res/` | **Needs brand assets from the owner.** Do not generate or author a logo. Block release on this and report it. |
| P0-10 | Generated availability. Rental schedules are generated (seed/hash fallback), so availability looks real when it is not. `AvailabilityCalendar` also imports seed data as a fallback schedule. | `ml/booking.tsx:27`, `:330`; grep `ml/rental.tsx` and `data/` for generated or hash schedules | One source of truth. Calendar, blocked dates, rental requests and booking cards all derive date and status from the same data model. No generated fallback. With no data, show an explicit "availability not set" state. |
| P0-11 | `media-player.tsx` has never been audited, and playback is a known truth problem. | `components/ui/media-player.tsx` | Targeted audit: it plays the real source or shows an honest unavailable state. Fix only concrete defects. |
| P0-12 | Invented 2% platform fee. | `ml/rental.tsx:275` | Remove it unless the fee comes from a real source. |
| P0-9 | Provider → seller redirect: a rental provider opens the seller page, so the product misrepresents the entity. | `routes/marketplace/rent/provider.$id.tsx:10` | The provider stays a distinct entity. Give `ProviderCard` a real provider destination. If no provider screen exists yet, show an explicit unavailable state, never the seller page. |

The P0-5 failures:
- **Sign-in methods:** shows "This is your only way to sign in" when the fetch fails. `identities.tsx:41`.
- **Contributor search:** shows "Not on MusicLinkd yet" when the search fails. `portfolio.tsx:693`.
- **Spotify:** shows "Not available yet" on any error. `spotify.tsx:33`.
- **Offer:** a failed offer is swallowed. `market.tsx:1270`.
- **Opportunity save:** a failed save is swallowed. `opportunity.tsx:111`.
- **Copy link:** always reports success. `qr.tsx:455`.
- **Portfolio visibility:** the header always shows "Public". `portfolio.tsx:394`, `:417`. Remember that `profiles.visibility` is not enforced by RLS, so do not label anything "Private"/"Hidden" as if the DB hides it.

Any photo or upload path that shows **fake success** is P0. The rest of upload handling is in phase 2.

**The P0 rule, which applies everywhere, not only to the rows above.**
- The product UI shows counts, ratings, availability, and booking, confirmation or payment states **only** when they have a real source.
- Local state is never presented as saved state. Optimistic UI must reconcile with the persisted result and survive reload and navigation.
- Media, playback and QR either work for real or show an explicit unavailable state. Nothing is simulated.
- A safety-menu item keeps its affordance only if it has a real action; otherwise it is removed or disabled with the reason.

**Truth rules for every mutation you touch.** These apply to every save, book, report and favourite you touch. This is not a new state-management project.
- **Mutations.** A mutation goes pending → confirmed success, or pending → rollback plus a visible error. Optimistic UI never stays looking successful after the server fails.
- **Success animation** fires only after a confirmed successful mutation. Animation follows truth; it never creates it.
- **Clipboard.** "Copied" appears only after the clipboard write resolves. A failure stays a failure (`qr.tsx:455`).
- **Visibility** comes from the source data. Never default to "Public" when the real value isn't supplied (`portfolio.tsx:394`, `:417`).
- **Report / moderation.** Block, Restrict and Report work end to end, or they are honestly absent. No trust-team claim without a backend workflow.
- **Booking vs payment.** Booking status and payment status stay separate. Never invent paid, refunded or payment-confirmed states.
- **Cache/query keys** must match the real entity identity and the mutation that changes it. Verify this on every touched P0/P1 flow; there is no repo-wide cache rewrite. Known case: `SavedSearchRow` invalidates the wrong key.
- **Seed and fallback data** are classified three ways:
  - (a) a deterministic fixture;
  - (b) a legitimate offline or default state;
  - (c) fake product data, which is removed.

---

## 1 — Canonical Block migrations (locked 29 Sep, this order)

Rule: reuse the canonical first, merge the stronger parts of the losers in, then retire the losers once no consumer remains. Consumer count never decides. The 127-entry inventory is the baseline: update it only as each change lands.

Execute the canonicalization that is already agreed, in this sequence: migrate consumers → canonical Block → verify → remove the obsolete implementation. **Do not start another taxonomy pass.**

**Replacement traceability gate. Runs first and applies to every retirement.** The sequence is: identify every consumer → map it to its replacement → migrate → verify → delete. A Block is not deleted while any consumer remains.
- `StatRow`, `QrSheet` and `BookingListCard` were retired earlier, but their replacements were never traced.
- At `29ff7bb` no `src` references remain. Confirm that, then record in `CHANGELOG.md` what each one's job moved to. If a job was dropped rather than moved, say so.

Rules that apply to every migration:
- **Data ownership.** A Block receives its data through props and a typed contract. Fetching belongs at the screen or data layer. The exception is editors and forms, which may own their own mutation workflow when that is their actual job.
  - Blocks that fetch their own data today: the studio-setup editors, `SignInMethodsRow` (client-side Supabase, which is also an AGENTS.md violation), `SpotifyRow`, `HelpFeedback`, `ContactSupport`, `ContributorPicker`, `PhotoPicker`.
  - `AvailabilityCalendar` imports seed data as a fallback schedule (`booking.tsx:27`, `:330`).
- **Routes.** A reusable Block never hard-codes a screen path. Destination and action are passed in through its contract.
- **Route-local components.** Classify each one as you meet it. If it represents an existing canonical responsibility, migrate it; if it is genuinely screen-specific, keep it local. Do not force everything into Blocks.
  - Known cases: `AvailabilityToggle`, `InviteLinkRow`, `EditCollabSheet`, `NewTierSheet`, `NewAddOnSheet`, `MoneyRow`, `BlockRow`, `CollabRow`, `BusinessCard`, `ProfileLinkRow`, `PersonRow` (messages), `ShareSheet` (conversation.$id), `NotificationRow`, `RolesCard`, `DetailRow`, `SearchResults`.
- **Applications.** `ApplicationCard` and `ApplicantCard` consume canonical application/applicant DB records only. No profile-derived substitutes.
- **Studio.** Discover migrates onto `StudioCard`. `StudioMediaCard` does not survive as a parallel implementation; its presentation differences become `StudioCard` states or variants.

| # | Job | Canonical | Merge in | Retire | Blockers to fix first |
|---|---|---|---|---|---|
| 1 | Person | `PersonRow` (cards) for lists; `PersonCard` for the card, where featured is a state; `PersonAvatar` for every photo fallback | messages-route row's action slot and null-username handling (`messages.tsx:82–93`) | `PersonHeroCard`, `CollaboratorCard`, messages-route `PersonRow`, `PosterRow` | Building icon as person fallback (`cards:245`); inverted name sizes (`cards:91`, `:170`); Accept/Ignore not disabled while pending (`messages:244`, `:252`); fabricated `verified` (`onboarding/index:64`) |
| 2 | Studio / business | `StudioCard` with presentation states; `StudioRow` for lists; `BookableHero` for the header | Discover's real-data use moves onto `StudioCard` | `StudioMediaCard` | Fabricated preview data + Unsplash (`onboarding/index:76–81`, `business.new:525`); focusable dead links (`cards:298`, `:377`); no bookable guard (`StudioRow :426`) |
| 3 | Seller | `SellerCard` (separate from provider; shares identity primitives) | `PersonAvatar` fallback | `SellerSummary`, `SellerRow` + `sellersOf` | Seed `responseTime`; component/type name clash; listing undercount (`l.$id:414`) |
| 4 | Rental provider | `ProviderCard` wrapping `ProviderSummary` | — | — | Provider destination fixed in P0-9. Empty stats row (`rental:110`) |
| 5 | Marketplace item | `ProductCard` via `ListingCard`/`ListingTile`/`ListingGrid`; `ListingRow` for services/spaces | — | `EquipmentGrid` + `productFromRental`; `MarketEntryCard` + `MarketEntry` | Raw hex, cqw type, tracking and navy shadow (`market:350–443`); badge motion keyed off copy (`:313`); `opens` ignored (`:458`); cart icon with no in-app payments (`:445`) |
| 6 | Opportunity / application | `OpportunityCard` (opportunity.tsx); `ApplicationCard`, `ApplicantCard` rebuilt from DB-backed route rows | `opportunities.applications.index:105–146`, `opportunities.$id.applicants.index:161–237` | profile `OpportunityCard` + `OpportunityItem`; seed bodies of the two cards | Relative-time strings (`opportunity-view:94`); shared pending state; 40px buttons; false "No applicants" when signed out (`applicants:79–84`) |
| 7 | Reviews | `ReviewCard` + `ReviewRail`; new `RatingSummary`; `ApplicantFit` | `RatingSummary` extracted from `reviews.index:99–122` | `MatchBar`; talent-profile inline summary (`:822–830`) | "No reviews yet" while loading or on error (`reviews.index:101`) |
| 8 | Work media | `AudioTrackCard`, `VideoCard`, `PortfolioMediaTile` stay separate; `MediaEmbed` is the one player; waveform is a mode inside it; featured is a state (no WorkCard) | `VideoPlayer` link fallback (`portfolio:595–602`), `AudioPlayer` not-uploaded state (`:544–550`) | `FeaturedCard`, `AudioPlayer`, `VideoPlayer`, `AudioPreview` | Raw URLs fed to `<audio>`; `VideoCard` used for audio on Discover |
| 9 | Studio booking record | new `StudioBookingRecord`; `BookingCard` stays for rentals; `BookingSummaryCard` for checkout draft; `BookingTimeline` as stepper | requests-list row (`business.bookings.requests:111–167`) + `ProviderRequestCard` shape retyped to DB `BookingRequest` | `ProviderRequestCard`'s seed typing; the 3 route-local lists | Status casts; tabs keyed off labels; shared pending; 40px buttons; "·" glyph (`booking:84`) |
| 10 | Calendar / price | `AvailabilityCalendar`; `PriceBreakdownCard` | Range selection + min-days legend from `RentalCalendar`; deposit box + estimate disclaimer from `PriceBreakdown`; rental price maths into data | `RentalCalendar`, `PriceBreakdown` | Invented 2% fee (`rental:275`); 36px cells; ‹ › glyphs. Month defects are covered by P0-1. |
| 11 | Filters / report | `MarketFilterSheet`; `ReportSheet` | polymorphic subject + moderation note from `RentalReportSheet` | `FilterSheet`, `RentalFilterSheet`, `RentalReportSheet` | Filter values and report reasons keyed off copy (`market:976–1047`, `:1405`) |
| 12 | State surfaces | one `EmptyState` (default, no-results, filtered, action-required); `LoadError` on `StateCard`; kit `OfflineBanner`; `Loading` on `ui/skeleton` | `ErrorState.onRetry`; `ProfileEmpty`'s typed CTA | emoji variant; market/booking `EmptyState` wrappers; `ProfileEmpty`; `ErrorState`; portfolio/qr `StateCard` wrappers; booking/onboarding `OfflineBanner`; `LoaderSkeleton`, `RentalSkeleton`, qr `Skeleton` | 6 emoji call sites. **Map** today's layout variants (bare, circle-lg, square-lg, default) to the 4 semantic ones from actual screens; do not design new layouts. |
| 13 | Profile completion | new `ProfileCompletion` using `profileGaps` everywhere | percent/bar/CTA from `CompletionCard`; rows from `ReadinessCard` | onboarding `completionPercent` | Untyped route (`profile:1990`) |
| 14 | Smaller calls | Promote `ExperienceCard` and `SavedSearchRow`; keep `ServiceCard`, `ImagePickButton`, `GalleryEditor`, `PhotoSlots`, `BottomCta`, `DownloadCta` | — | `ServicesProvided`, `PhotoPicker`, `MediaUploader` | `DownloadCta` needs an iOS link on an Android-only product |

**`SavedSearchRow`** is kept. The acceptance criteria:
- It lists the persisted saved searches.
- The cache/query key is correct.
- There are no nested interactive controls (button inside link at `saved-market.tsx:30`); the row has one primary interaction.
- It ships loading, empty and error states.
- Delete acts on the persisted record.
- **Schema gate first.** The audit says saved searches are stored, but `AGENTS.md` says the only live tables are `profiles` and `portfolio_items`. Inspect the actual Supabase schema and `supabase/migrations/` before touching the row.
  - **Case A — a persistence model exists.** Use it and meet all the criteria above.
  - **Case B — no persistence model exists.** Do **not** create a table. Do not fake persistence, and do not call `SavedSearchRow` DB-backed. Report it as **Blocked — persistence schema decision required**, and ask the owner whether to add the table through a migration.
- **The same gate applies** to Block/Restrict/Report (P0-2) and the "Helpful" count (P0-7).

---

## 2 — Component and state cleanup

- **Safe area, shared primitive first.**
  - `CoverHero` back and action buttons sit at `top-5` with no top inset (`profile.tsx:692`, `:697`). It is the first element on profile, band, collab, business and booking.
  - Sheets must respect top and bottom insets. TextLink and adjacent controls must keep a 48px hit area. Nothing may sit hidden behind the system bars.
  - Fix these in the primitive, not per screen.
- **48px hit area.** Visual size may be smaller; hit area may not. Controls to fix:
  - rental days 36px (`rental.tsx:237`)
  - duration chips 44px (`booking.tsx:458`)
  - photo remove 32px and tag remove 20px (`listing-form.tsx:773`, `:906`)
  - proof-photo remove 24px (`studio-setup.tsx:471`)
  - filter chips and Clear all (`market.tsx:1121`, `:1143`)
  - `ServiceCard` Book and Details
  - review Read more
  - `DrawerSearchButton` 40px (`drawer-list.tsx:51`)
- **Upload / photo.**
  - `ImagePickButton` gets a visible focus ring.
  - Upload failure is shown explicitly, with retry where retry makes sense.
  - The gallery gets loading, empty and error states; today it renders nothing (`gallery.tsx:179`, `studio-setup.tsx:82`, `:422`).
  - Remove and replace controls keep a 48px hit area.
  - Optimistic UI reconciles with the upload result.
- **Controls that do nothing.** Wire or disable-with-reason:
  - `ResourceCard` Select (`booking.tsx:240`)
  - `ServiceCard` fallback Book (`profile.tsx:1389`)
  - studio cards swallowing taps (`cards.tsx:298`, `:377`)
  - Opportunity Respond (`profile.tsx:1764`)
  - "Share QR" (`qr.tsx:440`)
  - the add-on link (`booking.tsx:516`)
- **Destructive actions get a confirm** (`ui/alert-dialog`):
  - equipment remove (`studio-setup.tsx:204`, `:255`)
  - gallery remove (`gallery.tsx:148`)
  - proof photos (`:468`)
  - band stage plot, release and live video (`band-sections.tsx:409`, `:560`, `:93`)
  - identity unlink (`identities.tsx:95`)
  - Spotify disconnect (`spotify.tsx:101`)
  - profile photo (`onboarding.tsx:1021`)
- **Logic keyed off copy.** Move to unions:
  - `market.tsx:313`, `:976–1047`, `:1376`
  - `lib/market-filter.ts:57`
  - `marketplace/c.$slug.tsx:52`
  - `listing-form.tsx:91`, `:654`
  - `rental.tsx:328`; `request.$id.tsx:99`
  - `studio-setup.tsx:329`
  - `profile.tsx:1818`, `:1958`, `:393`
- **Accessibility.**
  - Remove buttons nested in links (`market.tsx:383` in `:458`).
  - Give `FulfilmentPicker` radio roles.
  - Give calendar days labels and a pressed state.
  - Give `ReportSheet` a selected state.
  - Restore the textarea focus ring (`hire-modal.tsx:298`, `help.tsx:280`).
- **Errors.** Contextual `LoadError` at Block/screen level everywhere. The root error screen is the last-resort fallback only.
- **Brand misuse.** Clean every confirmed violation.
  - Purple on `TrustPill` (`market.tsx:171`) and on "Offer sent" (`rental.tsx:70`): purple is for the category badge only.
  - Pink resting fill on the Spotify radios (`spotify.tsx:123`).
  - Unsplash seed imagery behind most card Blocks: replace it from the local photo library.
  - Duplicate or wrong marks.
  - Pink brand button: branded content (banners, `BottomCta`, `GearCta`) and named high-moment actions (payment, order confirmation) only. Never ordinary UI.
- **Icons.** Lucide is the rule. **Exception, locked:** keep the 13 existing Gestalt SVGs for bottom navigation for now (the owner decision recorded in the DS). Do not migrate them.
- **"Made by Wugweb".** Sign-in and Settings only, subtle and secondary. Nowhere else.
- **Marketplace nav / location picker.** Do not build it.

---

## 3 — Token cleanup (decisions locked 29 Sep)

| # | Decision | Work |
|---|---|---|
| 1 | **Typography contract = canonical size tokens + weight class.** 10/11px are the only currently permitted restricted metadata/label exceptions and are not general-purpose tokens | No new semantic layer. `display-*`/`headline-*`/`title-*`/`body-*`/`label-*` have 0 uses: remove after re-verifying 0 consumers. |
| 2 | Normal tracking is canonical. An exception needs a named component/content role and a written reason. | Current `tracking-*` in `ml/` (see below). Each one either gets a documented role+reason or is removed. |
| 3 | 10/11px allowed only as a restricted metadata/label exception | The authoritative count is **4× `text-[10px]` and 9× `text-[11px]`**. Inventory and classify all 13 uses. **Allowed:** metadata, compact labels, a genuinely constrained information hierarchy. **Not allowed:** body copy, headings, visual compensation, Tailwind residue; move these onto a size token. Never create `text-10` or `text-11` tokens. |
| 4 | Spacing canonical 4/8/16/32; 12/20/24 are implementation observations | **Do not mass-migrate** (see the warning below). New code uses canonical steps. |
| 5 | Radius canonical 8/16/32/full | Clean the tail (`rounded-md` ×6, `rounded-2xl` ×3, `rounded-3xl` ×18, and more). Keep an exception only with a concrete geometric reason, documented. |
| 6 | Unused tokens | Remove after consumer verification: elevation (2 uses; check), avatar tokens (0), unused type utilities. Nothing is "reserved". |
| 7 | Semantic raw values | `--primary`, `--ring` and `--selected-bg` hold raw `#0d0d0d`; point them at `--ink`. |
| 8 | Primary vs Ink | Keep both for now. List where `primary` is used differently from `ink`. If there is no distinction, merge in a later commit. |
| 10 | Skeleton | Pulse at 1.4s; replace Tailwind's 2s `animate-pulse`. |
| — | Token bypasses | Use the canonical token wherever an equivalent exists, e.g. `GearCta`'s raw pink and the raw hex in `market.tsx:350–443` and `qr.tsx:152–164`. |
| — | `#0D0B26` | This is a generic colour, **not brand**. Never create a `--navy` brand token. If it is intentionally reused, give it a generic token with a non-brand semantic name. Isolated uses are left for cleanup. |

Current `tracking-*` in `ml/` for decision 2:
- `auth.tsx:125` (the wordmark)
- `auth.tsx:141`
- `onboarding.tsx:604`
- `marketing.tsx:109`, `:214`
- `qr.tsx:154` (the wordmark, `tracking-widest`)
- `gear-cta.tsx:112`
- `market.tsx:429`

**Warning on spacing (decision 4)** — honest cost. Static count at `29ff7bb` of padding, margin, gap and space utilities:

| Step | Uses |
|---|---|
| 4px | 601 |
| 8px | 841 |
| **12px** | **864** (the most-used step in the product) |
| 16px | 651 |
| 20px | 417 |
| 24px | 211 |
| 32px | 83 |

About 1,490 utility uses (12, 20 and 24px combined) sit off the canonical scale. Migrating them visibly changes nearly every screen.

**Rule: new code uses 4/8/16/32; existing 12/20/24 stay until a dedicated spacing migration is approved.** Do not touch existing spacing in this convergence. Never mechanically replace 12 with 8 or 16: that changes layout density everywhere without proving equivalence.

**Conflicts with `AGENTS.md` that must be resolved in the same commit as decisions 2 and 3:**
- **Tracking.** AGENTS.md says "No letter-spacing tuning … the wordmark is set at 0". Decision 2 allows documented exceptions. `auth.tsx:125` and `qr.tsx:154` currently violate the AGENTS.md wordmark rule.
- **10/11px.** AGENTS.md says "Need a size the scale cannot express? Add a token, never a `text-[17px]`". Decision 3 allows 10/11px without a token.
- **Resolved: amend `AGENTS.md` in the same commit that implements decisions 2 and 3.** The decisions here are authoritative.
  - Remove the blanket ban on letter-spacing tuning and the "wordmark at 0" line.
  - State the documented-exception rule: normal tracking unless a named role and reason justify an exception.
  - Remove the blanket "never a one-off pixel value" wording.
  - State that 10/11px are permitted only for the defined metadata/label exception.
  - Keep the rule that no other arbitrary size is allowed.
- **The wordmark does not automatically become an exception.** Evaluate `auth.tsx:125` and `qr.tsx:154` against the new rule. With no justified typographic role, the wordmark goes back to normal tracking.

---

## 3.5 — Engineering hygiene (P1.5)

| # | Item | Rule |
|---|---|---|
| 15 | `tour.tsx` | First confirm whether it fails the current build; report the actual `tsc`/build output. If it is unused, remove it; if it is used, repair it. |
| 16 | Vendor primitives (`ui/`, `spectrumui/`, media-player, etc.) | Usage first. Search the consumers: if a primitive is used and violates a rule, wrap or fix it; if it is unused, remove it. Do not fork or rewrite vendor code without a reason. |
| 17 | Glyph / emoji | Remove them from active UI: `‹ ›`, `·` used as an icon, and emoji categories (6 `EmptyState` call sites; rent/mine). Use Lucide. Emoji stays only where it is genuine user content. |
| 18 | `font-extrabold` (800) | Replace with 700. Seen at `marketing.tsx:109`, `:214`; `gear-cta.tsx:112`. |
| 19 | `DownloadCta` | Remove the iOS assumption. Use a valid Android destination; if none exists, remove or disable the CTA with the reason. |
| 20 | Optional props (`exactOptionalPropertyTypes`) | Fix as each component is touched during migration. No repo-wide sweep. |
| 21 | Tailwind defaults | No global reset. Clean real violations progressively, and keep defaults until each use is classified. |
| 22 | `--gradient-brand`, stroke | `--gradient-brand`: remove it if it still has zero consumers after convergence, and never invent a use for it. Stroke: take an inventory first; tokenise only if recurring semantic roles justify it. |
| — | Fabricated metrics | **P0 rule:** hard removal unless backed by live data. Grep `src` for `72,000+ verified pros`, `248 results` and any equivalent hard-coded count, and remove every hit or wire it to a live source. |
| — | Storybook imagery | Replace Unsplash URLs in stories with deterministic local fixtures. |
| 33 | `liquefy-ui.css` | Consistency and duplication check. At `29ff7bb` it appeared to be Storybook-only: confirm that. Fix only concrete defects. (`media-player.tsx` is P0-11.) |
| 34 | Binary brand assets | Favicon, app icon, splash, and Android assets (plus iOS assets if any exist) all use the one canonical brand mark, and the known two-mark inconsistency is resolved. **The mark comes from the owner. Do not draw or generate one.** Until it arrives, this item is Blocked (see P0-8). |
| 35 | `AUDIT-2026-09-29.md` | Read it and classify each finding as already incorporated, superseded, or actionable. It is **not** a new source of truth. |
| 36 | `collab.tsx` / retired references | Search the whole active codebase. Every remaining import or reference is migrated or explicitly classified before any retired code is removed. |
| 37 | Platform leakage (`next/link` etc.) | Remove web-only assumptions that are architecturally wrong for a TanStack/Capacitor app. `tour.tsx` compiles if it is active, or is removed if it is dead (item 15). |
| 38 | External media / network assets | Classify, don't blanket-remove. Intentional production content may stay external. Seed, demo and Storybook media become local. Accidental dependencies are removed. |

---

## 4 — Visual and accessibility verification

- **Route coverage first.** Scan the route areas that were never verified: `business-profile`, `public-profile`, `talent-profile`, `work-form`, plus any other area not read in the audit. Do not claim full-product verification until this is done.
- Contrast measured and printed per state. Do not write "AA compliant" without the ratio.
- Focus-visible ring on every interactive control.
- `prefers-reduced-motion` respected.
- Every touched Block renders its loading, empty, error and offline states.

## 5 — Rendering gate (mandatory before sign-off)

- **Widths:** 360, 412 and 640px (640 is from the first gate spec; the later lists name only 360 and 412, so it is kept as the superset), **and** inside the Android/Capacitor shell, not only a browser.
- **Check:**
  - top safe-area inset
  - bottom-nav inset
  - sheets and dialogs
  - horizontal rails
  - 48px hit areas
  - wrapping and truncation (the portfolio header's four columns truncate at 350px)
  - sticky and floating elements
  - keyboard interaction
- **Fixes:** any issue found is fixed. It becomes a documented exception only if it is genuinely required.
- **Report:** attach screenshots per touched screen. If a width or the Android shell could not be checked, say so.

**Stories come after convergence.** They do not block implementation. Once the Blocks are canonical and stable, add stories by risk: Blocks with complex states and user-critical flows first. Today 14 of 127 have stories, and none cover Bookings, Market/rentals, Bands, Opportunities, Onboarding, QR or Account.

## 6 — Notion reconciliation

Update the Blocks inventory, Components and Design System **only for changes that have landed on `main`**. Cite the commit for each change. Remove retired entries only after their last consumer is gone.

## 7 — Stale repo docs (post-convergence)

- Once the code has converged, update or retire `AGENTS.md` and the stale `docs/*` so they no longer compete as architectural authorities. The hierarchy stays **code → Storybook → Notion**.
- **Exception.** The two `AGENTS.md` lines in section 3 are amended at the time decisions 2 and 3 land, not later. `AGENTS.md` is the file every agent obeys, so leaving those lines stale would get the decisions reverted.

## 8 — Website claims (separate workstream)

Marketing copy must not claim more than the product verifiably does. For each claim, either substantiate the capability or change the copy. This does not block convergence unless the website ships in this release.

---

## Final acceptance report

Report every item in this brief under exactly one of four headings:
1. **Fixed**, with commit SHA.
2. **Verified**, meaning checked and already correct, with how it was checked.
3. **Intentionally retained**, with the reason and the decision it rests on.
4. **Blocked**, naming the exact dependency (an asset, a table decision, an owner answer).

"Unknown", "needs investigation" and "should work" are not allowed. Completion is never claimed without evidence.

## Still open (owner), do not decide in code

| Issue | Status | Who decides |
|---|---|---|
| Android icon, splash and canonical brand mark | **Blocked** | The owner provides the assets. |
| Saved searches, moderation and "Helpful" needing new tables | **Conditional** | Claude Code checks the schema first; the owner approves any new table. |
| Primary vs Ink merge | **Deferred** | Claude Code produces the usage list; the owner then decides. |

**What Claude Code must not do about the icon.** It must not draw a replacement logo, invent or approximate a mark, generate an icon, or choose between the two current marks.

**What it may still do meanwhile:**
- list where the current assets are and which are placeholders;
- list the required Android dimensions and formats;
- list where each asset is referenced;
- report whether any iOS assets exist.

Everything else is decided. Screen widths stay at 360 + 412 + 640px inside the Android shell.
