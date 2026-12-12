# Codex Sync · 0.1.0-alpha.1

[English](docs/README.en.md) · [Investigación técnica](docs/RESEARCH.md) · [Pruebas del dispositivo](docs/HARDWARE-TESTS.md)

Sesiones de lectura del Xteink vinculadas a libros existentes de Biblioteca Codex para WordPress, **sin modificar CrossPoint ni la app iOS**.

## Estado real

Esta primera versión experimental incluye dos ZIP instalables: un plugin web del Xteink para exportar el historial y un plugin WordPress para importarlo, mostrar porcentaje/tiempo y vincular libros. **Todavía no sincroniza automáticamente por Wi-Fi.** La captura de sesiones la realiza el firmware; la transferencia es manual.

El transporte de plugins de CrossPoint revisado no verifica certificados TLS. Por eso esta versión no guarda ni envía credenciales WordPress desde el lector. Los plugins de sincronización existentes usan ese mismo transporte; que funcionen no elimina esta limitación. No hay un modo «ignorar seguridad».

## Compatibilidad

| Componente | Estado verificado en código |
|---|---|
| CrossPoint 2.0.0 | Tiene eventos de sesiones, pero no el historial completo necesario para este exportador. No compatible con este flujo. |
| CrossPoint 2.1.0rc (`d227038`) | Incluye `/.crosspoint/reading_sessions.jsonl`; formato revisado. Pendiente de prueba física. |
| CrossPoint revisión `5937ec3` | Incluye historial; formato revisado. No implica compatibilidad con cualquier versión 2.x. |
| WordPress | PHP 8.0+, WordPress 6.4+ declarado; ver resultados de pruebas abajo. |
| Biblioteca Codex WP | Se vinculan registros `fb_book`; sus metadatos `_fb_book_*` no se modifican. |

No se recomienda actualizar o flashear el lector solo para esta prueba. Si tu firmware no genera el archivo, el exportador lo explica; no reconstruye sesiones inexistentes. La decisión de instalar una versión candidata de CrossPoint queda fuera de esta entrega.

## Instalación y uso

1. En un WordPress **de pruebas con HTTPS**, instala `codex-sync-wordpress-0.1.0-alpha.1.zip` en Plugins → Añadir plugin → Subir plugin. Actívalo junto a tu biblioteca.
2. Extrae `codex-sync-xteink-0.1.0-alpha.1.zip` en la raíz de la SD: debe quedar `/plugins/codex-sync/manifest.json` y `plugin.js`. Activa los plugins de CrossPoint y abre su interfaz web de transferencia → Plugins → Codex Sync. No añade una pantalla nativa: es un plugin web.
3. Con un firmware compatible, lee pasando páginas con el reloj configurado. El firmware solo registra actividad que cumpla sus reglas (al menos 10 segundos activos; no mide simplemente cuánto tiempo permanece abierto el libro).
4. Pulsa **Descargar historial de sesiones**, o copia `/.crosspoint/reading_sessions.jsonl` por USB/SD. Una respuesta 404 indica archivo ausente; no una sincronización completada. La transferencia local del lector usa HTTP; para evitar exponer el historial en la LAN usa USB/SD.
5. En WordPress → Ajustes → Codex Sync, importa el JSONL. Conserva el mismo nombre de lector en cada importación. Usa nombres diferentes para dispositivos distintos.
6. Busca y selecciona el libro existente para cada lectura. No se crean libros automáticamente. «Sin vincular» elimina la asociación y conserva las sesiones.

Puedes volver a importar el mismo historial: la identidad `(usuario, lector, documento, inicio)` evita duplicados. Si esa identidad llega con medidas diferentes, se rechaza toda la importación sin sobrescribir datos. El porcentaje mostrado corresponde a la sesión de inicio más reciente; no es una posición en vivo ni marca automáticamente un libro como terminado.

Límites: 8 MB, 20.000 líneas, 4 KB por línea; JSONL válido, sin líneas incompletas. Si el registro tiene una última línea cortada, conserva el original y reexporta tras cerrar la lectura. No hay borrado automático del historial. El identificador de documento es el de CrossPoint, no un ISBN: cambios de contenido o del modo de identificación KOSync pueden producir otra lectura que debe vincularse explícitamente. Cambiar el nombre del lector también cambia su identidad.

## Seguridad y datos

- Importación y administración requieren cuenta con `manage_options`, nonce y HTTPS.
- API opcional v2 con clave aleatoria de 256 bits, solo hash almacenado, rotación y revocación. Permite añadir sesiones; no editar libros. **Solo para clientes que verifiquen HTTPS**, nunca para el transporte CrossPoint revisado.
- No se confía en cabeceras proxy arbitrarias para detectar HTTPS. Configura TLS/proxy siguiendo la configuración de tu hosting.
- Sesiones y asociaciones en tablas propias InnoDB. No altera estados, fechas, valoraciones, portadas ni la API de Biblioteca. El progreso se muestra en Codex Sync, no se añade a la interfaz de la biblioteca existente.
- La tabla del scaffold `codex_sync_sessions` se conserva sin migrar: sus registros carecen de fechas de sesión fiables. La antigua ruta v1 se retira; las claves anteriores pueden revocarse desde ajustes. Desactivar/eliminar el plugin no borra tablas ni opciones; su eliminación definitiva se reserva a una decisión explícita del administrador.
- Datos guardados: identificador, nombre de lector, título/ruta, inicio, segundos activos, porcentaje y asociación al libro. No se suben EPUB ni credenciales del lector.

## Desarrollo y pruebas

```sh
php tests/session-test.php
node --test tests/plugin-test.cjs
# Solo en una instalación WordPress/BD desechable ya configurada:
CODEX_SYNC_TEST_DISPOSABLE=yes WP_ROOT=/ruta/wordpress php tests/integration-test.php
python3 scripts/package.py
```

La integración crea contenido de prueba: **no ejecutar contra producción**. CI usa WordPress 6.8.3 y MariaDB, ejecuta PHP 8.0/8.4 y genera paquetes después de pasar las pruebas. [Notas de entrega y validación](docs/RELEASE.md).

## Pendiente para la sincronización automática

Un transporte con autenticación del servidor verificable sin modificar CrossPoint, o soporte oficial futuro; recuperación duradera de eventos; pruebas físicas de sueño, desconexión y reintentos. La cola de eventos de los plugins (4 KB, descarte completo al llenarse) no se utiliza como historial. No se incluyen manifests de envío automático ni se prometen sesiones retroactivas en 2.0.0.
