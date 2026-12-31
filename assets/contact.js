/* Ensenya només els camps del que s'ha triat i atura les festes privades abans d'enviar. */
(function () {
  // Telèfons i correus: arriben capgirats i codificats, i aquí es tornen enllaços.
  document.querySelectorAll('a.envelat-protected').forEach(function (a) {
    var value = atob(a.dataset.p).split('').reverse().join('');
    a.href = a.dataset.kind === 'mail' ? 'mailto:' + value : 'tel:' + value.replace(/[^+\d]/g, '');
    if (!a.dataset.label) a.textContent = value;
  });
  document.querySelectorAll('.envelat-contact form').forEach(function (form) {
    var update = function () {
      var kind = (form.querySelector('input[name="envelat_c[kind]"]:checked, input[type="hidden"][name="envelat_c[kind]"]') || {}).value || 'info';
      var activity = form.querySelector('[data-f="activity"]').value;
      form.querySelectorAll('[data-for]').forEach(function (block) {
        block.hidden = block.dataset.for.split(' ').indexOf(kind) < 0;
      });
      form.querySelectorAll('[data-when]').forEach(function (block) {
        block.hidden = block.dataset.when !== activity;
      });
      form.querySelector('button[type="submit"]').disabled = kind === 'space' && activity === 'party';
    };
    form.addEventListener('change', update);
    update();
  });
})();
