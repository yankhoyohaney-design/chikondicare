/**
 * Change password (FR-AUTH-004, 005). Forced on first login. Owner: Yankho.
 *   PUT /api/session/password
 */
import { api } from '../core/api.js';
import { html, render, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';

export default async function password(ctx) {
    const forced = ctx.user.must_change_password;
    render(ctx.el, html`
        <div class="row justify-content-center"><div class="col-lg-6 col-xl-5">
            <div class="mb-4"><h1 class="page-title">Change password</h1>
                <p class="page-subtitle">${forced ? 'This is your first login. Choose a new password to continue.' : 'Update the password you use to log in.'}</p></div>
            <div class="card"><div class="card-body p-4"><form id="pw-form" novalidate>
                <div class="mb-3"><label for="current_password" class="form-label required">${forced ? 'Temporary password' : 'Current password'}</label>
                    <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required autofocus></div>
                <div class="mb-3"><label for="password" class="form-label required">New password</label>
                    <input type="password" class="form-control" id="password" name="password" autocomplete="new-password" minlength="8" required>
                    <div class="form-text">At least 8 characters, with upper-case, lower-case and a number.</div></div>
                <div class="mb-4"><label for="password_confirmation" class="form-label required">Confirm new password</label>
                    <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required></div>
                <div class="d-flex gap-2"><button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Save password</button>
                    ${forced ? '' : html`<a href="#/" class="btn btn-outline-secondary">Cancel</a>`}</div>
            </form></div></div>
        </div></div>`);

    const f = ctx.el.querySelector('#pw-form');
    f.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(f);
        await busy(f.querySelector('[type=submit]'), async () => {
            try {
                const r = await api.put('/session/password', formData(f));
                ctx.app.user.must_change_password = false;
                toast('success', r.message);
                ctx.go('/');
            } catch (err) { showError(err, f); }
        });
    });
}
