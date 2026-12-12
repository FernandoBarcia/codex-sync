# Codex Sync

Experimental reading progress synchronization between CrossPoint 2.x (Xteink) and Biblioteca Codex for WordPress.

## Status / Estado

Development scaffold. Not yet installable. Firmware event payloads, transport security and WordPress integration must be validated before release.

## Scope / Alcance

- Offline reading session capture and synchronization.
- Private WordPress REST API with revocable device credentials.
- Explicit book linking; no automatic duplicate book creation or completion.
- No EPUB uploads or external analytics.
- iOS integration is out of scope for the first release.

## Architecture

CrossPoint → HTTPS → WordPress companion plugin → existing `fb_book` records.

The companion plugin will keep session data separate from existing library fields until compatibility is verified. No production credentials should be committed.

## Release gates

1. Verify the exact CrossPoint 2.x event schema and TLS certificate validation.
2. Implement and test authenticated, idempotent session ingestion.
3. Validate book ownership and explicit linking.
4. Test offline retries on a physical Xteink.
5. Package installation ZIPs only after validation.
