# Native synchronization laboratory

Not for production. CrossPoint TLS peer verification is not assured. Use a disposable WordPress site, synthetic books and unique disposable credentials. Never reuse your WordPress password.

Copy this directory into wp-content/plugins/codex-sync-native-lab. Set CODEX_KOSYNC_LAB to true in the test site's wp-config.php, then activate Codex Sync Native Lab. Under Tools > Codex Sync Lab generate credentials. Configure the reader with the test site's HTTPS origin followed by /wp-json/codex-sync/kosync. Verify the actual firmware URL construction before testing. Revoke credentials and deactivate after testing.

Test progress upload, retrieval, repeated history upload, cumulative checkpoints, invalid credentials and revocation. Select a received document and an existing fb_book in the admin panel. No Biblioteca Codex metadata is modified.

History is stored separately from progress; the native history payload does not include percentages. No automatic cross-protocol deduplication, clock-skew correction, production database migration, or frontend integration yet. Native automatic upload is not established. The lab uses a single isolated account and option-based storage, not a production schema. Deactivation revokes access but retains test records. Delete the disposable site after testing.

Run php test.php and lint every PHP file. These checks do not substitute for WordPress integration and physical-reader tests.
