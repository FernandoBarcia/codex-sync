# Native synchronization laboratory

Not for production. CrossPoint TLS peer verification is not assured. Use a disposable WordPress site, synthetic books and unique disposable credentials. Never reuse your WordPress password.

Copy this directory into wp-content/plugins/codex-sync-native-lab. Set CODEX_KOSYNC_LAB to true in the test site's wp-config.php, then activate Codex Sync Native Lab. Under Tools > Codex Sync Lab generate credentials. Configure the reader with the test site's HTTPS origin followed by /wp-json/codex-sync/kosync. Verify the actual firmware URL construction before testing. Revoke credentials and deactivate after testing.

Test progress upload, retrieval, repeated history upload, cumulative checkpoints, invalid credentials and revocation. Select a received document and an existing fb_book in the admin panel. No Biblioteca Codex metadata is modified.

History is stored separately from progress; the native history payload does not include percentages. No automatic cross-protocol deduplication, clock-skew correction, production database migration, or frontend integration yet. Native automatic upload is not established. The lab uses a single isolated account and option-based storage, not a production schema. Deactivation revokes access but retains test records. Delete the disposable site after testing.

Run php test.php and lint every PHP file. These checks do not substitute for WordPress integration and physical-reader tests.

## Verified CrossPoint 2.1.0rc client behavior

Source: https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/lib/KOReaderSync/KOReaderSyncClient.cpp

The native client appends /users/auth and /syncs/progress to its configured base URL. Progress GET adds position_kinds=locator,percentage. The client calls setInsecure() for authentication and progress requests, so HTTPS alone does not authenticate the server.

Do not enter production WordPress credentials or expose this laboratory to the public Internet. For physical compatibility testing use an isolated trusted network, disposable WordPress instance, synthetic books and unique revocable laboratory credentials. Revoke them after testing. This is a risk reduction for testing, not a production security fix. A verified TLS client or another authenticated transport is required before production deployment. No firmware changes are proposed.

Automatic native session upload triggers and session transport remain to be verified separately.

## Native session compatibility test (2.1.0rc)

On the disposable WordPress site only, add CODEX_KOSYNC_SESSION_PROBE=true in wp-config.php before WordPress loads. Select a CrossPoint Sync compatible server type, not plain KOSync, and disable clipping sync. Use the laboratory base URL and disposable account. Open a synthetic EPUB, read normally for at least 10 active seconds with a valid clock, close it, then invoke manual progress synchronization.

The firmware probes GET /api/v1/bookmarks/{document}?cursor=0&limit=1 for sync_version=2. This laboratory responds only to that probe; bookmark operations return 501. SyncEngine.cpp in 2.1.0rc logs bookmark failure and independently attempts session upload. This is intentionally incomplete protocol support and must not be used with real bookmarks or production accounts.

Check the lab dashboard for the document and link a synthetic fb_book. Repeat synchronization and confirm that the session count and duration do not increase without new reading. Repeat with Wi-Fi disconnected during reading and reconnect before manual synchronization. Record firmware version, clock validity, session count, duration and progress; never record credentials. Revoke the account afterwards.

Source: https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/src/sync/SyncEngine.cpp

## First milestone: user-initiated synchronization

The first version uses the reader's native manual synchronization action. No background event plugin or firmware changes are required for this milestone. Automatic local recording and later user-initiated upload are separate from automatic network synchronization. Keep the experimental probe explicitly enabled only on the isolated test instance. Release acceptance requires physical progress and session upload, offline replay, deduplication, revocation and library display. Public production deployment remains blocked by unverified server certificates in the reader.

## Physical reader validation — 2026-12-12

The locally packaged 0.2.x series has been tested by the project owner with an Xteink X4 Pro: authentication, progress upload, session accumulation, manual and automatic library association, and frontend progress display. Repeated synchronization without reading did not increase the session count. The locally packaged 0.2.4 source has not yet been reconciled with this branch. Do not treat this branch as the tested 0.2.4 package.

Pending: offline replay, suspend synchronization, revocation, history and statistics validation, source reconciliation and release packaging. The reader's unverified TLS certificates remain a security blocker for production readiness. No firmware changes are planned.
