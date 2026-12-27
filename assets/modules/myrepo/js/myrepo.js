(function () {
    'use strict';
    var boot = JSON.parse(document.body.getAttribute('data-boot'));
    var L = boot.lang, rows = [], busy = false, tab = '';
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
            var x = el('button', 'mr-close', '×');
            x.type = 'button';
            x.title = L.close;
            x.setAttribute('aria-label', L.close);
            x.addEventListener('click', function () { box.parentNode.removeChild(box); });
            box.insertBefore(x, box.firstChild);
        }
        $('mrMessages').appendChild(box);
        return box;
    }

    // ordinamento delle colonne, ricordato nel browser: date dalla più recente al primo clic, valori vuoti sempre in fondo
    var sort = {col: 'title', desc: false};
    try {
        var saved = JSON.parse(localStorage.getItem('myrepo_sort'));
        if (saved && document.querySelector('th[data-col="' + String(saved.col).replace(/\W/g, '') + '"]')) { sort = {col: saved.col, desc: !!saved.desc}; }
    } catch (e) {}

    function sortValue(r) {
        if (sort.col === 'date') { return r.sort_date; }
        return sort.col === 'problems' ? r.problems.length || '' : r[sort.col];
    }

    function sorted() {
        var same = function (a, b) { return a.title.localeCompare(b.title, undefined, {numeric: true, sensitivity: 'base'}); };
        return rows.slice().sort(function (a, b) {
            var x = String(sortValue(a)), y = String(sortValue(b));
            if (!x || !y) { return x === y ? same(a, b) : (x ? -1 : 1); }
            var c = x.localeCompare(y, undefined, {numeric: true, sensitivity: 'base'});
            return (sort.desc ? -c : c) || same(a, b);
        });
    }

    var inTab = {
        catalog: function (r) { return r.included; },
        favorites: function (r) { return r.favorite; },
        featured: function (r) { return r.featured; },
        problems: function (r) { return r.problems.length && !r.filter; },
        excluded: function (r) { return r.filter; },
        all: function () { return true; }
    };
    var types = ['snippet', 'chunk', 'plugin', 'module', 'template', 'tv', 'bundle', 'other'];

    function ofType(r) {
        return !$('mrType').value || typeOf(r) === $('mrType').value;
    }

    // solo i tipi presenti; con uno solo il filtro non serve
    function fillTypes() {
        var s = $('mrType'), old = s.value, present = types.filter(function (t) { return rows.some(function (r) { return typeOf(r) === t; }); });
        s.textContent = '';
        [''].concat(present).forEach(function (t) { s.appendChild(new Option(t ? L['type_' + t] : L.all_types, t)); });
        s.value = present.indexOf(old) < 0 ? '' : old;
        s.hidden = present.length < 2;
    }

    var icons = {snippet: 'code', chunk: 'th-large', plugin: 'plug', module: 'cube', template: 'columns', tv: 'list-alt', bundle: 'archive'};

    function typeOf(r) {
        var t = r.type.toLowerCase().replace(/s$/, '');
        t = t === 'package' ? 'bundle' : t;
        return icons[t] ? t : 'other';
    }

    // immagine dell'extra; se manca o non si carica, il riquadro del tipo (stessi colori e icone di MyExtras)
    function thumb(r) {
        var box = el('span', 'mr-thumb mr-type-' + typeOf(r));
        box.appendChild(el('i', 'fa fa-' + (icons[typeOf(r)] || 'puzzle-piece')));
        if (r.image) {
            var img = el('img');
            img.alt = '';
            img.loading = 'lazy';
            img.onerror = function () { img.remove(); };
            img.src = r.image;
            box.appendChild(img);
        }
        return box;
    }

    function mark(icon, cls, label) {
        var i = el('i', 'fa ' + icon + ' ' + cls);
        i.title = label;
        i.setAttribute('role', 'img');
        i.setAttribute('aria-label', label);
        return i;
    }

    function action(href, target, icon, label, r) {
        var a = link(href, '');
        a.className = 'mr-plain';
        a.target = target;
        if (target === '_blank') { a.rel = 'noopener'; }
        a.title = label;
        a.setAttribute('aria-label', label + ': ' + r.title);
        a.appendChild(el('i', 'fa ' + icon));
        return a;
    }

    function render() {
        document.querySelectorAll('.mr-tab').forEach(function (b) {
            var t = b.getAttribute('data-tab');
            b.setAttribute('aria-pressed', t === tab ? 'true' : 'false');
            b.querySelector('.mr-count').textContent = rows.filter(function (r) { return inTab[t](r) && ofType(r); }).length;
        });
        document.querySelectorAll('th[data-col]').forEach(function (th) {
            var on = th.getAttribute('data-col') === sort.col;
            th.setAttribute('aria-sort', on ? (sort.desc ? 'descending' : 'ascending') : 'none');
            th.querySelector('i').className = 'fa ' + (on ? (sort.desc ? 'fa-sort-desc' : 'fa-sort-asc') : 'fa-sort');
        });
        var q = $('mrSearch').value.trim().toLowerCase(), body = $('mrRows');
        body.textContent = '';
        sorted().forEach(function (r) {
            if (!inTab[tab](r) || !ofType(r) || (q && (r.title + ' ' + r.repo + ' ' + r.type + ' ' + r.category).toLowerCase().indexOf(q) < 0)) { return; }
            var tr = el('tr', r.included ? '' : 'mr-out'), td = el('td');
            var cell = el('div', 'mr-extra'), name = el('div');
            cell.appendChild(thumb(r));
            name.appendChild(link('index.php?a=27&id=' + r.id, r.title));
            name.lastChild.className = 'mr-name';
            name.lastChild.target = 'main'; // con le schede del manager la risorsa si apre in una scheda propria
            if (r.favorite) { name.appendChild(mark('fa-star', 'mr-fav', L.favorite)); }
            if (r.featured) { name.appendChild(mark('fa-certificate', 'mr-feat', L.featured)); }
            if (r.category) { name.appendChild(el('div', 'mr-sub', r.category)); }
            cell.appendChild(name);
            td.appendChild(cell);
            tr.appendChild(td);
            td = el('td');
            if (r.type) { td.appendChild(el('span', 'mr-badge mr-type-' + typeOf(r), r.type)); }
            tr.appendChild(td);
            td = el('td');
            if (r.repo) {
                var a = link('https://github.com/' + r.repo, r.repo);
                a.target = '_blank';
                a.rel = 'noopener';
                td.appendChild(a);
            }
            if (r.manual && r.included) { td.appendChild(el('div', 'mr-sub', L.manual)); }
            tr.appendChild(td);
            td = el('td', 'mr-nowrap');
            if (r.version) { td.appendChild(el('span', 'mr-pill', r.version)); }
            if (r.versions > 1) { td.appendChild(el('div', 'mr-sub', L.n_versions.replace('%d', r.versions))); }
            tr.appendChild(td);
            tr.appendChild(el('td', 'mr-nowrap', r.date));
            if (document.querySelector('th[data-col="downloads"]')) {
                td = el('td', 'mr-nowrap', String(r.downloads));
                if (r.downloads_sum && r.downloads_detail) {
                    td.appendChild(el('div', 'mr-sub', r.downloads_sum));
                } else if (r.downloads_sum) {
                    td.title = r.downloads_sum; // download di partenza + GitHub, solo passando con il mouse
                }
                tr.appendChild(td);
            }
            td = el('td');
            r.problems.forEach(function (p) { td.appendChild(el('div', 'mr-problem', p)); });
            if (r.filter) { td.appendChild(el('div', 'mr-sub', r.filter)); }
            else if (!r.included) { td.appendChild(el('div', 'mr-sub', L.excluded)); }
            tr.appendChild(td);
            td = el('td', 'mr-actions');
            td.appendChild(action('index.php?a=27&id=' + r.id, 'main', 'fa-pencil-square-o', L.edit, r));
            td.appendChild(action(r.url, '_blank', 'fa-eye', L.preview, r));
            if (r.repo && !r.skip) {
                var b = el('button', 'mr-plain mr-one');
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
            c.colSpan = document.querySelectorAll('.mr-table th').length;
            e.appendChild(c);
            body.appendChild(e);
        }
    }

    function show(d) {
        if (!d.rows) { return; }
        rows = d.rows;
        fillTypes();
        if (!tab) { tab = rows.some(inTab.catalog) ? 'catalog' : 'all'; }
        $('mrCatalog').hidden = false;
        $('mrUrl').textContent = '';
        $('mrUrl').appendChild(d.updated ? link(d.url, d.url) : el('span', '', d.url));
        if (d.updated) { $('mrUrl').lastChild.target = '_blank'; }
        $('mrDate').textContent = d.updated ? L.generated.replace('%s', d.updated) : L.not_generated;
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
        var changes = [], errors = [], clear = false, i = 0, progress = message('info', ''), text = el('span'), bar = el('div', 'mr-progress');
        progress.appendChild(text);
        progress.appendChild(bar);
        bar.appendChild(el('div'));
        progress.hidden = !list.length;
        function next() {
            if (i >= list.length) { return Promise.resolve(); }
            var r = list[i++];
            bar.firstChild.style.width = Math.round(100 * i / list.length) + '%';
            text.textContent = L.reading.replace('%1', i).replace('%2', list.length).replace('%3', r.title);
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
    $('mrType').onchange = $('mrSearch').oninput = function () { if (tab) { render(); } };
    document.querySelectorAll('.mr-tab').forEach(function (b) {
        b.onclick = function () { if (tab) { tab = b.getAttribute('data-tab'); render(); } };
    });

    // execCommand: la copia moderna richiede https, che in locale spesso manca
    $('mrCopy').onclick = function () {
        var t = el('textarea', 'mr-offscreen');
        t.value = $('mrUrl').textContent;
        document.body.appendChild(t);
        t.select();
        if (document.execCommand('copy')) {
            $('mrCopy').firstElementChild.className = 'fa fa-check';
            $('mrCopy').title = L.copied;
            setTimeout(function () { $('mrCopy').firstElementChild.className = 'fa fa-copy'; $('mrCopy').title = L.copy; }, 1500);
        }
        t.remove();
        $('mrCopy').focus();
    };

    document.querySelectorAll('.mr-sort').forEach(function (b) {
        b.onclick = function () {
            var col = b.parentNode.getAttribute('data-col');
            sort = {col: col, desc: sort.col === col ? !sort.desc : ['date', 'downloads', 'problems'].indexOf(col) >= 0};
            try { localStorage.setItem('myrepo_sort', JSON.stringify(sort)); } catch (e) {}
            if (tab) { render(); }
        };
    });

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
