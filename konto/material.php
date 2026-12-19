<?php
require __DIR__ . '/inc/start.php';
require __DIR__ . '/inc/material.php';
$k = braucht_konto();
if (!ist_lehrkraft($k)) fehlerseite(403, 'Kein Zugriff', '<p>Das Hintergrundmaterial ist nur für Lehrkräfte.</p><p><a href="/">Zur Startseite</a></p>');

seite_kopf('Hintergrundmaterial');
echo '<p>Präsentationen, Lösungen und weitere Unterlagen zu deinen Betrieben. Nur für Lehrkräfte sichtbar.</p>';
$betriebe = erlaubte_betriebe($k);
if (!$betriebe) echo '<p class="meldung">Für dein Konto ist noch kein Betrieb freigeschaltet.</p>';
foreach ($betriebe as $b) {
  echo '<h2>' . h(betriebe()[$b]['name']) . '</h2>';
  $dateien = material_dateien($b);
  if (!$dateien) { echo '<p class="klein">Noch kein Material abgelegt.</p>'; continue; }
  $ordner = null;
  echo '<ul class="dateien">';
  foreach ($dateien as $d) {
    $o = dirname($d['pfad']);
    if ($o !== $ordner) {
      if ($o !== '.') echo '<li class="ordner">' . h(str_replace('/', ' › ', $o)) . '</li>';
      $ordner = $o;
    }
    $url = '/konto/datei.php?b=' . rawurlencode($b) . '&p=' . rawurlencode($d['pfad']);
    echo '<li><a href="' . h($url) . '">' . h(basename($d['pfad'])) . '</a> <span class="klein">'
      . h(strtoupper(pathinfo($d['pfad'], PATHINFO_EXTENSION))) . ', ' . groesse($d['groesse']) . ', ' . date('d.m.Y', $d['zeit']) . '</span></li>';
  }
  echo '</ul>';
}
if (ist_admin($k)) echo '<p class="hinweis">Ablegen: Dateien per FTP oder Dateimanager in <code>/material/&lt;betrieb&gt;/</code> hochladen, z. B. <code>/material/kickloop/LF2/</code>. Unterordner werden als Überschriften angezeigt.</p>';
seite_fuss();
