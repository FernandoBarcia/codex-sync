/* Browser surface of the official CrossPoint plugin host. No relay or credentials. */
CrossPoint.registerPlugin((container) => {
  const heading = document.createElement('h2');
  heading.textContent = 'Codex Sync';
  const explanation = document.createElement('p');
  explanation.textContent = 'Exporta tus sesiones y súbelas en WordPress → Ajustes → Codex Sync. La captura depende del historial del firmware; el envío es manual.';
  const warning = document.createElement('p');
  warning.textContent = 'CrossPoint 2.0.0 no incluye el historial completo. Esta función requiere una versión oficial que genere reading_sessions.jsonl. Si no está disponible, no se inventan ni reconstruyen sesiones.';
  const download = document.createElement('a');
  download.textContent = 'Descargar historial de sesiones';
  download.className = 'btn';
  download.href = '/download?path=' + encodeURIComponent('/.crosspoint/reading_sessions.jsonl');
  download.download = 'reading_sessions.jsonl';
  const help = document.createElement('p');
  help.textContent = 'Activa la transferencia de archivos del lector. Si la descarga responde 404, comprueba la versión y que hayas leído pasando páginas durante al menos 10 segundos con el reloj configurado. También puedes copiar el archivo desde la SD. El historial original se conserva. Usa USB si prefieres evitar la transferencia por la red local.';
  container.append(heading, explanation, warning, download, help);
});
