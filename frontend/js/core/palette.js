/**
 * Ctrl+K (Cmd+K on Mac) command palette.
 *
 * Type to filter pages and actions for your role; type a name, patient
 * number or phone to search patients as you type (GET /api/search/patients).
 * Arrow keys move, Enter opens, Tab cycles a patient's actions, Esc closes.
 */
import { api } from './api.js';
import { NAV } from './nav.js';

/** Pages from the role's own menu, so nobody is offered a page they cannot open, plus actions. */
function buildCommands(app) {
    var role = app.user.role, out = [];
    NAV.forEach(function (i) {
        if (i.path && i.roles.indexOf(role) !== -1) out.push({ group: 'Go to', label: i.label, icon: i.icon, url: '#' + i.path });
    });
    var actions = {
        receptionist: [['Book an appointment', 'calendar-plus', '#/appointments/book']],
        attendant:    [['Register a new patient', 'person-plus', '#/patients/new'], ['Check in a patient', 'person-check', '#/checkin']],
        doctor:       [['Open my queue', 'clipboard2-pulse', '#/consultations']],
        admin:        [['Create a staff account', 'person-plus', '#/admin/staff/new'], ['Open the waiting-room screen', 'tv', null, 'display']],
    };
    (actions[role] || []).forEach(function (a) {
        out.push(a[2] ? { group: 'Actions', label: a[0], icon: a[1], url: a[2] } : { group: 'Actions', label: a[0], icon: a[1], do: a[3] });
    });
    out.push({ group: 'Actions', label: 'Switch light / dark theme', icon: 'circle-half', do: 'theme' });
    out.push({ group: 'Actions', label: 'Change my password', icon: 'key', url: '#/password' });
    out.push({ group: 'Actions', label: 'Sign out', icon: 'box-arrow-right', do: 'logout' });
    return out;
}

/** A patient search hit with the actions that make sense for the signed-in role. */
function toResult(p, role) {
    var id = p.id, actions;
    if (role === 'doctor') actions = [['Open record', '#/records/' + id], ['Record PDF', api.fileUrl('/records/' + id + '/prescriptions.pdf')]];
    else if (role === 'receptionist') actions = [['Open', '#/patients/' + id], ['Book appointment', '#/appointments/book/' + id]];
    else if (role === 'attendant') actions = [['Open', '#/patients/' + id], ['Check in', '#/checkin?number=' + encodeURIComponent(p.patient_number)], ['Edit', '#/patients/' + id + '/edit']];
    else actions = [['Open', '#/patients/' + id], ['Edit', '#/patients/' + id + '/edit']];
    return {
        name: p.first_name + ' ' + p.last_name,
        meta: p.patient_number + ' · ' + p.gender.charAt(0).toUpperCase() + p.gender.slice(1) + ', ' + p.age + ' yrs' + (p.phone ? ' · ' + p.phone : ''),
        actions: actions.map(function (a) { return { label: a[0], url: a[1] }; }),
    };
}

export function initPalette(app, go) {
    var root = document.getElementById('cc-palette');
    if (!root) return;
    root.querySelector('input').placeholder = app.user.role === 'doctor'
        ? 'Go to a page, run an action, or find one of my patients…'
        : 'Go to a page, run an action, or find a patient…';
    var commands = buildCommands(app);
    var input = root.querySelector('input');
    var list = root.querySelector('.cc-pal-list');
    var items = [], active = 0, patients = [], searchTimer = null, lastQuery = '', lastFocus = null;

    function open() {
        lastFocus = document.activeElement;
        root.hidden = false;
        requestAnimationFrame(function () { root.classList.add('is-open'); });
        input.value = ''; patients = []; lastQuery = '';
        render();
        input.focus();
    }
    function close() {
        root.classList.remove('is-open');
        setTimeout(function () { root.hidden = true; }, 160);
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    // Fuzzy-ish match: every typed word must appear in the label.
    function matches(label, q) {
        label = label.toLowerCase();
        return q.toLowerCase().split(/\s+/).filter(Boolean).every(function (w) { return label.indexOf(w) !== -1; });
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    function render() {
        var q = input.value.trim();
        items = [];
        list.innerHTML = '';

        var groups = {};
        commands.forEach(function (c) {
            if (q && !matches(c.label, q)) return;
            (groups[c.group] = groups[c.group] || []).push(c);
        });

        if (patients.length) {
            list.appendChild(el('div', 'cc-pal-group', 'Patients'));
            patients.forEach(function (p) {
                items.push({ type: 'patient', data: p, action: 0 });
                list.appendChild(row(items.length - 1));
            });
        }
        Object.keys(groups).forEach(function (g) {
            list.appendChild(el('div', 'cc-pal-group', g));
            groups[g].forEach(function (c) {
                items.push({ type: 'command', data: c });
                list.appendChild(row(items.length - 1));
            });
        });

        if (!items.length) {
            list.appendChild(el('div', 'cc-pal-empty', q.length >= 2 && q === lastQuery
                ? 'Nothing found for “' + q + '”.'
                : (q.length >= 2 ? 'Searching…' : 'No matching pages.')));
        }
        active = Math.min(active, Math.max(items.length - 1, 0));
        highlight();
    }

    function row(i) {
        var it = items[i], d = it.data;
        var r = el('div', 'cc-pal-item');
        r.setAttribute('role', 'option');
        r.dataset.index = i;
        if (it.type === 'patient') {
            r.appendChild(el('span', 'cc-pal-avatar', d.name.split(' ').map(function (w) { return w[0]; }).slice(0, 2).join('')));
            var body = el('span', 'cc-pal-body');
            body.appendChild(el('span', 'cc-pal-label', d.name));
            body.appendChild(el('span', 'cc-pal-meta', d.meta));
            r.appendChild(body);
            var acts = el('span', 'cc-pal-actions');
            d.actions.forEach(function (a, k) {
                var b = el('span', 'cc-pal-act' + (k === it.action ? ' is-on' : ''), a.label);
                b.addEventListener('click', function (e) { e.stopPropagation(); goUrl(a.url); });
                acts.appendChild(b);
            });
            r.appendChild(acts);
        } else {
            var ic = el('i', 'bi bi-' + d.icon);
            r.appendChild(ic);
            r.appendChild(el('span', 'cc-pal-label', d.label));
            r.appendChild(el('span', 'cc-pal-hint', d.url ? 'Open' : 'Run'));
        }
        r.addEventListener('mousemove', function () { if (active !== i) { active = i; highlight(); } });
        r.addEventListener('click', function () { active = i; run(); });
        return r;
    }

    function highlight() {
        list.querySelectorAll('.cc-pal-item').forEach(function (n) {
            var on = +n.dataset.index === active;
            n.classList.toggle('is-active', on);
            n.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on) n.scrollIntoView({ block: 'nearest' });
        });
    }

    function goUrl(url) {
        close();
        if (url.charAt(0) === '#') location.hash = url; else window.open(url, '_blank');
    }

    function run() {
        var it = items[active];
        if (!it) return;
        if (it.type === 'patient') { goUrl(it.data.actions[it.action].url); return; }
        var c = it.data;
        if (c.url) { goUrl(c.url); return; }
        close();
        if (c.do === 'theme') app.toggleTheme();
        if (c.do === 'logout') app.logout();
        if (c.do === 'display') api.get('/settings').then(function (s) { window.open('display.html?key=' + s.display_key, '_blank'); });
    }

    function search() {
        var q = input.value.trim();
        clearTimeout(searchTimer);
        if (q.length < 2) { patients = []; lastQuery = ''; render(); return; }
        searchTimer = setTimeout(function () {
            api.get('/search/patients', { q: q })
                .then(function (j) {
                    if (input.value.trim() !== q) return;     // user kept typing; ignore stale answer
                    patients = j.data.map(function (p) { return toResult(p, app.user.role); }); lastQuery = q; active = 0; render();
                })
                .catch(function () { patients = []; lastQuery = q; render(); });
        }, 160);
    }

    input.addEventListener('input', function () { active = 0; render(); search(); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); active = (active + 1) % Math.max(items.length, 1); highlight(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); active = (active - 1 + items.length) % Math.max(items.length, 1); highlight(); }
        else if (e.key === 'Enter') { e.preventDefault(); run(); }
        else if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'Tab' && items[active] && items[active].type === 'patient') {
            e.preventDefault();
            var it = items[active], n = it.data.actions.length;
            it.action = (it.action + (e.shiftKey ? n - 1 : 1)) % n;
            var node = list.querySelector('[data-index="' + active + '"]');
            node.querySelectorAll('.cc-pal-act').forEach(function (b, k) { b.classList.toggle('is-on', k === it.action); });
        }
    });
    root.addEventListener('mousedown', function (e) { if (e.target === root) close(); });

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            root.hidden ? open() : close();
        }
    });
    document.querySelectorAll('[data-palette-open]').forEach(function (b) {
        b.addEventListener('click', function (e) { e.preventDefault(); open(); });
    });
}
