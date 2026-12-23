/*
 * Construction CMS UI helpers (no build step, served from public/ so the CSP 'self' rule allows it).
 *  - Sidebar:      collapsible groups (state remembered per browser), mobile open/close.
 *  - Modals:       <a data-modal href="/users/create"> loads that page's form into the modal.
 *                  Clicking outside a dialog that holds a form does nothing (Cancel, X or Esc close it).
 *                  <button data-modal-target="#tpl-id"> copies a <template id="tpl-id"> into the modal.
 *                  Forms submit normally. A hidden _modal field lets the next page reopen the modal
 *                  with the submitted values and errors when validation fails.
 *  - Confirm:      <button data-confirm="Message"> asks before submitting (delete, cancel, reject).
 *  - Lines:        <button data-add-line="#table"> clones the last row of a line-item table;
 *                  <button data-remove-line> in a row removes it (the only row left is cleared instead).
 *  - Scanning:     [data-scan] boxes take a barcode / SKU (scanner + Enter, or the camera via BarcodeDetector) and fill
 *                  the next line-item row, jump to a stock-count line, or open the item (see partials/scan-bar).
 *  - Units:        a row's <select data-unit-select> lists the chosen item's units (its option's data-units JSON:
 *                  base unit first); hidden when the item has no other units. "= 166 bag" shows the base quantity.
 *  - Auto-submit:  <select data-autosubmit> submits its form on change (store pickers).
 *  - Filters:      list and report filters apply by themselves as the person types or selects (no buttons).
 *  - Passwords:    every password field gets a show/hide (eye) button.
 *  - Messages:     flash messages fade out after 5 seconds (paused while the mouse is over them).
 *  - Photos:       a photo field shows thumbnails of the chosen files, each with a remove button; a[data-lightbox] in a
 *                  .photo-grid opens the full-screen viewer (arrows, swipe, Esc).
 *  - Placeholders: fields without a placeholder get one from their label.
 *  - Amounts:      money fields show thousands separators while typing (removed again on submit).
 *  - Live:         [data-live-refresh] regions (e.g. Stock & items) refresh themselves every minute.
 *  - Phone rows:   table cells carry their column heading, so app.css can stack each row on a phone.
 *  - Tabs:         <x-tabs>/<x-tab> panels become a tab bar; the last tab used is remembered. A same-page link to
 *                  #name (e.g. a statistics card) opens the tab of that name.
 *  - Charts:       [data-tip] marks on the dashboard charts show their figures on hover and keyboard focus.
 *  - Notifications: the bell polls once a minute and pops up new alerts; push on/off per device (sw.js).
 *  - Install app:  registers sw.js on every page and offers "Install app" (Android/desktop prompt, iPhone/iPad
 *                  Add to Home Screen steps). Hidden when already installed; "Not now" hides it for 14 days.
 */
(function () {
    'use strict';

    var store = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* storage blocked */ } }
    };

    function el(tag, cls, html) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (html !== undefined) { n.innerHTML = html; }
        return n;
    }

    /* ---------- Sidebar ---------- */
    function setGroup(group, open) {
        group.classList.toggle('open', open);
        var btn = group.querySelector('.nav-group-toggle');
        if (btn) { btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    }

    function initSidebar() {
        document.querySelectorAll('[data-nav-group]').forEach(function (group) {
            var key = 'nav:' + group.dataset.navGroup;
            if (!group.classList.contains('has-active')) {
                var saved = store.get(key);
                if (saved !== null) { setGroup(group, saved === '1'); }
            }
            group.querySelector('.nav-group-toggle').addEventListener('click', function () {
                var open = !group.classList.contains('open');
                setGroup(group, open);
                store.set(key, open ? '1' : '0');
            });
        });
        document.querySelectorAll('[data-nav-toggle]').forEach(function (b) {
            b.addEventListener('click', function () { document.body.classList.toggle('nav-open'); });
        });
        document.querySelectorAll('[data-nav-close]').forEach(function (b) {
            b.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
        });
    }

    /* ---------- Field enhancements (run on the page and on modal content) ---------- */
    function labelFor(f) {
        var text = '';
        if (f.id) {
            var l = document.querySelector('label[for="' + f.id + '"]');
            if (l) { text = l.textContent; }
        }
        if (!text) {
            var wrap = f.closest('.field, .grid > div, .form-grid > div');
            var l2 = wrap && wrap.querySelector('label:not(.check)');
            if (l2 && !l2.contains(f)) { text = l2.textContent; }
        }
        if (!text && f.getAttribute('aria-label')) { text = f.getAttribute('aria-label'); }
        if (!text) {
            var cell = f.closest('td');
            var table = f.closest('table');
            if (cell && table) {
                var th = table.querySelectorAll('thead th')[cell.cellIndex];
                if (th) { text = th.textContent; }
            }
        }
        return text.replace(/\s+/g, ' ').replace(/\(optional\)/i, '').trim();
    }

    function addPlaceholders(root) {
        root.querySelectorAll('input:not([placeholder]), textarea:not([placeholder])').forEach(function (f) {
            var type = (f.getAttribute('type') || 'text').toLowerCase();
            if (['hidden', 'checkbox', 'radio', 'file', 'date', 'submit', 'button', 'color', 'range'].indexOf(type) !== -1) { return; }
            if (type === 'email') { f.placeholder = 'name@example.com'; return; }
            if (type === 'password') { f.placeholder = 'Enter password'; return; }
            if (type === 'number') {
                var min = f.getAttribute('min');
                f.placeholder = min !== null && min !== '' ? 'e.g. ' + (parseFloat(min) > 0 ? min : '0') : 'e.g. 0';
                return;
            }
            var label = labelFor(f);
            if (label) { f.placeholder = 'Enter ' + label.charAt(0).toLowerCase() + label.slice(1); }
        });
    }

    function addPasswordToggles(root) {
        root.querySelectorAll('input[type=password]:not([data-pw-ready])').forEach(function (f) {
            f.setAttribute('data-pw-ready', '1');
            var wrap = el('span', 'password-wrap');
            f.parentNode.insertBefore(wrap, f);
            wrap.appendChild(f);
            var btn = el('button', 'password-toggle', '<i class="fas fa-eye"></i>');
            btn.type = 'button';
            btn.setAttribute('aria-label', 'Show password');
            btn.title = 'Show password';
            btn.addEventListener('click', function () {
                var show = f.type === 'password';
                f.type = show ? 'text' : 'password';
                btn.innerHTML = show ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                btn.title = show ? 'Hide password' : 'Show password';
                f.focus();
            });
            wrap.appendChild(btn);
        });
    }

    /* ---------- Amounts with thousands separators ---------- */
    var MONEY_NAME = /(^|\[|_)(amount|budget|rate|price|unit_cost|unit_price|cost|total|tax|threshold|value|paid)(\]|\[|$)/;

    function groupDigits(raw) {
        var clean = String(raw).replace(/[^\d.\-]/g, '');
        var neg = clean.charAt(0) === '-';
        clean = clean.replace(/-/g, '');
        var parts = clean.split('.');
        var whole = parts.shift().replace(/^0+(?=\d)/, '');
        var out = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        if (parts.length) { out += '.' + parts.join(''); }
        return (neg ? '-' : '') + out;
    }

    function formatMoneyField(f) {
        if (f.value === '') { return; }
        f.value = groupDigits(f.value);
    }

    /** Number inputs for money become text inputs that show 1,250,000 while typing; commas are removed on submit. */
    function addMoneyFormat(root) {
        root.querySelectorAll('input[type=number], input[data-money]').forEach(function (f) {
            if (f.dataset.moneyReady || !(f.hasAttribute('data-money') || MONEY_NAME.test(f.name || ''))) { return; }
            f.dataset.moneyReady = '1';
            f.setAttribute('data-money', '');
            f.type = 'text';
            f.setAttribute('inputmode', 'decimal');
            f.setAttribute('autocomplete', 'off');
            f.classList.add('money');
            formatMoneyField(f);
        });
    }

    function initMoney() {
        document.addEventListener('input', function (e) {
            var f = e.target;
            if (!f.matches || !f.matches('input[data-money]')) { return; }
            var caret = f.selectionStart;
            var digitsBefore = f.value.slice(0, caret).replace(/[^\d.]/g, '').length;
            f.value = groupDigits(f.value);
            var pos = 0, seen = 0;
            while (pos < f.value.length && seen < digitsBefore) {
                if (/[\d.]/.test(f.value.charAt(pos))) { seen++; }
                pos++;
            }
            f.setSelectionRange(pos, pos);
        });
        // Strip separators just before any form is sent (capture phase runs before the browser submits).
        document.addEventListener('submit', function (e) {
            e.target.querySelectorAll('input[data-money]').forEach(function (f) { f.value = f.value.replace(/,/g, ''); });
        }, true);
    }

    /* ---------- Tabs ---------- */
    function initTabs(root) {
        root.querySelectorAll('[data-tabs]:not(.tabs-ready)').forEach(function (box) {
            var panels = Array.prototype.filter.call(box.children, function (c) { return c.classList.contains('tab-panel'); });
            if (!panels.length) { box.remove(); return; }
            var key = 'tab:' + box.dataset.tabs;
            var bar = el('div', 'tab-list');
            bar.setAttribute('role', 'tablist');
            var buttons = panels.map(function (p, i) {
                var id = 'tab-' + box.dataset.tabs + '-' + p.dataset.tab;
                p.id = id + '-panel';
                p.setAttribute('role', 'tabpanel');
                var b = el('button', 'tab');
                b.type = 'button';
                b.id = id;
                b.setAttribute('role', 'tab');
                b.setAttribute('aria-controls', p.id);
                p.setAttribute('aria-labelledby', id);
                b.innerHTML = (p.dataset.tabIcon ? '<i class="fas ' + p.dataset.tabIcon + '"></i> ' : '') + '<span></span>';
                b.querySelector('span').textContent = p.dataset.tabTitle;
                if (p.dataset.tabCount !== undefined) {
                    var c = el('span', 'tab-count');
                    c.textContent = p.dataset.tabCount;
                    b.appendChild(c);
                }
                b.addEventListener('click', function () { select(i, true); });
                b.addEventListener('keydown', function (e) {
                    var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
                    if (d) { e.preventDefault(); select((i + d + panels.length) % panels.length, true); buttons[(i + d + panels.length) % panels.length].focus(); }
                });
                bar.appendChild(b);
                return b;
            });
            function select(i, remember) {
                panels.forEach(function (p, j) {
                    p.hidden = j !== i;
                    buttons[j].classList.toggle('active', j === i);
                    buttons[j].setAttribute('aria-selected', j === i ? 'true' : 'false');
                    buttons[j].tabIndex = j === i ? 0 : -1;
                });
                if (remember) { store.set(key, panels[i].dataset.tab); }
            }
            box.insertBefore(bar, box.firstChild);
            box.classList.add('tabs-ready');
            // Lets same-page links (#returns) open a tab: see openTab().
            box.openTabNamed = function (name) {
                var i = panels.findIndex(function (p) { return p.dataset.tab === name; });
                if (i >= 0) { select(i, true); }
                return i >= 0;
            };
            // Open the tab holding a validation error, else the one named in the URL hash, else the last one used.
            var start = panels.findIndex(function (p) { return p.querySelector('.err, .alert.bad'); });
            if (start < 0 && window.location.hash) {
                start = panels.findIndex(function (p) { return '#' + p.dataset.tab === window.location.hash; });
            }
            if (start < 0) { start = panels.findIndex(function (p) { return p.dataset.tab === store.get(key); }); }
            select(start < 0 ? 0 : start, false);
        });
    }

    /* A link to #name on the same page opens the tab of that name (statistics cards, "see all" links) and brings it
       into view; any other #id scrolls there as usual. Back / forward and typed hashes do the same. */
    function openTab(hash, scroll) {
        var name = (hash || '').replace(/^#/, '');
        if (!name) { return false; }
        var boxes = document.querySelectorAll('[data-tabs].tabs-ready');
        for (var i = 0; i < boxes.length; i++) {
            if (boxes[i].openTabNamed && boxes[i].openTabNamed(name)) {
                if (scroll) { boxes[i].scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                return true;
            }
        }
        return false;
    }
    function initTabLinks() {
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href^="#"]');
            if (!a || a.getAttribute('href').length < 2) { return; }
            if (openTab(a.getAttribute('href'), true)) {
                e.preventDefault();
                window.history.replaceState(window.history.state, '', a.getAttribute('href'));
            }
        });
        window.addEventListener('hashchange', function () { openTab(window.location.hash, true); });
    }

    /* ---------- Phone cards: copy each column heading onto its cells so app.css can stack the rows ---------- */
    function labelTables(root) {
        var tables = Array.prototype.slice.call(root.querySelectorAll('table'));
        var own = root.closest && root.closest('table');          // a row added by addLine()
        if (own) { tables.push(own); }
        tables.forEach(function (table) {
            if (table.matches('.report-table:not([data-stack]), [data-no-stack]') || !table.tHead || table.tHead.rows.length !== 1) { return; }
            var heads = Array.prototype.slice.call(table.tHead.rows[0].cells);
            // Two columns fit a phone as they are, except line editors with their wide item list.
            if (heads.length < (table.classList.contains('line-table') ? 2 : 3) || heads.some(function (h) { return h.colSpan > 1; })) { return; }
            var titleAt = heads.findIndex(function (h) { return h.dataset.cell === 'title'; });
            if (titleAt < 0) { titleAt = heads.findIndex(function (h) { return !h.classList.contains('check-col') && h.textContent.trim() !== '#'; }); }
            table.classList.add('stack');
            // display:grid/block drops the native table semantics on phones: state them explicitly.
            table.setAttribute('role', 'table');
            Array.prototype.forEach.call(table.children, function (part) { if (part.rows) { part.setAttribute('role', 'rowgroup'); } });
            Array.prototype.forEach.call(table.rows, function (r) {
                r.setAttribute('role', 'row');
                Array.prototype.forEach.call(r.cells, function (c) { c.setAttribute('role', c.tagName === 'TH' ? 'columnheader' : 'cell'); });
            });
            Array.prototype.forEach.call(table.tBodies, function (body) {
                Array.prototype.forEach.call(body.rows, function (row) {
                    if (row.cells.length !== heads.length) { row.classList.add('row-span'); return; }
                    Array.prototype.forEach.call(row.cells, function (cell, i) {
                        var text = cell.textContent.trim();
                        var field = cell.querySelector('select, textarea, input:not([type=hidden]):not([type=checkbox])');
                        var badge = cell.querySelector('.badge');
                        cell.dataset.label = heads[i].textContent.replace(/\s+/g, ' ').trim();
                        cell.classList.toggle('cell-title', i === titleAt && !field);
                        cell.classList.toggle('cell-short', text.length > 0 && text.length <= 12);
                        cell.classList.toggle('cell-blank', cell.dataset.label === '#' || !text && !field && !cell.querySelector('a, button, input, .bar'));
                        // Other badges (Match, Acknowledged...) keep their heading: "Yes" alone says nothing.
                        cell.classList.toggle('cell-status', /^(Status|Stage)$/.test(cell.dataset.label) && !!badge && badge.textContent.trim() === text);
                        cell.classList.toggle('cell-action', i === row.cells.length - 1 && !field && !!cell.querySelector('a, button') && (!cell.dataset.label || cell.dataset.label === 'Actions'));
                        cell.classList.toggle('cell-wide', (i !== titleAt || !!field) && (!!cell.querySelector('select, input[type=text], textarea') || text.length > 26));
                    });
                });
            });
            // Totals: several figures in one row need their headings too.
            Array.prototype.forEach.call(table.tFoot ? table.tFoot.rows : [], function (row) {
                var at = 0;
                var filled = 0;
                Array.prototype.forEach.call(row.cells, function (cell, i) {
                    if (i > 0 && heads[at]) { cell.dataset.label = heads[at].textContent.replace(/\s+/g, ' ').trim(); }
                    if (cell.textContent.trim()) { filled++; }
                    at += cell.colSpan;
                });
                row.classList.toggle('foot-many', filled > 2);
            });
        });
    }

    /* ---------- Reports on a phone: cards by default, a scrolling table on request (remembered) ---------- */
    function initReportView(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-report-view]'), function (btn) {
            var card = btn.closest('.report-table-card');
            var table = card && card.querySelector('table.report-table[data-stack]');
            if (!table || !table.classList.contains('stack')) { return; }
            var label = btn.querySelector('span');
            var icon = btn.querySelector('i');
            function apply(asTable) {
                table.classList.toggle('stack', !asTable);
                card.classList.toggle('report-as-table', asTable);
                btn.setAttribute('aria-pressed', asTable ? 'true' : 'false');
                label.textContent = asTable ? 'Show as cards' : 'Show as table';
                icon.className = 'fas ' + (asTable ? 'fa-id-card' : 'fa-table');
            }
            var saved = null;
            try { saved = window.localStorage.getItem('report-view'); } catch (e) { /* storage blocked */ }
            apply(saved === 'table');
            btn.hidden = false;
            btn.addEventListener('click', function () {
                var asTable = table.classList.contains('stack');
                apply(asTable);
                try { window.localStorage.setItem('report-view', asTable ? 'table' : 'cards'); } catch (e) { /* storage blocked */ }
            });
        });
    }

    function enhance(root) {
        addPasswordToggles(root);
        addMoneyFormat(root);
        addPlaceholders(root);
        labelTables(root);
        initReportView(root);
    }

    /* ---------- Flash messages ---------- */
    function initFlash() {
        document.querySelectorAll('[data-flash]').forEach(function (box) {
            var close = el('button', 'alert-close', '<i class="fas fa-xmark"></i>');
            close.type = 'button';
            close.setAttribute('aria-label', 'Dismiss message');
            box.appendChild(close);
            var timer = null;
            function dismiss() {
                box.classList.add('fade-out');
                setTimeout(function () { box.remove(); }, 600);
            }
            function start() { timer = setTimeout(dismiss, 5000); }
            close.addEventListener('click', dismiss);
            box.addEventListener('mouseenter', function () { clearTimeout(timer); });
            box.addEventListener('mouseleave', start);
            start();
        });
    }

    /* ---------- Line-item tables ---------- */
    function addLine(table) {
        var tbody = table.tBodies[0];
        var last = tbody.rows[tbody.rows.length - 1];
        var next = tbody.rows.length;
        var row = last.cloneNode(true);
        row.querySelectorAll('input, select, textarea').forEach(function (f) {
            if (f.name) { f.name = f.name.replace(/\[\d+\]/, '[' + next + ']'); }
            if (f.tagName === 'SELECT') { f.selectedIndex = 0; } else if (f.type !== 'hidden') { f.value = ''; }
        });
        row.querySelectorAll('.err, .unit-base').forEach(function (e) { e.remove(); });
        row.querySelectorAll('[data-unit-select]').forEach(function (u) { u.innerHTML = ''; u.hidden = true; });
        tbody.appendChild(row);
        return row;
    }

    /** Number the rows lines[0], lines[1]... again, so a row added after a removal gets a free number. */
    function renumberLines(tbody) {
        Array.prototype.forEach.call(tbody.rows, function (row, i) {
            row.querySelectorAll('[name]').forEach(function (f) { f.name = f.name.replace(/\[\d+\]/, '[' + i + ']'); });
        });
    }

    function removeLine(row) {
        var tbody = row.parentNode;
        if (tbody.rows.length > 1) {
            var focusTo = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            renumberLines(tbody);
            var btn = focusTo && focusTo.querySelector('[data-remove-line]');
            if (btn) { btn.focus(); }
            return;
        }
        row.querySelectorAll('input, select, textarea').forEach(function (f) {
            if (f.tagName === 'SELECT') { f.selectedIndex = 0; } else if (f.type !== 'hidden') { f.value = ''; }
        });
        row.querySelectorAll('.err').forEach(function (e) { e.remove(); });
    }

    function initLines() {
        document.addEventListener('click', function (e) {
            var rm = e.target.closest('[data-remove-line]');
            if (rm && rm.closest('tr')) {
                e.preventDefault();
                removeLine(rm.closest('tr'));
                return;
            }
            var btn = e.target.closest('[data-add-line]');
            if (!btn) { return; }
            e.preventDefault();
            var scope = btn.closest('.modal-body') || document;
            var table = scope.querySelector(btn.dataset.addLine);
            if (!table) { return; }
            var row = addLine(table);
            enhance(row);
            var first = row.querySelector('select, input:not([type=hidden])');
            if (first) { first.focus(); }
        });
        document.addEventListener('change', function (e) {
            var f = e.target;
            if (f.matches && f.matches('[data-autosubmit]') && f.form) {
                if (f.form.requestSubmit) { f.form.requestSubmit(); } else { f.form.submit(); }
            }
        });
    }

    /* ---------- Modal core ---------- */
    var lastFocus = null;

    function openModal(modal) {
        if (modal.hidden) { lastFocus = document.activeElement; }
        modal.hidden = false;
        document.body.classList.add('modal-open');
        var first = modal.querySelector('.modal-body input:not([type=hidden]):not([disabled]), .modal-body select:not([disabled]), .modal-body textarea, [data-confirm-ok]');
        (first || modal.querySelector('.modal-close')).focus();
    }

    function closeModal(modal) {
        modal.hidden = true;
        if (!document.querySelector('.modal:not([hidden])')) { document.body.classList.remove('modal-open'); }
        if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
    }

    function postForm(root) {
        return Array.prototype.find.call(root.querySelectorAll('form'), function (f) { return f.method === 'post'; });
    }

    /** Prepare the form for the modal: tag it, turn Cancel links into close buttons, move submit buttons to a footer. */
    function adoptForm(form, target) {
        form.classList.remove('card');
        form.style.maxWidth = '';
        var marker = document.createElement('input');
        marker.type = 'hidden';
        marker.name = '_modal';
        marker.value = target;
        form.appendChild(marker);

        form.querySelectorAll('a.btn.secondary').forEach(function (a) {
            if (/cancel/i.test(a.textContent)) { a.remove(); }
        });
        var submits = Array.prototype.slice.call(form.querySelectorAll('button:not([type=button])')).filter(function (b) {
            return !b.closest('table') && !b.closest('.modal-keep');
        });
        var foot = el('div', 'modal-foot');
        var cancel = el('button', 'btn secondary', '<i class="fas fa-xmark"></i> Cancel');
        cancel.type = 'button';
        cancel.setAttribute('data-modal-close', '');
        foot.appendChild(cancel);
        submits.forEach(function (b) {
            if (!b.querySelector('i')) { b.insertAdjacentHTML('afterbegin', '<i class="fas fa-floppy-disk"></i> '); }
            foot.appendChild(b);
        });
        form.querySelectorAll('.actions, p').forEach(function (n) { if (!n.textContent.trim() && !n.children.length) { n.remove(); } });
        form.appendChild(foot);
    }

    function showInModal(title, nodes, target) {
        var modal = document.getElementById('app-modal');
        var body = modal.querySelector('.modal-body');
        modal.querySelector('#app-modal-title').textContent = title;
        body.innerHTML = '';
        nodes.forEach(function (n) { body.appendChild(n); });
        var form = postForm(body);
        if (form) { adoptForm(form, target); }
        var dialog = modal.querySelector('.modal-dialog');
        var wide = !!body.querySelector('table');
        dialog.classList.toggle('modal-xl', wide);
        dialog.classList.toggle('modal-lg', !wide && !!body.querySelector('[data-modal-wide], textarea, fieldset, .form-grid .field:nth-child(7)'));
        enhance(body);
        initTabs(body);
        openModal(modal);
        return form;
    }

    /** Load a page and show its form. Falls back to normal navigation on any problem. */
    function loadPageIntoModal(url, restore) {
        var modal = document.getElementById('app-modal');
        modal.classList.add('loading');
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin' })
            .then(function (res) {
                if (!res.ok || res.redirected) { throw new Error('fallback'); }
                return res.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var content = doc.querySelector('.content');
                if (!content || !postForm(content)) { throw new Error('fallback'); }
                var h1 = content.querySelector('.page-head h1');
                var nodes = [];
                var intro = content.querySelector('.page-head p');
                if (intro) { nodes.push(el('p', 'muted modal-intro', intro.innerHTML)); }
                Array.prototype.forEach.call(content.children, function (child) {
                    if (child.classList.contains('page-head') || child.classList.contains('stats-row')) { return; }
                    if (child.matches('[data-flash], script')) { return; }
                    nodes.push(document.importNode(child, true));
                });
                var form = showInModal(h1 ? h1.textContent.trim() : document.title, nodes, url);
                if (restore && form) { restoreForm(form, restore); }
            })
            .catch(function () { window.location.href = url; })
            .then(function () { modal.classList.remove('loading'); });
    }

    function openTemplate(selector, restore) {
        var tpl = document.querySelector(selector);
        if (!tpl) { return; }
        var frag = tpl.content ? document.importNode(tpl.content, true) : tpl.cloneNode(true);
        var nodes = Array.prototype.slice.call(frag.childNodes).filter(function (n) { return n.nodeType === 1; });
        var form = showInModal(tpl.dataset.title || '', nodes, selector);
        if (restore && form) { restoreForm(form, restore); }
    }

    /* ---------- Reopen after a failed submit ---------- */
    function oldValue(old, name) {
        var path = name.replace(/\]/g, '').split('[');
        var v = old;
        for (var i = 0; i < path.length; i++) {
            if (path[i] === '') { return v; }
            if (v === null || typeof v !== 'object' || !(path[i] in v)) { return undefined; }
            v = v[path[i]];
        }
        return v;
    }

    /** Make line tables as long as the submitted data before filling them in. */
    function growLines(form, old) {
        form.querySelectorAll('[data-add-line]').forEach(function (btn) {
            var table = form.querySelector(btn.dataset.addLine);
            var first = table && table.tBodies[0].querySelector('[name]');
            if (!first) { return; }
            var base = first.name.split('[')[0];
            var rows = old[base];
            var count = Array.isArray(rows) ? rows.length : (rows && typeof rows === 'object' ? Object.keys(rows).length : 0);
            while (table.tBodies[0].rows.length < count) { addLine(table); }
        });
    }

    function restoreForm(form, data) {
        var old = data.old || {};
        growLines(form, old);
        Array.prototype.forEach.call(form.elements, function (f) {
            if (!f.name || f.disabled || f.type === 'hidden' || f.type === 'file' || f.type === 'password' || f.name.charAt(0) === '_') { return; }
            var v = oldValue(old, f.name);
            if (f.type === 'checkbox' || f.type === 'radio') {
                if (Array.isArray(v)) { f.checked = v.map(String).indexOf(f.value) !== -1; }
                else { f.checked = v !== undefined && String(v) === f.value; }
            } else if (v !== undefined && v !== null && typeof v !== 'object') {
                f.value = v;
            } else if (v === undefined || v === null) {
                if (f.tagName === 'SELECT') { f.selectedIndex = 0; } else if (f.tagName !== 'BUTTON') { f.value = ''; }
            }
        });

        form.querySelectorAll('input[data-money]').forEach(formatMoneyField);

        var errors = data.errors || {};
        var all = [];
        Object.keys(errors).forEach(function (key) {
            errors[key].forEach(function (m) { all.push(m); });
            var base = key.split('.')[0];
            var field = Array.prototype.find.call(form.elements, function (f) {
                return f.name && f.type !== 'hidden' && f.name.replace(/\]/g, '').split('[').join('.').replace(/\.$/, '') === key;
            }) || form.querySelector('[name="' + base + '"]:not([type=hidden]), [name="' + base + '[]"]');
            if (field) {
                var wrap = field.closest('.field, td') || field.parentNode;
                wrap.classList.add('has-error');
                if (!wrap.querySelector('.err')) { wrap.appendChild(el('div', 'err', '')).textContent = errors[key][0]; }
            }
        });
        if (all.length) {
            var box = el('div', 'alert bad');
            box.setAttribute('role', 'alert');
            var ul = el('ul');
            all.forEach(function (m) { var li = el('li'); li.textContent = m; ul.appendChild(li); });
            box.appendChild(ul);
            form.insertBefore(box, form.firstChild);
        }
    }

    function initModals() {
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('a[data-modal]');
            if (trigger && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
                e.preventDefault();
                document.body.classList.remove('nav-open');
                loadPageIntoModal(trigger.href);
                return;
            }
            var tplTrigger = e.target.closest('[data-modal-target]');
            if (tplTrigger) {
                e.preventDefault();
                openTemplate(tplTrigger.dataset.modalTarget);
                return;
            }
            if (e.target.closest('[data-modal-close]')) {
                closeModal(e.target.closest('.modal'));
                return;
            }
            // Clicking the dimmed backdrop closes only dialogs without a form, so a half-filled form is never lost.
            if (e.target.classList.contains('modal') && !e.target.querySelector('.modal-body form')) { closeModal(e.target); }
        });
        // A GET form inside the modal (e.g. "source store" picker) reloads the modal instead of leaving the page.
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (form.method !== 'get' || !form.closest('#app-modal')) { return; }
            e.preventDefault();
            var url = new URL(form.action || window.location.href, window.location.href);
            new FormData(form).forEach(function (v, k) { url.searchParams.set(k, v); });
            loadPageIntoModal(url.toString());
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                var open = document.querySelectorAll('.modal:not([hidden])');
                if (open.length) { closeModal(open[open.length - 1]); }
            }
        });

        var restoreTag = document.getElementById('modal-restore');
        if (restoreTag) {
            var data = JSON.parse(restoreTag.textContent);
            if (data.target.charAt(0) === '#') { openTemplate(data.target, data); }
            else if (data.target.indexOf(window.location.origin + '/') === 0) { loadPageIntoModal(data.target, data); }
        }
    }

    /* ---------- Confirmation ---------- */
    function initConfirm() {
        var modal = document.getElementById('confirm-modal');
        if (!modal) { return; }
        var pending = null;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('button[data-confirm]');
            if (!btn || btn.dataset.confirmed === '1') { return; }
            e.preventDefault();
            var form = btn.form;
            if (form && !form.checkValidity()) { form.reportValidity(); return; }
            pending = btn;
            modal.querySelector('.confirm-message').textContent = btn.dataset.confirm;
            modal.querySelector('[data-confirm-ok] span').textContent = btn.dataset.confirmOk || 'Yes, continue';
            openModal(modal);
        });
        modal.querySelector('[data-confirm-ok]').addEventListener('click', function () {
            if (!pending) { return; }
            var btn = pending;
            pending = null;
            closeModal(modal);
            btn.dataset.confirmed = '1';
            btn.click();
            setTimeout(function () { btn.dataset.confirmed = ''; }, 0);
        });
    }

    /* ---------- Settings > Appearance: preview colours, font, size and corners before saving ---------- */
    /** The nearest shade of a colour with 4.5:1 contrast on the backgrounds: same rule as App\Support\Theme::legible(). */
    function legible(color, backgrounds) {
        function rgb(hex) { return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); }); }
        function lum(c) {
            var v = c.map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
            return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
        }
        function worst(c) {
            return Math.min.apply(null, backgrounds.map(function (b) {
                var l = [lum(c), lum(rgb(b))];
                return (Math.max(l[0], l[1]) + 0.05) / (Math.min(l[0], l[1]) + 0.05);
            }));
        }
        var from = rgb(color);
        var to = worst([0, 0, 0]) >= worst([255, 255, 255]) ? 0 : 255;
        for (var step = 0; step <= 20; step++) {
            var shade = from.map(function (x) { return Math.round(x + (to - x) * step / 20); });
            if (worst(shade) >= 4.5) { break; }
        }
        return 'rgb(' + shade.join(', ') + ')';
    }

    /** White or dark text, whichever reads on this colour. */
    function textOn(bg) { var white = legible('#FFFFFF', [bg]); return white === 'rgb(255, 255, 255)' ? white : legible('#1F2937', [bg]); }

    function initThemePreview() {
        var root = document.documentElement.style;
        /** Text colours that follow from the three chosen ones, so a pale choice stays readable in the preview too. */
        function previewText() {
            var pick = function (id) { return (document.getElementById(id) || {}).value; };
            var primary = pick('theme_primary'), accent = pick('theme_accent'), action = pick('theme_action');
            if (!primary || !accent || !action) { return; }
            var page = ['#FFFFFF', '#F4F7FB'];
            root.setProperty('--heading', legible(primary, page));
            root.setProperty('--link', legible(action, page));
            root.setProperty('--on-navy', textOn(primary));
            root.setProperty('--on-teal', textOn(action));
            root.setProperty('--on-gold', legible(primary, [accent]));
            var light = getComputedStyle(document.querySelector('.sidebar')).backgroundColor === 'rgb(255, 255, 255)' && primary.toLowerCase() !== '#ffffff';
            root.setProperty('--side-accent', legible(accent, [light ? '#FFFFFF' : primary]));
            root.setProperty('--side-strong', light ? legible(primary, ['#FFFFFF']) : textOn(primary));
            if (!light) {
                var dark = textOn(primary) === 'rgb(255, 255, 255)';
                root.setProperty('--side-text', legible(dark ? '#DCE3EC' : '#1F2937', [primary]));
                root.setProperty('--side-muted', legible(dark ? '#9AA8BC' : '#475569', [primary]));
            }
        }
        document.querySelectorAll('[data-theme-var]').forEach(function (f) {
            f.addEventListener('input', function () {
                if (f.tagName === 'SELECT') {
                    var opt = f.options[f.selectedIndex];
                    root.setProperty(f.dataset.themeVar, opt.dataset.css);
                    if (opt.dataset.cssSm) { root.setProperty('--radius-sm', opt.dataset.cssSm); }
                } else {
                    root.setProperty(f.dataset.themeVar, f.value);
                    var code = f.parentNode.querySelector('[data-color-code]');
                    if (code) { code.textContent = f.value.toUpperCase(); }
                    if (f.dataset.themeVar === '--navy') { root.setProperty('--navy-2', f.value); }
                    previewText();
                }
            });
        });
    }

    /* ---------- Live notifications: bell count + pop-up for new alerts (polls once a minute) ---------- */
    function showToast(n) {
        var box = document.querySelector('.toast-stack');
        if (!box) { box = el('div', 'toast-stack'); box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
        var t = el('a', 'toast toast-' + (n.kind || 'info'));
        t.href = n.url;
        t.innerHTML = '<i class="fas fa-bell"></i><span><strong></strong><small></small></span>';
        t.querySelector('strong').textContent = n.subject;
        t.querySelector('small').textContent = n.body.length > 140 ? n.body.slice(0, 137) + '...' : n.body;
        box.appendChild(t);
        setTimeout(function () { t.classList.add('fade-out'); setTimeout(function () { t.remove(); }, 600); }, 8000);
    }

    function initLiveNotifications() {
        var bell = document.querySelector('[data-bell]');
        if (!bell || !window.fetch) { return; }
        var since = bell.dataset.since;
        function setCount(n) {
            var c = bell.querySelector('.count');
            if (n > 0) {
                if (!c) { c = el('span', 'count'); bell.appendChild(document.createTextNode(' ')); bell.appendChild(c); }
                c.textContent = n;
            } else if (c) { c.remove(); }
            bell.setAttribute('aria-label', 'Notifications, ' + n + ' unread');
        }
        function poll() {
            if (document.hidden) { return; }
            fetch(bell.dataset.pollUrl + '?since=' + encodeURIComponent(since), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) { return; }
                    since = d.now;
                    setCount(d.unread);
                    d.fresh.forEach(showToast);
                })
                .catch(function () { /* offline: try again next minute */ });
        }
        setInterval(poll, 60000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
    }

    /* ---------- Browser push: turn on/off for this device (Notification settings page) ---------- */
    function urlBase64ToUint8Array(base64) {
        var padding = '='.repeat((4 - base64.length % 4) % 4);
        var raw = window.atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
        return out;
    }

    function initPush() {
        var panel = document.querySelector('[data-push]');
        if (!panel) { return; }
        var status = panel.querySelector('[data-push-status]');
        var onBtn = panel.querySelector('[data-push-enable]');
        var offBtn = panel.querySelector('[data-push-disable]');
        var token = document.querySelector('meta[name=csrf-token]').content;
        function say(text) { status.textContent = text; }
        function show(subscribed) { onBtn.hidden = subscribed; offBtn.hidden = !subscribed; }
        function send(url, method, body) {
            return fetch(url, { method: method, credentials: 'same-origin', body: JSON.stringify(body),
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token } })
                .then(function (r) { if (!r.ok) { throw new Error('server'); } });
        }
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            say('This browser cannot receive push notifications. On iPhone or iPad, add this site to the Home Screen first.');
            return;
        }
        if (!window.isSecureContext) { say('Push needs the site to be opened over HTTPS.'); return; }

        navigator.serviceWorker.register('/sw.js').then(function (reg) {
            return reg.pushManager.getSubscription().then(function (sub) {
                if (Notification.permission === 'denied') {
                    say('Notifications are blocked for this site in the browser settings. Allow them there, then reload this page.');
                    return;
                }
                if (sub) {
                    // Re-send so the server knows this device belongs to the person signed in now.
                    send(panel.dataset.subscribeUrl, 'POST', sub.toJSON()).catch(function () {});
                    say('Push is on for this device.');
                } else {
                    say('Push is off for this device.');
                }
                show(!!sub);

                onBtn.addEventListener('click', function () {
                    onBtn.disabled = true;
                    Notification.requestPermission().then(function (perm) {
                        if (perm !== 'granted') { throw new Error('denied'); }
                        return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(panel.dataset.vapid) });
                    }).then(function (s) {
                        return send(panel.dataset.subscribeUrl, 'POST', s.toJSON());
                    }).then(function () {
                        say('Push is on for this device. Reloading...');
                        window.location.reload();
                    }).catch(function (e) {
                        onBtn.disabled = false;
                        say(e.message === 'denied' ? 'You did not allow notifications. Click again and choose Allow.' : 'Could not turn push on. Check your connection and try again.');
                    });
                });
                offBtn.addEventListener('click', function () {
                    offBtn.disabled = true;
                    reg.pushManager.getSubscription().then(function (s) {
                        if (!s) { return null; }
                        var endpoint = s.endpoint;
                        return s.unsubscribe().then(function () { return send(panel.dataset.unsubscribeUrl, 'DELETE', { endpoint: endpoint }); });
                    }).then(function () { window.location.reload(); })
                        .catch(function () { offBtn.disabled = false; say('Could not turn push off. Try again.'); });
                });
            });
        }).catch(function () { say('Push could not start in this browser.'); });
    }

    /* ---------- List filters (list pages and reports): no buttons, every change updates the results ----------
       Lists, tick boxes and dates apply when changed, text shortly after the last key (Enter applies at once). The same
       page is fetched with the new filters and everything around the filter form is swapped in, so the person keeps
       typing undisturbed. The address bar follows, so reload, Back and links to the page keep the filters. */
    function initListFilters() {
        var form = document.querySelector('.content > [data-list-filters]');
        if (!form) { return; }
        var content = form.parentNode;
        var timer = null;
        var request = null;

        function targetUrl() {
            var url = new URL(window.location.pathname, window.location.origin);
            new FormData(form).forEach(function (v, k) {
                v = String(v).trim();
                if (v !== '') { url.searchParams.append(k, v); }
            });
            // Filters set by a statistics card with no field of their own (e.g. ?proof=none) stay on until that card
            // is selected again; the fields above decide everything else.
            new URL(window.location.href).searchParams.forEach(function (v, k) {
                if (k !== 'page' && k !== 'format' && !form.elements.namedItem(k) && !url.searchParams.has(k)) { url.searchParams.append(k, v); }
            });
            return url.toString();
        }
        var wanted = targetUrl();

        // Phones (app.css): the fields after the search box fold behind one button that says how many are in use.
        var more = form.querySelector('.filter-more');
        if (more) {
            var fold = el('button', 'btn secondary filter-fold', '<i class="fas fa-sliders" aria-hidden="true"></i> <span></span>');
            fold.type = 'button';
            more.id = more.id || 'filter-more';
            fold.setAttribute('aria-controls', more.id);
            var inUse = function () {
                var n = Array.prototype.filter.call(more.querySelectorAll('select, input[type=checkbox]'), function (f) {
                    return f.type === 'checkbox' ? f.checked : f.selectedIndex > 0;
                }).length;
                fold.querySelector('span').textContent = 'Filters' + (n ? ' (' + n + ' on)' : '');
                return n;
            };
            var setFold = function (open) {
                form.classList.toggle('fold-open', open);
                fold.setAttribute('aria-expanded', open ? 'true' : 'false');
            };
            form.classList.add('can-fold');
            setFold(inUse() > 0);
            fold.addEventListener('click', function () { setFold(!form.classList.contains('fold-open')); });
            form.addEventListener('change', inUse);
            more.parentNode.insertBefore(fold, more);
        }

        function siblings(root, anchor, after) {
            var all = Array.prototype.slice.call(root.children);
            var at = all.indexOf(anchor);
            return (after ? all.slice(at + 1) : all.slice(0, at)).filter(function (n) { return !n.matches('[data-flash]'); });
        }

        function swap(freshForm) {
            var fresh = freshForm.parentNode;
            var before = siblings(content, form, false);
            var freshBefore = siblings(fresh, freshForm, false);
            var added = [];
            function take(n) { n = document.importNode(n, true); added.push(n); return n; }
            // Above the form: replace one by one, leaving an opened import panel (and a file chosen in it) alone.
            if (before.length === freshBefore.length) {
                before.forEach(function (n, i) { if (n.tagName !== 'DETAILS') { n.replaceWith(take(freshBefore[i])); } });
            } else {
                before.forEach(function (n) { n.remove(); });
                freshBefore.forEach(function (n) { content.insertBefore(take(n), form); });
            }
            // Below it everything is replaced, again except an import panel.
            var panel = null;
            siblings(content, form, true).forEach(function (n) { if (n.tagName === 'DETAILS') { panel = panel || n; } else { n.remove(); } });
            siblings(fresh, freshForm, true).forEach(function (n) { if (!panel || n.tagName !== 'DETAILS') { content.insertBefore(take(n), panel); } });
            // Inside the form only the export links and the date summary change; the fields stay as the person left them.
            var links = form.querySelector('.filter-buttons');
            var freshLinks = freshForm.querySelector('.filter-buttons');
            if (links && freshLinks) { links.innerHTML = freshLinks.innerHTML; }
            var summary = form.querySelector('.filter-summary');
            var freshSummary = freshForm.querySelector('.filter-summary');
            if (summary) { summary.remove(); }
            if (freshSummary) { form.appendChild(document.importNode(freshSummary, true)); }

            added.forEach(enhance);
            initTabs(content);
            initTablePager(content);
            bindBulkScopes();
        }

        function apply() {
            clearTimeout(timer);
            var url = targetUrl();
            if (url === wanted) { return; }
            wanted = url;
            if (request) { request.abort(); }
            if (!window.fetch || !window.AbortController) { window.location.href = url; return; }
            var mine = request = new AbortController();
            content.classList.add('filtering');
            content.setAttribute('aria-busy', 'true');
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin', signal: mine.signal })
                .then(function (res) {
                    if (!res.ok || res.redirected) { throw new Error('fallback'); }
                    return res.text();
                })
                .then(function (html) {
                    if (mine !== request) { return; }
                    var freshForm = new DOMParser().parseFromString(html, 'text/html').querySelector('.content > [data-list-filters]');
                    if (!freshForm) { throw new Error('fallback'); }
                    window.history.replaceState(window.history.state, '', url);
                    swap(freshForm);
                })
                .catch(function () { if (mine === request) { window.location.href = url; } })
                .then(function () {
                    if (mine !== request) { return; }
                    request = null;
                    content.classList.remove('filtering');
                    content.removeAttribute('aria-busy');
                });
        }
        // Phones: the filters are one sideways row; bring chosen From / To dates into view.
        function showDates() {
            var row = form.querySelector('.filter-more');
            var first = form.querySelector('[data-period-dates]:not([hidden]) > div');
            if (row && first) { row.scrollLeft += first.getBoundingClientRect().left - row.getBoundingClientRect().left - 12; }
        }
        showDates();
        // Moving with Tab: show the whole field, not just the part of a date that has the cursor.
        form.addEventListener('focusin', function (e) {
            if (e.target.closest('.filter-more')) { e.target.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
        });
        function applyIn(ms) { clearTimeout(timer); timer = setTimeout(apply, ms); }

        form.addEventListener('input', function (e) {
            if (e.target.matches('input[type=search], input[type=text]')) { applyIn(350); }
        });
        form.addEventListener('change', function (e) {
            var f = e.target;
            if (f.matches('[data-period-select]')) {
                var dates = form.querySelector('[data-period-dates]');
                dates.hidden = f.value !== 'custom';
                if (f.value === 'custom') {
                    // Nothing to apply until a date is chosen.
                    clearTimeout(timer);
                    dates.querySelector('input').focus({ preventScroll: true });
                    showDates();
                    return;
                }
                dates.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            }
            if (f.type === 'date') {
                // While a year is being typed the browser reports dates such as 0002-01-01: wait for a real one.
                if (f.value && f.value < '1900') { clearTimeout(timer); return; }
                applyIn(500);
                return;
            }
            apply();
        });
        // Without a submit button browsers do not submit on Enter when there are several fields.
        form.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); apply(); }
        });
        form.addEventListener('submit', function (e) { e.preventDefault(); apply(); });
    }

    /* ---------- Multiple selection + bulk actions ([data-bulk-scope]) ---------- */
    /* A page may hold several scopes (e.g. one per tab): name each with data-bulk-scope="name" and point a form opened
       in a modal at its scope with data-bulk-form="name". A form inside a scope uses that scope. "Select all" ticks only
       the rows on the current page of a client-paginated table. A row checkbox with data-version also sends versions[id]. */
    var bulkScopes = {};
    /** (Re)bind every scope on the page; called again after the list filters swap in new rows. */
    function bindBulkScopes() {
        bulkScopes = {};
        document.querySelectorAll('[data-bulk-scope]').forEach(function (scope, n) {
            var name = scope.getAttribute('data-bulk-scope') || ('scope' + n);
            bulkScopes[name] = bindBulkScope(scope);
            if (!bulkScopes._first) { bulkScopes._first = bulkScopes[name]; }
        });
    }

    function initBulk() {
        bindBulkScopes();
        if (!bulkScopes._first) { return; }
        // Any bulk form (the bar, or a reject / pay form opened in a modal) carries the ticked rows.
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form.matches('[data-bulk-form]')) { return; }
            var named = form.getAttribute('data-bulk-form');
            var inside = form.closest('[data-bulk-scope]');
            var api = (named && bulkScopes[named]) || (inside && inside.__bulk) || bulkScopes._first;
            var rows = api.selectedBoxes();
            if (!rows.length) { e.preventDefault(); return; }
            form.querySelectorAll('input[data-bulk-id]').forEach(function (i) { i.remove(); });
            rows.forEach(function (b) {
                var add = function (n, v) {
                    var i = document.createElement('input');
                    i.type = 'hidden'; i.name = n; i.value = v; i.setAttribute('data-bulk-id', '');
                    form.appendChild(i);
                };
                add('ids[]', b.value);
                if (b.dataset.version !== undefined) { add('versions[' + b.value + ']', b.dataset.version); }
            });
        }, true);
    }

    function bindBulkScope(scope) {
        var bar = scope.querySelector('[data-bulk-bar]');
        // Looked up every time: the live refresh replaces the table, heading row included.
        var checkAll = function () { return scope.querySelector('[data-check-all]'); };
        var boxes = function () { return Array.prototype.slice.call(scope.querySelectorAll('[data-row-check]')); };
        var visible = function () { return boxes().filter(function (b) { return !b.closest('tr').hidden; }); };
        var selectedBoxes = function () { return boxes().filter(function (b) { return b.checked; }); };
        var selected = function () { return selectedBoxes().map(function (b) { return b.value; }); };

        function refresh() {
            var ids = selected();
            if (bar) {
                bar.hidden = ids.length === 0;
                bar.querySelector('[data-bulk-count]').textContent = ids.length;
            }
            var all = checkAll();
            if (all) {
                var shown = visible();
                var on = shown.filter(function (b) { return b.checked; }).length;
                all.checked = on > 0 && on === shown.length;
                all.indeterminate = ids.length > 0 && !all.checked;
            }
            boxes().forEach(function (b) { b.closest('tr').classList.toggle('row-selected', b.checked); });
            scope.querySelectorAll('[data-bulk-export]').forEach(function (a) {
                var url = new URL(a.href, window.location.href);
                url.searchParams.delete('ids[]');
                ids.forEach(function (id) { url.searchParams.append('ids[]', id); });
                a.href = url.toString();
            });
        }

        scope.addEventListener('change', function (e) {
            var all = checkAll();
            if (all && e.target === all) { visible().forEach(function (b) { b.checked = all.checked; }); }
            if (e.target === all || e.target.matches('[data-row-check]')) { refresh(); }
        });
        scope.addEventListener('click', function (e) {
            if (e.target.closest('[data-bulk-clear]')) { boxes().forEach(function (b) { b.checked = false; }); refresh(); }
        });
        scope.addEventListener('pager:change', refresh);
        refresh();
        var api = { selectedBoxes: selectedBoxes, refresh: refresh };
        scope.__bulk = api;
        return api;
    }

    /* ---------- Client-side pagination for tables the server does not paginate ----------
       Any table with more than PAGE body rows gets a pager, except tables inside a form (line editors), tables already
       followed by server pagination, and tables marked data-no-paginate. data-paginate="15" sets the page size. */
    function initTablePager(root) {
        root.querySelectorAll('table:not([data-pager-ready])').forEach(function (table) {
            if (table.closest('form') || table.hasAttribute('data-no-paginate') || !table.tBodies.length) { return; }
            var wrap = table.closest('.table-wrap, .card') || table;
            var next = wrap.nextElementSibling;
            if (next && next.classList.contains('pagination')) { return; }
            var size = parseInt(table.getAttribute('data-paginate'), 10) || 10;
            var rows = Array.prototype.filter.call(table.tBodies[0].rows, function (r) { return !r.querySelector('td.empty'); });
            if (rows.length <= size) { return; }
            table.setAttribute('data-pager-ready', '');
            var pages = Math.ceil(rows.length / size);
            var pager = el('nav', 'table-pager');
            pager.setAttribute('aria-label', 'Table pages');
            // A scroll box marked data-pager-anchor (reports) keeps the pager below, outside the scrolling area.
            (table.closest('[data-pager-anchor]') || table).insertAdjacentElement('afterend', pager);
            var current = 0;
            function show(p) {
                current = Math.max(0, Math.min(pages - 1, p));
                rows.forEach(function (r, i) { r.hidden = Math.floor(i / size) !== current; });
                var from = current * size + 1, to = Math.min(rows.length, (current + 1) * size);
                var html = '<span class="pager-info">' + from + '-' + to + ' of ' + rows.length + '</span><span class="pager-buttons">'
                    + '<button type="button" class="btn-icon" data-page="' + (current - 1) + '"' + (current === 0 ? ' disabled' : '') + ' aria-label="Previous page"><i class="fas fa-chevron-left"></i></button>';
                for (var i = 0; i < pages; i++) {
                    if (pages > 7 && i !== 0 && i !== pages - 1 && Math.abs(i - current) > 1) {
                        if (i === 1 || i === pages - 2) { html += '<span class="pager-gap">...</span>'; }
                        continue;
                    }
                    html += '<button type="button" class="pager-page' + (i === current ? ' active' : '') + '" data-page="' + i + '"' + (i === current ? ' aria-current="page"' : '') + '>' + (i + 1) + '</button>';
                }
                html += '<button type="button" class="btn-icon" data-page="' + (current + 1) + '"' + (current === pages - 1 ? ' disabled' : '') + ' aria-label="Next page"><i class="fas fa-chevron-right"></i></button></span>';
                pager.innerHTML = html;
                table.dispatchEvent(new CustomEvent('pager:change', { bubbles: true }));
            }
            pager.addEventListener('click', function (e) {
                var b = e.target.closest('[data-page]');
                if (b && !b.disabled) { show(parseInt(b.getAttribute('data-page'), 10)); }
            });
            show(0);
        });
    }

    /* ---------- Live regions: <div id="x" data-live-refresh="60"> re-fetches this page every N seconds and swaps in the
       fresh copy of each region (same id). Skipped while the tab is hidden, a dialog is open, rows are ticked or the
       person is typing inside a region, so nothing they are doing is disturbed. ---------- */
    function initLiveRefresh() {
        var regions = [];
        // Looked up every time: the list filters replace these elements.
        function find() { regions = Array.prototype.slice.call(document.querySelectorAll('[data-live-refresh][id]')); }
        find();
        if (!regions.length || !window.fetch || !window.DOMParser) { return; }
        var seconds = Math.max(15, parseInt(regions[0].getAttribute('data-live-refresh'), 10) || 60);
        var busy = false;
        function idle() {
            if (document.hidden || busy || document.querySelector('.modal:not([hidden])')) { return false; }
            if (document.querySelector('[data-row-check]:checked')) { return false; }
            var a = document.activeElement;
            return !(a && a !== document.body && regions.some(function (r) { return r.contains(a); }) && a.matches('input, select, textarea'));
        }
        function refresh() {
            find();
            if (!idle()) { return; }
            busy = true;
            var page = window.location.href;
            fetch(page, { headers: { 'Accept': 'text/html' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok && !r.redirected ? r.text() : null; })
                .then(function (html) {
                    busy = false;
                    find();
                    // The filters changed meanwhile: this copy is of the old selection.
                    if (!html || page !== window.location.href || !idle()) { return; }
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    regions.forEach(function (region) {
                        var fresh = doc.getElementById(region.id);
                        if (!fresh) { return; }
                        region.innerHTML = fresh.innerHTML;
                        enhance(region);
                        region.dispatchEvent(new CustomEvent('pager:change', { bubbles: true }));
                    });
                })
                .catch(function () { /* offline: try again next time */ })
                .then(function () { busy = false; });
        }
        setInterval(refresh, seconds * 1000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { refresh(); } });
    }

    /* ---------- Checkbox picker with a find box (e.g. projects on the user form) ---------- */
    function initPickers() {
        document.addEventListener('input', function (e) {
            var box = e.target;
            if (!box.matches || !box.matches('[data-picker-filter]')) { return; }
            var term = box.value.trim().toLowerCase();
            var scope = box.closest('fieldset, form');
            scope.querySelectorAll('[data-picker-text]').forEach(function (item) {
                item.hidden = term !== '' && item.dataset.pickerText.indexOf(term) === -1;
            });
        });
        document.addEventListener('change', function (e) {
            var cb = e.target;
            if (!cb.closest || !cb.closest('[data-picker]')) { return; }
            var scope = cb.closest('fieldset, form');
            var count = scope.querySelector('[data-picker-count]');
            if (count) { count.textContent = scope.querySelectorAll('[data-picker] input:checked').length; }
        });
    }

    /* ---------- Units of measure on line-item rows ---------- */
    function fillUnits(row) {
        var unit = row.querySelector('[data-unit-select]');
        var item = row.querySelector('select[name$="[item_id]"]');
        if (!unit || !item) { return; }
        var opt = item.options[item.selectedIndex];
        var units = [];
        try { units = opt && opt.dataset.units ? JSON.parse(opt.dataset.units) : []; } catch (e) { units = []; }
        var keep = unit.value || unit.dataset.selected || '';
        unit.dataset.selected = '';
        unit.innerHTML = '';
        units.forEach(function (u, i) {
            var o = document.createElement('option');
            o.value = i === 0 ? '' : String(u.id);          // empty = the item's base unit
            o.textContent = u.abbr;
            o.dataset.factor = u.factor;
            o.dataset.base = units[0].abbr;
            if (String(u.id) === String(keep) && i > 0) { o.selected = true; }
            unit.appendChild(o);
        });
        unit.hidden = units.length < 2;
        showBaseQty(row);
    }

    function showBaseQty(row) {
        var unit = row.querySelector('[data-unit-select]');
        var qty = unit && unit.parentNode.querySelector('input[type=number]');
        if (!unit || !qty) { return; }
        var note = unit.parentNode.querySelector('.unit-base');
        var opt = unit.options[unit.selectedIndex];
        var factor = opt ? parseFloat(opt.dataset.factor) : 1;
        var n = parseFloat(qty.value);
        if (unit.hidden || !opt || !opt.value || !factor || isNaN(n)) { if (note) { note.remove(); } return; }
        if (!note) { note = el('span', 'unit-base hint'); unit.parentNode.appendChild(note); }
        note.textContent = '= ' + (Math.round(n * factor * 1000) / 1000).toLocaleString() + ' ' + opt.dataset.base;
    }

    function initUnits() {
        document.querySelectorAll('[data-unit-select]').forEach(function (u) { fillUnits(u.closest('tr')); });
        document.addEventListener('change', function (e) {
            var row = e.target.closest && e.target.closest('tr');
            if (!row || !row.querySelector('[data-unit-select]')) { return; }
            if (e.target.matches('select[name$="[item_id]"]')) {
                var unit = row.querySelector('[data-unit-select]');
                unit.value = '';
                fillUnits(row);
            } else if (e.target.matches('[data-unit-select]')) {
                showBaseQty(row);
            }
        });
        document.addEventListener('input', function (e) {
            var row = e.target.closest && e.target.closest('tr');
            if (row && e.target.matches('input[type=number]') && row.querySelector('[data-unit-select]')) { showBaseQty(row); }
        });
    }

    /* ---------- Barcode / QR scanning ---------- */
    function scanSay(box, text, bad) {
        var msg = box.querySelector('[data-scan-msg]');
        if (!msg) { return; }
        msg.textContent = text;
        msg.classList.toggle('err', !!bad);
    }

    function scanIntoLines(box, item) {
        var table = document.querySelector(box.dataset.scanTarget);
        if (!table) { return; }
        var rows = Array.prototype.slice.call(table.tBodies[0].rows);
        var pick = function (r) { return r.querySelector('select[name$="[item_id]"]'); };
        var qtyOf = function (r) { return r.querySelector('input[name$="[qty]"], input[name$="[requested_qty]"]'); };
        var row = rows.find(function (r) { var s = pick(r); return s && String(s.value) === String(item.id); });
        if (row) {                                   // already on the form: one more of it
            var q = qtyOf(row);
            if (q) { q.value = String((parseFloat(q.value) || 0) + 1); q.dispatchEvent(new Event('input', { bubbles: true })); q.focus(); q.select(); }
            scanSay(box, item.name + ': quantity +1');
            return;
        }
        row = rows.find(function (r) { var s = pick(r); return s && !s.value; }) || addLine(table);
        if (row.parentNode !== table.tBodies[0]) { table.tBodies[0].appendChild(row); }
        enhance(row);
        var sel = pick(row);
        if (!sel || !sel.querySelector('option[value="' + item.id + '"]')) {
            scanSay(box, item.name + ' cannot be chosen on this form (inactive or not listed).', true);
            return;
        }
        sel.value = String(item.id);
        sel.dispatchEvent(new Event('change', { bubbles: true }));
        var qty = qtyOf(row);
        if (qty) { if (!qty.value) { qty.value = '1'; } qty.dispatchEvent(new Event('input', { bubbles: true })); qty.focus(); qty.select(); }
        scanSay(box, 'Added ' + item.name);
    }

    function scanIntoCount(box, code) {
        var key = code.trim().toLowerCase();
        var row = Array.prototype.slice.call(document.querySelectorAll('[data-count-codes]')).find(function (r) {
            return r.dataset.countCodes.split('|').indexOf(key) !== -1;
        });
        if (!row) { scanSay(box, code + ' is not on this count sheet.', true); return; }
        var input = row.querySelector('input[type=number]');
        if (!input) { scanSay(box, 'This sheet can no longer be edited.', true); return; }
        var addOne = box.querySelector('[data-scan-add-one]');
        if (addOne && addOne.checked) { input.value = String((parseFloat(input.value) || 0) + 1); }
        row.scrollIntoView({ block: 'center' });
        input.focus();
        input.select();
        scanSay(box, (row.dataset.countName || code) + (addOne && addOne.checked ? ': counted ' + input.value : ''));
    }

    function handleScan(box, code) {
        code = (code || '').trim();
        if (!code) { return; }
        var mode = box.dataset.scan;
        if (mode === 'open') { window.location.assign(box.dataset.open + '?code=' + encodeURIComponent(code)); return; }
        if (mode === 'count') { scanIntoCount(box, code); return; }
        scanSay(box, 'Looking up ' + code + '...');
        fetch(box.dataset.lookup + '?code=' + encodeURIComponent(code), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
            .then(function (res) {
                if (!res.ok) { scanSay(box, res.body.message || 'Not found.', true); return; }
                scanIntoLines(box, res.body);
            })
            .catch(function () { scanSay(box, 'Could not look the code up. Check the connection.', true); });
    }

    function startCamera(box) {
        var videoBox = box.querySelector('[data-scan-video-box]');
        var video = box.querySelector('[data-scan-video]');
        var detector = new window.BarcodeDetector();
        var stream = null, timer = null, last = '', lastAt = 0;
        function stop() {
            if (timer) { clearInterval(timer); }
            if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
            videoBox.hidden = true;
        }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
            stream = s;
            video.srcObject = s;
            videoBox.hidden = false;
            video.play();
            timer = setInterval(function () {
                detector.detect(video).then(function (codes) {
                    if (!codes.length) { return; }
                    var value = codes[0].rawValue;
                    if (value === last && Date.now() - lastAt < 2000) { return; }   // the same label held in view
                    last = value; lastAt = Date.now();
                    if (navigator.vibrate) { navigator.vibrate(60); }
                    handleScan(box, value);
                    if (box.dataset.scan === 'open') { stop(); }
                }).catch(function () { /* frame not ready */ });
            }, 300);
        }).catch(function () { scanSay(box, 'The camera is not available. Allow camera access or use a scanner.', true); });
        box.querySelector('[data-scan-stop]').onclick = stop;
    }

    function initScan() {
        document.querySelectorAll('[data-scan]').forEach(function (box) {
            var input = box.querySelector('[data-scan-input]');
            input.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') { return; }
                e.preventDefault();                       // never submit the form from the scan box
                handleScan(box, input.value);
                input.value = '';
            });
            var cam = box.querySelector('[data-scan-camera]');
            if (cam && 'BarcodeDetector' in window && navigator.mediaDevices && window.isSecureContext) {
                cam.hidden = false;
                cam.addEventListener('click', function () { startCamera(box); });
            }
        });
    }

    /* ---------- Print buttons ---------- */
    function initPrint() {
        document.addEventListener('click', function (e) {
            if (e.target.closest('[data-print]')) { window.print(); }
        });
    }

    /* ---------- Install as an app (PWA) ---------- */
    function initPwa() {
        if (!('serviceWorker' in navigator) || !window.isSecureContext) { return; }
        navigator.serviceWorker.register('/sw.js').catch(function () { /* the site still works without it */ });

        var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        if (standalone) { return; }
        var snoozed = parseInt(store.get('pwa-install-dismissed') || '0', 10);
        if (snoozed && Date.now() - snoozed < 14 * 864e5) { return; }

        var ua = window.navigator.userAgent;
        var isIos = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var deferred = null;
        var banner = null;

        function hide(remember) {
            if (remember) { store.set('pwa-install-dismissed', String(Date.now())); }
            if (banner) { banner.remove(); banner = null; }
        }
        function show(text, actionLabel, onAction) {
            if (banner) { return; }
            var appName = (document.querySelector('meta[name=application-name]') || {}).content || 'this app';
            var icon = (document.querySelector('link[rel=apple-touch-icon]') || {}).href;
            banner = el('div', 'pwa-install');
            banner.setAttribute('role', 'dialog');
            banner.setAttribute('aria-label', 'Install app');
            if (icon) { var img = el('img'); img.src = icon; img.alt = ''; banner.appendChild(img); }
            var body = el('div', 'pwa-install-text');
            var title = el('strong'); title.textContent = 'Install ' + appName;
            var p = el('span', '', text);
            body.appendChild(title); body.appendChild(p);
            banner.appendChild(body);
            var actions = el('div', 'pwa-install-actions');
            if (actionLabel) {
                var go = el('button', 'btn small'); go.type = 'button'; go.textContent = actionLabel;
                go.addEventListener('click', onAction);
                actions.appendChild(go);
            }
            var no = el('button', 'btn small secondary'); no.type = 'button'; no.textContent = 'Not now';
            no.addEventListener('click', function () { hide(true); });
            actions.appendChild(no);
            banner.appendChild(actions);
            document.body.appendChild(banner);
        }

        // Android (Chrome, Edge, Samsung Internet) and desktop Chrome/Edge: the browser's own install dialog.
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferred = e;
            show('Add it to your home screen and open it like any other app.', 'Install', function () {
                if (!deferred) { return; }
                deferred.prompt();
                deferred.userChoice.then(function (choice) { hide(choice.outcome !== 'accepted'); deferred = null; });
            });
        });
        window.addEventListener('appinstalled', function () { hide(false); });

        // iPhone / iPad: no install dialog exists, so explain the two taps.
        if (isIos) {
            show('Tap <i class="fas fa-arrow-up-from-bracket" aria-label="Share"></i> <b>Share</b>, then <b>Add to Home Screen</b>.', null, null);
        }
    }

    // Chart tooltips: any [data-tip] mark (partials/charts) shows its figures on hover and on keyboard focus.
    // data-tip is JSON [[key class, label, value], ...]; text goes in with textContent (project names are user input).
    function initChartTips() {
        var marks = document.querySelectorAll('[data-tip]');
        if (!marks.length) { return; }
        var tip = document.createElement('div');
        tip.className = 'viz-tip';
        tip.hidden = true;
        tip.setAttribute('aria-hidden', 'true'); // the mark's aria-label already says the same
        document.body.appendChild(tip);

        function fill(el) {
            var rows = [];
            try { rows = JSON.parse(el.getAttribute('data-tip')) || []; } catch (e) { rows = []; }
            tip.textContent = '';
            var title = document.createElement('div');
            title.className = 'viz-tip-title';
            title.textContent = el.getAttribute('data-tip-title') || '';
            tip.appendChild(title);
            rows.forEach(function (r) {
                var row = document.createElement('div');
                row.className = 'viz-tip-row';
                var k = document.createElement('i');
                k.className = 'k ' + (r[0] || '');
                var v = document.createElement('strong');
                v.textContent = r[2];
                var l = document.createElement('span');
                l.textContent = r[1];
                row.appendChild(k); row.appendChild(v); row.appendChild(l);
                tip.appendChild(row);
            });
            tip.hidden = false;
        }
        function place(x, y) {
            var w = tip.offsetWidth, h = tip.offsetHeight, pad = 12;
            var left = x + pad, top = y - h - pad;
            if (left + w > window.innerWidth - 4) { left = x - w - pad; }
            if (left < 4) { left = 4; }
            if (top < 4) { top = y + pad; }
            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        }
        function hide() { tip.hidden = true; }

        marks.forEach(function (el) {
            el.addEventListener('pointerenter', function (e) { fill(el); place(e.clientX, e.clientY); });
            el.addEventListener('pointermove', function (e) { if (!tip.hidden) { place(e.clientX, e.clientY); } });
            el.addEventListener('pointerleave', hide);
            el.addEventListener('focus', function () {
                fill(el);
                var r = el.getBoundingClientRect();
                place(r.left + r.width / 2, r.top);
            });
            el.addEventListener('blur', hide);
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hide(); } });
        window.addEventListener('scroll', hide, { passive: true });
    }

    /* ---------- Photos: thumbnails of chosen files, and a full-screen viewer for galleries ---------- */
    // Drawn on a canvas: the Content-Security-Policy does not allow blob: pictures. One at a time, so a phone with
    // little memory never holds several full-size photos.
    function drawThumb(file, holder) {
        function fallback() { holder.innerHTML = '<i class="fas ' + (file.type === 'application/pdf' ? 'fa-file-pdf' : 'fa-image') + '" aria-hidden="true"></i>'; }
        if (!/^image\//.test(file.type) || !window.createImageBitmap) { fallback(); return Promise.resolve(); }
        return window.createImageBitmap(file, { resizeWidth: 280, resizeQuality: 'medium' }).then(function (bmp) {
            var c = document.createElement('canvas');
            c.width = bmp.width;
            c.height = bmp.height;
            c.getContext('2d').drawImage(bmp, 0, 0);
            if (bmp.close) { bmp.close(); }
            holder.replaceWith(c);
        }).catch(fallback);
    }
    function showChosen(input) {
        var list = input.nextElementSibling;
        if (!list || !list.classList.contains('photo-previews')) {
            list = el('ul', 'photo-previews');
            list.setAttribute('aria-label', 'Chosen files');
            input.insertAdjacentElement('afterend', list);
        }
        list.textContent = '';
        var files = Array.prototype.slice.call(input.files || []);
        list.hidden = !files.length;
        files.reduce(function (before, file) {
            var li = el('li');
            var holder = el('span', 'photo-file');
            var name = el('small');
            name.textContent = file.name;
            name.title = file.name;
            li.appendChild(holder);
            li.appendChild(name);
            if (window.DataTransfer) {
                var x = el('button', '', '<i class="fas fa-xmark" aria-hidden="true"></i>');
                x.type = 'button';
                x.setAttribute('aria-label', 'Remove ' + file.name);
                x.addEventListener('click', function () {
                    var keep = new DataTransfer();
                    Array.prototype.forEach.call(input.files, function (f) { if (f !== file) { keep.items.add(f); } });
                    input.files = keep.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    input.focus();
                });
                li.appendChild(x);
            }
            list.appendChild(li);
            return before.then(function () { return li.isConnected ? drawThumb(file, holder) : null; });
        }, Promise.resolve());
    }
    function initLightbox() {
        var box, img, text, count, open, links, at, from;
        function show(i) {
            at = (i + links.length) % links.length;
            var card = links[at].closest('figure');
            var cap = card && card.querySelector('figcaption');
            img.src = links[at].href;
            img.alt = links[at].querySelector('img').alt;
            text.innerHTML = cap ? cap.innerHTML : '';
            open.href = links[at].href;
            count.textContent = (at + 1) + ' of ' + links.length;
        }
        function build() {
            box = el('dialog', 'lightbox', '<div class="lightbox-bar"><span aria-live="polite"></span><div><a target="_blank" rel="noopener" aria-label="Open the photo in a new tab" title="Open in a new tab"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>' +
                '<button type="button" data-close aria-label="Close" title="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div></div>' +
                '<div class="lightbox-stage"><img alt=""><button type="button" class="lightbox-prev" aria-label="Previous photo"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>' +
                '<button type="button" class="lightbox-next" aria-label="Next photo"><i class="fas fa-chevron-right" aria-hidden="true"></i></button></div><p class="lightbox-text"></p>');
            box.setAttribute('aria-label', 'Photo');
            img = box.querySelector('img');
            text = box.querySelector('.lightbox-text');
            count = box.querySelector('.lightbox-bar span');
            open = box.querySelector('.lightbox-bar a');
            box.addEventListener('click', function (e) {
                if (e.target.closest('.lightbox-prev')) { show(at - 1); } else if (e.target.closest('.lightbox-next')) { show(at + 1); }
                else if (e.target.closest('[data-close]') || e.target.classList.contains('lightbox-stage')) { box.close(); }
            });
            box.addEventListener('keydown', function (e) {
                if (links.length > 1 && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) { e.preventDefault(); show(at + (e.key === 'ArrowLeft' ? -1 : 1)); }
            });
            box.addEventListener('touchstart', function (e) { from = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
            box.addEventListener('touchend', function (e) {
                var d = from === null ? 0 : e.changedTouches[0].clientX - from;
                if (links.length > 1 && Math.abs(d) > 60) { show(at + (d < 0 ? 1 : -1)); }
            });
            box.addEventListener('close', function () { img.removeAttribute('src'); links[at].focus(); });
            document.body.appendChild(box);
        }
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[data-lightbox]');
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || !window.HTMLDialogElement) { return; }
            e.preventDefault();
            if (!box) { build(); }
            links = Array.prototype.slice.call(a.closest('.photo-grid').querySelectorAll('a[data-lightbox]'));
            box.querySelector('.lightbox-prev').hidden = box.querySelector('.lightbox-next').hidden = links.length < 2;
            show(links.indexOf(a));
            box.showModal();
            box.querySelector('[data-close]').focus();
        });
    }
    function initPhotos() {
        document.addEventListener('change', function (e) {
            if (e.target.matches && e.target.matches('input[type=file][accept*="image/"]')) { showChosen(e.target); }
        });
        initLightbox();
    }

    /* ---------- Material bars (components/material-bar): redrawn while used / counted quantities are typed ----------
       "Counted left" is filled in as on site - used until somebody types their own count (data-calculated marks it).
       A calculated figure is never sent: the server would record it as a physical count. */
    function initMaterialBars() {
        function calculate(row) {
            var bar = row.querySelector('[data-material-bar]');
            var count = row.querySelector('[name$="[counted_qty]"]');
            if (count.value !== '' && !count.hasAttribute('data-calculated')) { return; }
            var left = Math.round(((parseFloat(bar.dataset.materialBar) || 0) - parseFloat(row.querySelector('[name$="[used_qty]"]').value)) * 1000) / 1000;
            count.value = left >= 0 ? left : ''; // blank when nothing was used, or more than was on site
            count.toggleAttribute('data-calculated', count.value !== '');
            count.title = count.value !== '' ? 'Calculated. Change it if you counted.' : '';
        }
        document.querySelectorAll('[data-material-bar]').forEach(function (bar) { calculate(bar.closest('tr')); });
        document.addEventListener('formdata', function (e) {
            e.target.querySelectorAll('[data-calculated]').forEach(function (f) { e.formData.set(f.name, ''); });
        });
        document.addEventListener('input', function (e) {
            var row = e.target.closest && e.target.closest('tr');
            var bar = row && row.querySelector('[data-material-bar]');
            if (!bar) { return; }
            if (e.target.matches('[name$="[counted_qty]"]')) { e.target.removeAttribute('data-calculated'); e.target.title = ''; }
            if (e.target.matches('[name$="[used_qty]"]')) { calculate(row); }
            var on = parseFloat(bar.dataset.materialBar) || 0;
            var used = Math.max(0, parseFloat(row.querySelector('[name$="[used_qty]"]').value) || 0);
            var counted = parseFloat(row.querySelector('[name$="[counted_qty]"]').value);
            var left = Math.max(0, isNaN(counted) ? on - used : counted);
            var parts = [used, left, Math.max(0, on - used - left)];
            var all = parts[0] + parts[1] + parts[2];
            Array.prototype.forEach.call(bar.children, function (s, i) {
                s.hidden = parts[i] <= 0;
                s.style.width = (all ? parts[i] / all * 100 : 0) + '%';
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initSidebar();
        initFlash();
        initLines();
        initPrint();
        initMoney();
        initThemePreview();
        initLiveNotifications();
        initPush();
        initPwa();
        initListFilters();
        initTablePager(document);
        initBulk();
        initLiveRefresh();
        initPickers();
        initUnits();
        initScan();
        initTabs(document);
        enhance(document);
        initModals();
        initConfirm();
        initChartTips();
        initPhotos();
        initMaterialBars();
        initTabLinks();
    });
})();
