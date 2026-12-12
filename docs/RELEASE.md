# 0.1.0-alpha.1 — Exportación e importación / Export and import

**Experimental. Manual transfer only. Not an autonomous sync release.**

## Español

- Plugin web instalable en la SD para descargar el historial de CrossPoint; no modifica firmware ni guarda credenciales.
- Plugin WordPress con importación transaccional, validación, detección de duplicados/conflictos, porcentaje de la última sesión y tiempo activo.
- Administración en español, búsqueda y vinculación explícita de libros existentes.
- API v2 para clientes con HTTPS verificado, con credenciales revocables; v1 retirada.
- Datos de Biblioteca conservados; no modifica la app iOS ni la web de producción.

Requiere historial de sesiones: ausente en CrossPoint 2.0.0, verificado en código en 2.1.0rc. Pendiente de prueba física. Sin sincronización automática Wi-Fi por las limitaciones TLS del transporte revisado. No se recomienda instalar un firmware candidato solo para probar este plugin.

## English

Installable SD browser exporter and WordPress importer, Spanish administration, explicit book linking, transaction rollback, deduplication and conflict detection. Optional HTTPS-only v2 ingestion API with revocable keys for certificate-verifying clients. Existing library metadata and iOS are untouched. No native automatic sync. Requires the complete session history (verified in 2.1.0rc, absent in 2.0.0). Physical device testing remains pending.

## Validación local / Local validation

- PHP 8.4.27: 24 normalization checks.
- Node.js: 2 browser-plugin contract tests.
- WordPress 6.8.3 + MariaDB 11.8.9: 29 integration checks, with Biblioteca Codex WP revision `0df0e137ebb22046996bab869d1f56e9945309e1` loaded by WordPress.
- PHP syntax checks and deterministic ZIP creation/CRC checks.
- No physical Xteink tests, no production deployment, no TLS validation performed on hardware, no browser visual acceptance test.

CI repeats normalization/plugin/integration checks on PHP 8.0 and 8.4 with MariaDB 11.4. A successful CI run produces ZIP artifacts; the release workflow prepares a **draft prerelease** only from `develop`. Check the actual run before treating CI as passed.

## Entregables / Assets

- `codex-sync-wordpress-0.1.0-alpha.1.zip` — upload in WordPress Plugins.
- `codex-sync-xteink-0.1.0-alpha.1.zip` — extract at SD root.
- `SHA256SUMS` — SHA-256 integrity values.

Never install unvalidated changes on production. Retain the original history. Revoke test credentials when finished. Uninstall retains server-side data; no destructive cleanup is bundled.
