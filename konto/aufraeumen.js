/* Nach dem Abmelden: Lernstände der Betriebe aus dem Browser löschen, dann zur Anmeldung. */
(function () {
  var s = document.currentScript, p = [];
  try { p = JSON.parse(s.getAttribute('data-praefixe')) || []; } catch (e) {}
  [window.localStorage, window.sessionStorage].forEach(function (sp) {
    try {
      Object.keys(sp).forEach(function (k) {
        for (var i = 0; i < p.length; i++) if (k.indexOf(p[i]) === 0) { sp.removeItem(k); break; }
      });
    } catch (e) {}
  });
  location.replace('/konto/anmelden.php?abgemeldet=1');
})();
