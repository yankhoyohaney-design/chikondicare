/**
 * Login screen. POST /api/session with the username and password; on success
 * go to the app (index.html). The ECG line behind the card is drawn here.
 */
import { api, setCsrf } from './core/api.js';
import { html, render, alertBox, formData, showFieldErrors, clearFieldErrors } from './core/ui.js';

// ---- Heartbeat trace: one ECG beat (P wave, QRS spike, T wave) repeated across the screen ----
let d = 'M0,110 ';
for (let x = 0; x < 1600; x += 200) {
    d += `L${x},110 L${x + 30},110 Q${x + 40},98 ${x + 50},110 L${x + 62},110 L${x + 68},122 L${x + 76},28 L${x + 84},168 `
       + `L${x + 90},110 L${x + 110},110 Q${x + 128},84 ${x + 146},110 L${x + 200},110 `;
}
document.querySelectorAll('.cc-ecg path').forEach((p) => p.setAttribute('d', d));

// ---- Show / hide password ----
document.getElementById('eye').addEventListener('click', function () {
    const p = document.getElementById('password');
    p.type = p.type === 'password' ? 'text' : 'password';
    this.firstElementChild.classList.toggle('bi-eye');
    this.firstElementChild.classList.toggle('bi-eye-slash');
});

const box = document.getElementById('login-alert');
const params = new URLSearchParams(location.search);
if (params.has('expired')) render(box, alertBox('warning', 'You were logged out after a period of inactivity. Please log in again.'));
if (params.has('bye')) render(box, alertBox('success', 'You have been logged out.'));

// Already logged in? Go straight to the app.
const session = await api.get('/session').catch((err) => { render(box, alertBox('danger', err.message)); return null; });
if (session?.authenticated) location.replace('index.html');
if (session) setCsrf(session.csrf);

document.getElementById('login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target, btn = form.querySelector('[type=submit]');
    const data = formData(form);
    clearFieldErrors(form);
    if (!data.username || !data.password) {
        showFieldErrors(form, Object.fromEntries([['username', 'Enter your username.'], ['password', 'Enter your password.']]
            .filter(([k]) => !data[k]).map(([k, m]) => [k, [m]])));
        return;
    }
    btn.disabled = true;
    try {
        const s = await api.post('/session', data);
        sessionStorage.setItem('cc-flash', JSON.stringify(s.user.must_change_password
            ? { type: 'warning', message: 'For security, you must set a new password before continuing.' }
            : { type: 'success', message: `Welcome back, ${s.user.first_name}.` }));
        const next = params.get('next');
        location.replace('index.html' + (next && next.startsWith('#/') ? next : ''));
    } catch (err) {
        render(box, alertBox('danger', err.message));
        if (err.code === 'csrf') setCsrf((await api.get('/session')).csrf);   // token refreshed; try again
        document.getElementById('password').value = '';
        document.getElementById('password').focus();
        btn.disabled = false;
    }
});
