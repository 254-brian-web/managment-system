import './bootstrap';
const toggle = document.querySelector('[data-nav-toggle]');
const closeTargets = document.querySelectorAll('[data-nav-close]');

function closeNavigation() {
    document.body.classList.remove('nav-open');
    toggle?.setAttribute('aria-expanded', 'false');
}

toggle?.addEventListener('click', () => {
    const isOpen = document.body.classList.toggle('nav-open');
    toggle.setAttribute('aria-expanded', String(isOpen));
});

closeTargets.forEach((target) => target.addEventListener('click', closeNavigation));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeNavigation();
});

document.querySelector('[data-print-card]')?.addEventListener('click', () => window.print());
document.querySelector('[data-print-reports]')?.addEventListener('click', () => window.print());

document.querySelectorAll('form[data-report-filter]').forEach((form) => {
    form.addEventListener('submit', () => {
        const button = form.querySelector('[type="submit"]');
        const loading = form.querySelector('[data-report-loading]');
        if (button) button.disabled = true;
        if (loading) loading.hidden = false;
        form.setAttribute('aria-busy', 'true');
    });
});

const passwordField = document.querySelector('[data-password-strength]');
const strengthLabel = document.querySelector('[data-strength-label]');
const strengthMeter = document.querySelector('[data-strength-meter]');

passwordField?.addEventListener('input', () => {
    const value = passwordField.value;
    const checks = [value.length >= 10, /[a-z]/.test(value) && /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value)];
    const score = value.length === 0 ? 0 : checks.filter(Boolean).length;
    const labels = ['Not entered', 'Weak', 'Fair', 'Good', 'Strong'];
    const level = Math.max(0, Math.min(4, score));

    if (strengthLabel) strengthLabel.textContent = labels[level];
    if (strengthMeter) {
        strengthMeter.dataset.level = String(level);
    }
});
