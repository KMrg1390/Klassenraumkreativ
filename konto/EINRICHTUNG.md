# Anmeldung einrichten (Mittwald)

Die Modellbetriebe (`/kickloop/`, `/weidenbogen/`) sind nur noch mit Zugang erreichbar.
Die Startseite, Impressum und Datenschutz bleiben offen.

## Rollen

| Rolle | sieht |
|---|---|
| Schüler:in | nur die freigeschalteten Betriebe (in der Regel einer) |
| Lehrkraft | freigeschaltete Betriebe + Hintergrundmaterial dazu |
| Admin | alles + Verwaltung |

Zugänge sind Aliase (z. B. `iba25a-07`). Bitte keine echten Namen verwenden.

## Einmalige Einrichtung

Reihenfolge einhalten, dann ist das Admin-Passwort gesetzt, bevor jemand anderes etwas tun kann.

1. **PHP-Version prüfen:** In mStudio für die App PHP 8.1 oder neuer einstellen.
2. **Datenbank anlegen:** mStudio → Projekt → *Datenbanken* → *MySQL-Datenbank anlegen*.
   Notieren: Hostname, Datenbankname, Benutzer, Passwort.
3. **config.php anlegen:** `konto/config.beispiel.php` kopieren, als `konto/config.php` speichern
   und die vier Werte eintragen. Bei `einrichtungswort` ein eigenes, langes Wort wählen
   (mindestens 12 Zeichen, z. B. drei zufällige Wörter). `config.php` nie ins GitHub-Repository legen.
4. **Hochladen:** alle Dateien des Repositorys hochladen, auch die versteckten `.htaccess`-Dateien
   (im Wurzelverzeichnis, in `konto/`, `konto/inc/`, `material/`) und dazu `konto/config.php`.
5. **Einrichtung aufrufen:** `https://www.klassenraumkreativ.de/konto/einrichtung.php`
   Einrichtungswort eingeben, Admin-Name und Admin-Passwort (mind. 12 Zeichen) setzen.
   Danach landest du direkt in der Verwaltung.
6. **Testen:** In einem privaten Browserfenster `https://www.klassenraumkreativ.de/kickloop/` öffnen.
   Es muss die Anmeldeseite kommen. Kommt stattdessen Kickloop, fehlt die `.htaccess` im Wurzelverzeichnis.

## Im Alltag

- **Verwaltung:** Startseite → *Anmelden* → *Verwaltung* (nur Admin).
  - *Klasse anlegen:* Gruppe, Anfang der Zugangsnamen, Anzahl und Betrieb wählen.
    Die Zugangskärtchen erscheinen **nur einmal** zum Drucken.
  - *Einzelnes Konto:* z. B. für Lehrkräfte.
  - Je Konto: Betriebe ändern, neues Passwort, sperren, Lernstand löschen, löschen.
  - *Ganze Gruppe löschen* am Schuljahresende.
- **Hintergrundmaterial (PPP, Lösungen):** per FTP oder Dateimanager in
  `material/kickloop/` bzw. `material/weidenbogen/` hochladen, gern mit Unterordnern (`LF2/`, `LF3/`).
  Lehrkräfte finden es unter *Material*. Der Ordner ist von außen gesperrt.
  **Nicht ins GitHub-Repository legen**, das Repository ist öffentlich.
- **Lernstand:** Was die Seiten bisher nur im Browser gespeichert haben, wird jetzt zusätzlich
  im Konto gespeichert. Wer sich an einem anderen Gerät anmeldet, macht dort weiter.
  Beim Abmelden wird der Stand vom Gerät gelöscht. Selbst eingetragene Namen (Namensschild)
  bleiben nur auf dem Gerät.

## Neuer Betrieb

1. Ordner im Wurzelverzeichnis anlegen, z. B. `textil/`.
2. In `konto/inc/betriebe.php` einen Eintrag ergänzen.
3. In der `.htaccess` im Wurzelverzeichnis den Namen in die Regel aufnehmen:
   `RewriteRule ^(kickloop|weidenbogen|textil)(/.*)?$ konto/tor.php [L,QSA]`
4. `material/textil/` für das Hintergrundmaterial anlegen.

## Technik in Kürze

- `.htaccess` leitet alle Aufrufe der Betriebsordner an `konto/tor.php`. Das prüft Anmeldung und
  Freischaltung und liefert dann die Datei aus. In HTML-Seiten setzt es `konto/lernstand.js` ein.
- Datenbanktabellen (werden bei der Einrichtung angelegt): `krk_konten`, `krk_lernstand`, `krk_fehlversuche`.
- Passwörter werden mit `password_hash` gespeichert. Nach 8 falschen Versuchen ist ein Zugang 15 Minuten gesperrt.
- Abmeldung nach 4 Stunden ohne Aktivität (einstellbar in `config.php`).
