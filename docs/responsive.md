# Responsive & fitting — Phase 1

## Design
Mobile-first CSS (`public/assets/css/app.css`):
- Base: centred single column, max-width 560px — matches the
  portrait phone reference screenshots.
- ≥768px: max-width 720px. ≥1100px: shell expands to ~1100px
  centred; single-column sections (login, create, settings, board)
  stay at 720px so cards never stretch unnaturally; dashboard tiles
  become 3 columns; the archive becomes a 2-column grid; key-metric
  grids become 3 columns.
- Bottom pill navigation is fixed, centred, `max-width:
  calc(100vw - 24px)`; page content has 120px bottom padding so the
  nav never covers content. Nav links are min 44px tall (touch).
- Fitting rules: `overflow-x: hidden` on html/body; headings use
  `clamp()` sizes; `overflow-wrap: break-word/anywhere` on titles;
  board rows wrap; search bar wraps; metric grid collapses to 1
  column under 420px; tables sit in a horizontal-scroll wrapper;
  segmented buttons and nav shrink under 380px.

## Test results (2026-12-03, local)
- CSS audit (automated grep over `app.css`): `overflow-x:hidden`,
  `max-width:1100px`, `clamp(`, bottom-nav rules, and breakpoints at
  380px / 420px / 768px / 1100px all present.
- HTTP smoke test renders login, dashboard, archive, create and
  settings pages with no PHP errors at any width (server-side HTML is
  width-independent; layout is CSS-driven).
- Overflow audit: no fixed pixel widths larger than 320px in the CSS
  except the 1100px shell cap; all flex/grid children have
  `min-width: 0` or wrapping.

## NOT verified (needs a real browser)
- **Screenshots at narrow phone (320–360px), standard phone (390px),
  tablet (768px) and desktop (1280px) were NOT captured in this
  environment — there is no browser binary (no Chromium/Chrome/
  Firefox) in this VM.** Fitting was verified by CSS/HTML audit only.
  Before claiming "perfect fitting", run the app in a real browser at
  those widths and check: no horizontal scroll, no clipped text or
  buttons, no overlap with the bottom nav, and touch targets ≥ 44px.
