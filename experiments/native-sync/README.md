# Native sync prototype — not for production

This experiment is intentionally outside the installable package. It uses the official declarative reader.session event and connect:true. The existing WordPress v2 receiver accepts its numeric session fields. No book path or title is transmitted (raw event substitutions are not JSON escaped).

Do not install or enter a real token until the exact firmware transport has been verified to authenticate the server. Previous inspected revisions use setInsecure(). A scoped token does not fix interception or forged acknowledgements. Use a disposable WordPress instance and synthetic readings only for transport experiments. No real credentials belong in this repository.

Expected flat config.json fields: server (HTTPS origin without trailing slash), source (stable lowercase reader ID), token (disposable 64-hex v2 token). Verify the config declaration against the exact firmware revision before installing. Copy the manifest into the existing plugin folder only for an explicitly authorized test. Revoke test token afterwards.

The native queue is bounded and may lose events; keep manual history export. Do not mix history and native identities until KOSync document identification is confirmed. No automatic history recovery or Biblioteca UI integration is implemented here. No hardware or end-to-end tests have run for this prototype.

Reference: https://github.com/crosspoint-reader/crosspoint-reader/blob/develop/docs/plugin-events.md
