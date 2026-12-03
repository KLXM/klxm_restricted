/* KLXM Restricted – Rechte-Matrix als Baum: auf-/zuklappen, Live-Suche (Name oder ID), „Nur eigene Regeln“.
   Zeilen: tr.kx-tree-row[data-node][data-parent][data-depth][data-search][data-has-children][data-own] */
(function () {
    'use strict';

    function init(table) {
        var toolbar = document.querySelector('[data-kx-tree-for="' + table.id + '"]');
        var rows = Array.prototype.slice.call(table.querySelectorAll('tr.kx-tree-row'));
        var byNode = {};
        var children = {};
        rows.forEach(function (row) {
            byNode[row.dataset.node] = row;
            (children[row.dataset.parent || ''] = children[row.dataset.parent || ''] || []).push(row);
        });
        var expanded = {};
        var search = toolbar ? toolbar.querySelector('.kx-tree-search') : null;
        var ownOnly = toolbar ? toolbar.querySelector('[data-kx-tree="own"]') : null;
        var count = toolbar ? toolbar.querySelector('.kx-tree-count') : null;

        function ancestors(row) {
            var list = [];
            var parent = row.dataset.parent;
            while (parent && byNode[parent]) {
                list.push(byNode[parent]);
                parent = byNode[parent].dataset.parent;
            }
            return list;
        }

        function setToggle(row, open) {
            var btn = row.querySelector('.kx-tree-toggle');
            if (!btn) return;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var name = row.querySelector('.kx-tree-name');
            btn.setAttribute('aria-label', 'Unterpunkte von ' + (name ? name.textContent : '') + (open ? ' ausblenden' : ' anzeigen'));
        }

        // Baumansicht: sichtbar, wenn alle Vorfahren aufgeklappt sind
        function renderTree() {
            rows.forEach(function (row) {
                var visible = ancestors(row).every(function (a) { return expanded[a.dataset.node]; });
                row.hidden = !visible;
                row.classList.remove('kx-match');
                setToggle(row, !!expanded[row.dataset.node]);
                unmark(row);
            });
            if (count) count.textContent = '';
        }

        function unmark(row) {
            var name = row.querySelector('.kx-tree-name');
            if (name && name.dataset.text !== undefined) {
                name.textContent = name.dataset.text;
            }
        }

        function mark(row, query) {
            var name = row.querySelector('.kx-tree-name');
            if (!name) return;
            if (name.dataset.text === undefined) name.dataset.text = name.textContent;
            var text = name.dataset.text;
            var i = text.toLowerCase().indexOf(query);
            if (i < 0) { name.textContent = text; return; }
            name.textContent = '';
            name.appendChild(document.createTextNode(text.slice(0, i)));
            var m = document.createElement('mark');
            m.textContent = text.slice(i, i + query.length);
            name.appendChild(m);
            name.appendChild(document.createTextNode(text.slice(i + query.length)));
        }

        // Suche oder Filter: Treffer und ihre Vorfahren zeigen
        function renderFilter() {
            var query = search ? search.value.trim().toLowerCase() : '';
            var onlyOwn = ownOnly && ownOnly.checked;
            if (!query && !onlyOwn) {
                renderTree();
                return;
            }
            var show = {};
            var hits = 0;
            rows.forEach(function (row) {
                var match = (!query || row.dataset.search.indexOf(query) !== -1) && (!onlyOwn || row.dataset.own === '1');
                row.classList.toggle('kx-match', match && !!query);
                if (match) {
                    hits++;
                    show[row.dataset.node] = true;
                    ancestors(row).forEach(function (a) { show[a.dataset.node] = true; });
                }
                if (query) mark(row, query); else unmark(row);
            });
            rows.forEach(function (row) {
                row.hidden = !show[row.dataset.node];
                setToggle(row, !!show[row.dataset.node] && (children[row.dataset.node] || []).some(function (c) { return show[c.dataset.node]; }));
            });
            if (count) count.textContent = hits === 1 ? '1 Treffer' : hits + ' Treffer';
        }

        table.addEventListener('click', function (event) {
            var btn = event.target.closest('.kx-tree-toggle');
            if (!btn) return;
            var row = btn.closest('tr');
            var node = row.dataset.node;
            if ((search && search.value.trim()) || (ownOnly && ownOnly.checked)) {
                // im Filter: Knopf blendet die Kinder dieses Knotens ein, Filter bleibt
                (children[node] || []).forEach(function (c) { c.hidden = btn.getAttribute('aria-expanded') === 'true'; });
                setToggle(row, btn.getAttribute('aria-expanded') !== 'true');
                return;
            }
            expanded[node] = !expanded[node];
            renderTree();
        });

        if (toolbar) {
            var timer;
            if (search) {
                search.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(renderFilter, 200);
                });
                search.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') { search.value = ''; renderFilter(); }
                });
            }
            if (ownOnly) ownOnly.addEventListener('change', renderFilter);
            toolbar.addEventListener('click', function (event) {
                var action = event.target.closest('[data-kx-tree]');
                if (!action || action.tagName === 'INPUT') return;
                if (search) search.value = '';
                if (ownOnly) ownOnly.checked = false;
                rows.forEach(function (row) {
                    if (row.dataset.hasChildren) expanded[row.dataset.node] = action.dataset.kxTree === 'expand';
                });
                renderTree();
            });
        }

        // Start: oberste Ebene, dazu der Weg zu allen eigenen Regeln
        rows.forEach(function (row) {
            if (row.dataset.own === '1') {
                ancestors(row).forEach(function (a) { expanded[a.dataset.node] = true; });
            }
        });
        renderTree();
    }

    function boot() {
        document.querySelectorAll('table.kx-tree-table').forEach(init);
    }
    if (document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);
    document.addEventListener('rex:ready', boot);
})();
