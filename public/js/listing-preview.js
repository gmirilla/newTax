/* Shop settings: redraws the directory card preview from what is typed in the form. Saves nothing. */
(function () {
    'use strict';
    var form = document.querySelector('[data-listing-form]');
    var frame = form && form.querySelector('[data-listing-preview]');
    if (!frame) return;
    var timer;
    function draw() {
        var query = new URLSearchParams();
        new FormData(form).forEach(function (value, key) { if (/^directory_/.test(key)) query.set(key, value); });
        var url = frame.dataset.src + '?' + query;
        // replace() keeps previews out of the Back button's history.
        try { frame.contentWindow.location.replace(url); } catch (e) { frame.src = url; }
    }
    form.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(draw, 500); });
})();
