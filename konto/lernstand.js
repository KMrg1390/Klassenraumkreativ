/* Klassenraumkreativ: Lernstand im Konto speichern.

   Die Betriebe speichern ihren Stand im localStorage des Browsers. Dieses Skript wird von
   konto/tor.php vor allen anderen Skripten in jede Seite eingesetzt und
   1. schreibt den im Konto gespeicherten Stand in den localStorage, bevor die Seite ihn liest,
   2. merkt sich jede Änderung an den Schlüsseln des Betriebs und schickt sie kurz danach ans Konto,
   3. zeigt unten links einen kleinen Knopf zum Abmelden.

   Schlüssel aus „ohne“ (z. B. selbst eingetragene Namen) bleiben nur auf dem Gerät. */
(function () {
  "use strict";
  var C = window.KRK_LERNSTAND;
  if (!C) return;
  var ls;
  try { ls = window.localStorage; ls.getItem("x"); } catch (e) { return; }

  var BESITZER = "klassenraumkreativ:konto:" + C.betrieb;
  var OFFEN = "klassenraumkreativ:offen:" + C.betrieb;
  var S = Storage.prototype;
  var orig = { set: S.setItem, rem: S.removeItem, clr: S.clear };

  function zumBetrieb(k) {
    for (var i = 0; i < C.praefixe.length; i++) if (k.indexOf(C.praefixe[i]) === 0) return true;
    return false;
  }
  function wirdGespeichert(k) { return zumBetrieb(k) && C.ohne.indexOf(k) < 0; }
  function schluessel() { var a = []; for (var i = 0; i < ls.length; i++) a.push(ls.key(i)); return a; }
  function datenLeer() { for (var k in C.daten) if (Object.prototype.hasOwnProperty.call(C.daten, k)) return false; return true; }

  /* 1. Stand aus dem Konto einsetzen */
  try {
    var besitzer = ls.getItem(BESITZER);
    var offen = ls.getItem(OFFEN) === "1";
    if (besitzer !== String(C.konto)) {
      // Anderes oder kein Konto auf diesem Gerät: eigene Einträge der Vorperson weg.
      schluessel().forEach(function (k) { if (zumBetrieb(k) && C.ohne.indexOf(k) >= 0) orig.rem.call(ls, k); });
      // Stand ohne Konto von vorher übernehmen, wenn das Konto noch leer ist; sonst gilt das Konto.
      offen = besitzer === null && datenLeer() && schluessel().some(wirdGespeichert);
      orig.set.call(ls, BESITZER, String(C.konto));
    }
    if (!offen) {
      schluessel().forEach(function (k) { if (wirdGespeichert(k)) orig.rem.call(ls, k); });
      Object.keys(C.daten).forEach(function (k) {
        if (wirdGespeichert(k) && typeof C.daten[k] === "string") orig.set.call(ls, k, C.daten[k]);
      });
      orig.rem.call(ls, OFFEN);
    } else {
      orig.set.call(ls, OFFEN, "1");
    }
  } catch (e) {}

  /* 2. Änderungen ans Konto schicken */
  var timer = null, abgemeldet = false, pausiert = false;

  function stand() {
    var o = {};
    schluessel().forEach(function (k) { if (wirdGespeichert(k)) o[k] = ls.getItem(k); });
    return o;
  }

  function senden() {
    if (timer) { clearTimeout(timer); timer = null; }
    if (abgemeldet || pausiert) return Promise.resolve(false);
    var body = JSON.stringify({ betrieb: C.betrieb, daten: stand() });
    return fetch("/konto/api.php?aktion=lernstand", {
      method: "POST",
      credentials: "same-origin",
      keepalive: body.length < 60000,
      headers: { "Content-Type": "application/json", "X-CSRF": C.csrf },
      body: body
    }).then(function (r) {
      if (r.ok) { try { orig.rem.call(ls, OFFEN); } catch (e) {} return true; }
      if (r.status === 401) { abgemeldet = true; hinweis(); }
      return false;
    }).catch(function () { return false; });
  }

  function geaendert() {
    if (pausiert) return;
    try { orig.set.call(ls, OFFEN, "1"); } catch (e) {}
    if (timer) clearTimeout(timer);
    timer = setTimeout(senden, 1500);
  }

  S.setItem = function (k, v) {
    var r = orig.set.apply(this, arguments);
    if (this === ls && wirdGespeichert(String(k))) geaendert();
    return r;
  };
  S.removeItem = function (k) {
    var r = orig.rem.apply(this, arguments);
    if (this === ls && wirdGespeichert(String(k))) geaendert();
    return r;
  };
  S.clear = function () {
    var r = orig.clr.apply(this, arguments);
    if (this === ls) { try { orig.set.call(ls, BESITZER, String(C.konto)); } catch (e) {} geaendert(); }
    return r;
  };

  /* „Alles auf diesem Gerät löschen“ der Betriebe ruft das vorher auf: Es wird nur auf dem Gerät
     gelöscht, ans Konto geht bis zum nächsten Laden der Seite nichts mehr. Danach kommt der Stand aus dem Konto zurück. */
  var HINWEIS = "klassenraumkreativ:nur-lokal";
  window.KRKLernstand = {
    nurLokal: function () {
      pausiert = true;
      if (timer) { clearTimeout(timer); timer = null; }
      try { orig.rem.call(ls, OFFEN); } catch (e) {}
      try { sessionStorage.setItem(HINWEIS, "1"); } catch (e) {}
      meldung(LOKAL_TEXT);
    }
  };
  var LOKAL_TEXT = "Auf diesem Gerät gelöscht. Dein Lernstand im Konto bleibt erhalten und ist beim nächsten Öffnen wieder da. Am geteilten Gerät bitte unten links abmelden.";

  document.addEventListener("visibilitychange", function () { if (document.visibilityState === "hidden" && timer) senden(); });
  window.addEventListener("pagehide", function () { if (timer) senden(); });
  if (ls.getItem(OFFEN) === "1") timer = setTimeout(senden, 500);

  /* 3. Abmelde-Knopf */
  var css = ".krk-ab{position:fixed;left:10px;bottom:calc(10px + env(safe-area-inset-bottom,0px));z-index:2147483000;margin:0;" +
    "font:600 12px/1 system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif}" +
    ".krk-ab button{all:unset;box-sizing:border-box;cursor:pointer;display:inline-flex;align-items:center;gap:6px;min-height:32px;padding:0 12px;" +
    "border-radius:99px;background:rgba(27,31,36,.78);color:#fff;box-shadow:0 2px 8px rgba(0,0,0,.18);opacity:.75;transition:opacity .15s}" +
    ".krk-ab button:hover,.krk-ab button:focus-visible{opacity:1;outline:2px solid #fff;outline-offset:1px}" +
    ".krk-hinweis{position:fixed;left:50%;top:12px;transform:translateX(-50%);z-index:2147483001;background:#fff1a8;color:#3a3000;" +
    "padding:10px 16px;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.2);font:15px/1.4 system-ui,sans-serif;max-width:92vw}" +
    ".krk-hinweis a{color:inherit;font-weight:700}" +
    "@media print{.krk-ab,.krk-hinweis{display:none!important}}";

  function meldung(text, link) {
    if (!document.body) return;
    var alt = document.querySelector(".krk-hinweis");
    if (alt) alt.remove();
    var d = document.createElement("div");
    d.className = "krk-hinweis";
    d.setAttribute("role", "alert");
    d.textContent = text + " ";
    if (link) { var a = document.createElement("a"); a.href = link[0]; a.textContent = link[1]; d.appendChild(a); }
    document.body.appendChild(d);
    if (!link) setTimeout(function () { d.remove(); }, 9000);
  }
  function hinweis() {
    meldung("Du bist nicht mehr angemeldet. Dein Stand wird gerade nicht gespeichert.",
      ["/konto/anmelden.php?weiter=" + encodeURIComponent(location.pathname + location.search + location.hash), "Neu anmelden"]);
  }

  function knopf() {
    var st = document.createElement("style");
    st.textContent = css;
    document.head.appendChild(st);
    var f = document.createElement("form");
    f.className = "krk-ab";
    f.method = "post";
    f.action = "/konto/abmelden.php";
    var t = document.createElement("input");
    t.type = "hidden"; t.name = "csrf"; t.value = C.csrf;
    var b = document.createElement("button");
    b.type = "submit";
    b.title = "Angemeldet als " + C.alias;
    b.textContent = "Abmelden (" + C.alias + ")";
    f.appendChild(t); f.appendChild(b);
    f.addEventListener("submit", function (e) {
      e.preventDefault();
      b.textContent = "Wird gespeichert …";
      senden().then(function () { f.submit(); });
    });
    document.body.appendChild(f);
    try { if (sessionStorage.getItem(HINWEIS)) { sessionStorage.removeItem(HINWEIS); meldung(LOKAL_TEXT); } } catch (e) {}
  }
  if (document.body) knopf(); else document.addEventListener("DOMContentLoaded", knopf);
})();
