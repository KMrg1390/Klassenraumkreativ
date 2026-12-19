/* Kleine Helfer für die Verwaltung: Rückfragen, Drucken, Filter ohne Absenden-Knopf */
document.addEventListener("submit", function (e) {
  var b = e.submitter || e.target.querySelector("[data-frage]");
  var f = b && b.getAttribute("data-frage");
  if (f && !window.confirm(f)) e.preventDefault();
});
document.addEventListener("click", function (e) {
  if (e.target.closest("[data-drucken]")) window.print();
});
document.querySelectorAll("select[data-auto]").forEach(function (s) {
  s.addEventListener("change", function () { s.form.submit(); });
});
