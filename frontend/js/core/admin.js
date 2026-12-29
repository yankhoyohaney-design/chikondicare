/**
 * Helpers shared by the administration screens (Owner: Sharon).
 */
import { html, toast } from './ui.js';
import { api } from './api.js';

/** One-time login details after creating an account or resetting a password. */
export function rememberTempPassword(username, password) {
    sessionStorage.setItem('cc-temp-password', JSON.stringify({ username, password }));
}
export function tempPasswordBox() {
    const raw = sessionStorage.getItem('cc-temp-password');
    if (!raw) return '';
    sessionStorage.removeItem('cc-temp-password');   // shown once only
    const t = JSON.parse(raw);
    return html`<div class="alert alert-info border-info d-flex gap-3 align-items-center">
        <i class="bi bi-key fs-3"></i>
        <div class="flex-fill"><div class="fw-semibold">Temporary login details — shown once only</div>
            <div>Username <code class="fs-6">${t.username}</code> &middot; Password <code class="fs-6 user-select-all" id="temp-pw">${t.password}</code></div>
            <div class="small">Give these to the staff member privately. They must choose their own password at first login.</div></div>
        <button type="button" class="btn btn-sm btn-outline-info" onclick="navigator.clipboard.writeText(document.getElementById('temp-pw').textContent);this.textContent='Copied'">Copy</button>
    </div>`;
}

export const activeBadge = (on) => (Number(on)
    ? html`<span class="badge text-bg-success">Active</span>` : html`<span class="badge text-bg-secondary">Deactivated</span>`);

export const lockedUntil = (s) => (s.is_locked ? String(s.locked_until).slice(11, 16) : null);

/** Run an admin action button: confirm, call the API, toast, then refresh the screen. */
export function action(el, selector, { confirmText, run, done }) {
    el.querySelectorAll(selector).forEach((b) => b.addEventListener('click', async (e) => {
        e.preventDefault();
        const text = typeof confirmText === 'function' ? confirmText(b) : confirmText;
        if (text && !confirm(text)) return;
        b.disabled = true;
        try { const r = await run(b); if (r?.message) toast('success', r.message); await done(r, b); }
        catch (err) { toast('warning', err.message); b.disabled = false; }
    }));
}

/** Reset someone's password and show the new temporary one. */
export async function resetPassword(staffId) {
    const r = await api.post(`/staff/${staffId}/password-reset`);
    rememberTempPassword(r.username, r.temporary_password);
    toast('success', 'Password reset.');
}
