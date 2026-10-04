<?php
// config.php
// Diese Datei liegt jetzt im Hauptordner (Document Root) zusammen mit den
// Ã¶ffentlichen Seiten. Die beiliegende .htaccess verhindert den direkten
// Aufruf im Browser - trotzdem: Zugangsdaten hier so behandeln, als kÃ¶nnten
// sie theoretisch gelesen werden (z.B. Passwort nach dem Testen Ã¤ndern).

// Platzhalter - werden bei der Installation von setup.php Ã¼berschrieben.
define('DB_HOST', 'HIER_DEIN_DB_SERVER');
define('DB_NAME', 'HIER_DEIN_DB_NAME');
define('DB_USER', 'HIER_DEIN_DB_BENUTZER');
define('DB_PASS', 'HIER_DEIN_PASSWORT');
