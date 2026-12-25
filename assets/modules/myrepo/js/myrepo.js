(function () {
    'use strict';
    var boot = JSON.parse(document.body.getAttribute('data-boot'));
    var L = boot.lang, rows = [], busy = false;
    var $ = function (id) { return document.getElementById(id); };

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined) { e.textContent = text; }
        return e;
    }

    function link(href, text) {
        var a = el('a', '', text);
        a.href = href;
        return a;
    }

    function post(action, data) {
        var f = new FormData();
        [boot.post, data || {}, {action: action}].forEach(function (o) {
            Object.keys(o).forEach(function (k) { f.append(k, o[k]); });
        });
        return fetch(boot.url, {method: 'POST', body: f, credentials: 'same-origin'}).then(function (r) {
            return r.text();
        }).then(function (t) {
            try { return JSON.parse(t); } catch (e) { throw new Error(L.err_answer); }
        });
    }

    function message(kind, text, list) {
        var box = el('div', 'mr-msg mr-' + kind, text);
        if (list && list.length) {
            var ul = el('ul');
            list.forEach(function (t) { ul.appendChild(el('li', '', t)); });
            box.appendChild(ul);
        }
        $('mrMessages').appendChild(box);
        return box;
    }

    function render() {
        var q = $('mrSearch').value.trim().toLowerCase(), only = $('mrOnly').checked, filtered = $('mrFiltered').checked, body = $('mrRows');
        body.textContent = '';
        rows.forEach(function (r) {
            if (r.filter && !filtered) { return; }
            if ((only && !r.problems.length) || (q && (r.title + ' ' + r.repo + ' ' + r.type).toLowerCase().indexOf(q) < 0)) { return; }
            var tr = el('tr', r.included ? '' : 'mr-out'), td = el('td');
            td.appendChild(link('index.php?a=27&id=' + r.id, r.title));
            tr.appendChild(td);
            tr.appendChild(el('td', '', r.type));
            td = el('td');
            if (r.repo) {
                var a = link('https://github.com/' + r.repo, r.repo);
                a.target = '_blank';
                a.rel = 'noopener';
                td.appendChild(a);
            }
            if (r.manual && r.included) { td.appendChild(el('span', 'mr-note', L.manual)); }
            tr.appendChild(td);
            td = el('td', '', r.version);
            if (r.versions > 1) { td.appendChild(el('span', 'mr-note', L.n_versions.replace('%d', r.versions))); }
            tr.appendChild(td);
            tr.appendChild(el('td', 'mr-nowrap', r.date));
            td = el('td');
            r.problems.forEach(function (p) { td.appendChild(el('div', 'mr-problem', p)); });
            if (r.filter) { td.appendChild(el('div', 'mr-note', r.filter)); }
            else if (!r.included) { td.appendChild(el('div', 'mr-note', L.excluded)); }
            tr.appendChild(td);
            td = el('td');
            if (r.repo && !r.skip) {
                var b = el('button', 'mr-one');
                b.type = 'button';
                b.title = L.update_one;
                b.setAttribute('aria-label', L.update_one + ': ' + r.title);
                b.disabled = busy;
                b.appendChild(el('i', 'fa fa-refresh'));
                b.onclick = function () { update([r]); };
                td.appendChild(b);
            }
            tr.appendChild(td);
            body.appendChild(tr);
        });
        if (!body.children.length) {
            var e = el('tr'), c = el('td', 'mr-empty', rows.length ? L.no_match : L.no_extras);
            c.colSpan = 7;
            e.appendChild(c);
            body.appendChild(e);
        }
    }

    function show(d) {
        if (!d.rows) { return; }
        rows = d.rows;
        var n = rows.filter(function (r) { return r.filter; }).length;
        $('mrFilteredBox').hidden = !n;
        $('mrFilteredBox').lastElementChild.textContent = L.show_filtered.replace('%d', n);
        if (!n) { $('mrFiltered').checked = false; }
        var c = $('mrCatalog');
        c.textContent = L.catalog + ' ';
        c.appendChild(d.updated ? link(d.url, d.url) : el('b', '', d.url));
        if (d.updated) { c.lastChild.target = '_blank'; }
        c.appendChild(document.createTextNode(' · ' + (d.updated ? L.generated.replace('%s', d.updated) : L.not_generated)));
        d.notices.forEach(function (n) { message('warn', n); });
        render();
    }

    function lock(on) {
        busy = on;
        $('mrUpdate').disabled = $('mrBuild').disabled = on;
        document.querySelectorAll('.mr-one').forEach(function (b) { b.disabled = on; });
    }

    function fail(e) {
        message('error', e.message);
    }

    // un extra per richiesta: nessun limite di tempo di PHP anche con molti repository
    function update(list) {
        if (busy) { return; }
        $('mrMessages').textContent = '';
        lock(true);
        var changes = [], errors = [], clear = false, i = 0, progress = message('info', '');
        function next() {
            if (i >= list.length) { return Promise.resolve(); }
            var r = list[i++];
            progress.textContent = L.reading.replace('%1', i).replace('%2', list.length).replace('%3', r.title);
            return post('sync', {item: r.id}).then(function (d) {
                Object.keys(d.changes || {}).forEach(function (tv) {
                    changes.push(r.title + ' · ' + tv + ': ' + (d.changes[tv][0] || '—') + ' → ' + d.changes[tv][1]);
                });
                clear = clear || d.clear;
                if (d.error) { errors.push(r.title + ': ' + d.error); }
                return d.stop ? null : next();
            });
        }
        next().then(function () {
            return post('build', clear ? {clear: 1} : {});
        }).then(function (d) {
            progress.remove();
            if (d.error) { message('error', d.error); } else { message('ok', d.done); }
            if (errors.length) { message('error', L.errors, errors); }
            if (changes.length) { message('info', L.changes, changes); }
            show(d);
        }).catch(function (e) { progress.remove(); fail(e); }).then(function () { lock(false); });
    }

    $('mrUpdate').onclick = function () { update(rows.filter(function (r) { return r.repo && !r.skip; })); };
    $('mrBuild').onclick = function () { update([]); };
    $('mrSearch').oninput = $('mrOnly').onchange = $('mrFiltered').onchange = render;

    // il pulsante del tema del manager cambia il cookie e il localStorage: segue anche a modulo aperto
    window.addEventListener('storage', function (e) {
        var modes = {1: 'lightness', 2: 'light', 3: 'dark', 4: 'darkness'};
        if ((e.key === 'EVO_themeMode' || e.key === 'MODX_themeMode') && modes[e.newValue]) {
            document.body.className = 'myrepo ' + modes[e.newValue];
        }
    });

    lock(true);
    post('list').then(function (d) {
        if (d.error) { throw new Error(d.error); }
        lock(false);
        show(d);
    }).catch(fail);
})();
