<?php
/* Torwächter für die Modellbetriebe.
   Die .htaccess im Wurzelverzeichnis leitet alle Aufrufe von /kickloop/…, /weidenbogen/… usw.
   intern hierher. Wer angemeldet ist und den Betrieb freigeschaltet hat, bekommt die Datei.
   In HTML-Seiten wird der gespeicherte Lernstand eingesetzt (siehe lernstand.js). */
require __DIR__ . '/inc/start.php';

$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$pfad = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
$teile = explode('/', ltrim($pfad, '/'));
$betrieb = array_shift($teile);
$rest = implode('/', $teile);
$info = betriebe()[$betrieb] ?? null;

function nicht_gefunden(string $betrieb): never {
  http_response_code(404);
  $seite = WURZEL . '/' . $betrieb . '/404.html';
  if ($betrieb !== '' && is_file($seite)) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($seite);
    exit;
  }
  fehlerseite(404, 'Nicht gefunden', '<p>Diese Seite gibt es nicht.</p><p><a href="/">Zur Startseite</a></p>');
}

// Ungültige Pfade (versteckte Dateien, ../, Nullbytes) sofort abweisen.
if (!$info || str_contains($pfad, "\0") || preg_match('#(^|/)\.#', $rest)) nicht_gefunden('');

$oeffentlich = false;
foreach ($info['oeffentlich'] as $o) {
  if ($rest === $o || ($o !== '' && str_ends_with($o, '/') && str_starts_with($rest, $o))) { $oeffentlich = true; break; }
}

$konto = null;
if (!$oeffentlich) {
  braucht_einrichtung();
  $konto = konto();
  if (!$konto) weiterleiten('/konto/anmelden.php?weiter=' . rawurlencode($uri), 302);
  if (!darf_betrieb($konto, $betrieb)) {
    fehlerseite(403, 'Nicht freigeschaltet',
      '<p>Der Betrieb <b>' . h($info['name']) . '</b> ist für deinen Zugang nicht freigeschaltet.</p>'
      . '<p><a class="knopf" href="/">Zur Startseite</a></p>');
  }
}

$basis = realpath(WURZEL . '/' . $betrieb);
$datei = $basis . ($rest === '' ? '' : '/' . $rest);
if (is_dir($datei)) {
  if (!str_ends_with($pfad, '/')) {
    $q = parse_url($uri, PHP_URL_QUERY);
    weiterleiten(rawurlencode_pfad($pfad) . '/' . ($q ? '?' . $q : ''), 301);
  }
  $datei = rtrim($datei, '/') . '/index.html';
}
$echt = realpath($datei);
if (!$basis || !$echt || !is_file($echt) || !str_starts_with($echt, $basis . DIRECTORY_SEPARATOR)) nicht_gefunden($betrieb);

function rawurlencode_pfad(string $p): string { return implode('/', array_map('rawurlencode', explode('/', $p))); }

/* ---------- Datei ausliefern ---------- */

const TYPEN = [
  'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
  'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
  'json' => 'application/json; charset=utf-8', 'txt' => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8',
  'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
  'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon',
  'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
  'pdf' => 'application/pdf', 'zip' => 'application/zip',
  'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'csv' => 'text/csv; charset=utf-8',
];
$endung = strtolower(pathinfo($echt, PATHINFO_EXTENSION));
// PHP- und Serverdateien in den Betriebsordnern nie ausliefern.
if (!isset(TYPEN[$endung])) nicht_gefunden($betrieb);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex');
header('Content-Type: ' . TYPEN[$endung]);
foreach ($info['download'] as $d) {
  if (str_starts_with($rest, $d)) { header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(basename($echt))); break; }
}

$html = in_array($endung, ['html', 'htm'], true);
if ($html && $konto) {
  // Seite mit eingesetztem Lernstand: jedes Mal frisch, nicht zwischenspeichern.
  header('Cache-Control: no-store, private');
  $st = db()->prepare('SELECT daten FROM krk_lernstand WHERE konto_id = ? AND betrieb = ?');
  $st->execute([$konto['id'], $betrieb]);
  $daten = json_decode((string)($st->fetchColumn() ?: '{}'), true) ?: new stdClass();
  $einstellungen = [
    'betrieb' => $betrieb,
    'konto' => (int)$konto['id'],
    'alias' => $konto['alias'],
    'csrf' => csrf(),
    'praefixe' => $info['praefixe'],
    'ohne' => $info['ohne'],
    'daten' => $daten,
  ];
  $json = json_encode($einstellungen, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
  $einschub = "<script>window.KRK_LERNSTAND=$json;</script><script src=\"/konto/lernstand.js\"></script>";
  $inhalt = file_get_contents($echt);
  $neu = preg_replace('/<head\b[^>]*>/i', '$0' . str_replace(['\\', '$'], ['\\\\', '\\$'], $einschub), $inhalt, 1, $n);
  if (!$n) $neu = $einschub . $inhalt;
  echo $neu;
  exit;
}

// Alles andere: direkt ausliefern, mit Zwischenspeicher nur im eigenen Browser.
$mtime = filemtime($echt);
$etag = '"' . dechex($mtime) . '-' . dechex(filesize($echt)) . '"';
header('Cache-Control: ' . ($oeffentlich ? 'public' : 'private') . ', max-age=3600');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag
  || (!isset($_SERVER['HTTP_IF_NONE_MATCH']) && isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime)) {
  http_response_code(304);
  exit;
}
header('Content-Length: ' . filesize($echt));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
while (ob_get_level()) ob_end_clean();
readfile($echt);
