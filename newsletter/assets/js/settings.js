(function () {
	var color = document.getElementById('nl-button-color');
	var useDefault = document.getElementById('nl-button-color-default');
	if (!color || !useDefault) return;
	color.addEventListener('input', function () {
		useDefault.checked = false;
	});
})();
