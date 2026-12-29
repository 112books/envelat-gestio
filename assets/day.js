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
    } else if (op.type === 'step') {
      var btn = document.querySelector('[data-step="' + op.step + '"]');
      if (!btn) return;
      btn.setAttribute('aria-pressed', op.on ? 'true' : 'false');
      var state = op.on ? 'done' : 'todo';
      btn.closest('li').className = state;
      var bar = document.querySelector('[data-bar="' + op.step + '"]');
      if (bar) bar.className = state;
    } else if (op.type === 'public') {
      document.querySelectorAll('[data-public]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.public === op.value ? 'true' : 'false'); });
    } else if (op.type === 'note') {
      var note = document.querySelector('[data-note]');
      if (note) note.value = op.text;
    } else if (op.type === 'task') {
      var box = document.querySelector('[data-task="' + op.index + '"]');
      if (box) box.checked = op.on;
    } else if (op.type === 'arrive') {
      var here = document.querySelector('[data-arrive]');
      if (here) here.setAttribute('aria-pressed', op.on ? 'true' : 'false');
      var list = document.querySelector('[data-arrived]');
      if (list && op.on && list.textContent.indexOf(C.arrivedYou) < 0) list.textContent += (list.textContent ? ' · ' : '') + C.arrivedYou + ' ' + op.time;
    } else if (op.type === 'signoff') {
      var status = document.querySelector('[data-signoff-status]');
      if (status) status.textContent = op.ok ? C.signoffOk : C.signoffMissing.replace('%s', op.text);
    } else addIncident(op);
  }
  /* Una pestanya cada vegada; sense JavaScript es veuen totes. */
  function show_tab(name) {
    document.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== name; });
    document.querySelectorAll('[data-tab]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.tab === name ? 'true' : 'false'); });
  }
  if (document.querySelector('[data-panel]')) show_tab('day');
  function push(op) {
    if (!op.time) op.time = new Date().toTimeString().slice(0, 5);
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
    var step = e.target.closest('[data-step]');
    if (step && !step.disabled) push({ type: 'step', step: step.dataset.step, on: step.getAttribute('aria-pressed') !== 'true' });
    var pub = e.target.closest('[data-public]');
    if (pub) push({ type: 'public', value: pub.dataset.public });
    var arrive = e.target.closest('[data-arrive]');
    if (arrive) push({ type: 'arrive', on: arrive.getAttribute('aria-pressed') !== 'true' });
    var sign = e.target.closest('[data-signoff]');
    if (sign) {
      var missing = document.querySelector('[data-missing]');
      var ok = sign.dataset.signoff === '1';
      if (ok || missing.value.trim()) push({ type: 'signoff', ok: ok, text: ok ? '' : missing.value.trim() });
      else missing.focus();
    }
    var tab = e.target.closest('[data-tab]');
    if (tab) show_tab(tab.dataset.tab);
    var go = e.target.closest('[data-go]');
    if (go) show_tab(go.dataset.go);
    var protocol = e.target.closest('.protocol');
    if (protocol) show_tab('day');
    if (e.target.closest('.logout')) {
      if (window.caches) caches.delete('envelat-day');
      if (queue().length && !window.confirm(C.unsent)) e.preventDefault();
    }
  });
  document.addEventListener('change', function (e) {
    var d = e.target.dataset;
    if (d.note !== undefined) push({ type: 'note', text: e.target.value });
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

  /* La foto es retalla quadrada i es redueix a l'aparell: així no puja sencera ni amb la ubicació. */
  var photo = document.querySelector('[data-photo]');
  function usePhoto(source, width, height) {
    var side = Math.min(width, height), canvas = document.createElement('canvas');
    canvas.width = canvas.height = 320;
    canvas.getContext('2d').drawImage(source, (width - side) / 2, (height - side) / 2, side, side, 0, 0, 320, 320);
    var data = canvas.toDataURL('image/jpeg', 0.82);
    document.querySelector('[name="photo"]').value = data;
    var preview = document.createElement('img');
    preview.className = 'avatar';
    preview.src = data;
    preview.alt = '';
    document.querySelector('.photo .avatar').replaceWith(preview);
  }
  if (photo) photo.addEventListener('change', function () {
    var file = photo.files[0];
    if (!file) return;
    var img = new Image();
    img.onload = function () {
      usePhoto(img, img.width, img.height);
      URL.revokeObjectURL(img.src);
    };
    img.src = URL.createObjectURL(file);
  });

  var camera = document.querySelector('.camera');
  if (camera && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    var video = camera.querySelector('video'), view = camera.querySelector('.view');
    var open = camera.querySelector('[data-camera-open]'), error = camera.querySelector('.camera-error'), stream = null;
    var stop = function () {
      if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
      stream = null;
      view.hidden = true;
      open.hidden = false;
    };
    camera.hidden = false;
    open.addEventListener('click', function () {
      error.hidden = true;
      open.hidden = true;
      navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false })
        .then(function (s) {
          stream = s;
          video.srcObject = s;
          view.hidden = false;
          return video.play();
        })
        .catch(function () { stop(); error.hidden = false; });
    });
    camera.querySelector('[data-camera-shot]').addEventListener('click', function () {
      if (!video.videoWidth) return;
      usePhoto(video, video.videoWidth, video.videoHeight);
      stop();
    });
    camera.querySelector('[data-camera-close]').addEventListener('click', stop);
    window.addEventListener('pagehide', stop);
  }

  if (C.act) queue().forEach(function (i) { if (i.act === C.act) show(i.op); });
  window.addEventListener('online', flush);
  setInterval(flush, 20000);
  flush();
  if (navigator.serviceWorker) navigator.serviceWorker.register(C.worker).then(function () {
    return navigator.serviceWorker.ready;
  }).then(function () { fetch(location.href, { credentials: 'same-origin' }); }).catch(function () {});
})();
