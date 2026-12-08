/*
 * Small DOM helpers shared by the popup and the picker. Never uses innerHTML
 * with server data.
 */
(function () {
  'use strict';

  function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (k === 'class') node.className = v;
      else if (k === 'text') node.textContent = v;
      else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
      else node.setAttribute(k, v);
    }
    for (const child of children) {
      if (child) node.append(child);
    }
    return node;
  }

  /** One ticket line: number + subject (opens the ticket), status, optional action button. */
  function ticketRow(ticket, action) {
    const open = el('a', { href: '#', class: 'ticket-link', title: ticket.subject, onclick: (e) => {
      e.preventDefault();
      Helpdesk.openUrl(ticket.web_url);
    } },
      el('span', { class: 'number', text: ticket.number }),
      el('span', { class: 'subject', text: ticket.subject }));

    const meta = el('span', { class: 'meta', text: [ticket.status && ticket.status.name, ticket.queue && ticket.queue.name].filter(Boolean).join(' · ') });

    return el('li', { class: 'ticket' },
      el('div', { class: 'ticket-main' }, open, meta),
      action ? el('button', { type: 'button', class: 'small', text: action.label, onclick: () => action.run(ticket) }) : null);
  }

  function message(target, text, kind = 'info') {
    target.replaceChildren(text ? el('p', { class: 'msg ' + kind, text }) : '');
  }

  /** Ticket search (number, subject, customer) with a button per result. */
  function ticketSearch(form, input, list, status, action) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const q = input.value.trim();
      list.replaceChildren();
      if (!q) return;
      message(status, browser.i18n.getMessage('searching'));
      try {
        const res = await Helpdesk.request('/tickets?' + Helpdesk.query({ q, per_page: 15 }));
        message(status, res.data.length ? '' : browser.i18n.getMessage('noTickets'));
        res.data.forEach((tk) => list.append(ticketRow(tk, action)));
      } catch (err) {
        message(status, err.message, 'error');
      }
    });
  }

  globalThis.HelpdeskUi = { el, ticketRow, message, ticketSearch };
})();
