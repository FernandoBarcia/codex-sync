# Codex Sync WordPress · Experimental

Activa el plugin en un sitio de pruebas con HTTPS. Abre Ajustes → Codex Sync, importa el historial JSONL del lector y vincula cada lectura con un libro existente.

No modifica campos de Biblioteca Codex ni crea libros. El progreso se muestra aquí; no se integra aún en la interfaz de la biblioteca ni en iOS. Reimportar el mismo archivo no duplica sesiones; datos contradictorios o JSON inválido cancelan toda la importación. Conserva el nombre del lector entre importaciones.

Esta versión no recibe sesiones automáticamente desde el Xteink. El transporte de CrossPoint revisado no verifica certificados: no copies claves al lector. La API v2 solo debe usarse con clientes que verifiquen HTTPS. Crear/renovar y revocar claves está disponible en ajustes.

Archivos: máximo 8 MB, 20.000 líneas, 4 KB por línea. Se conservan las tablas anteriores del prototipo sin migración automática. Desactivar o eliminar el plugin no borra los datos. Prueba física del Xteink pendiente.

Documentación completa: https://github.com/FernandoBarcia/codex-sync/tree/develop
