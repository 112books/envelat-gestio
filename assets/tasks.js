/* L'avanç de les tasques sense recarregar: cada 20 segons, mentre la pestanya es veu.
   Una casella canviada i encara sense desar no es toca. */
(function () {
  if (!window.envelatTasks) return;
  var sections = Array.prototype.slice.call(document.querySelectorAll('[data-dossier]'));
  if (!sections.length) return;
  function paint(data) {
    sections.forEach(function (section) {
      var state = data[section.dataset.dossier];
      if (!state) return;
      var summary = section.querySelector('[data-summary]');
      if (summary.textContent !== state.summary) summary.textContent = state.summary;
      section.querySelector('[data-closing]').textContent = state.closing;
      section.querySelector('progress').value = state.done.filter(Boolean).length;
      section.querySelectorAll('[data-row]').forEach(function (box) {
        var now = state.done[box.dataset.row];
        if (now !== undefined && box.checked === box.defaultChecked) box.checked = box.defaultChecked = now;
      });
    });
  }
  function ask() {
    if (document.hidden) return;
    fetch(window.envelatTasks.url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) { if (r && r.success) paint(r.data); })
      .catch(function () {});
  }
  setInterval(ask, 20000);
  document.addEventListener('visibilitychange', ask);
})();
