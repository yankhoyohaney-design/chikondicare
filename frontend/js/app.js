/**
 * ChikondiCare frontend: a single-page app.
 *
 * 1. Ask the backend who is logged in (GET /api/session). Nobody -> login.html.
 * 2. Draw the page shell (header, menu) for that person's role.
 * 3. Show the screen matching the address after the # (e.g. #/patients/12),
 *    loading that screen's module from js/pages/ only when it is first needed.
 *
 * Screens never build URLs to the server themselves: they call api.get/post/...
 */
import { api, setCsrf, handlers } from './core/api.js';
import { NAV } from './core/nav.js';
import { html, render, esc, skeleton, highlight, toast, alertBox } from './core/ui.js';
import { initPalette } from './core/palette.js';

const A = 'admin', R = 'receptionist', H = 'attendant', D = 'doctor';
const ALL = [A, R, H, D];

/**
 * Route table: address -> screen module + export, and which roles may open it.
 * ':id' matches a number and is passed to the screen as ctx.params.id.
 */
const ROUTES = [
    ['/',                        'dashboard',     'default',  ALL],
    ['/password',                'password',      'default',  ALL],

    ['/patients',                'patients',      'list',     [H, R, A]],
    ['/patients/new',            'patients',      'form',     [H, A]],
    ['/patients/:id',            'patients',      'show',     [H, R, A]],
    ['/patients/:id/edit',       'patients',      'form',     [H, A]],

    ['/appointments',            'appointments',  'list',     [R, A, D]],
    ['/appointments/book',       'booking',       'find',     [R]],
    ['/appointments/book/:id',   'booking',       'slots',    [R]],
    ['/appointments/daily',      'appointments',  'daily',    [R, A, D]],
    ['/appointments/:id',        'appointments',  'show',     [R, A, D]],

    ['/checkin',                 'checkin',       'default',  [H]],

    ['/consultations',           'consultations', 'queue',    [D]],
    ['/consultations/:id',       'consultations', 'form',     [D]],
    ['/records',                 'consultations', 'myPatients', [D]],
    ['/records/:id',             'consultations', 'record',   [D, A]],

    ['/payments',                'payments',      'list',     [H, A]],
    ['/payments/pending',        'payments',      'pending',  [H]],
    ['/payments/new/:id',        'payments',      'form',     [H]],
    ['/payments/:id',            'payments',      'show',     [H, A]],

    ['/admin/staff',             'admin-staff',     'list',   [A]],
    ['/admin/staff/new',         'admin-staff',     'form',   [A]],
    ['/admin/staff/:id',         'admin-staff',     'form',   [A]],
    ['/admin/doctors',           'admin-doctors',   'list',   [A]],
    ['/admin/doctors/new',       'admin-doctors',   'form',   [A]],
    ['/admin/doctors/:id',       'admin-doctors',   'form',   [A]],
    ['/admin/medicines',         'admin-medicines', 'list',   [A]],
    ['/admin/medicines/new',     'admin-medicines', 'form',   [A]],
    ['/admin/medicines/:id',     'admin-medicines', 'form',   [A]],
    ['/admin/fees',              'admin-fees',      'default', [A]],
    ['/admin/settings',          'admin-settings',  'default', [A]],
    ['/admin/audit-logs',        'audit-log',       'default', [A]],
].map(([path, module, fn, roles]) => ({
    path, module, fn, roles,
    regex: new RegExp('^' + path.replace(/:(\w+)/g, '(?<$1>\\d+)') + '$'),
}));

export const app = { session: null, user: null, clinic: '' };
let cleanup = null;           // stop function of the screen currently shown (live polling etc.)
let pendingHighlight = null;  // row to light up on the next screen
let firstScreen = true;       // the first screen arrives with the login page's own transition

// ---------------------------------------------------------------------
// Navigation helpers the screens use
// ---------------------------------------------------------------------

/** '#/patients/5?q=x' -> { path: '/patients/5', query: {q: 'x'} } */
function parseHash() {
    const h = location.hash.replace(/^#/, '') || '/';
    const [path, qs] = h.split('?');
    return { path: '/' + path.replace(/^\/+|\/+$/g, ''), query: Object.fromEntries(new URLSearchParams(qs || '')) };
}

export function link(path, query) {
    const qs = new URLSearchParams(Object.entries(query || {}).filter(([, v]) => v !== '' && v != null)).toString();
    return '#' + path + (qs ? '?' + qs : '');
}

/** Go to another screen. `hl` lights up a row there (e.g. the record just saved). */
export function go(path, query, { hl, replace } = {}) {
    pendingHighlight = hl || null;
    const target = link(path, query);
    if (target === location.hash || (target === '#/' && !location.hash)) { show(); return; }
    if (replace) { history.replaceState(null, '', target); show(); } else { location.hash = target; }
}

// ---------------------------------------------------------------------
// Showing a screen
// ---------------------------------------------------------------------
async function show() {
    const main = document.getElementById('main');
    if (cleanup) { try { cleanup(); } catch (e) { /* ignore */ } cleanup = null; }

    const { path, query } = parseHash();
    if (app.user.must_change_password && path !== '/password') { go('/password', null, { replace: true }); return; }

    const route = ROUTES.find((r) => r.regex.test(path));
    markActive(path);
    document.getElementById('sidenav').classList.remove('show');

    if (!route) { render(main, errorView(404, 'That page does not exist.')); return; }
    if (!route.roles.includes(app.user.role)) { render(main, errorView(403, 'You do not have permission to open this page.')); return; }

    const params = Object.fromEntries(Object.entries(path.match(route.regex).groups || {}).map(([k, v]) => [k, Number(v)]));
    const timer = setTimeout(() => render(main, skeleton), 150);   // loading placeholder if it takes a moment
    try {
        const mod = await import(`./pages/${route.module}.js`);
        const el = document.createElement('div');
        el.className = 'cc-page';
        const ctx = { params, query, user: app.user, app, el, go, link, path };
        const stop = await mod[route.fn](ctx);
        clearTimeout(timer);
        // Smooth cross-fade between screens where the browser supports it.
        if (document.startViewTransition && !firstScreen && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            const t = document.startViewTransition(() => main.replaceChildren(el));
            // A transition interrupted by quick clicking is harmless; don't report it as an error.
            [t.ready, t.finished, t.updateCallbackDone].forEach((p) => p.catch(() => {}));
        } else {
            main.replaceChildren(el);
        }
        firstScreen = false;
        if (typeof stop === 'function') cleanup = stop;
        window.scrollTo(0, 0);
        if (pendingHighlight) { highlight(pendingHighlight, el); pendingHighlight = null; }
    } catch (err) {
        clearTimeout(timer);
        if (err.status === 401) return;   // already being sent to the login page
        console.error(err);
        render(main, errorView(err.status || 500, err.message || 'Something went wrong.'));
    }
}

function errorView(status, message) {
    const icon = status === 403 ? 'shield-lock' : status === 404 ? 'signpost-split' : 'exclamation-diamond';
    return html`<div class="cc-error-page text-center py-5">
        <i class="bi bi-${icon} display-4 opacity-50"></i>
        <h1 class="page-title mt-3">${status === 403 ? 'Not allowed' : status === 404 ? 'Not found' : 'Something went wrong'}</h1>
        <p class="text-secondary">${message}</p>
        <a href="#/" class="btn btn-primary"><i class="bi bi-house me-1"></i>Back to the dashboard</a>
    </div>`;
}

// ---------------------------------------------------------------------
// The page shell (header, menu, theme)
// ---------------------------------------------------------------------
function drawShell() {
    const u = app.user;
    const initials = (u.first_name[0] + u.last_name[0]).toUpperCase();

    document.getElementById('user-initials').textContent = initials;
    document.getElementById('user-name').textContent = `${u.first_name} ${u.last_name}`;
    document.getElementById('user-role').textContent = u.role_name;
    document.getElementById('user-username').textContent = u.username;
    document.getElementById('footer-role').textContent = 'Logged in as ' + u.role_name;
    document.getElementById('footer-year').textContent = `© ${new Date().getFullYear()} ${app.clinic}`;
    document.getElementById('nav-date').textContent = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });

    const search = document.getElementById('global-search');
    search.placeholder = u.role === D ? 'Search my patients by name or number' : 'Search patient by name, number or phone';
    document.getElementById('search-form').addEventListener('submit', (e) => {
        e.preventDefault();
        go(u.role === D ? '/records' : '/patients', { q: search.value.trim() });
    });

    const nav = document.getElementById('nav-items');
    render(nav, NAV.filter((i) => i.roles.includes(u.role)).map((i) => i.heading
        ? html`<div class="cc-nav-heading">${i.heading}</div>`
        : html`<a href="#${i.path}" class="cc-nav-link" data-path="${i.path}"><i class="bi bi-${i.icon}"></i>${i.label}</a>`));

    document.getElementById('logout').addEventListener('click', logout);
    setupTheme(u.theme);

    // "/" jumps to the patient search box
    document.addEventListener('keydown', (e) => {
        const t = e.target.tagName;
        if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(t) && !e.target.isContentEditable) {
            e.preventDefault(); search.focus();
        }
    });
}

function markActive(path) {
    let best = null;
    document.querySelectorAll('#nav-items [data-path]').forEach((a) => {
        const p = a.dataset.path;
        if ((p === '/' ? path === '/' : path === p || path.startsWith(p + '/')) && (!best || p.length > best.dataset.path.length)) best = a;
    });
    document.querySelectorAll('#nav-items .cc-nav-link').forEach((a) => {
        a.classList.toggle('active', a === best);
        a === best ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current');
    });
}

function setupTheme(pref) {
    const root = document.documentElement;
    const resolved = (p) => (p === 'system' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : p);
    const apply = (p, save) => {
        root.dataset.themePref = p;
        const t = resolved(p);
        root.dataset.theme = t; root.setAttribute('data-bs-theme', t);
        document.querySelectorAll('[data-theme-choice]').forEach((b) => b.classList.toggle('active', b.dataset.themeChoice === p));
        document.querySelector('#theme-quick i').className = 'bi ' + (t === 'dark' ? 'bi-sun' : 'bi-moon-stars');
        try { localStorage.setItem('cc-theme', p); } catch (e) { /* private mode */ }
        if (save) api.put('/session/theme', { theme: p }).catch(() => {});
    };
    apply(pref || 'system', false);
    matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', () => root.dataset.themePref === 'system' && apply('system', false));
    document.querySelectorAll('[data-theme-choice]').forEach((b) => b.addEventListener('click', (e) => { e.stopPropagation(); apply(b.dataset.themeChoice, true); }));
    document.getElementById('theme-quick').addEventListener('click', () => apply(root.dataset.theme === 'dark' ? 'light' : 'dark', true));
    app.toggleTheme = () => apply(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
}

async function logout() {
    try { await api.del('/session'); } catch (e) { /* already gone */ }
    location.href = 'login.html?bye=1';
}
app.logout = logout;

function toLogin(reason) {
    const next = location.hash && location.hash !== '#/' ? '&next=' + encodeURIComponent(location.hash) : '';
    location.href = 'login.html?' + (reason || 'login=1') + next;
}

// ---------------------------------------------------------------------
// Start
// ---------------------------------------------------------------------
async function start() {
    let s;
    try {
        s = await api.get('/session');
    } catch (err) {
        render(document.getElementById('main'), alertBox('danger', err.message));
        return;
    }
    if (!s.authenticated) { toLogin(); return; }

    app.session = s; app.user = s.user; app.clinic = s.clinic_name;
    setCsrf(s.csrf);
    handlers.unauthenticated = (err) => toLogin(err.code === 'session_timeout' ? 'expired=1' : 'login=1');
    handlers.passwordChange = () => { app.user.must_change_password = true; go('/password', null, { replace: true }); };

    drawShell();
    initPalette(app, go);
    document.body.classList.add('is-ready');

    // A message left by the login page ("Welcome back, Esther.")
    const hello = sessionStorage.getItem('cc-flash');
    if (hello) { sessionStorage.removeItem('cc-flash'); const f = JSON.parse(hello); toast(f.type, f.message); }

    window.addEventListener('hashchange', show);
    show();
}

start();
