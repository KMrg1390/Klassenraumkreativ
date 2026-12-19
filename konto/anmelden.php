<?php
require __DIR__ . '/inc/start.php';
braucht_einrichtung();

$weiter = sicheres_ziel($_GET['weiter'] ?? $_POST['weiter'] ?? '');
$k = konto();
if ($k && $_SERVER['REQUEST_METHOD'] !== 'POST') weiterleiten($weiter ?: '/');

$fehler = '';
$alias = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_pruefen();
  $alias = mb_strtolower(trim((string)($_POST['alias'] ?? '')));
  $passwort = (string)($_POST['passwort'] ?? '');
  $s_alias = fehlversuch_schluessel('a', $alias);
  $s_ip = fehlversuch_schluessel('i', $_SERVER['REMOTE_ADDR'] ?? '');
  // Ganze Klassen sitzen oft hinter einer Schul-IP, daher großzügig je IP.
  if (zu_viele_versuche([$s_alias => 8, $s_ip => 100])) {
    $fehler = 'Zu viele falsche Versuche. Bitte warte 15 Minuten oder frag deine Lehrkraft.';
  } else {
    $st = db()->prepare('SELECT * FROM krk_konten WHERE alias = ?');
    $st->execute([$alias]);
    $konto = $st->fetch();
    $ok = $konto && password_verify($passwort, $konto['passwort']);
    if (!$konto) password_verify($passwort, '$2y$10$3Juv.LgtfQSLCYLVHg4jNOX5F4ng7wMwhQ4Ul7b7MPruTdRURmMpa'); // gleiche Laufzeit
    if ($ok && !$konto['aktiv']) {
      $fehler = 'Dieses Konto ist gesperrt. Bitte wende dich an deine Lehrkraft.';
    } elseif ($ok) {
      if (password_needs_rehash($konto['passwort'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE krk_konten SET passwort = ? WHERE id = ?')->execute([password_hash($passwort, PASSWORD_DEFAULT), $konto['id']]);
      }
      anmelden_als($konto);
      if (!$weiter && $konto['rolle'] === 'schueler') {
        $liste = $konto['betriebe'] === '' ? [] : explode(',', $konto['betriebe']);
        if (count($liste) === 1 && isset(betriebe()[$liste[0]])) $weiter = '/' . $liste[0] . '/';
      }
      weiterleiten($weiter ?: '/');
    } else {
      fehlversuch_merken([$s_alias, $s_ip]);
      $fehler = 'Zugangsname oder Passwort stimmen nicht.';
    }
  }
}

seite_kopf('Anmelden', 'schmal');
if (isset($_GET['abgemeldet'])) echo '<p class="meldung ok" role="status">Du bist abgemeldet.</p>';
if ($weiter && !$fehler) echo '<p>Für diese Seite brauchst du deinen Zugang.</p>';
if ($fehler) echo '<p class="meldung fehler" role="alert">' . h($fehler) . '</p>';
echo '<form method="post" class="formular">' . csrf_feld()
  . '<input type="hidden" name="weiter" value="' . h($weiter) . '">'
  . '<label>Zugangsname<input name="alias" value="' . h($alias) . '" required autofocus autocapitalize="none" autocomplete="username" spellcheck="false"></label>'
  . '<label>Passwort<input type="password" name="passwort" required autocomplete="current-password"></label>'
  . '<button class="knopf">Anmelden</button></form>'
  . '<p class="klein">Deinen Zugang bekommst du von deiner Lehrkraft. Passwort vergessen? Deine Lehrkraft oder die Verwaltung kann ein neues vergeben.</p>';
seite_fuss();
