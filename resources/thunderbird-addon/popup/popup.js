'use strict';

const { el, ticketRow, message, ticketSearch } = HelpdeskUi;
const t = (key, subs) => browser.i18n.getMessage(key, subs);
const $ = (id) => document.getElementById(id);

let messages = [];

/** Queue options, indented by depth (the API returns them in tree order). */
function fillQueues(select, queues) {
  const depth = {};
  select.replaceChildren(el('option', { value: '', text: t('defaultQueue') }));
  for (const q of queues) {
    depth[q.id] = q.parent_id ? (depth[q.parent_id] || 0) + 1 : 0;
    select.append(el('option', { value: String(q.id), text: '  '.repeat(depth[q.id]) + q.name }));
  }
}

function showResult(res) {
  const key = 'result_' + res.result;
  message($('status'), res.data ? t(key, [res.data.number]) : t(key, ['']), res.result === 'duplicate' ? 'info' : 'ok');
  if (res.data) {
    $('known').hidden = false;
    $('known-list').replaceChildren(ticketRow(res.data));
  }
}

/** Imports every displayed message; shows the last result. */
async function importAll(options, button) {
  button.disabled = true;
  message($('status'), t('sending'));
  try {
    let last = null;
    for (const m of messages) {
      last = await Helpdesk.importMessage(m.id, options);
    }
    showResult(last);
  } catch (e) {
    message($('status'), e.message, 'error');
  } finally {
    button.disabled = false;
  }
}

async function loadKnown() {
  const ids = messages.map((m) => m.headerMessageId).filter(Boolean);
  if (ids.length !== 1) return;
  const res = await Helpdesk.request('/tickets?' + Helpdesk.query({ message_id: ids[0], per_page: 5 }));
  if (res.data.length) {
    $('known').hidden = false;
    $('known-list').replaceChildren(...res.data.map((tk) => ticketRow(tk)));
  }
}

async function loadSenderTickets(email) {
  if (!email) return;
  message($('sender-status'), t('searching'));
  try {
    const res = await Helpdesk.request('/tickets?' + Helpdesk.query({ customer_email: email, state: 'active', per_page: 10 }));
    message($('sender-status'), res.data.length ? '' : t('noTickets'));
    $('sender-list').replaceChildren(...res.data.map((tk) => ticketRow(tk)));
  } catch (e) {
    message($('sender-status'), e.message, 'error');
  }
}

async function init() {
  Helpdesk.localize();
  $('open-options').addEventListener('click', () => browser.runtime.openOptionsPage());

  const s = await Helpdesk.settings();
  if (!s.server || !s.apiKey) {
    $('setup').hidden = false;
    return;
  }
  $('main').hidden = false;
  $('open-helpdesk').addEventListener('click', () => Helpdesk.openUrl(s.server + '/tickets'));

  const [tab] = await browser.tabs.query({ active: true, currentWindow: true });
  messages = await Helpdesk.allMessages(await browser.messageDisplay.getDisplayedMessages(tab.id));

  if (!messages.length) {
    message($('status'), t('noMessage'), 'error');
    return;
  }

  const email = Helpdesk.emailOf(messages[0].author);
  $('sender').textContent = messages.length > 1 ? t('messagesSelected', [String(messages.length)]) : (Helpdesk.displayAuthor(messages[0].author) || email);

  $('create').addEventListener('click', (e) => importAll({ queueId: $('queue').value }, e.currentTarget));
  ticketSearch($('search-form'), $('search'), $('search-list'), $('search-status'), {
    label: t('add'),
    run: (ticket) => importAll({ ticket: ticket.number }, document.activeElement),
  });

  try {
    const me = await Helpdesk.request('/me');
    fillQueues($('queue'), me.data.queues);
  } catch (e) {
    if (e.status === 401) {
      // The sign-in ended: offer the settings instead of the actions.
      $('main').hidden = true;
      $('setup').hidden = false;
      $('setup-text').textContent = e.message;
      return;
    }
    message($('status'), e.message, 'error');
    return;
  }

  await Promise.all([
    loadKnown().catch(() => {}),
    messages.length === 1 ? loadSenderTickets(email) : Promise.resolve(),
  ]);
}

init();
