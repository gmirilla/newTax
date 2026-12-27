/* Marketing site behaviour. Plain script, no inline handlers, so it works under a strict CSP. */
(function () {
    'use strict';

    var naira = function (n) { return '\u20A6' + Math.round(n).toLocaleString('en-NG'); };
    var num = function (el) { var v = parseFloat(el && el.value); return isFinite(v) && v > 0 ? v : 0; };
    var each = function (sel, fn, root) { Array.prototype.forEach.call((root || document).querySelectorAll(sel), fn); };
    var put = function (root, name, text) { each('[data-out="' + name + '"]', function (el) { el.textContent = text; }, root); };

    // Menus: close on outside click or Escape.
    each('.mk-nav details', function (d) {
        document.addEventListener('click', function (e) { if (d.open && !d.contains(e.target)) d.open = false; });
        d.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && d.open) { d.open = false; d.querySelector('summary').focus(); }
        });
    });

    // Directory filters: Escape closes the panel, and empty choices stay out of the address.
    each('[data-sheet]', function (d) {
        d.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && d.open) { d.open = false; d.querySelector('summary').focus(); }
        });
    });
    each('[data-tidy-form]', function (form) {
        var fields = form.querySelectorAll('input, select');
        form.addEventListener('submit', function () {
            Array.prototype.forEach.call(fields, function (f) { if (!f.value) f.disabled = true; });
        });
        // Coming back with the Back button restores the page as it was left.
        window.addEventListener('pageshow', function () {
            Array.prototype.forEach.call(fields, function (f) { f.disabled = false; });
        });
    });

    // Invoice book. Follows what the app posts: sending books the sale and the VAT owed,
    // payment moves the money to the bank and counts the VAT in the return.
    each('[data-book]', function (book) {
        var qty = book.querySelector('[data-in="qty"]'), price = book.querySelector('[data-in="price"]');
        var pay = book.querySelector('[data-pay]'), rate = parseFloat(book.dataset.rate) / 100;
        function draw() {
            var net = num(qty) * num(price), vat = net * rate, paid = book.classList.contains('is-paid');
            put(book, 'net', naira(net)); put(book, 'vat', naira(vat)); put(book, 'total', naira(net + vat));
            put(book, 'counted', naira(paid ? vat : 0));
        }
        qty.addEventListener('input', draw);
        price.addEventListener('input', draw);
        pay.addEventListener('click', function () {
            var paid = book.classList.toggle('is-paid');
            pay.textContent = paid ? 'Undo payment' : 'Record payment';
            draw();
        });
        draw();
    });

    // Monthly or annual prices.
    each('[data-cycle]', function (root) {
        each('[data-set-cycle]', function (btn) {
            btn.addEventListener('click', function () {
                root.dataset.cycle = btn.dataset.setCycle;
                each('[data-set-cycle]', function (b) { b.setAttribute('aria-pressed', String(b === btn)); }, root);
            });
        }, root);
    });

    // PAYE calculator. The bands come from the payroll engine, via the page.
    each('[data-paye]', function (root) {
        var bands = JSON.parse(root.dataset.bands);
        var salary = root.querySelector('[data-in="salary"]'), rent = root.querySelector('[data-in="rent"]'), pension = root.querySelector('[data-in="pension"]');
        function draw() {
            var gross = num(salary), annual = gross * 12, pen = pension.checked ? gross * 0.08 : 0;
            var taxable = Math.max(0, annual - pen * 12 - Math.min(0.2 * num(rent), 500000)), left = taxable, tax = 0;
            bands.forEach(function (b) { var part = Math.min(left, b.limit); if (part > 0) { tax += part * b.rate / 100; left -= part; } });
            put(root, 'paye', naira(tax / 12)); put(root, 'pension', naira(pen)); put(root, 'net', naira(gross - tax / 12 - pen));
            put(root, 'taxable', naira(taxable)); put(root, 'effective', annual > 0 ? (tax / annual * 100).toFixed(1) + '%' : '0%');
        }
        root.addEventListener('input', draw);
        draw();
    });

    // Screenshot tour.
    each('[data-tour-open]', function (btn) {
        btn.addEventListener('click', function () {
            var data = document.getElementById('tour-slides');
            if (window.ImageTour && data) new window.ImageTour(JSON.parse(data.textContent), { ctaHref: btn.dataset.cta, ctaLabel: 'Start free trial' }).start();
        });
    });
})();
