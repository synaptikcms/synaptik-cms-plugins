(function () {
    [['fb-button-color', 'fb-button-color-default'], ['fb-highlight-color', 'fb-highlight-color-default']].forEach(function (pair) {
        var color = document.getElementById(pair[0]);
        var useDefault = document.getElementById(pair[1]);
        if (!color || !useDefault) return;
        color.addEventListener('input', function () {
            useDefault.checked = false;
        });
    });
})();
