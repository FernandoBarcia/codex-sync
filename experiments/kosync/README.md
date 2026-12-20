# Native synchronization laboratory

Not for production. CrossPoint TLS peer verification is not assured. Use a disposable WordPress site, synthetic books and unique disposable credentials. Never reuse your WordPress password.

Copy this directory into wp-content/plugins/codex-sync-native-lab. Activate Codex Sync; the native compatibility routes are enabled by default. Under Tools > Codex Sync generate credentials. Configure the reader with the test site's HTTPS origin followed by /wp-json/codex-sync/kosync. Verify the actual firmware URL construction before testing. Revoke credentials and deactivate after testing.

Test progress upload, retrieval, repeated history upload, cumulative checkpoints, invalid credentials and revocation. Select a received document and an existing fb_book in the admin panel. No Biblioteca Codex metadata is modified.

History is stored separately from progress; the native history payload does not include percentages. No automatic cross-protocol deduplication, clock-skew correction, or production database migration. The separate personal Biblioteca plugin can display linked progress. The lab uses a single isolated account and option-based storage, not a production schema. Deactivation revokes access but retains test records. Delete the disposable site after testing.

Run php test.php and lint every PHP file. These checks do not substitute for WordPress integration and physical-reader tests.

## Verified CrossPoint 2.1.0rc client behavior

Source: https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/lib/KOReaderSync/KOReaderSyncClient.cpp

The native client appends /users/auth and /syncs/progress to its configured base URL. Progress GET adds position_kinds=locator,percentage. The client calls setInsecure() for authentication and progress requests, so HTTPS alone does not authenticate the server.

Do not enter production WordPress credentials or expose this laboratory to the public Internet. For physical compatibility testing use an isolated trusted network, disposable WordPress instance, synthetic books and unique revocable laboratory credentials. Revoke them after testing. This is a risk reduction for testing, not a production security fix. A verified TLS client or another authenticated transport is required before production deployment. No firmware changes are proposed.

Automatic native session upload triggers and session transport remain to be verified separately.

## Native session compatibility test (2.1.0rc)

The session compatibility probe is enabled by default unless CODEX_KOSYNC_SESSION_PROBE is explicitly disabled. Select a CrossPoint Sync compatible server type, not plain KOSync, and disable clipping sync. Use the laboratory base URL and disposable account. Open a synthetic EPUB, read normally for at least 10 active seconds with a valid clock, close it, then invoke manual progress synchronization.

The firmware probes GET /api/v1/bookmarks/{document}?cursor=0&limit=1 for sync_version=2. This laboratory responds only to that probe; bookmark operations return 501. SyncEngine.cpp in 2.1.0rc logs bookmark failure and independently attempts session upload. This is intentionally incomplete protocol support and must not be used with real bookmarks or production accounts.

Check the lab dashboard for the document and link a synthetic fb_book. Repeat synchronization and confirm that the session count and duration do not increase without new reading. Repeat with Wi-Fi disconnected during reading and reconnect before manual synchronization. Record firmware version, clock validity, session count, duration and progress; never record credentials. Revoke the account afterwards.

Source: https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/src/sync/SyncEngine.cpp

## First milestone: user-initiated synchronization

The first version uses the reader's native manual synchronization action. No background event plugin or firmware changes are required for this milestone. Automatic local recording and later user-initiated upload are separate from automatic network synchronization. Use the compatibility probe only on an isolated test instance. Release acceptance requires physical progress and session upload, offline replay, deduplication, revocation and library display. Public production deployment remains blocked by unverified server certificates in the reader.

## Physical reader validation — 2026-12-12

This review imports the six PHP modules from the 0.2.4 package. The project owner confirmed from his Xteink X4 Pro that the percentage on his site increased when he put the reader to sleep. That check confirms progress, not the automatic upload of sessions. Manual progress and session uploads were also reported.

Pending physical checks: offline replay, upload of sessions on suspend, revocation, and detailed history and statistics. The reader's unverified TLS certificates remain a security blocker for production readiness. No firmware changes are planned.

## 0.2.5 (unreleased) — iOS progress contract

Additive changes on top of the imported 0.2.4 modules; no new routes, no schema change, no firmware change.

- `codex_kosync_lab_book_progress()` also returns `fraction`, the reader's 0–1 value exactly as received. `percentage` keeps its two-decimal rounding for the admin screens.
- `codex_sync_linked_progress()` returns the progress of every linked book the current user may edit, keyed by book ID (one entry per book, never one per document). Biblioteca 1.60.5 exposes it to the iOS app as `GET /wp-json/fb-books/v1/progress`.
- After each stored progress, the action `codex_sync_progress_saved($document, $fraction)` lets the library react; `codex_sync_book_for_document()` gives the linked book. Biblioteca 1.60.7 uses it to mark a book read when the reader reaches its last page (exactly 1: CrossPoint sends no finished flag of its own). The setting «Marcar como leído al llegar a la última página» in Tools › Codex Sync switches it off.
- Progress metadata also keeps `series` and `series_index` (CrossPoint sends them from the EPUB with extended metadata). With the setting «Crear en Leyendo los libros nuevos…», Biblioteca 1.61.0 creates the book of a document the library does not have, already linked, on the same event.
- Fix: the automatic settings are stored as 1 or 0. `update_option()` does not store `false` for an option that was never saved, so unticking «Vincular automáticamente» was lost.
- `integration.php` now checks the untouched fraction, repeated uploads without duplicate links and the anonymous case.

### CrossPoint rounding (read-only review of crosspoint-reader `e204e68`, 2026-12-12)

The reader sends `percentage` as a 0–1 float. On screen it rounds half up to a whole number: `static_cast<int>(fraction * 100 + 0.5)` in the reader menu, the toolbar and the home screen (`EpubReaderActivity::bookPercentFor`, `BookProgress.cpp`); the status bar prints `%.0f%%`, which also rounds to the nearest. It never truncates. Clients that show whole percentages should round half up so 43.5 % reads «44 %» on both screens.

### TLS limitation (unchanged)

Every HTTP client of the firmware at `e204e68` still calls `setInsecure()` (`KOReaderSyncClient.cpp`, `PluginHttp.cpp`); no CA certificate or bundle is configured anywhere. The reader therefore does not authenticate the server: on an untrusted network an intermediary could read the `x-auth-key` header and the progress, and then write progress or sessions with it. It cannot reach the WordPress account or application passwords, which never leave the iOS app. Mitigations within this plugin: a dedicated reader-only credential (never a WordPress password), short rotation and immediate revocation from Tools › Codex Sync, strict payload validation, and no route that changes book fields or states. Synchronise on a trusted network. No firmware changes are planned; a definitive release still requires this limitation to be accepted explicitly.

## Licorice (Xteink stock firmware), 0.2.7

Observed on an X4 Pro with Licorice 26121904 (19 Dec 2026, request log of 0.2.6): it authenticates and identifies books exactly like CrossPoint (same filename MD5, same metadata plus `language`), reads with `GET /syncs/progress/{document}` and `GET /api/v1/progress/{document}`, and writes with `PUT /api/v1/progress`, falling back to `PUT /syncs/progress` on 404. It sent no reading sessions and no bookmark probe. 0.2.7 answers the CrossPoint Sync routes `PUT /api/v1/progress` and `GET /api/v1/progress/{document}` (shape from crosspoint-sync docs/API.md: `{"document","devices":[…]}`), so Licorice no longer gets 404s. The optional `position` object is stored only with the percentage it was sent with.

### Reading time from Licorice, 0.2.8

With «Extras de CrossPoint → Sincronizar estadísticas» on, Licorice sends no sessions: it sends CrossPoint Sync counter snapshots, `PUT /api/v1/stats/counters/global` and `PUT /api/v1/stats/counters/books`, after every sync, and then reads `GET /api/v1/stats/summary`, `/streak` and `/books`. 0.2.8 acknowledges both PUTs with `counter_ids: 1`. Each book item's `daily` list (seconds per local day, cumulative) becomes one session-shaped record per device, book and day (`codex_kosync_lab_s_*`, `daily: true`), kept at the largest value seen and ending on that day, so the library and the history panel count it like CrossPoint's sessions and resends never add up. Global totals carry no book and are not kept. A device that has sent real sessions (`codex_kosync_lab_session_devices`) has its counters acknowledged but not stored, so a reader sending both is never counted twice. The three summary GETs stay unanswered.

### Request log grouped by synchronization, 0.2.9

The log screen groups requests that arrive less than 90 s apart from the same client into one synchronization: a collapsed row with the date, the reader (Licorice's body says `GanCao`), what it did (progress sent, the book's reading time, sessions) and how many requests failed; the requests and their bodies open inside. Only the last 8 synchronizations show unless «Ver las N sincronizaciones» is followed. Above them, one line lists the routes the reader still asks for and Codex Sync does not answer (a route that answered later is left out; document ids become `{documento}`). Storage, the 100-request cap and the JSON download are unchanged.

### Routes left unanswered on purpose, 0.2.10

Licorice asks after every sync for `PUT /api/v1/documents` and `GET /api/v1/stats/summary`, `/streak` and `/books`. They stay 404 on purpose: the three stats reads would only send the reader its own numbers back (and the protocol lets a reader restore its history from `/stats/books`, so incomplete data could overwrite its counters), and the documents list repeats the title, authors and filename already sent with the progress. The log shows them in grey as «sin uso» instead of as failures, and the line of routes the reader asks for lists neither them nor a route this version now answers.
