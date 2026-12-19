<?php
/* Verwaltung der Konten. Nur für Admin-Konten. */
require __DIR__ . '/inc/start.php';
$ich = braucht_admin();
$db = db();

function betriebe_aus_formular(): array {
  $b = array_values(array_intersect(array_keys(betriebe()), (array)($_POST['betriebe'] ?? [])));
  return $b;
}

function konto_laden(int $id): ?array {
  $st = db()->prepare('SELECT * FROM krk_konten WHERE id = ?');
  $st->execute([$id]);
  return $st->fetch() ?: null;
}

function zugangsliste(array $zeilen, string $titel): void {
  // Wird einmal angezeigt (und kann gedruckt werden). Passwörter werden nicht gespeichert.
  $_SESSION['zugaenge'] = ['titel' => $titel, 'zeilen' => $zeilen];
}

/* ---------- Aktionen ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_pruefen();
  $aktion = (string)($_POST['aktion'] ?? '');
  $zurueck = '/konto/verwaltung.php' . (isset($_POST['filter']) && $_POST['filter'] !== '' ? '?gruppe=' . rawurlencode((string)$_POST['filter']) : '');

  if ($aktion === 'klasse') {
    $gruppe = trim((string)($_POST['gruppe'] ?? ''));
    $praefix = mb_strtolower(trim((string)($_POST['praefix'] ?? '')));
    $anzahl = (int)($_POST['anzahl'] ?? 0);
    $betr = betriebe_aus_formular();
    $f = [];
    if ($gruppe === '' || mb_strlen($gruppe) > 40) $f[] = 'Bitte eine Gruppe bzw. Klasse angeben (höchstens 40 Zeichen).';
    if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,30}$/', $praefix)) $f[] = 'Der Anfang der Zugangsnamen darf nur Kleinbuchstaben, Ziffern, Punkt, Binde- und Unterstrich enthalten (2 bis 31 Zeichen).';
    if ($anzahl < 1 || $anzahl > 60) $f[] = 'Bitte 1 bis 60 Konten auf einmal anlegen.';
    if (!$betr) $f[] = 'Bitte mindestens einen Betrieb auswählen.';
    if ($f) {
      foreach ($f as $x) nachricht(h($x), 'fehler');
    } else {
      $st = $db->prepare('SELECT alias FROM krk_konten WHERE alias LIKE ?');
      $st->execute([str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $praefix) . '%']);
      $vergeben = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
      $ins = $db->prepare('INSERT INTO krk_konten (alias, passwort, rolle, gruppe, betriebe, erstellt) VALUES (?, ?, \'schueler\', ?, ?, ?)');
      $zeilen = [];
      $stellen = max(2, strlen((string)($anzahl + count($vergeben))));
      for ($n = 1; count($zeilen) < $anzahl && $n < 1000; $n++) {
        $alias = $praefix . str_pad((string)$n, $stellen, '0', STR_PAD_LEFT);
        if (isset($vergeben[$alias])) continue;
        $pw = neues_passwort(8);
        $ins->execute([$alias, password_hash($pw, PASSWORD_DEFAULT), $gruppe, implode(',', $betr), jetzt()]);
        $zeilen[] = [$alias, $pw, $gruppe, implode(', ', array_map(fn($b) => betriebe()[$b]['name'], $betr))];
      }
      zugangsliste($zeilen, 'Zugänge ' . $gruppe);
      nachricht(count($zeilen) . ' Konten für <b>' . h($gruppe) . '</b> angelegt.');
      $zurueck = '/konto/verwaltung.php?gruppe=' . rawurlencode($gruppe);
    }
  }

  elseif ($aktion === 'einzeln') {
    $alias = mb_strtolower(trim((string)($_POST['alias'] ?? '')));
    $rolle = (string)($_POST['rolle'] ?? '');
    $gruppe = trim((string)($_POST['gruppe'] ?? ''));
    $pw = (string)($_POST['passwort'] ?? '');
    $betr = betriebe_aus_formular();
    $f = [];
    if (!alias_gueltig($alias)) $f[] = 'Der Zugangsname darf nur Kleinbuchstaben, Ziffern, Punkt, Binde- und Unterstrich enthalten (3 bis 40 Zeichen).';
    if (!isset(ROLLEN[$rolle])) $f[] = 'Bitte eine Rolle wählen.';
    if (mb_strlen($gruppe) > 40) $f[] = 'Die Gruppe darf höchstens 40 Zeichen haben.';
    if ($pw !== '' && mb_strlen($pw) < 8) $f[] = 'Ein selbst gewähltes Passwort braucht mindestens 8 Zeichen.';
    if ($rolle === 'schueler' && !$betr) $f[] = 'Schülerkonten brauchen mindestens einen Betrieb.';
    $st = $db->prepare('SELECT 1 FROM krk_konten WHERE alias = ?');
    $st->execute([$alias]);
    if ($st->fetchColumn()) $f[] = 'Den Zugangsnamen gibt es schon.';
    if ($f) {
      foreach ($f as $x) nachricht(h($x), 'fehler');
    } else {
      if ($pw === '') $pw = neues_passwort($rolle === 'schueler' ? 8 : 10);
      $db->prepare('INSERT INTO krk_konten (alias, passwort, rolle, gruppe, betriebe, erstellt) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$alias, password_hash($pw, PASSWORD_DEFAULT), $rolle, $gruppe, $rolle === 'admin' ? '' : implode(',', $betr), jetzt()]);
      zugangsliste([[$alias, $pw, $gruppe, $rolle === 'admin' ? 'alle' : implode(', ', array_map(fn($b) => betriebe()[$b]['name'], $betr))]], 'Neuer Zugang');
      nachricht('Konto <b>' . h($alias) . '</b> (' . h(ROLLEN[$rolle]) . ') angelegt.');
    }
  }

  elseif (in_array($aktion, ['passwort', 'sperren', 'entsperren', 'lernstand', 'loeschen', 'betriebe'], true)) {
    $z = konto_laden((int)($_POST['id'] ?? 0));
    if (!$z) {
      nachricht('Das Konto gibt es nicht mehr.', 'fehler');
    } elseif ((int)$z['id'] === (int)$ich['id'] && in_array($aktion, ['sperren', 'loeschen', 'passwort'], true)) {
      nachricht('Das eigene Konto kannst du hier nicht sperren, löschen oder zurücksetzen. Dein Passwort änderst du unter „Passwort“.', 'fehler');
    } else {
      $a = '<b>' . h($z['alias']) . '</b>';
      switch ($aktion) {
        case 'passwort':
          $pw = neues_passwort($z['rolle'] === 'schueler' ? 8 : 10);
          $db->prepare('UPDATE krk_konten SET passwort = ?, sitzung_nr = sitzung_nr + 1 WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $z['id']]);
          zugangsliste([[$z['alias'], $pw, $z['gruppe'], '']], 'Neues Passwort');
          nachricht("Neues Passwort für $a vergeben.");
          break;
        case 'sperren':
          $db->prepare('UPDATE krk_konten SET aktiv = 0, sitzung_nr = sitzung_nr + 1 WHERE id = ?')->execute([$z['id']]);
          nachricht("$a ist gesperrt.");
          break;
        case 'entsperren':
          $db->prepare('UPDATE krk_konten SET aktiv = 1 WHERE id = ?')->execute([$z['id']]);
          nachricht("$a ist wieder freigegeben.");
          break;
        case 'lernstand':
          $db->prepare('DELETE FROM krk_lernstand WHERE konto_id = ?')->execute([$z['id']]);
          nachricht("Der Lernstand von $a ist gelöscht.");
          break;
        case 'loeschen':
          $db->prepare('DELETE FROM krk_konten WHERE id = ?')->execute([$z['id']]);
          nachricht("$a ist gelöscht, mit Lernstand.");
          break;
        case 'betriebe':
          if ($z['rolle'] === 'admin') break;
          $db->prepare('UPDATE krk_konten SET betriebe = ? WHERE id = ?')->execute([implode(',', betriebe_aus_formular()), $z['id']]);
          nachricht("Betriebe für $a gespeichert.");
          break;
      }
    }
  }

  elseif ($aktion === 'gruppe_loeschen') {
    $gruppe = (string)($_POST['gruppe'] ?? '');
    $bestaetigung = trim((string)($_POST['bestaetigung'] ?? ''));
    if ($gruppe === '' || $bestaetigung !== $gruppe) {
      nachricht('Zum Löschen bitte den Gruppennamen genau eintippen.', 'fehler');
    } else {
      $st = $db->prepare("DELETE FROM krk_konten WHERE gruppe = ? AND rolle = 'schueler'");
      $st->execute([$gruppe]);
      nachricht($st->rowCount() . ' Schülerkonten der Gruppe <b>' . h($gruppe) . '</b> gelöscht, mit Lernstand.');
      $zurueck = '/konto/verwaltung.php';
    }
  }

  weiterleiten($zurueck);
}

/* ---------- Anzeige ---------- */

$filter = (string)($_GET['gruppe'] ?? '');
$rollenfilter = (string)($_GET['rolle'] ?? '');
$gruppen = $db->query("SELECT gruppe, COUNT(*) n FROM krk_konten WHERE gruppe <> '' GROUP BY gruppe ORDER BY gruppe")->fetchAll();

$sql = 'SELECT k.*, COALESCE(SUM(LENGTH(l.daten)), 0) AS lernstand_bytes, MAX(l.geaendert) AS lernstand_zeit
        FROM krk_konten k LEFT JOIN krk_lernstand l ON l.konto_id = k.id WHERE 1=1';
$par = [];
if ($filter !== '') { $sql .= ' AND k.gruppe = ?'; $par[] = $filter; }
if (isset(ROLLEN[$rollenfilter])) { $sql .= ' AND k.rolle = ?'; $par[] = $rollenfilter; }
$sql .= " GROUP BY k.id ORDER BY FIELD(k.rolle, 'admin', 'lehrkraft', 'schueler'), k.gruppe, k.alias";
$st = $db->prepare($sql);
$st->execute($par);
$konten = $st->fetchAll();

function betrieb_haken(array $gewaehlt, string $praefix = ''): string {
  $s = '';
  foreach (betriebe() as $id => $b) {
    $s .= '<label class="haken"><input type="checkbox" name="betriebe[]" value="' . h($id) . '"' . (in_array($id, $gewaehlt, true) ? ' checked' : '') . '> ' . h($b['name']) . '</label>';
  }
  return $s;
}

seite_kopf('Verwaltung', 'breit');

$zug = $_SESSION['zugaenge'] ?? null;
unset($_SESSION['zugaenge']);
if ($zug) {
  echo '<section class="zugaenge" id="zugaenge"><div class="kopfzeile"><h2>' . h($zug['titel']) . '</h2>'
    . '<button class="knopf" type="button" data-drucken>Drucken</button></div>'
    . '<p class="hinweis nicht-drucken">Die Passwörter werden nur jetzt angezeigt. Bitte drucken oder notieren und dann die Seite verlassen. Gespeichert wird nur eine verschlüsselte Form.</p>'
    . '<ul class="kaertchen">';
  foreach ($zug['zeilen'] as [$a, $p, $g, $b]) {
    echo '<li><span class="seite">Klassenraumkreativ.de</span><span>Zugang: <b class="mono">' . h($a) . '</b></span>'
      . '<span>Passwort: <b class="mono">' . h($p) . '</b></span>'
      . ($b !== '' ? '<span class="klein">' . h($b) . ($g !== '' ? ' · ' . h($g) : '') . '</span>' : '') . '</li>';
  }
  echo '</ul></section>';
}

echo '<div class="nicht-drucken">';
echo '<p class="hinweis">Zugangsnamen sind Aliase. Bitte keine echten Namen von Schülerinnen und Schülern verwenden, auch nicht in Gruppennamen.</p>';

echo '<div class="spalten">';
echo '<details class="kasten" open><summary>Klasse anlegen (mehrere Schülerkonten)</summary>'
  . '<form method="post" class="formular">' . csrf_feld() . '<input type="hidden" name="aktion" value="klasse">'
  . '<label>Gruppe bzw. Klasse<input name="gruppe" required maxlength="40" placeholder="z. B. IBA-25a"></label>'
  . '<label>Anfang der Zugangsnamen<input name="praefix" required pattern="[a-z0-9][a-z0-9._\-]{1,30}" placeholder="z. B. iba25a-" autocapitalize="none" spellcheck="false"><span class="klein">Daraus wird iba25a-01, iba25a-02 …</span></label>'
  . '<label>Anzahl<input type="number" name="anzahl" min="1" max="60" value="25" required></label>'
  . '<fieldset><legend>Betrieb</legend>' . betrieb_haken([]) . '</fieldset>'
  . '<button class="knopf">Konten anlegen</button></form></details>';

echo '<details class="kasten"><summary>Einzelnes Konto anlegen (z. B. Lehrkraft)</summary>'
  . '<form method="post" class="formular">' . csrf_feld() . '<input type="hidden" name="aktion" value="einzeln">'
  . '<label>Zugangsname<input name="alias" required pattern="[a-z0-9][a-z0-9._\-]{2,39}" placeholder="z. B. lk-mueller" autocapitalize="none" spellcheck="false"></label>'
  . '<label>Rolle<select name="rolle">';
foreach (ROLLEN as $r => $n) echo '<option value="' . h($r) . '"' . ($r === 'lehrkraft' ? ' selected' : '') . '>' . h($n) . '</option>';
echo '</select><span class="klein">Admin-Konten sehen alles und dürfen verwalten.</span></label>'
  . '<label>Gruppe (freiwillig)<input name="gruppe" maxlength="40" placeholder="z. B. Lehrkräfte"></label>'
  . '<fieldset><legend>Betriebe</legend>' . betrieb_haken(array_keys(betriebe())) . '</fieldset>'
  . '<label>Passwort (leer lassen = wird erzeugt)<input name="passwort" autocomplete="new-password" minlength="8"></label>'
  . '<button class="knopf">Konto anlegen</button></form></details>';
echo '</div>';

// Filter
echo '<h2>Konten</h2><form method="get" class="filter"><label>Gruppe <select name="gruppe" data-auto><option value="">alle</option>';
foreach ($gruppen as $g) echo '<option value="' . h($g['gruppe']) . '"' . ($g['gruppe'] === $filter ? ' selected' : '') . '>' . h($g['gruppe']) . ' (' . (int)$g['n'] . ')</option>';
echo '</select></label><label>Rolle <select name="rolle" data-auto><option value="">alle</option>';
foreach (ROLLEN as $r => $n) echo '<option value="' . h($r) . '"' . ($r === $rollenfilter ? ' selected' : '') . '>' . h($n) . '</option>';
echo '</select></label><noscript><button class="knopf">Anzeigen</button></noscript></form>';

if (!$konten) echo '<p>Keine Konten gefunden.</p>';
else {
  echo '<div class="tabelle"><table><thead><tr><th>Zugang</th><th>Rolle</th><th>Gruppe</th><th>Betriebe</th><th>Lernstand</th><th>Zuletzt angemeldet</th><th>Aktionen</th></tr></thead><tbody>';
  foreach ($konten as $z) {
    $id = (int)$z['id'];
    $selbst = $id === (int)$ich['id'];
    $liste = $z['betriebe'] === '' ? [] : explode(',', $z['betriebe']);
    $form = fn(string $aktion, string $text, string $frage = '', string $klasse = 'link') =>
      '<form method="post">' . csrf_feld() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $id . '">'
      . '<input type="hidden" name="filter" value="' . h($filter) . '">'
      . '<button class="' . $klasse . '"' . ($frage ? ' data-frage="' . h($frage) . '"' : '') . '>' . $text . '</button></form>';
    echo '<tr' . ($z['aktiv'] ? '' : ' class="gesperrt"') . '><td class="mono">' . h($z['alias']) . ($z['aktiv'] ? '' : ' <span class="pille">gesperrt</span>') . '</td>'
      . '<td>' . h(ROLLEN[$z['rolle']]) . '</td><td>' . h($z['gruppe']) . '</td><td>';
    if ($z['rolle'] === 'admin') echo 'alle';
    else echo '<form method="post" class="betriebe">' . csrf_feld() . '<input type="hidden" name="aktion" value="betriebe"><input type="hidden" name="id" value="' . $id . '">'
      . '<input type="hidden" name="filter" value="' . h($filter) . '">' . betrieb_haken($liste) . '<button class="link">Speichern</button></form>';
    echo '</td><td>' . ($z['lernstand_bytes'] ? groesse_kurz((int)$z['lernstand_bytes']) . '<br><span class="klein">' . h(date('d.m.Y H:i', strtotime($z['lernstand_zeit']))) . '</span>' : '–') . '</td>'
      . '<td>' . ($z['letzte_anmeldung'] ? h(date('d.m.Y H:i', strtotime($z['letzte_anmeldung']))) : 'noch nie') . '</td><td class="aktionen">';
    if (!$selbst) {
      echo $form('passwort', 'Neues Passwort', 'Neues Passwort für ' . $z['alias'] . ' vergeben? Das alte gilt dann nicht mehr.');
      echo $z['aktiv'] ? $form('sperren', 'Sperren') : $form('entsperren', 'Entsperren');
      if ($z['lernstand_bytes']) echo $form('lernstand', 'Lernstand löschen', 'Lernstand von ' . $z['alias'] . ' wirklich löschen?');
      echo $form('loeschen', 'Löschen', 'Konto ' . $z['alias'] . ' mit Lernstand endgültig löschen?', 'link gefahr');
    } else echo '<span class="klein">Das bist du</span>';
    echo '</td></tr>';
  }
  echo '</tbody></table></div>';
}

if ($gruppen) {
  echo '<details class="kasten gefahr"><summary>Ganze Gruppe löschen (z. B. am Schuljahresende)</summary>'
    . '<form method="post" class="formular">' . csrf_feld() . '<input type="hidden" name="aktion" value="gruppe_loeschen">'
    . '<label>Gruppe<select name="gruppe">';
  foreach ($gruppen as $g) echo '<option value="' . h($g['gruppe']) . '">' . h($g['gruppe']) . '</option>';
  echo '</select></label><label>Zur Bestätigung den Gruppennamen eintippen<input name="bestaetigung" required autocomplete="off"></label>'
    . '<p class="klein">Gelöscht werden nur Schülerkonten dieser Gruppe, mit ihrem Lernstand.</p>'
    . '<button class="knopf gefahr">Schülerkonten der Gruppe löschen</button></form></details>';
}
echo '</div>';
seite_fuss();

function groesse_kurz(int $b): string {
  return $b < 1024 ? $b . ' B' : number_format($b / 1024, 0, ',', '.') . ' KB';
}
