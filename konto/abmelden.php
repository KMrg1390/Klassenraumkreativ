<?php
require __DIR__ . '/inc/start.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') weiterleiten('/');
csrf_pruefen();
abmelden();
keine_zwischenspeicherung();
header('Content-Type: text/html; charset=utf-8');
/* Lernstände der Betriebe vom Gerät entfernen, damit die nächste Person
   auf einem geteilten Schulrechner nichts davon sieht. Im Konto bleiben sie gespeichert. */
$praefixe = ['klassenraumkreativ:', 'kl:'];
foreach (betriebe() as $b) $praefixe = array_merge($praefixe, $b['praefixe']);
?><!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Abmelden</title><meta name="robots" content="noindex">
<script src="/konto/aufraeumen.js" data-praefixe="<?= h(json_encode($praefixe)) ?>"></script>
</head><body><p><a href="/konto/anmelden.php?abgemeldet=1">Weiter</a></p></body></html>
