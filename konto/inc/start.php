<?php
/* Gemeinsame Grundlage für alle Seiten unter /konto/:
   Konfiguration, Datenbank, Sitzung, Rechte, CSRF-Schutz und Seitenrahmen. */
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');

const WURZEL = __DIR__ . '/../..';            // Wurzelverzeichnis der Webseite
const KONFIG_DATEI = __DIR__ . '/../config.php';
const ROLLEN = ['admin' => 'Admin', 'lehrkraft' => 'Lehrkraft', 'schueler' => 'Schüler:in'];
const LERNSTAND_MAX = 2 * 1024 * 1024;           // Bytes je Konto und Betrieb

function betriebe(): array {
  static $b = null;
  if ($b === null) $b = require __DIR__ . '/betriebe.php';
  return $b;
}

function konfig(): ?array {
  static $k = false;
  if ($k === false) {
    $k = is_file(KONFIG_DATEI) ? require KONFIG_DATEI : null;
    if (!is_array($k)) $k = null;
  }
  return $k;
}

function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $k = konfig();
  if (!$k) throw new RuntimeException('Keine config.php gefunden.');
  $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $k['db_host'], (int)($k['db_port'] ?? 3306), $k['db_name']);
  $pdo = new PDO($dsn, $k['db_user'], $k['db_pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);
  return $pdo;
}

function jetzt(): string { return date('Y-m-d H:i:s'); }

function tabellen_anlegen(): void {
  $db = db();
  $db->exec("CREATE TABLE IF NOT EXISTS krk_konten (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      alias VARCHAR(40) NOT NULL,
      passwort VARCHAR(255) NOT NULL,
      rolle ENUM('admin','lehrkraft','schueler') NOT NULL,
      gruppe VARCHAR(40) NOT NULL DEFAULT '',
      betriebe VARCHAR(255) NOT NULL DEFAULT '',
      aktiv TINYINT(1) NOT NULL DEFAULT 1,
      sitzung_nr INT UNSIGNED NOT NULL DEFAULT 1,
      erstellt DATETIME NOT NULL,
      letzte_anmeldung DATETIME NULL,
      UNIQUE KEY alias (alias),
      KEY gruppe (gruppe)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $db->exec("CREATE TABLE IF NOT EXISTS krk_lernstand (
      konto_id INT UNSIGNED NOT NULL,
      betrieb VARCHAR(40) NOT NULL,
      daten MEDIUMTEXT NOT NULL,
      geaendert DATETIME NOT NULL,
      PRIMARY KEY (konto_id, betrieb),
      CONSTRAINT krk_lernstand_konto FOREIGN KEY (konto_id) REFERENCES krk_konten(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $db->exec("CREATE TABLE IF NOT EXISTS krk_fehlversuche (
      schluessel CHAR(66) NOT NULL,
      zeit DATETIME NOT NULL,
      KEY schluessel_zeit (schluessel, zeit)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii");
}

function eingerichtet(): bool {
  try {
    return (bool)db()->query("SELECT 1 FROM krk_konten WHERE rolle = 'admin' AND aktiv = 1 LIMIT 1")->fetchColumn();
  } catch (Throwable $e) {
    return false;
  }
}

/* ---------- Sitzung ---------- */

function https(): bool {
  return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

function sitzung_starten(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  session_name('krk_sitzung');
  session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']);
  ini_set('session.use_strict_mode', '1');
  ini_set('session.gc_maxlifetime', '43200');
  session_start();
}

/* Liefert das angemeldete Konto oder null. Prüft bei jedem Aufruf, ob das Konto
   noch aktiv ist und ob die Sitzung abgelaufen ist. */
function konto(): ?array {
  static $konto = false;
  if ($konto !== false) return $konto;
  $konto = null;
  if (!konfig()) return null;
  sitzung_starten();
  $id = $_SESSION['konto_id'] ?? null;
  if (!$id) return null;
  $stunden = (float)(konfig()['sitzung_stunden'] ?? 4);
  if (time() - (int)($_SESSION['zuletzt'] ?? 0) > $stunden * 3600) { abmelden(); return null; }
  $st = db()->prepare('SELECT * FROM krk_konten WHERE id = ?');
  $st->execute([$id]);
  $k = $st->fetch();
  if (!$k || !$k['aktiv'] || (int)$k['sitzung_nr'] !== (int)($_SESSION['sitzung_nr'] ?? -1)) { abmelden(); return null; }
  $_SESSION['zuletzt'] = time();
  $k['betriebe_liste'] = $k['betriebe'] === '' ? [] : explode(',', $k['betriebe']);
  return $konto = $k;
}

function anmelden_als(array $k): void {
  sitzung_starten();
  session_regenerate_id(true);
  $_SESSION = [
    'konto_id' => (int)$k['id'],
    'sitzung_nr' => (int)$k['sitzung_nr'],
    'zuletzt' => time(),
    'csrf' => bin2hex(random_bytes(32)),
  ];
  db()->prepare('UPDATE krk_konten SET letzte_anmeldung = ? WHERE id = ?')->execute([jetzt(), $k['id']]);
}

function abmelden(): void {
  sitzung_starten();
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
  }
  session_destroy();
}

/* ---------- Rechte ---------- */

function ist_admin(?array $k): bool { return $k && $k['rolle'] === 'admin'; }
function ist_lehrkraft(?array $k): bool { return $k && in_array($k['rolle'], ['admin', 'lehrkraft'], true); }

function darf_betrieb(?array $k, string $betrieb): bool {
  if (!$k || !isset(betriebe()[$betrieb])) return false;
  return ist_admin($k) || in_array($betrieb, $k['betriebe_liste'], true);
}

function erlaubte_betriebe(?array $k): array {
  return array_values(array_filter(array_keys(betriebe()), fn($b) => darf_betrieb($k, $b)));
}

/* ---------- CSRF ---------- */

function csrf(): string {
  sitzung_starten();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}

function csrf_feld(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }

function csrf_pruefen(?string $wert = null): void {
  $wert ??= $_POST['csrf'] ?? '';
  if (!is_string($wert) || !hash_equals(csrf(), $wert)) {
    http_response_code(400);
    seite_kopf('Sitzung abgelaufen');
    echo '<p>Das Formular war zu alt. Bitte lade die Seite neu und versuche es noch einmal.</p>';
    seite_fuss();
    exit;
  }
}

/* ---------- Schutz vor Passwort-Raten ---------- */

function fehlversuch_schluessel(string $art, string $wert): string {
  $pfeffer = (string)(konfig()['einrichtungswort'] ?? '');
  return $art . ':' . hash('sha256', $pfeffer . '|' . $wert);
}

function zu_viele_versuche(array $schluessel_limits): bool {
  $db = db();
  $db->prepare('DELETE FROM krk_fehlversuche WHERE zeit < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
  $seit = date('Y-m-d H:i:s', time() - 15 * 60);
  $st = $db->prepare('SELECT COUNT(*) FROM krk_fehlversuche WHERE schluessel = ? AND zeit > ?');
  foreach ($schluessel_limits as $s => $limit) {
    $st->execute([$s, $seit]);
    if ((int)$st->fetchColumn() >= $limit) return true;
  }
  return false;
}

function fehlversuch_merken(array $schluessel): void {
  $st = db()->prepare('INSERT INTO krk_fehlversuche (schluessel, zeit) VALUES (?, ?)');
  foreach ($schluessel as $s) $st->execute([$s, jetzt()]);
}

/* ---------- Hilfen ---------- */

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function weiterleiten(string $ziel, int $code = 303): never {
  header('Location: ' . $ziel, true, $code);
  exit;
}

/* Nur Ziele auf dieser Seite zulassen. */
function sicheres_ziel(?string $ziel): string {
  if (!is_string($ziel) || $ziel === '' || $ziel[0] !== '/' || str_starts_with($ziel, '//') || str_contains($ziel, '\\') || preg_match('/[\x00-\x1f]/', $ziel)) return '';
  return $ziel;
}

function neues_passwort(int $laenge = 8): string {
  $zeichen = 'abcdefghjkmnpqrstuvwxyz23456789';   // ohne l, i, o, 0, 1
  $p = '';
  for ($i = 0; $i < $laenge; $i++) $p .= $zeichen[random_int(0, strlen($zeichen) - 1)];
  return $p;
}

function alias_gueltig(string $a): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $a); }

function nachricht(string $text, string $art = 'ok'): void {
  sitzung_starten();
  $_SESSION['nachrichten'][] = [$art, $text];
}

function nachrichten_zeigen(): void {
  sitzung_starten();
  foreach ($_SESSION['nachrichten'] ?? [] as [$art, $text]) {
    echo '<p class="meldung ' . h($art) . '" role="status">' . $text . '</p>';
  }
  unset($_SESSION['nachrichten']);
}

function keine_zwischenspeicherung(): void {
  header('Cache-Control: no-store, private');
  header('X-Robots-Tag: noindex, nofollow');
}

/* ---------- Seitenrahmen ---------- */

function seite_kopf(string $titel, string $klasse = ''): void {
  keine_zwischenspeicherung();
  header('Content-Type: text/html; charset=utf-8');
  header('X-Frame-Options: DENY');
  header('X-Content-Type-Options: nosniff');
  $k = konfig() ? (function () { try { return konto(); } catch (Throwable $e) { return null; } })() : null;
  echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<meta name="robots" content="noindex,nofollow">'
    . '<title>' . h($titel) . ' · Klassenraumkreativ.de</title>'
    . '<link rel="stylesheet" href="/konto/konto.css"></head><body class="' . h($klasse) . '">'
    . '<header><div class="in"><a class="brand" href="/">' . logo_svg() . '<span>Klassenraumkreativ.de</span></a>';
  if ($k) {
    echo '<nav class="kontonav" aria-label="Konto"><span class="wer">' . h($k['alias']) . ' · ' . h(ROLLEN[$k['rolle']]) . '</span>';
    if (ist_lehrkraft($k)) echo '<a href="/konto/material.php">Material</a>';
    if (ist_admin($k)) echo '<a href="/konto/verwaltung.php">Verwaltung</a>';
    echo '<a href="/konto/passwort.php">Passwort</a>'
      . '<form method="post" action="/konto/abmelden.php">' . csrf_feld() . '<button class="link">Abmelden</button></form></nav>';
  }
  echo '</div></header><main><div class="karte">';
  echo '<h1>' . h($titel) . '</h1>';
  nachrichten_zeigen();
}

function seite_fuss(): void {
  echo '</div></main><footer><div class="in"><span>© 2026, Klassenraumkreativ.de, S. Dunkel und K. Maekelnburg</span>'
    . '<nav aria-label="Rechtliches"><a href="/#impressum">Impressum</a><a href="/#datenschutz">Datenschutz</a></nav></div></footer>'
    . '<script src="/konto/konto.js"></script></body></html>';
}

function logo_svg(): string {
  return '<svg width="30" height="30" viewBox="0 0 34 34" aria-hidden="true"><circle cx="9" cy="9" r="7" fill="#1b1b1f"/><circle cx="25" cy="9" r="7" fill="#2f5d3a"/><circle cx="9" cy="25" r="7" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="3 3" opacity=".5"/><circle cx="25" cy="25" r="7" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="3 3" opacity=".5"/></svg>';
}

function fehlerseite(int $code, string $titel, string $html): never {
  http_response_code($code);
  seite_kopf($titel);
  echo $html;
  seite_fuss();
  exit;
}

/* Alle Seiten außer der Einrichtung brauchen eine fertige Einrichtung. */
function braucht_einrichtung(): void {
  if (!konfig()) {
    fehlerseite(503, 'Noch nicht eingerichtet', '<p>Die Anmeldung ist noch nicht eingerichtet. Es fehlt die Datei <code>konto/config.php</code>. Die Schritte stehen in <code>konto/EINRICHTUNG.md</code>.</p>');
  }
  try {
    $ok = eingerichtet();
  } catch (Throwable $e) {
    $ok = false;
  }
  if (!$ok) {
    fehlerseite(503, 'Noch nicht eingerichtet', '<p>Es gibt noch kein Admin-Konto. Bitte zuerst die <a href="/konto/einrichtung.php">Einrichtung</a> abschließen.</p>');
  }
}

function braucht_konto(): array {
  braucht_einrichtung();
  $k = konto();
  if (!$k) weiterleiten('/konto/anmelden.php?weiter=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
  return $k;
}

function braucht_admin(): array {
  $k = braucht_konto();
  if (!ist_admin($k)) fehlerseite(403, 'Kein Zugriff', '<p>Diese Seite ist nur mit dem Admin-Konto erreichbar.</p><p><a href="/">Zur Startseite</a></p>');
  return $k;
}

set_exception_handler(function (Throwable $e) {
  error_log('[klassenraumkreativ] ' . $e);
  if (!headers_sent()) http_response_code(500);
  $db = $e instanceof PDOException;
  echo '<!DOCTYPE html><meta charset="utf-8"><title>Fehler</title><p style="font:17px system-ui;max-width:640px;margin:40px auto">'
    . ($db ? 'Die Datenbank ist gerade nicht erreichbar. Bitte später noch einmal versuchen. Wenn das so bleibt: Zugangsdaten in <code>konto/config.php</code> prüfen.'
           : 'Es ist ein Fehler aufgetreten. Bitte später noch einmal versuchen.') . '</p>';
});
