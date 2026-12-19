<?php
/* Vorlage für die Zugangsdaten.
   1. Diese Datei als config.php im selben Ordner (konto/) speichern.
   2. Die Werte aus dem Mittwald-Kundencenter eintragen (Datenbanken → MySQL).
   3. Ein eigenes, langes Einrichtungswort wählen. Es wird nur einmal bei
      /konto/einrichtung.php gebraucht und schützt die Einrichtung vor Fremden.
   config.php gehört NICHT ins GitHub-Repository. */
return [
  'db_host' => 'mysql-xxxxxx.ps.mittwald.de',   // „Hostname“ der Datenbank
  'db_port' => 3306,
  'db_name' => 'mysql_xxxxxxxx',                // Name der Datenbank
  'db_user' => 'dbu_xxxxxxxx',                  // Benutzername
  'db_pass' => '',                              // Passwort des Datenbank-Benutzers

  'einrichtungswort' => '',                     // z. B. drei zufällige Wörter, mind. 12 Zeichen

  // Nach so vielen Stunden ohne Aktivität wird man abgemeldet.
  'sitzung_stunden' => 4,
];
