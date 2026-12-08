'use strict';

// Opened from the message-list context menu.
//   mode=create: turns the selected messages into tickets right away.
//   mode=add:    asks for a ticket, then adds the selected messages to it.
// Either way the window shows the outcome and links to the tickets.
const t = (key, subs) => browser.i18n.getMessage(key, subs);
const $ = (id) => document.getElementById(id);
const params = new URLSearchParams(location.search);
const mode = params.get('mode') === 'create' ? 'create' : 'add';
const ids = (params.get('ids') || '').split(',').map(Number).filter(Boolean);

/** Imports every selected message; shows the summary and the tickets they ended up in. */
async function run(options) {
  document.querySelectorAll('button').forEach((b) => { b.disabled = true; });
  $('search-form').hidden = true;
  $('list').replaceChildren();
  HelpdeskUi.message($('status'), t('sending'));

  const counts = { created: 0, appended: 0, duplicate: 0, failed: 0 };
  const errors = [];
  const tickets = new Map();

  for (const id of ids) {
    try {
      const res = await Helpdesk.importMessage(id, options);
      counts[res.result] = (counts[res.result] || 0) + 1;
      if (res.data) tickets.set(res.data.id, res.data);
    } catch (e) {
      counts.failed++;
      errors.push(e.message);
    }
  }

  let text;
  if (ids.length === 1 && tickets.size === 1) {
    const result = Object.keys(counts).find((k) => counts[k] > 0);
    text = t('result_' + result, [[...tickets.values()][0].number]);
  } else if (ids.length === 1) {
    text = errors[0] || t('result_failed');
  } else {
    text = t('resultSummary', [String(counts.created), String(counts.appended), String(counts.duplicate), String(counts.failed)])
      + (errors.length ? ' ' + errors[0] : '');
  }

  HelpdeskUi.message($('status'), text, counts.failed ? 'error' : 'ok');
  $('list').replaceChildren(...[...tickets.values()].map((tk) => HelpdeskUi.ticketRow(tk)));
  $('close').disabled = false;
  $('close-row').hidden = false;
}

Helpdesk.localize();
$('title').textContent = t(mode === 'create' ? 'createTicket' : 'addToTicket');
document.title = $('title').textContent;
$('count').textContent = ids.length === 1 ? t('oneMessageSelected') : t('messagesSelected', [String(ids.length)]);
$('close').addEventListener('click', () => window.close());

if (mode === 'create') {
  run({});
} else {
  $('search-form').hidden = false;
  HelpdeskUi.ticketSearch($('search-form'), $('search'), $('list'), $('status'), {
    label: t('add'),
    run: (ticket) => run({ ticket: ticket.number }),
  });
}
