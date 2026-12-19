<?php
/* Einmalige Einrichtung: Tabellen anlegen und das Admin-Konto setzen. */
require __DIR__ . '/inc/start.php';

if (!konfig()) {
  fehlerseite(503, 'Einrichtung', '<p>Es fehlt noch die Datei <code>konto/config.php</code>.</p>'
    . '<ol><li>Im Mittwald-Kundencenter eine MySQL-Datenbank anlegen.</li>'
    . '<li><code>konto/config.beispiel.php</code> als <code>konto/config.php</code> speichern und die Zugangsdaten sowie ein eigenes Einrichtungswort eintragen.</li>'
    . '<li>Diese Seite neu laden.</li></ol>');
}

$wort = (string)(konfig()['einrichtungswort'] ?? '');
if (mb_strlen($wort) < 12) {
  fehlerseite(503, 'Einrichtung', '<p>In <code>konto/config.php</code> fehlt noch ein Einrichtungswort mit mindestens 12 Zeichen (<code>einrichtungswort</code>).</p>');
}

tabellen_anlegen();   // legt nur fehlende Tabellen an

if (eingerichtet()) {
  fehlerseite(200, 'Einrichtung', '<p class="meldung ok">Die Anmeldung ist eingerichtet. Ein Admin-Konto existiert bereits.</p>'
    . '<p><a class="knopf" href="/konto/anmelden.php">Zur Anmeldung</a></p>');
}

$fehler = [];
$alias = 'admin';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_pruefen();
  $ip = fehlversuch_schluessel('e', $_SERVER['REMOTE_ADDR'] ?? '');
  if (zu_viele_versuche([$ip => 5])) {
    $fehler[] = 'Zu viele Versuche. Bitte 15 Minuten warten.';
  } else {
    $alias = mb_strtolower(trim((string)($_POST['alias'] ?? '')));
    $p1 = (string)($_POST['passwort'] ?? '');
    $p2 = (string)($_POST['passwort2'] ?? '');
    if (!hash_equals($wort, (string)($_POST['wort'] ?? ''))) { $fehler[] = 'Das Einrichtungswort stimmt nicht.'; fehlversuch_merken([$ip]); }
    if (!alias_gueltig($alias)) $fehler[] = 'Der Name des Admin-Kontos darf nur Kleinbuchstaben, Ziffern, Punkt, Binde- und Unterstrich enthalten (3 bis 40 Zeichen).';
    if (mb_strlen($p1) < 12) $fehler[] = 'Das Admin-Passwort muss mindestens 12 Zeichen haben.';
    if ($p1 !== $p2) $fehler[] = 'Die beiden Passwörter sind nicht gleich.';
    if (!$fehler) {
      db()->prepare('INSERT INTO krk_konten (alias, passwort, rolle, gruppe, betriebe, erstellt) VALUES (?, ?, \'admin\', \'\', \'\', ?)')
        ->execute([$alias, password_hash($p1, PASSWORD_DEFAULT), jetzt()]);
      $st = db()->prepare('SELECT * FROM krk_konten WHERE alias = ?');
      $st->execute([$alias]);
      anmelden_als($st->fetch());
      nachricht('Fertig! Das Admin-Konto <b>' . h($alias) . '</b> ist angelegt und du bist angemeldet. Lege jetzt Konten für Lehrkräfte und Klassen an.');
      weiterleiten('/konto/verwaltung.php');
    }
  }
}

seite_kopf('Einrichtung');
echo '<p>Die Datenbank ist verbunden und die Tabellen sind angelegt. Lege jetzt das Admin-Konto an. Es kann alles sehen und Konten verwalten.</p>';
foreach ($fehler as $f) echo '<p class="meldung fehler">' . h($f) . '</p>';
echo '<form method="post" class="formular">' . csrf_feld()
  . '<label>Einrichtungswort (aus <code>config.php</code>)<input type="password" name="wort" required autocomplete="off"></label>'
  . '<label>Name des Admin-Kontos<input name="alias" value="' . h($alias) . '" required autocapitalize="none" spellcheck="false"></label>'
  . '<label>Admin-Passwort (mindestens 12 Zeichen)<input type="password" name="passwort" required minlength="12" autocomplete="new-password"></label>'
  . '<label>Admin-Passwort wiederholen<input type="password" name="passwort2" required minlength="12" autocomplete="new-password"></label>'
  . '<button class="knopf">Admin-Konto anlegen</button></form>';
seite_fuss();
