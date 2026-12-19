<?php
/* Modellbetriebe, die nur mit Anmeldung erreichbar sind.

   Neuer Betrieb:
   1. Ordner im Wurzelverzeichnis anlegen (z. B. /textil/).
   2. Hier einen Eintrag ergänzen.
   3. In der .htaccess im Wurzelverzeichnis den Namen in die RewriteRule aufnehmen,
      z. B. ^(kickloop|weidenbogen|textil)(/.*)?$

   Felder:
   name          Anzeigename
   praefixe      Anfänge der localStorage-Schlüssel, die als Lernstand im Konto gespeichert werden
   ohne          Schlüssel, die NICHT gespeichert werden (z. B. selbst eingetragene Namen)
   oeffentlich   Pfade im Betriebsordner, die ohne Anmeldung erreichbar bleiben (Impressum usw.)
   download      Ordner, deren Dateien immer heruntergeladen statt angezeigt werden
*/
return [
  'kickloop' => [
    'name'        => 'Kickloop',
    'praefixe'    => ['kickloop', 'marketing-training'],
    'ohne'        => ['kickloop:me'],
    'oeffentlich' => ['impressum/', 'datenschutz/', 'assets/', '404.html'],
    'download'    => ['lf3/dateien/'],
  ],
  'weidenbogen' => [
    'name'        => 'Weidenbogen',
    'praefixe'    => ['weidenbogen:'],
    'ohne'        => ['weidenbogen:me'],
    'oeffentlich' => [],
    'download'    => [],
  ],
];
