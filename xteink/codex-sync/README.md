# Codex Sync · Experimental

Plugin web: abre la interfaz de transferencia de CrossPoint → Plugins → Codex Sync.

Descarga `/.crosspoint/reading_sessions.jsonl` y súbelo en WordPress → Ajustes → Codex Sync. También puedes copiarlo por SD/USB. La captura la hace el firmware; el envío a WordPress es manual.

CrossPoint 2.0.0 no genera este historial. Formato revisado en 2.1.0rc y revisión 5937ec3; pendiente de prueba física. No actualices el firmware solo para esta prueba. Si el archivo no existe, no hay una importación disponible por esta vía.

No introduzcas credenciales WordPress. No se usa el relé remoto ni la cola de eventos; no se borran datos. La descarga local usa HTTP: usa USB/SD si quieres evitar transferir el historial por la LAN.

English: browser plugin for exporting the official history, then manually importing it in the HTTPS WordPress dashboard. Requires a firmware that writes the history (verified in code in 2.1.0rc, absent in 2.0.0). No automatic Wi-Fi sync, device credentials or firmware modifications. Physical testing pending.
