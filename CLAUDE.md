# World View

React (Vite) web app + a small PHP API for a wall-mounted Lenovo tablet behind a
3D-printed frame with cut-outs. The screen is divided into absolutely
positioned "sections" (slots) that line up with the frame's holes. The tablet
runs the sibling repo `world-view-android-wrapper` (a kiosk WebView shell); on
this machine both live under `~/Developer/world-view-system/`.

## Architecture

- `src/App.jsx` — loads the slot layout from `GET /api/layout`, renders one
  component per slot, and owns the keyboard-driven layout editor (press `H` in
  the app for keys). Slot indexes are load-bearing:
  0. `DecartCamera` — camera restyled live through Decart's realtime API
     (`lucy-restyle-latest` via `@decartai/sdk`, same flow as magic-camera-android).
     Tap pauses/resumes (freeze frame, no frames sent while paused). Style
     switches fade the feed out and reveal on the server's `prompt_ack`, and
     also reset a 1-minute auto-pause countdown (`AUTO_PAUSE_MS`); idling on
     one style for a minute auto-pauses, and it stays paused until tapped.
     It also auto-pauses when the *raw* camera looks blank (dark, one flat
     color, or no edges) for 3s (`startBlankWatch`; tune with `?debug=blank`).
  1. `StyleCarousel` — swipeable style-name picker (styles in `src/styles.js`),
     shared `styleIndex` state lives in App.
  2. `Histogram`, 3–5. `StatPanel` (LUM/CON/SHP) — driven by metrics sampled
     from the *stylized* feed (`startMetricsSampling` in `CameraView.jsx`).
- Visual language for the side panels: monochrome white-on-black CRT — Roboto
  Mono 400 (Google Fonts, monospace fallback), phosphor glow, 3px scanlines.
- `api/index.php` — run by Apache, which also serves `dist/` (see `apache.conf`;
  copy changes to `/etc/apache2/php-apps/world-view.conf` and reload Apache).
  `GET/PUT /api/layout` and `GET /api/config`. A saved layout goes in
  `data/layout.json` (not in git); until then `layout.default.json` is used.

## Secrets — never commit these

`.env` (gitignored, see `.env.example`) holds `DECART_API_KEY` and
`ACCESS_KEY`. `GET /api/config` returns the Decart key **only** when the
request carries `?key=<ACCESS_KEY>`; the app forwards its own `?key=` URL
param. Without it the camera slot shows "No API key". The production server
has its own `.env` in the deployed app directory (same host/path as the deploy
target in `.github/workflows/deploy.yml`; SSH from Leo's Mac works) — deploys
don't touch it; new env vars must be added there manually.

## Workflow

- Dev: `npm run dev`, with `php -S localhost:3138 api/index.php` running for the
  API (Vite proxies `/api` to it). Open Vite's address with
  `?key=<ACCESS_KEY from .env>`.
- Deploy: push to `main` on GitHub → Actions pushes to the DreamCompute server
  → live at https://world-view.leo.gd. The tablet URL needs the `?key=` param
  (the wrapper bakes it in from its gitignored `secrets.properties`).
- Layout numbers in `layout.default.json` are calibrated on the physical
  tablet (TB310FU) — don't "clean them up".
