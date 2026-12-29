/* La pantalla d'una proposta en pestanyes: una caixa cada vegada. En desar s'envia tot.
   Sense JavaScript es veuen totes, una sota l'altra, com sempre. */
document.addEventListener('DOMContentLoaded', function () {
  var area = document.getElementById('normal-sortables');
  if (!area || !window.envelatTabs) return;
  // Només les que hi són i no s'han amagat des d'«Opcions de pantalla».
  var boxes = Object.keys(window.envelatTabs).map(function (id) { return document.getElementById(id); })
    .filter(function (box) { return box && getComputedStyle(box).display !== 'none'; });
  if (boxes.length < 2) return;
  var key = 'envelat-tab:' + (document.getElementById('post_ID') || {}).value;
  var nav = document.createElement('div');
  nav.className = 'nav-tab-wrapper envelat-tabs';
  nav.setAttribute('role', 'tablist');
  var tabs = boxes.map(function (box) {
    var tab = document.createElement('button');
    tab.type = 'button';
    tab.id = 'tab-' + box.id;
    tab.className = 'nav-tab';
    tab.textContent = window.envelatTabs[box.id];
    tab.setAttribute('role', 'tab');
    tab.setAttribute('aria-controls', box.id);
    box.setAttribute('role', 'tabpanel');
    box.setAttribute('aria-labelledby', tab.id);
    box.classList.remove('closed');
    nav.appendChild(tab);
    return tab;
  });
  function show(at, keep) {
    boxes.forEach(function (box, i) {
      box.classList.toggle('envelat-off', i !== at);
      tabs[i].classList.toggle('nav-tab-active', i === at);
      tabs[i].setAttribute('aria-selected', i === at ? 'true' : 'false');
      tabs[i].tabIndex = i === at ? 0 : -1;
    });
    if (keep) try { sessionStorage.setItem(key, boxes[at].id); } catch (e) {}
  }
  area.parentNode.insertBefore(nav, area);
  nav.addEventListener('click', function (e) { var at = tabs.indexOf(e.target); if (at >= 0) show(at, true); });
  nav.addEventListener('keydown', function (e) {
    var step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0, at = tabs.indexOf(e.target);
    if (!step || at < 0) return;
    e.preventDefault();
    at = (at + step + tabs.length) % tabs.length;
    show(at, true);
    tabs[at].focus();
  });
  // Un camp incorrecte en una pestanya amagada s'ha de poder veure.
  document.addEventListener('invalid', function (e) {
    boxes.forEach(function (box, i) { if (box.contains(e.target)) show(i, false); });
  }, true);
  var last = null;
  try { last = sessionStorage.getItem(key); } catch (e) {}
  show(Math.max(0, boxes.findIndex(function (box) { return box.id === last; })), false);
});
