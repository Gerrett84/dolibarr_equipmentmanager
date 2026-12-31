/* Equipment Manager: "back to where I came from" on the pages of documents, equipment and
 * third parties. Remembers the places visited in this browser tab; the tabs of one document
 * count as one place, a click in the menu starts over. */
(function () {
    'use strict';
    if (window.self !== window.top) return; // report frame on the service order card
    var script = document.currentScript, KEY = 'eqmPlaces';

    var rules = [
        [/\/fichinter\/(card|contact|note|document|agenda|info)\.php$/, 'fichinter', 'id'],
        [/\/equipmentmanager\/intervention_equipment(_details)?\.php$/, 'fichinter', 'id'],
        [/\/comm\/propal\/(card|contact|note|document|agenda|info)\.php$/, 'propal', 'id'],
        [/\/equipmentmanager\/propal_equipment\.php$/, 'propal', 'id'],
        [/\/commande\/(card|contact|note|document|agenda|info)\.php$/, 'commande', 'id'],
        [/\/equipmentmanager\/commande_equipment\.php$/, 'commande', 'id'],
        [/\/equipmentmanager\/equipment_(view|edit)\.php$/, 'equipment', 'id'],
        [/\/kabelplan\/tab\.php$/, 'equipment', 'id'],
        [/\/societe\/card\.php$/, 'societe', 'socid'],
        [/\/contact\/card\.php$/, 'contact', 'id'],
        [/\/resource\/element_resource\.php$/, null, 'element_id']
    ];

    function read() {
        try { return JSON.parse(sessionStorage.getItem(KEY)) || []; } catch (e) { return []; }
    }
    function write(list) {
        try { sessionStorage.setItem(KEY, JSON.stringify(list.slice(-10))); } catch (e) { /* private mode */ }
    }

    function place() {
        var path = location.pathname, query = new URLSearchParams(location.search), type = null, id = null;
        // Forms for new records are a step, not a place to come back to
        var transient = query.get('action') === 'create' || (/equipment_edit\.php$/.test(path) && !query.get('id'));
        rules.forEach(function (rule) {
            if (type === null && rule[0].test(path)) {
                type = rule[1] || query.get('element');
                id = query.get(rule[2]);
            }
        });
        ['token', 'action', 'confirm'].forEach(function (name) { query.delete(name); });
        var search = query.toString();
        return {
            key: type && id ? type + ':' + id : path,
            type: type && id ? type : '',
            url: path + (search ? '?' + search : ''),
            transient: transient
        };
    }

    function label(here) {
        var names = JSON.parse(script.dataset.names), ref = '';
        if (here.type === 'equipment') {
            var found = (document.querySelector('#id-right') || document.body).textContent.match(/\bA\d{5,}\b/);
            ref = found ? found[0] : '';
        } else if (here.type) {
            var el = document.querySelector('.refid');
            ref = el && el.firstChild ? el.firstChild.textContent.trim() : '';
        }
        if (here.type) return ((names[here.type] || '') + (ref ? ' ' + ref : '')).trim();
        var page = location.pathname.split('/').pop().replace('.php', '');
        if (names[page] && /\/equipmentmanager\//.test(location.pathname)) return names[page];
        var title = document.querySelector('#id-right .titre');
        var text = title ? title.textContent.replace(/\s*\(\d+\)\s*$/, '').trim() : '';
        return text || document.title.replace(/\s+-\s+[^-]*$/, '').trim() || names.list;
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('#id-top a, #id-left a, .side-nav-vert a')) sessionStorage.removeItem(KEY);
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        var area = document.querySelector('#id-right .fiche');
        if (!area) return;
        var here = place(), list = read(), back;
        if (here.transient) {
            back = list[list.length - 1];
        } else {
            var last = list[list.length - 1], before = list[list.length - 2];
            var entry = { key: here.key, url: here.url, label: label(here) };
            if (last && last.key === here.key) {
                list[list.length - 1] = entry;
            } else if (before && before.key === here.key) { // went back
                list.pop();
                list[list.length - 1] = entry;
            } else {
                list.push(entry);
            }
            write(list);
            // Also on our own lists (service orders, maintenance ...), not only on single records
            back = here.type || /\/equipmentmanager\//.test(location.pathname) ? list[list.length - 2] : null;
        }
        if (!back || document.querySelector('[data-eqm-back]')) return;
        var box = document.createElement('div'), link = document.createElement('a');
        box.style.margin = '0 0 8px';
        link.href = back.url;
        link.className = 'eqm-backlink';
        var icon = document.createElement('span');
        icon.className = 'fa fa-arrow-left paddingright';
        link.appendChild(icon);
        link.appendChild(document.createTextNode(script.dataset.back + ' ' + back.label));
        box.appendChild(link);
        area.insertBefore(box, area.firstChild);
    });
})();
