/* External suppliers have their own fields and are not part of the use of the space unless ticked. */
(function () {
	var radios = document.querySelectorAll('input[name="envelat_s[external]"]');
	var fields = document.getElementById('envelat-external');
	var included = document.querySelector('input[type="checkbox"][name="envelat_s[included]"]');
	if (!radios.length || !fields) return;
	function show(changed) {
		var external = document.querySelector('input[name="envelat_s[external]"]:checked');
		var is = external && external.value === '1';
		fields.hidden = !is;
		if (changed && is && included) included.checked = false;
	}
	radios.forEach(function (r) { r.addEventListener('change', function () { show(true); }); });
	show(false);
})();
