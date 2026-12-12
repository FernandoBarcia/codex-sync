# Codex Sync — experimental 0.1.0-alpha.1

Two installable plugins, without firmware or iOS changes. **Automatic Wi-Fi synchronization is not implemented in this release.** CrossPoint captures sessions; the user transfers its JSONL history to WordPress manually.

## Install

1. Install the WordPress ZIP on an HTTPS **test site**, alongside Biblioteca Codex.
2. Extract the Xteink ZIP to the SD root (`/plugins/codex-sync/`). Enable CrossPoint plugins; open Codex Sync in the reader's browser interface. This is a web plugin, not a native device screen.
3. Download the history or copy `/.crosspoint/reading_sessions.jsonl` from SD/USB. CrossPoint 2.0.0 does **not** contain this history. Its schema is verified in official `2.1.0rc` (`d227038`) and revision `5937ec3`; physical-device validation is pending. Do not flash a release candidate just for this test.
4. Open WordPress → Settings → Codex Sync (Spanish interface), choose a stable reader name and import the file. Reuse that name for the same device. Use distinct names for different devices.
5. Search and select existing `fb_book` records. No books are created; library metadata, status, ratings and dates stay untouched. Progress is displayed inside Codex Sync only.

History is not deleted. Reimporting is safe: identity is `(user, reader, document, start)`. Changed measurement data with the same identity causes a conflict and rolls back the entire import. Changing document matching mode/content may change book identity. Progress is taken from the latest session start, not the historical maximum or a live reading position.

Limits: 8 MB, 20,000 lines, 4 KB per line. Invalid/truncated JSONL is rejected atomically; retain the original and export again after leaving the reader. Active reading uses firmware rules (at least ten counted seconds and a valid clock), not time with a book open.

## Security

The reviewed CrossPoint native event transport and web relay call `setInsecure()`. Existing sync plugins share this limitation. This release has no native network handlers, WordPress tokens on SD, or unsafe bypass. Device-local file download uses HTTP; choose USB/SD to avoid exposing reading history on the LAN. WordPress import requires an administrator, nonce and HTTPS.

An optional `codex-sync/v2/sessions` endpoint supports a 256-bit revocable token, stored only as a hash. Use only a client that validates HTTPS, not the reviewed CrossPoint transport. Tokens authorize session ingestion only. See [API](https://github.com/FernandoBarcia/codex-sync/blob/develop/docs/API.md).

The original scaffold table is preserved, not silently migrated: it lacks trustworthy session dates. v1 is removed. Uninstall/deactivation retains data/options; revoke any key before uninstalling. A permanent wipe requires explicit administrator action.

## Checks and release status

Run `php tests/session-test.php`, `node --test tests/plugin-test.cjs`, and, against a disposable configured WordPress database only, `CODEX_SYNC_TEST_DISPOSABLE=yes WP_ROOT=/path/to/wordpress php tests/integration-test.php`. Build with `python3 scripts/package.py`. Tests create content: never target production.

See [research](https://github.com/FernandoBarcia/codex-sync/blob/develop/docs/RESEARCH.md), [release validation](https://github.com/FernandoBarcia/codex-sync/blob/develop/docs/RELEASE.md), and [physical test checklist](https://github.com/FernandoBarcia/codex-sync/blob/develop/docs/HARDWARE-TESTS.md). A complete autonomous sync release still needs a verified transport and durable delivery path. Neither is claimed here.
