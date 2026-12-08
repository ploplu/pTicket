/*
 * Background (event page): the Helpdesk space, and the message-list context menu.
 */
'use strict';

const SPACE = 'helpdesk';
const t = (key, subs) => browser.i18n.getMessage(key, subs);

/** Creates or updates the "Helpdesk" space so it opens the configured server. */
async function syncSpace() {
  const { server } = await Helpdesk.settings();
  const existing = (await browser.spaces.query({ name: SPACE }))[0];

  if (!server) {
    if (existing) await browser.spaces.remove(existing.id);
    return;
  }

  const props = { title: t('spaceTitle'), defaultIcons: 'icons/helpdesk.svg' };
  const url = server + '/tickets';

  if (existing) {
    await browser.spaces.update(existing.id, url, props);
  } else {
    await browser.spaces.create(SPACE, url, props);
  }
}

async function setupMenus() {
  await browser.menus.removeAll();
  browser.menus.create({ id: 'hd-create', title: t('menuCreate'), contexts: ['message_list'] });
  browser.menus.create({ id: 'hd-add', title: t('menuAdd'), contexts: ['message_list'] });
}

async function setup() {
  await setupMenus();
  try {
    await syncSpace();
  } catch (e) {
    console.error('Helpdesk space', e);
  }
}

browser.runtime.onInstalled.addListener(setup);
browser.runtime.onStartup.addListener(setup);

browser.storage.onChanged.addListener((changes, area) => {
  if (area === 'local' && changes.server) syncSpace().catch((e) => console.error('Helpdesk space', e));
});

browser.menus.onClicked.addListener(async (info) => {
  const messages = await Helpdesk.allMessages(info.selectedMessages);
  if (!messages.length) return;

  // Both actions run in a small window that shows what happened: desktop
  // notifications are easily hidden on Windows (Focus Assist, settings).
  const mode = info.menuItemId === 'hd-create' ? 'create' : 'add';
  const ids = messages.map((m) => m.id).join(',');
  await browser.windows.create({ type: 'popup', url: 'pick/pick.html?mode=' + mode + '&ids=' + ids, width: 520, height: 480 });
});
