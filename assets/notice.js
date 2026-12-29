/* La franja d'avisos: ensenya els d'avui i recorda que s'ha tancat mentre duri la visita. */
(function () {
  var box = document.querySelector('.envelat-notice');
  if (!box) return;
  var now = new Date(), today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  var live = [];
  box.querySelectorAll('p[data-from]').forEach(function (p) {
    var on = p.dataset.from <= today && p.dataset.to >= today;
    p.hidden = !on;
    if (on) live.push(p.textContent);
  });
  var key = live.join('|');
  var closed = null;
  try { closed = sessionStorage.getItem('envelat-notice'); } catch (e) {}
  box.hidden = !live.length || closed === key;
  if (box.parentNode !== document.body || document.body.firstElementChild !== box) document.body.prepend(box);
  box.querySelector('button').addEventListener('click', function () {
    box.hidden = true;
    try { sessionStorage.setItem('envelat-notice', key); } catch (e) {}
  });
})();
