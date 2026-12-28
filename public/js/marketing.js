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

    // Saved shops: a list of ids, newest first, that never leaves this device except to look the shops up.
    var KEY = 'dir-saved', MAX = 60;
    var saved = function () {
        try {
            var v = JSON.parse(localStorage.getItem(KEY));
            return Array.isArray(v) ? v.filter(function (n) { return Number.isInteger(n) && n > 0; }).slice(0, MAX) : [];
        } catch (e) { return []; }
    };
    var canSave = (function () { try { localStorage.setItem(KEY + '-t', '1'); localStorage.removeItem(KEY + '-t'); return true; } catch (e) { return false; } })();
    function showSaved(root) {
        if (!canSave) return;
        var ids = saved();
        each('[data-save]', function (b) {
            var on = ids.indexOf(Number(b.dataset.save)) > -1;
            b.hidden = false;
            b.setAttribute('aria-pressed', String(on));
            b.textContent = on ? 'Saved' : 'Save';
        }, root);
        each('[data-saved-link]', function (a) { a.hidden = !ids.length; });
        each('[data-saved-count]', function (el) { el.textContent = ids.length; });
    }
    function getPart(url) {
        return fetch(url, { headers: { Accept: 'text/html' } }).then(function (r) {
            if (!r.ok) throw new Error(r.status);
            return r.text();
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-save]');
        if (!b) return;
        var id = Number(b.dataset.save), ids = saved(), at = ids.indexOf(id);
        if (at > -1) ids.splice(at, 1); else ids.unshift(id);
        try { localStorage.setItem(KEY, JSON.stringify(ids.slice(0, MAX))); } catch (err) { return; }
        showSaved();
    });
    window.addEventListener('storage', function (e) { if (e.key === KEY) showSaved(); });
    window.addEventListener('pageshow', function () { showSaved(); });
    showSaved();

    each('[data-saved-list]', function (box) {
        (function load() {
            box.textContent = 'Loading your shops';
            getPart(location.pathname + '?panel=1&ids=' + saved().join(',')).then(function (html) {
                box.innerHTML = html;
                showSaved(box);
            }).catch(function () {
                box.textContent = 'Your shops could not be loaded. Check your connection. ';
                var again = document.createElement('button');
                again.type = 'button'; again.className = 'mk-link'; again.textContent = 'Try again';
                again.addEventListener('click', load);
                box.appendChild(again);
            });
        })();
    });

    // Tell the shop's daily total that someone went to it. Sends the shop's number and nothing else.
    function countHit(e) {
        var a = e.target.closest && e.target.closest('a[data-hit]'), box = a && a.closest('[data-shop]');
        if (!box || !navigator.sendBeacon || (e.type === 'auxclick' && e.button !== 1)) return;
        var data = new FormData();
        data.append('shop', box.dataset.shop);
        data.append('kind', a.dataset.hit);
        navigator.sendBeacon('/directory/hit', data);
    }
    document.addEventListener('click', countHit);
    document.addEventListener('auxclick', countHit);

    // Quick look: the link's own page, shown over the results. The Back button closes it.
    (function () {
        var box = null, body, opening = false;
        if (!window.HTMLDialogElement || !window.fetch) return;
        if (history.state && history.state.look) history.replaceState(null, '');
        function build() {
            box = document.createElement('dialog');
            box.className = 'dir-dialog';
            box.setAttribute('aria-labelledby', 'look-title');
            box.innerHTML = '<button type="button" class="dir-close">Close</button><div></div>';
            body = box.lastChild;
            document.body.appendChild(box);
            box.querySelector('.dir-close').addEventListener('click', function () { box.close(); });
            box.addEventListener('click', function (e) { if (e.target === box) box.close(); });
            box.addEventListener('close', function () { if (history.state && history.state.look) history.back(); });
            window.addEventListener('popstate', function () { if (box.open) box.close(); });
        }
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[data-look]');
            if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            if (opening) return;
            opening = true;
            getPart(a.href + '?panel=1').then(function (html) {
                if (!box) build();
                body.innerHTML = html;
                showSaved(body);
                box.showModal();
                box.scrollTop = 0;
                history.pushState({ look: 1 }, '');
            }).catch(function () { location.href = a.href; }).then(function () { opening = false; });
        });
    })();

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
