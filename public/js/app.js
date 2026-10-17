const toggle = document.querySelector('[data-nav-toggle]');
const closeTargets = document.querySelectorAll('[data-nav-close]');

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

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

const sessionDialog = document.querySelector('[data-session-dialog]');
const sessionDialogTitle = document.querySelector('[data-session-dialog-title]');
const sessionDialogMessage = document.querySelector('[data-session-dialog-message]');
const sessionLogout = sessionDialog?.querySelector('[data-session-logout]');
const sessionCancel = sessionDialog?.querySelector('[data-session-cancel]');
const sessionContinue = sessionDialog?.querySelector('[data-session-continue]');
const sessionRetry = sessionDialog?.querySelector('[data-session-retry]');
const authenticatedPage = document.body.hasAttribute('data-authenticated-page');
let warningTimer;
let sessionValidationInProgress = false;
let sessionValidationBlocked = false;

function getSessionFlag(key) {
    try {
        return sessionStorage.getItem(key);
    } catch {
        return null;
    }
}

function setSessionFlag(key, value) {
    try {
        sessionStorage.setItem(key, value);
    } catch {
        // History state is only a prompt hint; server checks remain authoritative.
    }
}

function removeSessionFlag(key) {
    try {
        sessionStorage.removeItem(key);
    } catch {
        // Authentication is always checked by the server.
    }
}

async function checkCurrentSession() {
    const response = await fetch(document.body.dataset.sessionStatusUrl, {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    let result;
    try {
        result = await response.json();
    } catch {
        return { state: 'unknown' };
    }

    if (response.ok && result?.authenticated === true) return { state: 'authenticated' };
    if (response.status === 401 && result?.authenticated === false) {
        return { state: 'unauthenticated', timedOut: result.timed_out === true };
    }

    return { state: 'unknown' };
}

function showSessionDialog(mode) {
    if (!sessionDialog) return;

    const isTimeoutWarning = mode === 'timeout-warning';
    const isVerifying = mode === 'verifying';
    const isVerificationError = mode === 'verification-error';
    sessionDialogTitle.textContent = isVerifying
        ? 'Checking your session…'
        : isVerificationError
            ? 'Session check unavailable'
            : isTimeoutWarning
                ? 'Your session is expiring soon.'
                : 'You are currently logged in.';
    sessionDialogMessage.textContent = isVerifying
        ? 'Please wait while Unity SACCO confirms your sign-in.'
        : isVerificationError
            ? 'Unity SACCO could not verify your session. Retry before continuing.'
            : isTimeoutWarning
                ? 'Your session will expire soon due to inactivity. Continue working to keep it active.'
                : 'You are still logged in to Unity SACCO. Do you want to log out?';
    sessionLogout.hidden = isTimeoutWarning;
    sessionCancel.hidden = isTimeoutWarning || isVerifying || isVerificationError;
    sessionContinue.hidden = !isTimeoutWarning;
    sessionRetry.hidden = !isVerificationError;

    if (!sessionDialog.open) sessionDialog.showModal();

    if (isTimeoutWarning) sessionContinue.focus();
    else if (isVerificationError) sessionRetry.focus();
    else if (!isVerifying) sessionLogout.querySelector('button').focus();
}

function armSessionWarning() {
    if (!authenticatedPage || !sessionDialog) return;

    window.clearTimeout(warningTimer);

    const lifetimeSeconds = Number(document.body.dataset.sessionLifetime || 30) * 60;
    const lastActivity = Number(document.body.dataset.sessionLastActivity || Math.floor(Date.now() / 1000));
    const warningLeadSeconds = Math.min(120, Math.max(30, Math.floor(lifetimeSeconds / 5)));
    const warningDelay = Math.max(0, (lastActivity + lifetimeSeconds - warningLeadSeconds) * 1000 - Date.now());

    warningTimer = window.setTimeout(() => showSessionDialog('timeout-warning'), warningDelay);
}

if (sessionDialog) {
    sessionCancel?.addEventListener('click', () => sessionDialog.close());
    sessionDialog.addEventListener('cancel', (event) => {
        if (sessionValidationBlocked) event.preventDefault();
    });

    sessionContinue?.addEventListener('click', async () => {
        sessionContinue.disabled = true;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            const response = await fetch(document.body.dataset.sessionKeepAliveUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });

            const result = await response.json().catch(() => null);

            if (response.status === 401) {
                window.location.assign(document.body.dataset.loginUrl);
                return;
            }

            if (!response.ok || result?.ok !== true) {
                sessionDialogMessage.textContent = 'Unity SACCO could not extend your session. Retry or check your connection.';
                return;
            }

            document.body.dataset.sessionLastActivity = String(Math.floor(Date.now() / 1000));
            sessionDialog.close();
            armSessionWarning();
        } catch {
            sessionDialogMessage.textContent = 'The session could not be extended. Check your connection and try again.';
        } finally {
            sessionContinue.disabled = false;
        }
    });

    sessionRetry?.addEventListener('click', () => verifyRestoredAuthenticatedPage());
}

async function verifyRestoredAuthenticatedPage() {
    if (!sessionDialog || sessionValidationInProgress) return;

    sessionValidationInProgress = true;
    sessionValidationBlocked = true;
    showSessionDialog('verifying');

    try {
        const result = await checkCurrentSession();

        if (result.state === 'authenticated') {
            sessionValidationBlocked = false;
            sessionDialog.close();
            armSessionWarning();

            if (getSessionFlag('unitySaccoBackPrompt') === '1') {
                removeSessionFlag('unitySaccoBackPrompt');
                showSessionDialog('back-navigation');
            }

            return;
        }

        if (result.state === 'unauthenticated') {
            removeSessionFlag('unitySaccoAuthenticated');
            removeSessionFlag('unitySaccoBackPrompt');
            const loginUrl = new URL(document.body.dataset.loginUrl, location.href);
            if (!result.timedOut) loginUrl.searchParams.set('session', 'ended');
            location.replace(loginUrl.toString());
            return;
        }

        showSessionDialog('verification-error');
    } catch {
        showSessionDialog('verification-error');
    } finally {
        sessionValidationInProgress = false;
    }
}

if (authenticatedPage) {
    setSessionFlag('unitySaccoAuthenticated', '1');
    history.replaceState({ ...history.state, unitySaccoAuthenticated: true }, '', location.href);
    armSessionWarning();

    window.addEventListener('pageshow', (event) => {
        const returningFromLogin = getSessionFlag('unitySaccoBackPrompt') === '1';
        if (event.persisted || returningFromLogin) verifyRestoredAuthenticatedPage();
    });
}

if (document.body.hasAttribute('data-login-page')) {
    const loginCheckError = document.querySelector('[data-session-check-error]');
    const loginCheckMessage = document.querySelector('[data-session-check-message]');
    const loginCheckRetry = document.querySelector('[data-session-check-retry]');
    let loginCheckInProgress = false;

    history.replaceState({ ...history.state, unitySaccoAuthenticated: false }, '', location.href);

    if (document.body.dataset.clearAuthMarker === 'true') {
        removeSessionFlag('unitySaccoAuthenticated');
        removeSessionFlag('unitySaccoBackPrompt');
    }

    async function validateBeforeReturning() {
        if (loginCheckInProgress) return;

        loginCheckInProgress = true;
        loginCheckRetry.disabled = true;
        loginCheckError.hidden = false;
        loginCheckMessage.textContent = 'Checking your current sign-in with Unity SACCO…';

        try {
            const result = await checkCurrentSession();

            if (result.state === 'authenticated') {
                loginCheckError.hidden = true;
                setSessionFlag('unitySaccoBackPrompt', '1');
                history.forward();
                return;
            }

            if (result.state === 'unauthenticated') {
                removeSessionFlag('unitySaccoAuthenticated');
                removeSessionFlag('unitySaccoBackPrompt');
                loginCheckMessage.textContent = result.timedOut
                    ? 'Your session has timed out. Please log in again.'
                    : 'Your sign-in is no longer active. Please log in again.';
                return;
            }

            loginCheckMessage.textContent = 'Unity SACCO could not verify your session. Check your connection and retry.';
        } catch {
            loginCheckMessage.textContent = 'Unity SACCO could not verify your session. Check your connection and retry.';
        } finally {
            loginCheckInProgress = false;
            loginCheckRetry.disabled = false;
        }
    }

    loginCheckRetry.addEventListener('click', validateBeforeReturning);

    window.addEventListener('pageshow', (event) => {
        const navigationType = performance.getEntriesByType('navigation')[0]?.type;
        const returnedByBack = event.persisted || navigationType === 'back_forward';

        if (returnedByBack && getSessionFlag('unitySaccoAuthenticated') === '1') {
            validateBeforeReturning();
        }
    });
}
