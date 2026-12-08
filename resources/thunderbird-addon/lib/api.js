/*
 * Shared helpers: settings and calls to the helpdesk REST API.
 * Loaded by the background script, the popup, the picker and the options page.
 */
(function () {
  'use strict';

  const DEFAULTS = { server: '', apiKey: '', openIn: 'tab' };

  /** Server URL baked in at build time (config.json), used until the agent saves their own. */
  async function builtInServer() {
    try {
      const res = await fetch(browser.runtime.getURL('config.json'));
      return res.ok ? ((await res.json()).server || '') : '';
    } catch (e) {
      return '';
    }
  }

  async function settings() {
    const stored = await browser.storage.local.get(DEFAULTS);
    if (!stored.server) {
      stored.server = await builtInServer();
    }
    stored.server = stored.server.replace(/\/+$/, '');
    return stored;
  }

  class ApiError extends Error {
    constructor(message, status, body) {
      super(message);
      this.status = status;
      this.body = body || {};
    }
  }

  /**
   * Calls the REST API with the stored key. With { anonymous: true } no key is
   * needed or sent (the sign-in calls); { json: {...} } sends a JSON body.
   */
  async function request(path, options = {}) {
    const s = await settings();
    const { anonymous, json, ...init } = options;
    if (!s.server || (!anonymous && !s.apiKey)) {
      throw new ApiError(browser.i18n.getMessage('errorNotConfigured'), 0);
    }

    const headers = { Accept: 'application/json', ...(init.headers || {}) };
    if (!anonymous) headers['X-Api-Key'] = s.apiKey;
    if (json) {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(json);
    }

    let res;
    try {
      res = await fetch(s.server + '/api/v1' + path, { ...init, headers });
    } catch (e) {
      throw new ApiError(browser.i18n.getMessage('errorNetwork', [s.server]), 0);
    }

    let body = {};
    try {
      body = await res.json();
    } catch (e) {
      // Empty or non-JSON body.
    }

    if (res.status === 401 && !anonymous) {
      // Signed out on the website (or the key was revoked): sign in again.
      throw new ApiError(browser.i18n.getMessage('errorSignedOut'), 401, body);
    }

    if (!res.ok) {
      let message = body.message || ('HTTP ' + res.status);
      if (body.errors) {
        message = Object.values(body.errors).flat().join(' ');
      }
      throw new ApiError(message, res.status, body);
    }

    return body;
  }

  function query(params) {
    const q = new URLSearchParams();
    for (const [k, v] of Object.entries(params)) {
      if (v !== undefined && v !== null && v !== '') q.set(k, v);
    }
    return q.toString();
  }

  /**
   * Decodes MIME encoded-words (=?utf-8?B?...?=, =?iso-8859-1?Q?...?=). Thunderbird
   * leaves them as they are when a sender wraps them in quotes.
   */
  function decodeWords(text) {
    if (!text || !text.includes('=?')) return text || '';
    const word = /=\?([^?\s]+)\?([BbQq])\?([^?\s]*)\?=/g;
    // Whitespace between two encoded words belongs to neither (RFC 2047).
    text = text.replace(/(\?=)\s+(?==\?)/g, '$1');
    return text.replace(word, (all, charset, enc, data) => {
      try {
        let bytes;
        if (enc.toUpperCase() === 'B') {
          bytes = Uint8Array.from(atob(data), (c) => c.charCodeAt(0));
        } else {
          const s = data.replace(/_/g, ' ');
          const out = [];
          for (let i = 0; i < s.length; i++) {
            if (s[i] === '=' && /^[0-9A-Fa-f]{2}$/.test(s.substr(i + 1, 2))) {
              out.push(parseInt(s.substr(i + 1, 2), 16));
              i += 2;
            } else {
              out.push(s.charCodeAt(i));
            }
          }
          bytes = Uint8Array.from(out);
        }
        return new TextDecoder(charset.split('*')[0]).decode(bytes);
      } catch (e) {
        return all;
      }
    });
  }

  /** "Name <a@b>" as people read it: encoded words decoded, quotes removed. */
  function displayAuthor(author) {
    const decoded = decodeWords(author);
    const m = /^\s*"?(.*?)"?\s*<([^>]+)>\s*$/.exec(decoded);
    return m ? (m[1] ? m[1] + ' <' + m[2] + '>' : m[2]) : decoded;
  }

  /** Plain e-mail address out of "Name <a@b>". */
  function emailOf(author) {
    const m = /<([^>]+)>/.exec(author || '');
    return (m ? m[1] : (author || '')).trim().toLowerCase();
  }

  /** All messages of a MessageList (or a plain array), following continuation pages. */
  async function allMessages(list) {
    if (!list) return [];
    if (Array.isArray(list)) return list;
    const out = [...list.messages];
    let id = list.id;
    while (id) {
      const page = await browser.messages.continueList(id);
      out.push(...page.messages);
      id = page.id;
    }
    return out;
  }

  /**
   * Sends one Thunderbird message to the helpdesk.
   * Resolves to {result, data}; a duplicate resolves to {result: 'duplicate', data}.
   */
  async function importMessage(messageId, { ticket, queueId } = {}) {
    const raw = await browser.messages.getRaw(messageId, { data_format: 'File' });
    const file = raw instanceof File ? raw : new File([raw], 'message.eml', { type: 'message/rfc822' });

    const form = new FormData();
    form.append('message', file, 'message.eml');
    if (ticket) form.append('ticket', String(ticket));
    if (queueId) form.append('queue_id', String(queueId));

    try {
      return await request('/mail/import', { method: 'POST', body: form });
    } catch (e) {
      if (e.status === 409) {
        return { result: 'duplicate', data: e.body.data };
      }
      throw e;
    }
  }

  async function openUrl(url) {
    const s = await settings();
    if (s.openIn === 'browser') {
      await browser.windows.openDefaultBrowser(url);
    } else {
      await browser.tabs.create({ url });
    }
  }

  /** Fills [data-i18n] elements from _locales. */
  function localize(root = document) {
    root.querySelectorAll('[data-i18n]').forEach((el) => {
      el.textContent = browser.i18n.getMessage(el.dataset.i18n);
    });
    root.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
      el.placeholder = browser.i18n.getMessage(el.dataset.i18nPlaceholder);
    });
  }

  /** Asks for access to the helpdesk; must run straight from a click. Resolves to the origin or null. */
  async function allowServer(address) {
    let origin;
    try {
      origin = new URL(address.trim()).origin;
    } catch (e) {
      throw new ApiError(browser.i18n.getMessage('errorServerUrl'), 0);
    }
    if (!/^https?:$/.test(new URL(origin).protocol)) {
      throw new ApiError(browser.i18n.getMessage('errorServerUrl'), 0);
    }
    const granted = await browser.permissions.request({ origins: [origin + '/*'] });
    if (!granted) {
      throw new ApiError(browser.i18n.getMessage('errorPermission'), 0);
    }
    return origin;
  }

  async function deviceName() {
    const os = (await browser.runtime.getPlatformInfo()).os;
    return { win: 'Windows', mac: 'macOS', linux: 'Linux' }[os] || os;
  }

  /** Signs in with the agent's account. Resolves to the server's answer: {status: 'signed_in'|'mfa', ...}. */
  async function signIn(email, password) {
    const device = await deviceName();
    const res = await request('/addon/login', { method: 'POST', anonymous: true, json: { email, password, device } });
    if (res.status === 'signed_in') {
      await browser.storage.local.set({ apiKey: res.key });
    }
    return res;
  }

  async function confirmCode(token, code) {
    const res = await request('/addon/login/mfa', { method: 'POST', anonymous: true, json: { token, code } });
    await browser.storage.local.set({ apiKey: res.key });
    return res;
  }

  function resendCode(token) {
    return request('/addon/login/mfa/resend', { method: 'POST', anonymous: true, json: { token } });
  }

  /** What the helpdesk's sign-in offers: {microsoft: bool}. */
  function loginOptions() {
    return request('/addon/config', { anonymous: true });
  }

  /**
   * Starts a sign-in with Microsoft: opens the helpdesk's page in the default
   * browser and resolves to {token, check, expires_in} for microsoftPoll.
   */
  async function microsoftStart() {
    const res = await request('/addon/login/microsoft', { method: 'POST', anonymous: true, json: { device: await deviceName() } });
    await browser.windows.openDefaultBrowser(res.url);
    return res;
  }

  /** One poll: resolves to {status: 'pending'} or, once signed in, stores the key and resolves to {status: 'signed_in', ...}. */
  async function microsoftPoll(token) {
    const res = await request('/addon/login/microsoft/poll', { method: 'POST', anonymous: true, json: { token } });
    if (res.status === 'signed_in') {
      await browser.storage.local.set({ apiKey: res.key });
    }
    return res;
  }

  /** Revokes the add-on's key on the server (when it can) and forgets it here. */
  async function signOut() {
    try {
      await request('/addon/logout', { method: 'POST' });
    } catch (e) {
      // Already signed out, or the server is unreachable: forget the key anyway.
    }
    await browser.storage.local.remove('apiKey');
  }

  globalThis.Helpdesk = { settings, request, allowServer, signIn, confirmCode, resendCode, loginOptions, microsoftStart, microsoftPoll, signOut, query, emailOf, decodeWords, displayAuthor, allMessages, importMessage, openUrl, localize, ApiError };
})();
