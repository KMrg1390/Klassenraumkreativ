<?php
/* Kleine Schnittstelle für die Landingpage und lernstand.js. Antwortet immer mit JSON. */
require __DIR__ . '/inc/start.php';
keine_zwischenspeicherung();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function antwort(array $daten, int $code = 200): never {
  http_response_code($code);
  echo json_encode($daten, JSON_UNESCAPED_UNICODE);
  exit;
}

$aktion = $_GET['aktion'] ?? '';

if (!konfig() || !eingerichtet()) antwort(['angemeldet' => false, 'eingerichtet' => false]);
$k = konto();

if ($aktion === 'ich') {
  if (!$k) antwort(['angemeldet' => false, 'eingerichtet' => true]);
  antwort([
    'angemeldet' => true,
    'eingerichtet' => true,
    'alias' => $k['alias'],
    'rolle' => $k['rolle'],
    'rolle_name' => ROLLEN[$k['rolle']],
    'betriebe' => erlaubte_betriebe($k),
    'material' => ist_lehrkraft($k),
    'verwaltung' => ist_admin($k),
    'csrf' => csrf(),
  ]);
}

if ($aktion === 'lernstand') {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') antwort(['fehler' => 'POST erwartet'], 405);
  if (!$k) antwort(['fehler' => 'nicht angemeldet'], 401);
  if (!hash_equals(csrf(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) antwort(['fehler' => 'Sitzung abgelaufen'], 401);
  $roh = file_get_contents('php://input', false, null, 0, LERNSTAND_MAX + 1024);
  if (strlen($roh) > LERNSTAND_MAX) antwort(['fehler' => 'zu groß'], 413);
  $e = json_decode($roh, true);
  $betrieb = is_array($e) ? (string)($e['betrieb'] ?? '') : '';
  if (!darf_betrieb($k, $betrieb) || !is_array($e['daten'] ?? null)) antwort(['fehler' => 'ungültig'], 400);
  $info = betriebe()[$betrieb];
  $sauber = [];
  foreach ($e['daten'] as $schl => $wert) {
    $schl = (string)$schl;
    if (!is_string($wert) || in_array($schl, $info['ohne'], true)) continue;
    foreach ($info['praefixe'] as $p) {
      if (str_starts_with($schl, $p)) { $sauber[$schl] = $wert; break; }
    }
  }
  $json = json_encode((object)$sauber, JSON_UNESCAPED_UNICODE);
  db()->prepare('INSERT INTO krk_lernstand (konto_id, betrieb, daten, geaendert) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE daten = VALUES(daten), geaendert = VALUES(geaendert)')
    ->execute([$k['id'], $betrieb, $json, jetzt()]);
  antwort(['ok' => true]);
}

antwort(['fehler' => 'unbekannte Aktion'], 404);
