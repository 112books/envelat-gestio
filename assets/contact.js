/* Ensenya només els camps del que s'ha triat i atura les festes privades abans d'enviar. */
(function () {
  document.querySelectorAll('.envelat-contact form').forEach(function (form) {
    var update = function () {
      var kind = (form.querySelector('input[type="radio"]:checked') || {}).value || 'info';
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
