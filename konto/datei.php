<?php
require __DIR__ . '/inc/start.php';
require __DIR__ . '/inc/material.php';
$k = braucht_konto();
$b = (string)($_GET['b'] ?? '');
if (!ist_lehrkraft($k) || !darf_betrieb($k, $b)) fehlerseite(403, 'Kein Zugriff', '<p>Diese Datei ist nur für Lehrkräfte des Betriebs.</p>');
$echt = material_datei($b, (string)($_GET['p'] ?? ''));
if (!$echt) fehlerseite(404, 'Nicht gefunden', '<p>Diese Datei gibt es nicht.</p><p><a href="/konto/material.php">Zum Material</a></p>');

$typen = [
  'pdf' => 'application/pdf',
  'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  'ppt' => 'application/vnd.ms-powerpoint',
  'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'doc' => 'application/msword',
  'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'odt' => 'application/vnd.oasis.opendocument.text', 'odp' => 'application/vnd.oasis.opendocument.presentation',
  'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'zip' => 'application/zip',
  'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg', 'txt' => 'text/plain; charset=utf-8',
];
$endung = strtolower(pathinfo($echt, PATHINFO_EXTENSION));
$anzeigen = in_array($endung, ['pdf', 'png', 'jpg', 'jpeg', 'mp4', 'mp3'], true);
header('Content-Type: ' . ($typen[$endung] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
header("Content-Disposition: " . ($anzeigen ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode(basename($echt)));
header('Content-Length: ' . filesize($echt));
while (ob_get_level()) ob_end_clean();
readfile($echt);
