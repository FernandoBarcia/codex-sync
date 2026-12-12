# Investigación de compatibilidad y transporte · 12 diciembre 2026

Se revisaron las fuentes, no solo las descripciones comerciales. No se modificó ninguno de estos repositorios de referencia.

| Referencia | Revisión | Mecanismo observado |
|---|---|---|
| [Calibre oficial](https://github.com/crosspoint-reader/calibre-plugins/tree/54f73d7e31dedc66c987ba3801fce92d286eccfa) | `54f73d7` | Descubrimiento UDP y subida EPUB por WebSocket local. No demuestra una vía segura de envío de sesiones a WordPress. |
| [Libby](https://github.com/ruqqq/crosspoint-plugins/blob/8aa65e18a4e6f8b5348ef5b29c0eb8570607bba1/libby/plugin.js) | `8aa65e1` | Plugin web; `api.relay`, identidad Bearer, configuración SD; préstamos y descarga. Es una implementación existente, no una garantía sobre todas las versiones actuales de Libby. |
| [Almanac](https://github.com/bartholomej/almanac.crosspoint-plugin/blob/360a4cd29a46115f0db9cb26a07f3c2b16e9e76e/almanac.crosspoint-plugin/device.json) | `360a4cd` | Device-code pairing, token de dispositivo, `reader.session`, `connect: true`. |
| [BookOrbit Sync](https://github.com/Styxbleich/BookOrbit-Sync-for-Crosspoint/blob/a3366daf046fe7bbc09de64a708b47db953fe018/bookorbit-sync.crosspoint-plugin/device.json) | `a3366da` | `reader.session`, cabeceras `x-auth-user`/`x-auth-key`, dos puntos de progreso por resumen. |
| [Readest 0.12.10, copia publicada en Hub](https://github.com/crosspoint-reader/crosspoint-plugin-hub/tree/bbdbf7ab5b5c09966ea44d14cecfd1216f1ba7cb/release-assets/readest/0.12.10) | Hub `bbdbf7a` | Clave por lector aprobada con código, `reader.session`, progreso KOSync; JS usa `api.relay`. |
| [CrossPoint Manga](https://github.com/FernandoBarcia/crosspoint-manga) | README y plugin consultados | Referencia de estructura SD/web; no se reutiliza el puente experimental. |
| [Biblioteca Codex WP](https://github.com/FernandoBarcia/biblioteca-codex-wp/tree/0df0e137ebb22046996bab869d1f56e9945309e1) | `0df0e13` | CPT `fb_book`, campos `_fb_book_*`, permisos de edición de posts. Codex Sync almacena asociaciones aparte. |

## TLS: qué se verificó

En [2.0.0 PluginHttp.cpp](https://github.com/crosspoint-reader/crosspoint-reader/blob/2.0.0/src/util/PluginHttp.cpp#L29), [2.1.0rc](https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/src/util/PluginHttp.cpp#L29) y revisión `5937ec3abd6febb196033d9da68e408e98df7c57`, `openClient()` llama a `http.setInsecure()`. El relé web de la revisión actual también utiliza `pluginhttp` (`src/network/CrossPointWebServer.cpp`, `handleRelay`). Por tanto, añadir `https://` o emparejar con un código no autentica por sí solo el servidor frente a un intermediario.

Se examinó FreeInk SDK en la revisión fijada por el firmware: `ebbd3f59a2d3488bc64797193b599ef754ec8fe1`, no una versión arbitraria del SDK. `libs/network/SecureNet/include/SecureClient.h` identifica `setInsecure()` como omisión de la verificación del par; `src/SecureClient.cpp` selecciona `WOLFSSL_VERIFY_NONE` en ese caso. Que existan APIs C++ para certificados no significa que el manifiesto SD las exponga.

No se afirma que estos servicios hayan sufrido ataques ni que todos sus transportes sean iguales. La conclusión se limita a las rutas de firmware revisadas. No se enviaron credenciales reales.

## Sesiones, offline y diferencias entre versiones

[Contrato oficial de eventos](https://github.com/crosspoint-reader/crosspoint-reader/blob/2.0.0/docs/plugin-events.md): sesiones activas, progreso en puntos básicos, entrega al menos una vez, cola por plugin de 4 KB que se descarta al llenarse. `plugin.js` se ejecuta en el navegador; no se mantiene ejecutándose en segundo plano durante la lectura.

La etiqueta 2.0.0 no contiene `src/sync/ReadingSessionLog.*`. [2.1.0rc sí lo contiene](https://github.com/crosspoint-reader/crosspoint-reader/blob/2.1.0rc/src/sync/ReadingSessionLog.h): historial append-only `/.crosspoint/reading_sessions.jsonl` con `doc`, `start`, `secs`, `from`, `to`, `tz`, `path`, `title`. La revisión actual también puede incluir `clk`. Los campos informativos adicionales se ignoran al importar. La captura depende de reloj válido y reglas de actividad del firmware; «automático» no equivale a todas las interacciones con el libro.

`doc` del historial depende del modo de identificación KOSync; `document` del evento usa el hash binario parcial. Solo coinciden si se usa la misma identidad. No se mezclan a ciegas ni se hace matching por título. La deduplicación del servidor incluye dispositivo y fecha; un hash parcial no se trata como prueba criptográfica de identidad de una obra.

El exportador usa el endpoint oficial `GET /download?path=...`, sin relé remoto y sin borrar ni escribir archivos del lector. Puede copiarse el JSONL por SD/USB si no se desea transferir datos de lectura por HTTP local. El navegador que abre la administración WordPress sí verifica su HTTPS de forma normal; no se introduce una conexión del lector a WordPress.

## Decisión de esta entrega

Entregar una versión experimental de **exportación/importación**, con limitaciones explícitas. No añadir un manifiesto de envío con TLS inseguro, ni parchear firmware, ni convertir una suposición en compatibilidad. La sincronización Wi-Fi autónoma sigue pendiente: requiere otra ruta verificable o soporte oficial futuro. Esta entrega no cumple todavía ese objetivo original.

## English summary

Calibre uses local WebSocket transfer. The inspected Libby implementation uses the device relay. Almanac, Readest and BookOrbit send native `reader.session` events with credentials. The inspected native HTTP transport and relay skip TLS peer verification. Pairing and token revocation do not fix that transport property.

Official 2.0.0 has events but not the complete history log. Official 2.1.0rc and the pinned current revision do. This release therefore exports that log without device credentials and imports it through the authenticated HTTPS WordPress dashboard. It does not claim autonomous sync or universal CrossPoint 2.x compatibility. All firmware/device testing remains pending.
