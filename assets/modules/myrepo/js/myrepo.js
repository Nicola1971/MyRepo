(function () {
    'use strict';
    var boot = JSON.parse(document.body.getAttribute('data-boot'));
    var L = boot.lang, rows = [], shown = [], busy = false, tab = '';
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
    var types = ['snippet', 'chunk', 'plugin', 'module', 'template', 'tv', 'theme', 'bundle', 'other'];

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

    var icons = {snippet: 'code', chunk: 'th-large', plugin: 'plug', module: 'cube', template: 'columns', tv: 'list-alt', theme: 'paint-brush', bundle: 'archive'};

    function typeOf(r) {
        var t = r.type.toLowerCase().replace(/s$/, '');
        t = t === 'package' ? 'bundle' : (t === 'manager theme' ? 'theme' : t);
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
        shown = [];
        sorted().forEach(function (r) {
            if (!inTab[tab](r) || !ofType(r) || (q && (r.title + ' ' + r.repo + ' ' + r.type + ' ' + r.category).toLowerCase().indexOf(q) < 0)) { return; }
            shown.push(r);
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
        exportState();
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
    function copy(text) {
        var t = el('textarea', 'mr-offscreen');
        t.value = text;
        document.body.appendChild(t);
        t.select();
        var ok = document.execCommand('copy');
        t.remove();
        return ok;
    }

    // esportazione: gli extras mostrati in tabella, con lo stesso ordine; colonne e formato ricordati nel browser
    var exportBoxes = [].slice.call(document.querySelectorAll('.mr-cols input'));
    var exportSaved = {cols: ['title', 'type', 'category', 'version', 'date', 'description', 'repo'], format: 'excel'};
    try { exportSaved = Object.assign(exportSaved, JSON.parse(localStorage.getItem('myrepo_export'))); } catch (e) {}
    exportBoxes.forEach(function (b) { b.checked = exportSaved.cols.indexOf(b.value) >= 0; });
    $('mrFormat').value = exportSaved.format;
    if (!$('mrFormat').value) { $('mrFormat').value = 'excel'; }

    function exportCols() {
        return exportBoxes.filter(function (b) { return b.checked; });
    }

    function exportState() {
        $('mrExportCount').textContent = L.n_export.replace('%d', shown.length);
        $('mrSave').disabled = $('mrCopyText').disabled = !shown.length || !exportCols().length;
        $('mrCopyText').hidden = $('mrFormat').value === 'pdf';
    }

    // cella: [testo, indirizzo del link]
    function exportCell(r, col) {
        switch (col) {
            case 'title': return [r.title, r.url];
            case 'type': return [typeOf(r) === 'other' ? r.type : typeOf(r), ''];
            case 'repo': return [r.repo, r.repo ? 'https://github.com/' + r.repo : ''];
            case 'url': return [r.url, r.url];
            case 'file': return [r.file ? r.file.split('/').pop() : '', r.file];
            case 'file_url': return [r.file, r.file];
            case 'problems': return [r.problems.concat(r.filter || []).join('; '), ''];
            default: return [String(r[col] === undefined ? '' : r[col]).replace(/\s+/g, ' ').trim(), ''];
        }
    }

    function exportText(format, whole) {
        var cols = exportCols(), head = cols.map(function (b) { return b.parentNode.textContent.trim(); });
        var data = shown.map(function (r) { return cols.map(function (b) { return exportCell(r, b.value); }); });
        if (format === 'csv' || format === 'excel') {
            var quote = function (t) {
                // una formula deve restare testo nel foglio di calcolo
                return '"' + (/^[=+@-]/.test(t) && isNaN(t) ? "'" + t : t).replace(/"/g, '""') + '"';
            };
            return [head.map(quote)].concat(data.map(function (row) {
                return row.map(function (c, i) { return quote(cols[i].value === 'repo' ? c[1] : c[0]); });
            })).map(function (row) { return row.join(format === 'csv' ? ',' : ';'); }).join('\r\n') + '\r\n';
        }
        if (format === 'md') {
            var plain = function (t) { return t.replace(/[\\|\[\]]/g, '\\$&').replace(/</g, '&lt;'); };
            return [head.map(plain), head.map(function () { return '---'; })].concat(data.map(function (row) {
                return row.map(function (c) { return c[1] ? '[' + plain(c[0]) + '](' + c[1].replace(/[()\s|]/g, encodeURIComponent).replace(/\(/g, '%28').replace(/\)/g, '%29') + ')' : plain(c[0]); });
            })).map(function (row) { return '| ' + row.join(' | ') + ' |'; }).join('\n') + '\n';
        }
        var safe = function (t) {
            t = t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            return t.replace(/\[(?=[\[!*+(~])/g, '&#91;').replace(/\{(?=\{)/g, '&#123;'); // tag di Evo: restano testo
        };
        var html = '<div class="table-responsive">\n<table class="table table-striped">\n<thead>\n<tr>' + head.map(function (t) { return '<th>' + safe(t) + '</th>'; }).join('')
            + '</tr>\n</thead>\n<tbody>\n' + data.map(function (row) {
                return '<tr>' + row.map(function (c) { return '<td>' + (c[1] ? '<a href="' + safe(c[1]) + '">' + safe(c[0]) + '</a>' : safe(c[0])) + '</td>'; }).join('') + '</tr>\n';
            }).join('') + '</tbody>\n</table>\n</div>\n';
        return whole ? '<!DOCTYPE html>\n<html>\n<head>\n<meta charset="UTF-8">\n<title>' + safe(L.export_title) + '</title>\n</head>\n<body>\n' + html + '</body>\n</html>\n' : html;
    }

    function saveFile(blob, ext) {
        var a = el('a'), d = new Date(), two = function (n) { return (n < 10 ? '0' : '') + n; };
        a.href = URL.createObjectURL(blob);
        a.download = 'extras_' + d.getFullYear() + '-' + two(d.getMonth() + 1) + '-' + two(d.getDate()) + '.' + ext;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000);
    }

    // che cosa contiene l'elenco: scheda, tipo e ricerca attivi
    function exportAbout() {
        var t = document.querySelector('.mr-tab[aria-pressed="true"]').cloneNode(true), s = $('mrType'), q = $('mrSearch').value.trim();
        t.querySelector('.mr-count').remove();
        return [t.textContent.trim(), s.value ? s.options[s.selectedIndex].text : '', q ? '"' + q + '"' : '', L.n_export.replace('%d', shown.length)].filter(Boolean).join(' · ');
    }

    function savePdf() {
        var cols = exportCols(), data = {
            about: exportAbout(),
            head: cols.map(function (b) { return b.parentNode.textContent.trim(); }),
            rows: shown.map(function (r) { return cols.map(function (b) { return exportCell(r, b.value); }); })
        };
        var f = new FormData();
        Object.keys(boot.post).forEach(function (k) { f.append(k, boot.post[k]); });
        f.append('action', 'pdf');
        f.append('data', btoa(unescape(encodeURIComponent(JSON.stringify(data)))));
        $('mrSave').disabled = true;
        fetch(boot.url, {method: 'POST', body: f, credentials: 'same-origin'}).then(function (r) {
            if ((r.headers.get('Content-Type') || '').indexOf('application/pdf') === 0) { return r.blob(); }
            return r.text().then(function (t) {
                var e = L.err_answer;
                try { e = JSON.parse(t).error || e; } catch (x) {}
                throw new Error(e);
            });
        }).then(function (b) { saveFile(b, 'pdf'); }).catch(fail).then(exportState);
    }

    $('mrExport').onclick = function () {
        var open = $('mrExportBox').hidden;
        $('mrExportBox').hidden = !open;
        $('mrExport').setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    $('mrExportBox').addEventListener('change', function () {
        exportState();
        try { localStorage.setItem('myrepo_export', JSON.stringify({cols: exportCols().map(function (b) { return b.value; }), format: $('mrFormat').value})); } catch (e) {}
    });
    $('mrSave').onclick = function () {
        var format = $('mrFormat').value;
        if (format === 'pdf') { savePdf(); return; }
        // Excel riconosce UTF-8 solo con il BOM
        var type = {csv: 'text/csv', excel: 'text/csv', md: 'text/markdown', html: 'text/html'}[format];
        saveFile(new Blob([(format === 'excel' ? '\ufeff' : '') + exportText(format, true)], {type: type + ';charset=utf-8'}), format === 'excel' ? 'csv' : format);
    };
    $('mrCopyText').onclick = function () {
        if (copy(exportText($('mrFormat').value, false))) {
            var s = $('mrCopyText').querySelector('span');
            s.textContent = L.copied;
            setTimeout(function () { s.textContent = L.copy_text; }, 1500);
        }
        $('mrCopyText').focus();
    };

    $('mrCopy').onclick = function () {
        if (copy($('mrUrl').textContent)) {
            $('mrCopy').firstElementChild.className = 'fa fa-check';
            $('mrCopy').title = L.copied;
            setTimeout(function () { $('mrCopy').firstElementChild.className = 'fa fa-copy'; $('mrCopy').title = L.copy; }, 1500);
        }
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
