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
