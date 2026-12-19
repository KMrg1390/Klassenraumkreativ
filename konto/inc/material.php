<?php
/* Hintergrundmaterial für Lehrkräfte liegt in /material/<betrieb>/ (für Besucher gesperrt). */
const MATERIAL = WURZEL . '/material';

function material_dateien(string $betrieb): array {
  $basis = realpath(MATERIAL . '/' . $betrieb);
  if (!$basis || !is_dir($basis)) return [];
  $liste = [];
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis, FilesystemIterator::SKIP_DOTS));
  foreach ($it as $f) {
    if (!$f->isFile()) continue;
    $rel = substr($f->getPathname(), strlen($basis) + 1);
    $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
    if (preg_match('#(^|/)\.#', $rel) || in_array(strtolower(basename($rel)), ['liesmich.txt', 'liesmich.md'], true)) continue;
    $liste[] = ['pfad' => $rel, 'groesse' => $f->getSize(), 'zeit' => $f->getMTime()];
  }
  usort($liste, fn($a, $b) => strnatcasecmp($a['pfad'], $b['pfad']));
  return $liste;
}

function material_datei(string $betrieb, string $rel): ?string {
  if (!isset(betriebe()[$betrieb]) || str_contains($rel, "\0") || preg_match('#(^|/)\.#', $rel)) return null;
  $basis = realpath(MATERIAL . '/' . $betrieb);
  $echt = $basis ? realpath($basis . '/' . $rel) : false;
  if (!$echt || !is_file($echt) || !str_starts_with($echt, $basis . DIRECTORY_SEPARATOR)) return null;
  return $echt;
}

function groesse(int $b): string {
  if ($b < 1024) return $b . ' B';
  if ($b < 1048576) return number_format($b / 1024, 0, ',', '.') . ' KB';
  return number_format($b / 1048576, 1, ',', '.') . ' MB';
}
