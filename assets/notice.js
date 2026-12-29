/* L'avís d'accés: ensenya els d'avui. Al telèfon surt amagat en una pestanya perquè no tapi el web. */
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
  box.hidden = !live.length;
  var key = 'envelat-notice:' + live.join('|');
  var tab = box.querySelector('.tab');
  var set = function (open) {
    box.classList.toggle('closed', !open);
    tab.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  var choose = function (open) {
    set(open);
    try { sessionStorage.setItem(key, open ? 'open' : 'closed'); } catch (e) {}
    (open ? box.querySelector('.hide') : tab).focus();
  };
  var saved = null;
  try { saved = sessionStorage.getItem(key); } catch (e) {}
  set(saved ? saved === 'open' : window.matchMedia('(min-width: 700px)').matches);
  box.querySelector('.hide').addEventListener('click', function () { choose(false); });
  tab.addEventListener('click', function () { choose(true); });
})();
