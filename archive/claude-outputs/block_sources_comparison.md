# Block sources compared with the 29 Sep code-derived inventory

Code evidence: Lovable commit `29ff7bb`. "In 127" = on the 29 Sep Blocks page. "Code, outside 127" = implemented, but as a kit/ui component or a route-local piece. Matching is by responsibility, checked against the code by name search and reading (PV unless marked).

## Source A — Android Widget Directory (27), the imported library
Origin: `admin/docs/architecture/Widget_Directory.md` (Kotlin app), pasted 11 Aug 2026; kept as a 29 Aug snapshot on "DELETE — MusicLinkd — Master Registry (1)", §4. The /guide shows the same set as "Widgets named but not built · 0 of 27".

| # | Domain | Widget (source name) | Status | Current code |
|---|---|---|---|---|
| 1 | Discovery & Collaboration | ArtistCard | Different name, partial | `PersonRow` / `PersonCard` / `PersonHeroCard` (cards.tsx) — no connect CTA |
| 2 | Discovery & Collaboration | RecommendedCollaboratorCard | Not implemented | Parts exist: `ReasonChip`, `MatchBar`. Recommendations are deferred |
| 3 | Discovery & Collaboration | DiscoverySearchResultCard | Code, outside 127 | `SearchResults` (routes/search.index.tsx:123), route-local |
| 4 | Discovery & Collaboration | ProfilePreviewSheet | Not implemented | — |
| 5 | Discovery & Collaboration | NetworkingFeed | Not implemented | Feed posts spec pending |
| 6 | Discovery & Collaboration | BandMembersWidget | Code, outside 127 | Members tab, route-local (routes/bands.$id.index.tsx:401–514) |
| 7 | Discovery & Collaboration | CollaboratorMatchWidget | Not implemented | Recommendations deferred |
| 8 | Studios & Venues | StudioCard | In 127, same name | `StudioCard` (cards.tsx) |
| 9 | Studios & Venues | StudioVenueListItem | In 127, different name, unused | `StudioRow` (cards.tsx) — no product consumer |
| 10 | Studios & Venues | FeaturedStudioCard | In 127, different name | `StudioMediaCard` (cards.tsx) |
| 11 | Studios & Venues | StudioSpecWidget | Partial | Equipment and amenities sections in `BusinessProfileExperience` (business-profile.tsx:221–241); `EquipmentEditor` for the owner |
| 12 | Marketplace & Opportunities | MarketplaceCard | In 127, different name | `ProductCard` / `ListingCard` / `ListingRow` (market.tsx) |
| 13 | Marketplace & Opportunities | OpportunityCard | In 127, same name | `OpportunityCard` (opportunity.tsx); a second `OpportunityCard` in profile.tsx |
| 14 | Portfolio & Projects | ProjectCard | In 127, same name | `ProjectCard` (profile.tsx) |
| 15 | Portfolio & Projects | RecentProjectCard | In 127, different name, partial | `WorkCard` (portfolio.tsx) — no streaming links |
| 16 | Media | TrackCard | In 127, different name | `AudioTrackCard` (profile.tsx) |
| 17 | Media | AudioPlayerWidget | In 127 + vendor | `AudioPlayer` (portfolio.tsx); waveform via `WavePlayer` (waves-cn) |
| 18 | Media | PersistentAudioPlayer | Not implemented | — |
| 19 | Media | AudioPodcastDemoWidget | Ambiguous | `AudioPreview` (portfolio.tsx), unused |
| 20 | Bookings & Hiring | BookingCard | Ambiguous | Same name, different entity: `BookingCard` in rental.tsx is a rental booking. Studio bookings: `BookingSummaryCard`, route-local lists in `bookings.index` / `business.bookings.*` |
| 21 | Bookings & Hiring | HireContactModal | In 127, different name | `HireModal` (hire-modal.tsx) |
| 22 | Reputation & Activity | PublicReputationWidget | Partial, outside 127 | Rating summary is route-local (routes/reviews.index.tsx:76–103); `ReviewRail` on profiles |
| 23 | Reputation & Activity | ReviewCard | In 127, same name | `ReviewCard` (profile.tsx) |
| 24 | Reputation & Activity | NotificationCard | Code, outside 127 | `NotificationRow` (routes/notifications.index.tsx), route-local |
| 25 | Search, Filters & Sharing | AdvancedFiltersBottomSheet | Partial | `FilterSheet` (unused, seed-only), `MarketFilterSheet`, `RentalFilterSheet` (unused) |
| 26 | Search, Filters & Sharing | WhatsAppShareSheet | Partial | `ShareSheet` (profile.tsx), `ShareActions` (qr.tsx); no WhatsApp-specific share |
| 27 | Home & Featured Content | HomeFeatureCard | Not implemented | `routes/home.tsx` renders no featured-content card |

Five proposed widgets that were never in the directory: `MediaUploadGrid`, `OfferThreadCard`, `TransactionStatusCard`, `ConversationContextHeader`, `ApplicationStatusCard`.

**Summary (A):** same name in 127 — 4 · different name in 127 — 8 (2 partial, 1 unused) · code outside 127 — 4 (incl. 1 partial) · partial elsewhere — 3 · ambiguous — 2 · not implemented — 6.

## Source B — /guide widget catalogue (94), reference
Origin: musiclinkd.com/guide, "Widgets · 94" (read 29 Sep in the browser). The guide is the retired HTML workbench; it is reference only. Items 80–94 repeat Source A.

| Status | Guide widgets |
|---|---|
| In 127 | category tile, artist card (as person cards), studio card, marketplace card, profile hero, audio player, match score, service card, calendar, timeline (unused), metrics / stat grid (`WorkAnalytics`, `PortfolioHeader`), opportunity card, application card (unused), credit row, time picker (`SlotPicker`), video, article grid, QR share, footer CTA (`BottomCta`), person row, studio venue list item (`StudioRow`, unused), featured studio card, project card, recent project card (`WorkCard`), track card, hire contact modal, share sheet, progress card (`CompletionCard`, unused) |
| Code, outside 127 (kit / ui / route-local) | app shell (`Screen`), top app bar (`TopBar`), bottom tab bar (`BottomNav`), bottom sheet and drawer (`Sheet`, `DrawerList`), toast (sonner), empty state (`EmptyState`), scrollable category tabs (`Segmented`, `SectionTabs`), tab-bar beta marker (`BetaBadge`), inset card (kit `Card`), rating (`Rating`, `Stars`), equalizer (playback bars), chat (conversation route), pricing tiers (business.pricing route), social sign-in button (auth), trust & verification (`VerificationBadge`, `TrustPill`), inline editor (`InlineField`), error boundary (root `errorComponent`), offline & adaptive banners (`OfflineBanner`), combobox (`DrawerSearch`), tooltip / popover / breadcrumb (`ui/`, unused), discovery search result card, band members, booking / review / notification rows (split across `BookingCard`, `ReviewCard`, route-local `NotificationRow`) |
| Partial | media card, media upload grid, result row, recent / suggested search rows, order summary (`PriceBreakdownCard`, `BookingSummaryCard`), camera picker (`PhotoPicker` unused, `CameraSurface`), animated success, studio spec, bento (`PortfolioMediaGrid`, unused), "what are you looking for?" grid |
| Ambiguous | audio podcast demo (`AudioPreview`, unused), attachment |
| Not implemented | community card, feed post, swipe deck, stem mixer, masonry, split editorial, editorial layouts, trends table, collage, testimonial, ambient album card, sticker, ambient mosaic panel, permission dialog, audio recorder, stem dropzone, what's new, android app grid, recommended collaborator card, collaborator match rail, networking feed, help button, feature grid |
| Not a Block (typography, effects, platform) | lede, surface effects, native keyboard & IME |

## Source C — 18 Sep Blocks page (84 Blocks in 14 domains)
Not recoverable through the Notion API — only the current version of a page can be fetched. The 18 Sep list exists only in the page's version history (Notion UI: ••• → Page history). Not compared.
