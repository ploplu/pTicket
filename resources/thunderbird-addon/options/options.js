'use strict';

const t = (key, subs) => browser.i18n.getMessage(key, subs);
const $ = (id) => document.getElementById(id);
const status = (text, kind) => HelpdeskUi.message($('status'), text, kind);

// Sign-in waiting for its second-factor code.
let pendingToken = null;

// Microsoft sign-in in progress in the browser: {token, timer, until}.
let microsoft = null;

/** Shows one of: signed-in, login-form, mfa-form, microsoft-wait. */
function show(id) {
  for (const part of ['signed-in', 'login-form', 'mfa-form', 'microsoft-wait']) {
    $(part).hidden = part !== id;
  }
  // The key belongs to one helpdesk: the address is fixed while signed in.
  $('server').readOnly = id !== 'login-form';
  if (id === 'login-form') {
    offerMicrosoft();
  }
}

/**
 * Shows "Sign in with Microsoft" when the helpdesk offers it. Before the
 * server may be contacted (first sign-in), it is shown anyway: the click asks
 * for access, and the server says so if it is not enabled.
 */
async function offerMicrosoft() {
  const s = await Helpdesk.settings();
  let origin = '';
  try {
    origin = new URL(s.server).origin;
  } catch (e) {
    $('microsoft').hidden = true;
    return;
  }
  if (!(await browser.permissions.contains({ origins: [origin + '/*'] }))) {
    $('microsoft').hidden = false;
    return;
  }
  try {
    $('microsoft').hidden = !(await Helpdesk.loginOptions()).microsoft;
  } catch (e) {
    // Older helpdesk without this call, or unreachable.
    $('microsoft').hidden = true;
  }
}

function stopMicrosoft() {
  if (microsoft) {
    clearTimeout(microsoft.timer);
    microsoft = null;
  }
}

async function pollMicrosoft() {
  if (!microsoft) return;
  if (Date.now() > microsoft.until) {
    stopMicrosoft();
    show('login-form');
    status(t('microsoftExpired'), 'error');
    return;
  }
  try {
    const res = await Helpdesk.microsoftPoll(microsoft.token);
    if (!microsoft) return; // cancelled meanwhile
    if (res.status === 'signed_in') {
      stopMicrosoft();
      await showAccount();
      return;
    }
  } catch (err) {
    // The server's answer (refused, expired) ends the sign-in; a network hiccup does not.
    if (err.status) {
      stopMicrosoft();
      show('login-form');
      status(err.message, 'error');
      return;
    }
  }
  if (microsoft) {
    microsoft.timer = setTimeout(pollMicrosoft, 2000);
  }
}

/** Checks the stored key and shows who is signed in. */
async function showAccount() {
  status(t('testing'));
  try {
    const me = await Helpdesk.request('/me');
    const scopes = me.data.key.scopes || [];
    $('who').textContent = t('signedInAs', [me.data.user.name, me.data.user.email, String(me.data.queues.length)]);
    show('signed-in');
    status(scopes.includes('tickets:write') ? '' : t('readOnlyKey'), 'error');
  } catch (e) {
    if (e.status === 401) {
      await browser.storage.local.remove('apiKey');
      show('login-form');
    } else {
      // Unreachable for now: keep the sign-in, it may work again later.
      show('signed-in');
      $('who').textContent = '';
    }
    status(e.message, 'error');
  }
}

async function init() {
  Helpdesk.localize();
  const s = await Helpdesk.settings();
  $('server').value = s.server;
  $('openIn').value = s.openIn;

  if (s.apiKey) {
    await showAccount();
  } else {
    show('login-form');
  }
}

$('openIn').addEventListener('change', () => browser.storage.local.set({ openIn: $('openIn').value }));

$('login-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const button = e.submitter || e.currentTarget.querySelector('button[type=submit]');
  button.disabled = true;
  try {
    // First, straight from the click: Thunderbird asks the user to allow access to the server.
    const origin = await Helpdesk.allowServer($('server').value);
    await browser.storage.local.set({ server: origin });
    $('server').value = origin;

    status(t('signingIn'));
    const res = await Helpdesk.signIn($('email').value.trim(), $('password').value);
    $('password').value = '';

    if (res.status === 'mfa') {
      pendingToken = res.token;
      $('mfa-hint').textContent = t(res.method === 'email' ? 'mfaEmail' : 'mfaTotp');
      $('resend').hidden = res.method !== 'email';
      $('code').value = '';
      show('mfa-form');
      status('');
      $('code').focus();
    } else {
      await showAccount();
    }
  } catch (err) {
    status(err.message, 'error');
  } finally {
    button.disabled = false;
  }
});

$('mfa-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const button = e.submitter || e.currentTarget.querySelector('button[type=submit]');
  button.disabled = true;
  try {
    await Helpdesk.confirmCode(pendingToken, $('code').value.trim());
    pendingToken = null;
    await showAccount();
  } catch (err) {
    // An expired sign-in starts over.
    if (err.body && err.body.errors && err.body.errors.token) {
      pendingToken = null;
      show('login-form');
    }
    status(err.message, 'error');
  } finally {
    button.disabled = false;
  }
});

$('resend').addEventListener('click', async () => {
  try {
    const res = await Helpdesk.resendCode(pendingToken);
    status(res.message, 'ok');
  } catch (err) {
    status(err.message, 'error');
  }
});

$('microsoft-sign-in').addEventListener('click', async (e) => {
  const button = e.currentTarget;
  button.disabled = true;
  try {
    // First, straight from the click: Thunderbird asks the user to allow access to the server.
    const origin = await Helpdesk.allowServer($('server').value);
    await browser.storage.local.set({ server: origin });
    $('server').value = origin;

    const res = await Helpdesk.microsoftStart();
    stopMicrosoft();
    microsoft = { token: res.token, timer: null, until: Date.now() + res.expires_in * 1000 };
    $('microsoft-check').textContent = res.check;
    show('microsoft-wait');
    status('');
    microsoft.timer = setTimeout(pollMicrosoft, 2000);
  } catch (err) {
    status(err.message, 'error');
  } finally {
    button.disabled = false;
  }
});

$('microsoft-cancel').addEventListener('click', () => {
  stopMicrosoft();
  show('login-form');
  status('');
});

$('cancel').addEventListener('click', () => {
  pendingToken = null;
  show('login-form');
  status('');
});

$('sign-out').addEventListener('click', async (e) => {
  const button = e.currentTarget;
  button.disabled = true;
  await Helpdesk.signOut();
  button.disabled = false;
  $('who').textContent = '';
  show('login-form');
  status(t('signedOut'), 'ok');
});

init();
