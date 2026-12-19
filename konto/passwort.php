<?php
require __DIR__ . '/inc/start.php';
$k = braucht_konto();
$min = $k['rolle'] === 'schueler' ? 8 : 10;
$fehler = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_pruefen();
  $alt = (string)($_POST['alt'] ?? '');
  $p1 = (string)($_POST['neu'] ?? '');
  $p2 = (string)($_POST['neu2'] ?? '');
  if (!password_verify($alt, $k['passwort'])) $fehler[] = 'Das bisherige Passwort stimmt nicht.';
  if (mb_strlen($p1) < $min) $fehler[] = "Das neue Passwort braucht mindestens $min Zeichen.";
  if ($p1 !== $p2) $fehler[] = 'Die beiden neuen Passwörter sind nicht gleich.';
  if (!$fehler) {
    // Neue Sitzungsnummer meldet das Konto auf allen anderen Geräten ab.
    db()->prepare('UPDATE krk_konten SET passwort = ?, sitzung_nr = sitzung_nr + 1 WHERE id = ?')
      ->execute([password_hash($p1, PASSWORD_DEFAULT), $k['id']]);
    $_SESSION['sitzung_nr'] = (int)$k['sitzung_nr'] + 1;
    nachricht('Dein Passwort ist geändert. Auf anderen Geräten bist du jetzt abgemeldet.');
    weiterleiten('/konto/passwort.php');
  }
}
seite_kopf('Passwort ändern', 'schmal');
foreach ($fehler as $f) echo '<p class="meldung fehler">' . h($f) . '</p>';
echo '<form method="post" class="formular">' . csrf_feld()
  . '<input type="text" name="alias" value="' . h($k['alias']) . '" autocomplete="username" hidden>'
  . '<label>Bisheriges Passwort<input type="password" name="alt" required autocomplete="current-password"></label>'
  . "<label>Neues Passwort (mindestens $min Zeichen)<input type=\"password\" name=\"neu\" required minlength=\"$min\" autocomplete=\"new-password\"></label>"
  . "<label>Neues Passwort wiederholen<input type=\"password\" name=\"neu2\" required minlength=\"$min\" autocomplete=\"new-password\"></label>"
  . '<button class="knopf">Passwort ändern</button></form>'
  . '<p><a href="/">Zur Startseite</a></p>';
seite_fuss();
