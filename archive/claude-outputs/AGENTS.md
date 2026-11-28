# Working in this repository

MusicLinkd — India's professional network and marketplace for the music industry.
`wugweb-git/musiclinkd-9e6ca875` · prototype live at `musiclinkd.lovable.app` · moves to AWS after the prototype.

This repo is the **only** MusicLinkd frontend. Android ships as a Capacitor wrap of this app.
Nothing here is a prototype to throw away — the rebuild happens in place.

**Facts change. Rules don't.** This file holds rules. Counts, states and inventories live in
Notion (links at the end) or come from the code itself — never copy a number into this file.

---

## 1. GitHub ↔ Lovable sync

1. **Lovable tracks one branch** (`main`). Only pushes to it sync back to the editor.
2. **Conflicting pushes are quarantined** on a `lovable-sync` branch, silently. After any large push:
   `git fetch origin && git branch -r | grep lovable-sync` — merge it if it exists; never delete it unmerged.
3. **One writer at a time.** Confirm the Lovable agent is idle before a push session.
4. **Lovable cannot import a repo.** Never replace this remote.
5. **Never rewrite published history.** No `--force`, no rebase, amend or squash of pushed commits.

Safe loop:

```sh
git checkout main && git pull --ff-only origin main
git checkout -b refactor/<scope>
# work, commit in small steps
git checkout main && git pull --ff-only origin main
git merge --no-ff refactor/<scope>
git push origin main
git fetch origin && git branch -r | grep lovable-sync   # verify clean
```

Keep `main` working at all times — every push is live in the editor.

**Commits.** The message describes the diff. Update `CHANGELOG.md` in the same commit
(Keep a Changelog: Added / Changed / Fixed / Removed). Every commit ends with:

```
Co-Authored-By: Wugweb <admin@wugweb.com>
```

---

## 2. Code rules

### TypeScript
- `exactOptionalPropertyTypes` is on. Declare optional props on shared primitives as
  `onClick?: (() => void) | undefined` — fix at the definition, never at the call site.
- No `as any` on router links. If a `to` won't type-check, the route is wrong.
- Navigation active state: prefix match, longest wins, `/` special-cased.

### Components
- Check `src/components/ml/ui.tsx`, `ml/kit.tsx`, `ml/profile.tsx` and `src/components/ui/` (Radix)
  before creating anything. Restyle; never add a sibling.
- Use the Radix `dialog` / `sheet` / `drawer` / `alert-dialog`. No hand-rolled modals.
- Never ship a control that does nothing. If the action isn't built, disable it and say why.
- Never key styling off display copy. Key off a union type.
- Tailwind classes with semantic tokens only — no inline `style={{ background: "var(--…)" }}`.
- Icons: `lucide-react`. Never emoji, as glyphs or in data. (A Gestalt SVG set sits in
  `src/assets/icons/gestalt/`; it stays for now but is not the app's icon set.)

### Tokens — `src/styles.css` is the source; Storybook token pages read it live
- **Colour.** Ink `#0D0D0D` is primary: buttons, selection, focus, progress. Brand pink `#EA4C89`
  is a rare signal, never a surface or resting border. `--pink-strong` is the only pink that
  carries text. Secondary text is near-black. Purple is the category badge only.
  Brand Dark `#0D0B26` is in use (brand decision, 29 Sep 2026). `#5B4BFF` is always a bug.
- **Type.** Inter only (`--font-sans`, `--font-display`, `--font-eyebrow` all resolve to it).
  Inter Tight, Unica One and JetBrains Mono are retired. Use the type tokens; never a one-off
  size. Need a size the scale can't express? Add a token.
- **Radius** 8 / 16 / 32 / pill, chosen by role.
- `:focus-visible` ring on every interactive control. 48dp touch floor — a smaller-looking
  control keeps an invisible 48dp hit area (`hit-area`).
- Photography from the local library — never Unsplash or stock.

### Routing
- Flat dot-named files under `src/routes/` (`booking.$id.pay.tsx` → `/booking/:id/pay`).
  `__root.tsx` is the only shell. `routeTree.gen.ts` is generated — never hand-edit.
- A path with children is a leaf named `.index.tsx`, never a component at the parent path.
  An Outlet-less parent swallows every child.
- Every route defines its own `head()`. Wizards keep state in `?step=`.
- Every route reachable from a real entry point. Count routes with
  `find src/routes -name '*.tsx' | wc -l` — don't quote a number from memory.

### Data
- Three kinds of content, three modules: UI copy, seed/demo content, runtime data.
  Runtime data is shaped so a real query replaces it without editing the screen.
- Store timestamps, never relative time strings.
- Never fabricate availability, counts, ratings or transaction state.
- **No in-app payments** in this phase. Bookings, rentals and sales end at *Confirmed*.
  Never imply a payment succeeded or a deposit was refunded.

### Database
- Data access is server-side via `createServerFn` in `src/lib/*.functions.ts`, guarded by
  `requireSupabaseAuth`. No client-side Supabase writes.
- Every schema change is a migration in `supabase/migrations/`. Never DDL on the live database.
- Ask before adding tables — reuse what exists (Master Schema in Notion).
- `profiles` read policy is enforced: `visibility = 'public' OR auth.uid() = id`
  (checked live 29 Sep 2026). Members/Limited profiles are therefore hidden from other users —
  a product decision is pending; don't work around it in code.

---

## 3. Before you say it's done

Run them, or say plainly that you didn't:

```sh
bun install
bunx tsc --noEmit
bun run lint
bun run build
```

Then a render pass at 412px on every touched screen. Every screen ships loading, empty, error and
offline states — never a raw failure.

- If a link, connector or file can't be read, say so.
- If two sources disagree, surface the conflict — don't pick one quietly. Log it on
  Known Documentation Drift.

---

## 4. Where the truth lives (Notion)

| Question | Page |
|---|---|
| What each module does | Master Module |
| Server functions | Functions |
| Tables | Master Schema |
| Screens and routes | Master Screens |
| Flows and journeys | Flows & Journeys |
| Users and personas | Canonical Personas & User Types |
| Look and behaviour | Design System |
| Brand | Brand |
| Stack and data rules | Architecture & Mapping |
| Docs vs reality | Known Documentation Drift |
| Release order | Release Phases — talent first |
