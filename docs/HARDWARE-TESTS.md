# Pruebas físicas pendientes / Pending device checks

No se ha probado en un Xteink físico. No introducir tokens WordPress en el lector ni modificar firmware para estas pruebas.

1. Anotar versión exacta de CrossPoint. Comprobar si existe el historial; en 2.0.0 no se espera. Si no existe, detener esta prueba; no interpretar la ausencia como cero lecturas.
2. Copiar el plugin SD. Activar plugins, abrir la interfaz web y comprobar texto, botón y descarga; confirmar que no pide credenciales.
3. Con reloj correcto, leer páginas hacia delante al menos 10 segundos activos, cerrar el libro/dormir. Comprobar nueva línea válida en el historial sin Wi-Fi.
4. Repetir varias sesiones offline, reiniciar y confirmar persistencia. Exportar después desde la web o por SD/USB.
5. Importar en WordPress de pruebas. Confirmar segundos, porcentaje y libro. Reimportar: cero sesiones nuevas. Vincular un `fb_book` existente y verificar que no cambian sus campos originales.
6. Probar ruta/título con acentos y comillas, historial vacío, archivo ausente y última línea truncada. Deben aparecer errores claros sin falsos éxitos ni importaciones parciales.
7. Confirmar que desactivar/eliminar Codex Sync no borra el historial del lector. Revocar claves de prueba en WordPress.

English: verify the exact official firmware, history availability, browser plugin installation, offline recording across sleep/reboot, export, idempotent import, explicit linking and malformed/missing-file handling. Use a disposable HTTPS WordPress site. No physical tests have been executed; no device firmware changes are included.
