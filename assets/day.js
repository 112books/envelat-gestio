/* La pantalla del dia: cada toc es desa al telèfon i s'envia quan es pot. */
(function () {
  var C = JSON.parse(document.getElementById('envelat-day').textContent);
  var KEY = 'envelat-day-' + C.user;
  var status = document.querySelector('.status');
  var busy = false;
  var queue = function () { try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; } };
  var store = function (q) { localStorage.setItem(KEY, JSON.stringify(q)); };
  var uid = function () { return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10); };

  function addIncident(op) {
    var li = document.createElement('li');
    var head = document.createElement('strong');
    head.textContent = op.time + ' · ' + op.kind;
    li.append(head, document.createElement('br'), op.text);
    if (op.fix) { var fix = document.createElement('em'); fix.textContent = op.fix; li.append(document.createElement('br'), fix); }
    document.querySelector('.incidents').appendChild(li);
  }
  /* Mostra a la pantalla un toc que encara no ha arribat al servidor. */
  function show(op) {
    if (op.type === 'count') {
      var out = document.querySelector('[data-count="' + op.what + '"] output');
      out.textContent = Math.max(0, parseInt(out.textContent, 10) + op.delta);
    } else if (op.type === 'check') {
      document.querySelectorAll('[data-check]').forEach(function (i) { if (i.dataset.check === op.item) i.checked = op.on; });
    } else if (op.type === 'task') {
      var box = document.querySelector('[data-task="' + op.index + '"]');
      if (box) box.checked = op.on;
    } else addIncident(op);
  }
  function push(op) {
    op.id = uid();
    var q = queue(); q.push({ act: C.act, op: op }); store(q);
    show(op);
    flush();
  }
  function flush() {
    var q = queue();
    if (!q.length || busy) return;
    busy = true;
    status.textContent = C.waiting;
    var act = q[0].act;
    var ops = q.filter(function (i) { return i.act === act; }).slice(0, 200).map(function (i) { return i.op; });
    fetch(C.nonce, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.text(); })
      .then(function (nonce) {
        if (nonce === '0') { status.textContent = C.login; throw 0; }
        return fetch(C.rest + act, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ ops: ops }) });
      })
      .then(function (r) {
        /* Si l'acte ja no li toca, no s'ha de quedar la cua encallada. */
        if (r.status === 403) return { done: ops.map(function (o) { return o.id; }) };
        if (!r.ok) throw 0;
        return r.json();
      })
      .then(function (data) {
        store(queue().filter(function (i) { return data.done.indexOf(i.op.id) < 0; }));
        busy = false;
        var left = queue();
        if (act === C.act && data.count) {
          Object.keys(data.count).forEach(function (k) {
            var out = document.querySelector('[data-count="' + k + '"] output');
            if (out) out.textContent = data.count[k];
          });
          left.forEach(function (i) { if (i.act === C.act && i.op.type === 'count') show(i.op); });
        }
        if (left.length) return flush();
        status.textContent = C.sent;
        /* Refresca la còpia que es veu sense cobertura. */
        if (navigator.serviceWorker && navigator.serviceWorker.controller) fetch(location.href, { credentials: 'same-origin' });
      })
      .catch(function () { busy = false; });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-delta]');
    if (b) push({ type: 'count', what: b.closest('[data-count]').dataset.count, delta: parseInt(b.dataset.delta, 10) });
    if (e.target.closest('.logout')) {
      if (window.caches) caches.delete('envelat-day');
      if (queue().length && !window.confirm(C.unsent)) e.preventDefault();
    }
  });
  document.addEventListener('change', function (e) {
    var d = e.target.dataset;
    if (d.check !== undefined) push({ type: 'check', item: d.check, on: e.target.checked });
    if (d.task !== undefined) push({ type: 'task', index: parseInt(d.task, 10), text: d.text, on: e.target.checked });
  });
  var form = document.querySelector('.envelat-incident');
  if (form) form.addEventListener('submit', function (e) {
    e.preventDefault();
    var now = new Date();
    push({ type: 'incident', kind: form.kind.value, text: form.text.value, fix: form.fix.value, time: now.toTimeString().slice(0, 5) });
    form.reset();
  });

  if (C.act) queue().forEach(function (i) { if (i.act === C.act) show(i.op); });
  window.addEventListener('online', flush);
  setInterval(flush, 20000);
  flush();
  if (navigator.serviceWorker) navigator.serviceWorker.register(C.worker).then(function () {
    return navigator.serviceWorker.ready;
  }).then(function () { fetch(location.href, { credentials: 'same-origin' }); }).catch(function () {});
})();
