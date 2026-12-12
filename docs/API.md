# REST API v2 / API REST v2

For HTTPS-verifying clients only. Para clientes que verifiquen el certificado HTTPS.

`POST /wp-json/codex-sync/v2/sessions`

Headers: `Content-Type: application/json`, `X-Codex-Token: <64 lowercase hex characters>`.

```json
{
  "source": "xteink-x4-pro",
  "session": {
    "doc": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    "start": 1760000000,
    "secs": 120,
    "from": 1500,
    "to": 1600,
    "path": "/Books/Example.epub",
    "title": "Example"
  }
}
```

`from`/`to`: basis points 0–10000. `start`: Unix seconds, 2000 onward, no more than five minutes in the future. `secs`: 10–604800; integer values only. REST body cap 8192 bytes. Source: lowercase ASCII letters/digits/underscore/hyphen, 1–40 bytes, first character alphanumeric.

Also accepts the documented `reader.session` field names (`document`, `start_time`, `duration_seconds`, `start_progress_bp`, `end_progress_bp`; optional `end_time`, `progress_scale`, `book`). Event string integers are normalized strictly. If supplied, compact `end_time` must equal `start_time + duration_seconds`. The importer can also read a raw `reader.session` envelope with `e` and `vars`.

Responses: 201 inserted, 200 identical replay, 400 invalid, 401 missing/revoked key, 403 non-HTTPS, 409 same identity with different measured values, 413 too large, 500 storage failure. A 2xx is the acknowledgement; retry failed/network-ambiguous requests with unchanged identity and values. Replays compare measurements, not mutable title/path. The server does not trust event IDs for uniqueness.

Keys are single-owner/single-active-key in this experimental version, scoped to ingestion. Rotation invalidates the previous key. A removed administrator capability also invalidates it. The API does not expose a book list, linking or library modification endpoint. Do not enable wildcard CORS or put credentials in URLs. No device pairing protocol is claimed.
