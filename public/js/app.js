/*
 * Small progressive enhancements. Every page works without this file; it is
 * loaded as an external script so the strict Content-Security-Policy holds.
 */
(function () {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    document.documentElement.classList.add('js');

    // Installable web app: the service worker only shows an offline page when the network is gone.
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
    }

    document.addEventListener('DOMContentLoaded', () => {
        drawer();
        dismissMenus();
        autosubmit();
        selectAll();
        confirmForms();
        badgeColors();
        tabs();
        toggles();
        recipients();
        showWhen();
        themePreview();
        $$('[data-editor]').forEach(editor);
        $$('iframe.mail-frame').forEach(autoHeight);
        $$('[data-show-images]').forEach(showImages);
        $$('input[data-captcha]').forEach(captcha);
        $$('[data-queue-tree]').forEach(queueTree);
        $$('[data-sortable]').forEach(sortableRows);
        $$('input[data-tag-input]').forEach(tagInput);
        $$('input[data-ticket-suggest]').forEach(ticketSuggest);
        insertButtons();
        $$('[data-number-preview]').forEach(numberPreview);
        $$('[data-order-list]').forEach(orderList);
        $$('select[data-presets]').forEach(presets);
        $$('[data-update-runner]').forEach(updateRunner);
    });

    // select[data-presets]: choosing an option fills the form fields named in its preset
    // (directory type: AD vs. OpenLDAP attribute names and port).
    function presets(select) {
        let map;
        try { map = JSON.parse(select.dataset.presets); } catch (e) { return; }
        select.addEventListener('change', () => {
            const preset = map[select.value];
            if (!preset || !select.form) return;
            Object.entries(preset).forEach(([name, value]) => {
                const field = select.form.elements[name];
                if (field) field.value = value;
            });
        });
    }

    // A list whose item order is submitted with the form (ticket list columns): drag the
    // handle, press the arrow buttons, or the up/down keys while the handle has focus.
    function orderList(list) {
        const items = () => $$('[data-order-item]', list);
        const move = (item, delta, focus) => {
            const all = items();
            const i = all.indexOf(item);
            const j = i + delta;
            if (j < 0 || j >= all.length) return;
            if (delta < 0) list.insertBefore(item, all[j]);
            else list.insertBefore(item, all[j].nextSibling);
            item.classList.add('is-moved');
            setTimeout(() => item.classList.remove('is-moved'), 600);
            if (focus) focus.focus();
        };

        list.addEventListener('click', (e) => {
            const item = e.target.closest('[data-order-item]');
            if (e.target.closest('[data-order-up]')) move(item, -1, e.target.closest('button'));
            if (e.target.closest('[data-order-down]')) move(item, 1, e.target.closest('button'));
        });
        list.addEventListener('keydown', (e) => {
            const handle = e.target.closest('[data-order-handle]');
            if (!handle || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            e.preventDefault();
            move(handle.closest('[data-order-item]'), e.key === 'ArrowUp' ? -1 : 1, handle);
        });

        let drag = null;
        list.addEventListener('pointerdown', (e) => {
            const handle = e.target.closest('[data-order-handle]');
            if (!handle || e.button !== 0) return;
            e.preventDefault();
            handle.setPointerCapture(e.pointerId);
            drag = handle.closest('[data-order-item]');
            drag.classList.add('is-dragging');
        });
        list.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const over = document.elementFromPoint(e.clientX, e.clientY)?.closest('[data-order-item]');
            if (!over || over === drag || !list.contains(over)) return;
            const box = over.getBoundingClientRect();
            list.insertBefore(drag, e.clientY < box.top + box.height / 2 ? over : over.nextSibling);
        });
        const end = () => { if (drag) { drag.classList.remove('is-dragging'); drag = null; } };
        list.addEventListener('pointerup', end);
        list.addEventListener('pointercancel', end);
    }

    // Buttons that insert their text at the cursor of a field (ticket number format pieces).
    // data-insert-target may name several fields ("subject body"): the text goes
    // into the one used last, or the first one.
    function insertButtons() {
        let last = null;
        const ids = new Set($$('[data-insert]').flatMap((b) => (b.dataset.insertTarget || '').split(' ')));
        ids.forEach((id) => document.getElementById(id)?.addEventListener('focus', () => { last = id; }));
        $$('[data-insert]').forEach((button) => button.addEventListener('click', () => {
            const targets = button.dataset.insertTarget.split(' ');
            const input = document.getElementById(targets.includes(last) ? last : targets[0]);
            if (!input) return;
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? input.value.length;
            input.value = input.value.slice(0, start) + button.dataset.insert + input.value.slice(end);
            input.focus();
            input.setSelectionRange(start + button.dataset.insert.length, start + button.dataset.insert.length);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }));
    }

    // Live example of a ticket number format (mirrors App\Support\TicketNumbers::render/period).
    function numberPreview(box) {
        const format = document.getElementById(box.dataset.formatInput);
        const digits = document.getElementById(box.dataset.digitsInput);
        const number = $('[data-preview-number]', box);
        const reset = $('[data-preview-reset]', box);
        if (!format || !digits) return;
        const update = () => {
            const f = format.value;
            const n = Math.min(10, Math.max(1, parseInt(digits.value, 10) || 1));
            number.textContent = f.replaceAll('{year}', box.dataset.year).replaceAll('{yy}', box.dataset.yy)
                .replaceAll('{month}', box.dataset.month).replaceAll('{day}', box.dataset.day)
                .replaceAll('{number}', '1'.padStart(n, '0'));
            const year = f.includes('{year}') || f.includes('{yy}');
            const month = year && f.includes('{month}');
            const day = month && f.includes('{day}');
            reset.textContent = box.dataset[day ? 'resetDay' : month ? 'resetMonth' : year ? 'resetYear' : 'resetNever'];
        };
        format.addEventListener('input', update);
        digits.addEventListener('input', update);
    }

    // Mobile navigation drawer.
    function drawer() {
        $$('[data-drawer-toggle]').forEach((el) => el.addEventListener('click', () => {
            const open = document.body.classList.toggle('drawer-open');
            $$('button[data-drawer-toggle]').forEach((b) => b.setAttribute('aria-expanded', String(open)));
        }));
    }

    // details[data-dismissable] (the phone "⋯" menu): close on a tap elsewhere or Escape.
    function dismissMenus() {
        const menus = $$('details[data-dismissable]');
        if (!menus.length) return;
        document.addEventListener('click', (e) => menus.forEach((m) => { if (m.open && !m.contains(e.target)) m.open = false; }));
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            menus.forEach((m) => { if (m.open) { m.open = false; m.querySelector('summary').focus(); } });
        });
    }

    function autosubmit() {
        $$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
    }

    // Ticket list: select all + selected count; the bulk panel only shows while tickets are checked
    // (or when it reports an error).
    function selectAll() {
        const all = $('[data-select-all]');
        const items = $$('[data-select-item]');
        const counters = $$('[data-selected-count]');
        const panel = $('[data-bulk-panel]');
        const update = () => {
            const n = items.filter((i) => i.checked).length;
            counters.forEach((c) => { c.textContent = n ? `(${n})` : ''; });
            if (panel) panel.hidden = n === 0 && !panel.querySelector('.error') && !panel.hasAttribute('data-bulk-errors');
            if (all) all.checked = n > 0 && n === items.length;
        };
        if (all) all.addEventListener('change', () => { items.forEach((i) => { i.checked = all.checked; }); update(); });
        items.forEach((i) => i.addEventListener('change', update));
        update();
    }

    function confirmForms() {
        $$('form[data-confirm]').forEach((form) => form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirm)) e.preventDefault();
        }));
    }

    // Admin-defined status colours (inline style attributes would be blocked by the CSP).
    function badgeColors() {
        $$('[data-color]').forEach((el) => {
            if (/^#[0-9a-f]{3,8}$/i.test(el.dataset.color)) el.style.setProperty('--badge', el.dataset.color);
        });
    }

    // Composer tabs: Reply / Internal note / Forward.
    function tabs() {
        const buttons = $$('[data-tab]');
        if (!buttons.length) return;
        const show = (name) => {
            buttons.forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
            $$('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== name; });
        };
        buttons.forEach((b) => b.addEventListener('click', () => show(b.dataset.tab)));
        // Re-open the panel that had validation errors, else "reply" (or the first tab when replies are off).
        const withError = $$('[data-panel]').find((p) => $('.error', p));
        const fallback = buttons.some((b) => b.dataset.tab === 'reply') ? 'reply' : buttons[0].dataset.tab;
        show(withError ? withError.dataset.panel : fallback);
    }

    function toggles() {
        $$('[data-collapsed]').forEach((el) => { el.hidden = true; });
        $$('[data-toggle]').forEach((btn) => btn.addEventListener('click', () => {
            const target = $(btn.dataset.toggle);
            if (target) target.hidden = !target.hidden;
        }));
    }

    // "+ Sender" / "+ Queue team" buttons append addresses to a recipient field.
    function recipients() {
        $$('[data-add-recipients]').forEach((btn) => btn.addEventListener('click', () => {
            const input = $(btn.dataset.target);
            if (!input) return;
            const current = input.value.split(/[,;]/).map((s) => s.trim()).filter(Boolean);
            const lower = current.map((s) => s.toLowerCase());
            btn.dataset.addRecipients.split(',').map((s) => s.trim()).filter(Boolean).forEach((addr) => {
                if (!lower.includes(addr.toLowerCase())) current.push(addr);
            });
            input.value = current.join(', ');
            input.focus();
        }));
    }

    // data-show-when="field_name=value1|value2": show the block only for those values
    // of the named control in the same form. Without JS everything stays visible.
    function showWhen() {
        $$('[data-show-when]').forEach((block) => {
            const [name, values] = block.dataset.showWhen.split('=');
            const form = block.closest('form');
            if (!form) return;
            const controls = $$('[name]', form).filter((el) => el.name === name);
            if (!controls.length) return;
            const wanted = values.split('|');
            const current = () => {
                const c = controls.find((el) => (el.type === 'radio' || el.type === 'checkbox') ? el.checked : true);
                return c ? c.value : '';
            };
            const update = () => { block.hidden = !wanted.includes(current()); };
            controls.forEach((el) => el.addEventListener('change', update));
            update();
        });
    }

    // Theme editor: mirror the colour/radius/font inputs onto the preview box as
    // CSS custom properties (CSSOM changes are allowed by the CSP, inline styles are not).
    function themePreview() {
        const preview = $('[data-theme-preview]');
        const form = $('[data-theme-form]');
        if (!preview || !form) return;
        const apply = () => {
            $$('[data-theme-var]', form).forEach((input) => {
                const value = input.value + (input.dataset.unit || '');
                if (/^(#[0-9a-f]{6}|\d{1,2}px)$/i.test(value)) preview.style.setProperty('--' + input.dataset.themeVar, value);
            });
            const font = $('[data-theme-font]', form);
            if (font && preview.dataset['font' + font.value.charAt(0).toUpperCase() + font.value.slice(1)]) {
                preview.style.setProperty('--font', preview.dataset['font' + font.value.charAt(0).toUpperCase() + font.value.slice(1)]);
            }
        };
        form.addEventListener('input', apply);
        form.addEventListener('change', apply);
        apply();
    }

    // Minimal rich-text editor. The server sanitises whatever HTML it receives.
    function editor(root) {
        const area = $('[data-editor-area]', root);
        const source = $('[data-editor-source]', root);
        const tools = $('[data-editor-tools]', root);
        const radios = $$('input[name="format"]', root);
        const form = root.closest('form');

        const escape = (text) => text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const isHtml = () => (radios.find((r) => r.checked) || {}).value === 'html';

        const apply = (fromSwitch) => {
            if (isHtml()) {
                if (fromSwitch || !area.innerHTML) area.innerHTML = escape(source.value).replace(/\n/g, '<br>');
                area.hidden = false;
                tools.hidden = false;
                source.hidden = true;
            } else {
                if (fromSwitch) source.value = area.innerText.replace(/\n{3,}/g, '\n\n').trim();
                area.hidden = true;
                tools.hidden = true;
                source.hidden = false;
            }
        };

        // HTML code mode (signatures): the textarea shows the formatted text's HTML
        // for editing or pasting code; leaving it renders the code again.
        const codeBtn = $('[data-editor-code]', root);
        let codeMode = false;
        const setCode = (on) => {
            if (on === codeMode) return;
            codeMode = on;
            if (on) {
                source.value = area.innerHTML;
            } else {
                area.innerHTML = source.value;
            }
            area.hidden = on;
            source.hidden = !on;
            source.classList.toggle('mono', on);
            codeBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            $$('[data-cmd]', tools).forEach((b) => { b.disabled = on; });
            (on ? source : area).focus();
        };

        // A previously submitted HTML body (validation error) is shown formatted again.
        if (isHtml() && source.value) area.innerHTML = source.value;
        apply(false);
        radios.forEach((r) => r.addEventListener('change', () => {
            // Back to the rendered view first, so plain text gets the text, not the tags.
            setCode(false);
            apply(true);
        }));

        tools.addEventListener('click', (e) => {
            if (codeBtn && e.target.closest('[data-editor-code]')) {
                e.preventDefault();
                setCode(!codeMode);
                return;
            }
            const btn = e.target.closest('[data-cmd]');
            if (!btn) return;
            e.preventDefault();
            area.focus();
            let value = btn.dataset.value || null;
            if (btn.dataset.prompt) {
                value = window.prompt(btn.dataset.prompt, 'https://');
                // Links may also be a placeholder such as {{ticket.url}}; images need http(s).
                const allowed = btn.dataset.cmd === 'insertImage' ? /^https?:\/\/./i : /^(https?:|mailto:|\{\{)/i;
                if (!value || !allowed.test(value.trim())) return;
                value = value.trim();
            }
            document.execCommand(btn.dataset.cmd, false, value);
        });

        if (form) form.addEventListener('submit', () => {
            if (isHtml() && !codeMode) source.value = area.innerHTML;
        });

        textModules(root, area, source, isHtml, escape);
        faqAnswers(root, area, source, isHtml, escape);
    }

    // FAQ articles marked for customers (#faq-articles): a searchable picker in the
    // answer editor. The article's text is fetched on click and inserted at the caret.
    function faqAnswers(root, area, source, isHtml, escape) {
        const menu = $('[data-faq-answers]', root);
        const data = document.getElementById('faq-articles');
        if (!menu || !data) return;
        let articles;
        try { articles = JSON.parse(data.textContent); } catch (e) { return; }

        let saved = null;
        area.addEventListener('blur', () => {
            const sel = window.getSelection();
            if (sel.rangeCount && area.contains(sel.anchorNode)) saved = sel.getRangeAt(0).cloneRange();
        });

        const insert = (article) => {
            if (isHtml()) {
                area.focus();
                if (saved) { const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(saved); }
                document.execCommand('insertHTML', false, '<p><strong>' + escape(article.title) + '</strong></p>' + article.html + '<p><br></p>');
            } else {
                const text = article.title + '\n\n' + article.text.trim() + '\n';
                const start = source.selectionStart ?? source.value.length;
                const end = source.selectionEnd ?? start;
                source.value = source.value.slice(0, start) + text + source.value.slice(end);
                source.focus();
                source.setSelectionRange(start + text.length, start + text.length);
            }
        };

        const list = $('[data-faq-list]', menu);
        const search = $('[data-faq-search]', menu);
        const note = (text) => {
            const li = document.createElement('li');
            li.className = 'muted small';
            li.textContent = text;
            list.replaceChildren(li);
        };
        const render = () => {
            if (!articles.length) { note(menu.dataset.none); return; }
            const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            list.replaceChildren(...articles
                .filter((a) => words.every((w) => (a.title + ' ' + (a.category || '') + ' ' + a.keywords).toLowerCase().includes(w)))
                .map((a) => {
                    const li = document.createElement('li');
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'text-module-item';
                    const name = document.createElement('strong');
                    name.textContent = a.title;
                    btn.append(name);
                    if (a.category) {
                        const cat = document.createElement('span');
                        cat.className = 'muted small';
                        cat.textContent = a.category;
                        btn.append(cat);
                    }
                    btn.addEventListener('click', async () => {
                        btn.disabled = true;
                        try {
                            const res = await fetch(a.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (!res.ok) throw new Error(String(res.status));
                            const article = await res.json();
                            menu.open = false;
                            insert(article);
                        } catch (e) {
                            note(menu.dataset.failed);
                        } finally {
                            btn.disabled = false;
                        }
                    });
                    li.append(btn);
                    return li;
                }));
        };
        search.addEventListener('input', render);
        menu.addEventListener('toggle', () => { if (menu.open) { search.value = ''; render(); search.focus(); } });
    }

    // Canned replies (#text-modules, already filled in for the ticket): a searchable
    // picker in the editor bar, and "::keyword" followed by space or Tab.
    function textModules(root, area, source, isHtml, escape) {
        const data = document.getElementById('text-modules');
        if (!data) return;
        let modules;
        try { modules = JSON.parse(data.textContent); } catch (e) { return; }
        if (!modules.length) {
            // No canned replies for this queue: the menu says where they are made.
            const empty = $('[data-text-modules]', root);
            if (empty) {
                const list = $('[data-text-module-list]', empty);
                const search = $('[data-text-module-search]', empty);
                search.hidden = true;
                empty.addEventListener('toggle', () => {
                    if (!empty.open) return;
                    const li = document.createElement('li');
                    li.className = 'muted small';
                    li.textContent = empty.dataset.none;
                    list.replaceChildren(li);
                });
            }
            return;
        }

        let saved = null; // the caret in the formatted editor, kept while the picker has focus
        area.addEventListener('blur', () => {
            const sel = window.getSelection();
            if (sel.rangeCount && area.contains(sel.anchorNode)) saved = sel.getRangeAt(0).cloneRange();
        });

        const insert = (text) => {
            if (isHtml()) {
                area.focus();
                if (saved) { const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(saved); }
                document.execCommand('insertHTML', false, escape(text).replace(/\n/g, '<br>'));
            } else {
                const start = source.selectionStart ?? source.value.length;
                const end = source.selectionEnd ?? start;
                source.value = source.value.slice(0, start) + text + source.value.slice(end);
                source.focus();
                source.setSelectionRange(start + text.length, start + text.length);
            }
        };

        const menu = $('[data-text-modules]', root);
        if (menu) {
            const list = $('[data-text-module-list]', menu);
            const search = $('[data-text-module-search]', menu);
            const render = () => {
                const q = search.value.trim().toLowerCase();
                list.replaceChildren(...modules
                    .filter((m) => !q || (m.name + ' ' + m.keyword + ' ' + m.text).toLowerCase().includes(q))
                    .map((m) => {
                        const li = document.createElement('li');
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'text-module-item';
                        const name = document.createElement('strong');
                        name.textContent = m.name;
                        const key = document.createElement('code');
                        key.textContent = '::' + m.keyword;
                        const preview = document.createElement('span');
                        preview.className = 'muted small';
                        preview.textContent = m.text.slice(0, 90);
                        btn.append(name, ' ', key, preview);
                        btn.addEventListener('click', () => { menu.open = false; insert(m.text); });
                        li.append(btn);
                        return li;
                    }));
            };
            search.addEventListener('input', render);
            menu.addEventListener('toggle', () => { if (menu.open) { search.value = ''; render(); search.focus(); } });
        }

        // "::keyword" + space or Tab: replace the shortcut with the text.
        const byKey = Object.fromEntries(modules.map((m) => [m.keyword.toLowerCase(), m.text]));
        source.addEventListener('keydown', (e) => {
            if (e.key !== ' ' && e.key !== 'Tab') return;
            const before = source.value.slice(0, source.selectionStart);
            const match = before.match(/::([\w-]+)$/);
            const text = match && byKey[match[1].toLowerCase()];
            if (!text) return;
            e.preventDefault();
            source.setSelectionRange(source.selectionStart - match[0].length, source.selectionStart);
            insert(text);
        });
        area.addEventListener('keydown', (e) => {
            if (e.key !== ' ' && e.key !== 'Tab') return;
            const sel = window.getSelection();
            if (!sel.rangeCount || !sel.isCollapsed) return;
            const node = sel.anchorNode;
            if (!node || node.nodeType !== Node.TEXT_NODE) return;
            const match = node.textContent.slice(0, sel.anchorOffset).match(/::([\w-]+)$/);
            const text = match && byKey[match[1].toLowerCase()];
            if (!text) return;
            e.preventDefault();
            const range = document.createRange();
            range.setStart(node, sel.anchorOffset - match[0].length);
            range.setEnd(node, sel.anchorOffset);
            sel.removeAllRanges();
            sel.addRange(range);
            saved = null;
            document.execCommand('insertHTML', false, escape(text).replace(/\n/g, '<br>'));
        });
    }

    // Size sandboxed mail frames to their content (same origin, scripts disabled inside).
    // Invisible captcha (input[data-captcha], see ProofOfWork.php): fetches a challenge
    // when the page opens and solves it in a worker while the person types. On
    // submit the solution goes into the hidden field; if it isn't ready yet, the
    // button says "Checking…" until it is. Challenges older than 15 minutes are renewed.
    function captcha(input) {
        const form = input.closest('form');
        if (!form || typeof Worker === 'undefined' || !window.fetch) return;

        const maxAge = 15 * 60 * 1000;
        let solving = null;
        let fetchedAt = 0;
        let waiting = false;
        let giveUp = false;

        const solve = () => {
            fetchedAt = Date.now();
            solving = fetch(input.dataset.captcha, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then((c) => new Promise((resolve, reject) => {
                    const worker = new Worker(input.dataset.worker);
                    worker.onmessage = (e) => {
                        worker.terminate();
                        if (e.data.number === null) { reject(new Error('unsolved')); return; }
                        resolve(btoa(JSON.stringify({ algorithm: c.algorithm, challenge: c.challenge, salt: c.salt, number: e.data.number, signature: c.signature })));
                    };
                    worker.onerror = (e) => { worker.terminate(); reject(e); };
                    worker.postMessage({ challenge: c.challenge, salt: c.salt, maxnumber: c.maxnumber });
                }));
            solving.catch(() => { solving = null; });
        };
        solve();

        form.addEventListener('submit', (e) => {
            if (input.value || giveUp) return;
            e.preventDefault();
            if (waiting) return;
            if (!solving || Date.now() - fetchedAt > maxAge) solve();

            waiting = true;
            const button = form.querySelector('button[type="submit"], button:not([type])');
            const label = button ? button.textContent : '';
            if (button) { button.disabled = true; button.textContent = input.dataset.working; }

            const send = (value) => {
                waiting = false;
                if (button) { button.disabled = false; button.textContent = label; }
                if (value) input.value = value;
                else giveUp = true; // let the server explain what went wrong
                if (form.requestSubmit) form.requestSubmit(); else form.submit();
            };
            solving.then(send, () => send(''));
        });
    }

    // "Show images": reloads one mail's frame with images from other websites allowed.
    function showImages(btn) {
        btn.addEventListener('click', () => {
            const frame = document.getElementById(btn.dataset.showImages);
            if (frame) frame.src = btn.dataset.src;
            (btn.closest('.remote-images') || btn).remove();
        });
    }

    function autoHeight(frame) {
        const fit = () => {
            try {
                const doc = frame.contentDocument;
                if (doc && doc.documentElement) frame.style.height = (doc.documentElement.scrollHeight + 4) + 'px';
            } catch (e) { /* cross-origin: keep default height */ }
        };
        frame.addEventListener('load', () => {
            fit();
            $$('img', frame.contentDocument || document.createElement('div')).forEach((img) => img.addEventListener('load', fit));
        });
    }

    /*
     * Tag field: the comma-separated input becomes removable chips plus a text
     * box with the tag suggestions. The original input stays the form value.
     * Enter or comma adds a tag, Backspace in the empty box removes the last one.
     */
    function tagInput(source) {
        const clean = (s) => s.replace(/[\s,]+/g, ' ').trim().slice(0, 50);
        let tags = [];

        const editor = document.createElement('div');
        editor.className = 'tag-editor';
        const chips = document.createElement('span');
        chips.className = 'tag-list';
        const entry = document.createElement('input');
        entry.type = 'text';
        entry.id = source.id;
        entry.autocomplete = 'off';
        entry.placeholder = source.placeholder;
        if (source.getAttribute('list')) entry.setAttribute('list', source.getAttribute('list'));
        if (source.getAttribute('aria-describedby')) entry.setAttribute('aria-describedby', source.getAttribute('aria-describedby'));

        source.removeAttribute('id');
        source.type = 'hidden';
        source.after(editor);
        editor.append(chips, entry);

        const render = () => {
            source.value = tags.join(', ');
            chips.replaceChildren(...tags.map((tag) => {
                const chip = document.createElement('span');
                chip.className = 'tag';
                chip.textContent = tag;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'tag-remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', (editor.dataset.removeLabel || 'Remove') + ' ' + tag);
                remove.addEventListener('click', () => { tags = tags.filter((t) => t !== tag); render(); entry.focus(); });
                chip.append(remove);
                return chip;
            }));
        };
        const add = (value) => {
            value.split(',').map(clean).filter(Boolean).forEach((tag) => {
                if (!tags.some((t) => t.toLowerCase() === tag.toLowerCase())) tags.push(tag);
            });
            entry.value = '';
            render();
        };

        editor.dataset.removeLabel = source.dataset.removeLabel || '';
        add(source.value);

        entry.addEventListener('keydown', (e) => {
            // Enter adds the typed tag; Enter in the empty box submits the form as usual.
            if ((e.key === 'Enter' || e.key === ',') && entry.value.trim()) { e.preventDefault(); add(entry.value); }
            else if (e.key === 'Backspace' && entry.value === '' && tags.length) { tags.pop(); render(); }
        });
        // Picking a suggestion from the list commits it right away.
        entry.addEventListener('input', (e) => { if (e.inputType === undefined || e.inputType === 'insertReplacementText') add(entry.value); });
        entry.addEventListener('blur', () => { if (entry.value.trim()) add(entry.value); });
        editor.addEventListener('click', (e) => { if (e.target === editor || e.target === chips) entry.focus(); });
        source.form?.addEventListener('submit', () => { if (entry.value.trim()) add(entry.value); });
    }

    /*
     * Ticket autocomplete (combobox): from 3 typed characters, asks the server
     * for matching tickets and lists them below the field. Arrow keys move,
     * Enter or a click puts the ticket number into the field, Escape closes.
     */
    function ticketSuggest(input) {
        const wrap = document.createElement('span');
        wrap.className = 'suggest-wrap';
        input.before(wrap);
        wrap.append(input);

        const list = document.createElement('ul');
        list.className = 'suggest-list';
        list.id = input.id + '-suggestions';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        wrap.append(list);

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');

        let items = [];
        let active = -1;
        let timer = null;
        let controller = null;

        const close = () => {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        const highlight = (i) => {
            active = i;
            $$('li', list).forEach((li, n) => li.setAttribute('aria-selected', n === i ? 'true' : 'false'));
            const li = list.children[i];
            if (li && items.length) { input.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); }
            else input.removeAttribute('aria-activedescendant');
        };
        const pick = (i) => {
            if (!items[i]) return;
            input.value = items[i].number;
            close();
            input.focus();
        };
        const render = () => {
            if (!items.length) {
                const li = document.createElement('li');
                li.className = 'empty';
                li.textContent = input.dataset.emptyLabel || '–';
                list.replaceChildren(li);
            } else {
                list.replaceChildren(...items.map((t, i) => {
                    const li = document.createElement('li');
                    li.id = list.id + '-' + i;
                    li.setAttribute('role', 'option');
                    const number = document.createElement('span');
                    number.className = 'muted small';
                    number.textContent = t.number;
                    const subject = document.createElement('span');
                    subject.className = 'subject';
                    subject.textContent = t.subject || '';
                    li.append(number, subject);
                    if (t.status) {
                        const status = document.createElement('span');
                        status.className = 'muted small';
                        status.textContent = t.status;
                        li.append(status);
                    }
                    // mousedown keeps the focus in the field (no blur before the pick).
                    li.addEventListener('mousedown', (e) => { e.preventDefault(); pick(i); });
                    return li;
                }));
            }
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            highlight(-1);
        };
        const search = () => {
            const term = input.value.trim().replace(/^#/, '');
            if (controller) controller.abort();
            if (term.length < 3) { items = []; close(); return; }
            controller = new AbortController();
            const url = new URL(input.dataset.ticketSuggest, window.location.href);
            url.searchParams.set('q', term);
            fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((r) => (r.ok ? r.json() : []))
                .then((data) => { items = Array.isArray(data) ? data : []; if (document.activeElement === input) render(); })
                .catch(() => { /* aborted or offline: keep the plain field */ });
        };

        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 200); });
        input.addEventListener('keydown', (e) => {
            if (list.hidden) {
                if (e.key === 'ArrowDown' && input.value.trim().replace(/^#/, '').length >= 3) { e.preventDefault(); search(); }
                return;
            }
            if (e.key === 'ArrowDown' && items.length) { e.preventDefault(); highlight((active + 1) % items.length); }
            else if (e.key === 'ArrowUp' && items.length) { e.preventDefault(); highlight(active <= 0 ? items.length - 1 : active - 1); }
            else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); pick(active); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); }
        });
        input.addEventListener('blur', close);
    }

    /*
     * Sends a drag-and-drop move as JSON and reloads the page, remembering
     * which item moved so its handle gets the focus back (see refocusMoved).
     */
    function saveMove(container, url, body, errorBox, storageKey, movedId) {
        container.classList.add('is-saving');
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content },
            body: JSON.stringify(body),
        }).then(async (response) => {
            if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || response.statusText);
            try { sessionStorage.setItem(storageKey, String(movedId)); } catch (e) { /* storage blocked: no refocus */ }
            window.location.reload();
        }).catch((e) => {
            container.classList.remove('is-saving');
            if (errorBox) { errorBox.textContent = e.message; errorBox.hidden = false; }
        });
    }

    function refocusMoved(storageKey, find) {
        try {
            const id = sessionStorage.getItem(storageKey);
            sessionStorage.removeItem(storageKey);
            const item = id && find(id);
            if (item) { item.handle.focus(); item.row.scrollIntoView({ block: 'center' }); }
        } catch (e) { /* storage blocked: no refocus */ }
    }

    /*
     * Admin pre-filter rules: a flat list (table rows) ordered by dragging a
     * row's handle onto the upper or lower half of another row, or with the
     * arrow keys on the handle. Sends {dropped: true, before_id}.
     */
    function sortableRows(body) {
        const url = (id) => body.dataset.moveUrl.replace('__ID__', id);
        const error = $('[data-sortable-error]');
        const rows = () => $$('tr[data-sort-id]', body);
        const idOf = (row) => (row ? Number(row.dataset.sortId) : null);

        if (rows().length < 2) return;
        $$('[data-sort-handle]', body).forEach((h) => { h.hidden = false; });
        const hint = $('[data-sortable-hint]');
        if (hint) hint.hidden = false;

        refocusMoved('rule-moved', (id) => {
            const row = $(`tr[data-sort-id="${CSS.escape(id)}"]`, body);
            return row && { row, handle: $('[data-sort-handle]', row) };
        });

        const send = (row, beforeRow) => {
            const list = rows();
            if ((list[list.indexOf(row) + 1] || null) === beforeRow) return; // Dropped where it already is.
            saveMove(body, url(idOf(row)), { dropped: true, before_id: idOf(beforeRow) }, error, 'rule-moved', idOf(row));
        };

        body.addEventListener('keydown', (e) => {
            const handle = e.target.closest('[data-sort-handle]');
            if (!handle) return;
            const row = handle.closest('tr');
            const list = rows();
            const i = list.indexOf(row);
            if (e.key === 'ArrowUp' && i > 0) { e.preventDefault(); send(row, list[i - 1]); }
            if (e.key === 'ArrowDown' && i < list.length - 1) { e.preventDefault(); send(row, list[i + 2] || null); }
        });

        let drag = null;
        const clearMarks = () => $$('.drop-before, .drop-after', body).forEach((el) => el.classList.remove('drop-before', 'drop-after'));

        body.addEventListener('pointerdown', (e) => {
            const handle = e.target.closest('[data-sort-handle]');
            if (!handle || e.button !== 0) return;
            e.preventDefault();
            handle.setPointerCapture(e.pointerId);
            drag = { row: handle.closest('tr'), target: null, zone: null, startY: e.clientY, moved: false };
        });

        body.addEventListener('pointermove', (e) => {
            if (!drag) return;
            if (!drag.moved && Math.abs(e.clientY - drag.startY) < 4) return;
            if (!drag.moved) { drag.moved = true; drag.row.classList.add('is-dragging'); body.classList.add('is-dragging-tree'); }

            clearMarks();
            drag.target = null;
            const row = document.elementFromPoint(e.clientX, e.clientY)?.closest('tr[data-sort-id]');
            if (row && row !== drag.row && body.contains(row)) {
                const box = row.getBoundingClientRect();
                drag.zone = e.clientY < box.top + box.height / 2 ? 'before' : 'after';
                drag.target = row;
                row.classList.add('drop-' + drag.zone);
            }
            if (e.clientY < 60) window.scrollBy(0, -12);
            else if (e.clientY > window.innerHeight - 60) window.scrollBy(0, 12);
        });

        const end = (cancel) => {
            if (!drag) return;
            const { row, target, zone, moved } = drag;
            row.classList.remove('is-dragging');
            body.classList.remove('is-dragging-tree');
            clearMarks();
            drag = null;
            if (cancel || !moved || !target) return;

            if (zone === 'before') return send(row, target);
            const list = rows();
            const next = list.slice(list.indexOf(target) + 1).find((r) => r !== row);
            send(row, next || null);
        };
        body.addEventListener('pointerup', () => end(false));
        body.addEventListener('pointercancel', () => end(true));
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') end(true); });
    }

    /*
     * Admin queue tree: drag a queue by its handle (pointer events, so mouse and
     * touch both work) or use the arrow keys on the handle. Every move is sent
     * as {parent_id, before_id} and the page reloads to show the new totals.
     */
    function queueTree(tree) {
        const url = (id) => tree.dataset.moveUrl.replace('__ID__', id);
        const error = $('[data-queue-dnd-error]');
        const itemOf = (el) => el && el.closest('li[data-queue-id]');
        const idOf = (li) => (li ? Number(li.dataset.queueId) : null);
        const parentOf = (li) => (li.dataset.parentId ? Number(li.dataset.parentId) : null);
        const siblings = (li) => Array.from(li.parentElement.children).filter((el) => el.matches('li[data-queue-id]'));

        $$('[data-queue-handle]', tree).forEach((h) => { h.hidden = false; });
        const hint = $('[data-queue-dnd-hint]');
        if (hint) hint.hidden = false;

        refocusMoved('queue-moved', (id) => {
            const li = $(`li[data-queue-id="${CSS.escape(id)}"]`, tree);
            return li && { row: li, handle: $('[data-queue-handle]', li) };
        });

        function send(li, parentId, beforeId) {
            saveMove(tree, url(idOf(li)), { parent_id: parentId, before_id: beforeId ?? null }, error, 'queue-moved', idOf(li));
        }

        // ---- Keyboard on the handle.
        tree.addEventListener('keydown', (e) => {
            const handle = e.target.closest('[data-queue-handle]');
            if (!handle) return;
            const li = itemOf(handle);
            const list = siblings(li);
            const i = list.indexOf(li);
            let move = null;

            if (e.key === 'ArrowUp' && i > 0) move = [parentOf(li), idOf(list[i - 1])];
            if (e.key === 'ArrowDown' && i < list.length - 1) move = [parentOf(li), idOf(list[i + 2]) ?? null];
            if (e.key === 'ArrowRight' && i > 0) move = [idOf(list[i - 1]), null];
            if (e.key === 'ArrowLeft' && parentOf(li) !== null) {
                const parent = itemOf(li.parentElement);
                const outer = siblings(parent);
                move = [parentOf(parent), idOf(outer[outer.indexOf(parent) + 1]) ?? null];
            }
            if (move) { e.preventDefault(); send(li, move[0], move[1]); }
        });

        // ---- Pointer dragging.
        let drag = null;

        const clearMarks = () => $$('.drop-before, .drop-after, .drop-inside', tree)
            .forEach((el) => el.classList.remove('drop-before', 'drop-after', 'drop-inside'));

        // A handle inside <summary> must not fold the branch.
        tree.addEventListener('click', (e) => { if (e.target.closest('[data-queue-handle]')) e.preventDefault(); });

        tree.addEventListener('pointerdown', (e) => {
            const handle = e.target.closest('[data-queue-handle]');
            if (!handle || e.button !== 0) return;
            e.preventDefault();
            handle.setPointerCapture(e.pointerId);
            drag = { li: itemOf(handle), handle, target: null, zone: null, startY: e.clientY, moved: false };
        });

        tree.addEventListener('pointermove', (e) => {
            if (!drag) return;
            if (!drag.moved && Math.abs(e.clientY - drag.startY) < 4) return;
            if (!drag.moved) { drag.moved = true; drag.li.classList.add('is-dragging'); tree.classList.add('is-dragging-tree'); }

            clearMarks();
            drag.target = null;
            const card = document.elementFromPoint(e.clientX, e.clientY)?.closest('.queue-card');
            const li = itemOf(card);
            // Nowhere inside the dragged branch itself.
            if (li && !drag.li.contains(li) && tree.contains(li)) {
                const box = card.getBoundingClientRect();
                const y = (e.clientY - box.top) / box.height;
                drag.zone = y < 0.3 ? 'before' : (y > 0.7 ? 'after' : 'inside');
                drag.target = li;
                card.classList.add('drop-' + drag.zone);
            }

            // Scroll when near the window edge.
            if (e.clientY < 60) window.scrollBy(0, -12);
            else if (e.clientY > window.innerHeight - 60) window.scrollBy(0, 12);
        });

        const end = (cancel) => {
            if (!drag) return;
            const { li, target, zone, moved } = drag;
            drag.li.classList.remove('is-dragging');
            tree.classList.remove('is-dragging-tree');
            clearMarks();
            drag = null;
            if (cancel || !moved || !target) return;

            if (zone === 'inside') return send(li, idOf(target), null);
            if (zone === 'before') return send(li, parentOf(target), idOf(target));
            // After: in front of the target's next sibling that is not the dragged queue.
            const next = siblings(target).slice(siblings(target).indexOf(target) + 1).find((s) => s !== li);
            send(li, parentOf(target), next ? idOf(next) : null);
        };
        tree.addEventListener('pointerup', () => end(false));
        tree.addEventListener('pointercancel', () => end(true));
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') end(true); });
    }

    // Administration → Updates: asks the server for one step after the other and
    // ticks them off. On an error the "Continue" and "Roll back" buttons appear.
    function updateRunner(box) {
        const steps = $$('[data-step]', box).map((li) => li.dataset.step);
        const error = $('[data-update-error]', box);
        const show = (next, progress) => {
            const current = steps.indexOf(next);
            $$('[data-step]', box).forEach((li, i) => {
                li.classList.toggle('is-done', current === -1 || i < current);
                li.classList.toggle('is-current', i === current);
                $('[data-progress]', li).textContent = i === current && progress ? ` ${progress} %` : '';
            });
        };
        const run = () => fetch(box.dataset.updateRunner, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content },
        }).then(async (response) => {
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || `${response.status} ${response.statusText}`);
            if (data.status !== 'running') { busy = false; window.location.reload(); return; }
            show(data.next, data.progress);
            run();
        }).catch((e) => {
            error.textContent = e.message;
            error.hidden = false;
            busy = false;
            box.classList.add('is-stalled');
        });
        let busy = true;
        window.addEventListener('beforeunload', (e) => { if (busy) e.preventDefault(); });
        run();
    }
})();
