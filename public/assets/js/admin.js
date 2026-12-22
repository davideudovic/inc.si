/* Incrementum admin - no dependencies. */
(() => {
'use strict';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const ADMIN = document.body.dataset.adminBase || '/humanadminportal/';
const csrf = () => $('meta[name="csrf-token"]')?.content || '';
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function slugify(t) {
    const map = { č: 'c', ć: 'c', š: 's', ž: 'z', đ: 'dj', ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss' };
    return t.toLowerCase().replace(/[čćšžđäöüß]/g, (c) => map[c])
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

async function post(url, data) {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.entries(data || {}).forEach(([k, v]) => fd.append(k, v));
    if (!fd.has('_csrf')) fd.append('_csrf', csrf());
    const r = await fetch(url, { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    return r.json();
}

/* ---------- Confirmations & bulk select ---------- */
document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
});
$$('[data-confirm-click]').forEach((b) => b.addEventListener('click', (e) => { if (!confirm(b.dataset.confirmClick)) e.preventDefault(); }));
/* Bulk selection: checkboxes may live inside the form or point to it with form="id". */
const bulkBoxes = (form) => [...new Set([...$$('input[name="ids[]"]', form), ...(form.id ? $$(`input[name="ids[]"][form="${form.id}"]`) : [])])];
$$('[data-check-all]').forEach((cb) => {
    const form = cb.closest('form');
    const counter = $('[data-selected-count]', form);
    const sync = () => { if (counter) counter.textContent = `${bulkBoxes(form).filter((c) => c.checked).length} selected`; };
    cb.addEventListener('change', () => { bulkBoxes(form).forEach((c) => { c.checked = cb.checked; }); sync(); });
    bulkBoxes(form).forEach((c) => c.addEventListener('change', sync));
});

/* ---------- 404 & Redirects: click a path to slide open its latest hits (time, IP, browser) ---------- */
$$('.nf-toggle').forEach((btn) => btn.addEventListener('click', async () => {
    const row = document.getElementById(btn.getAttribute('aria-controls'));
    const body = row && $('.nf-hits-body', row);
    if (!body) return;
    const open = btn.getAttribute('aria-expanded') !== 'true';
    btn.setAttribute('aria-expanded', String(open));
    if (!open) { body.classList.remove('is-open'); setTimeout(() => { if (btn.getAttribute('aria-expanded') === 'false') row.hidden = true; }, 200); return; }
    row.hidden = false;
    if (!body.dataset.loaded) {
        body.innerHTML = '<p class="muted small">Loading…</p>';
        try {
            const r = await fetch(btn.dataset.hits, { credentials: 'same-origin' });
            body.innerHTML = r.ok ? await r.text() : '<p class="muted small">Could not load the hits. Reload the page and try again.</p>';
            if (r.ok) body.dataset.loaded = '1';
        } catch (e) { body.innerHTML = '<p class="muted small">Could not load the hits. Reload the page and try again.</p>'; }
    }
    requestAnimationFrame(() => body.classList.add('is-open'));
}));
/* "Add to blacklist" buttons submit form#nf-blacklist (they live inside the bulk form, so no nested forms) */
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-blacklist]');
    if (!b) return;
    if (!confirm(`Blacklist ${b.value}? This address will get 403 on the whole site, admin and API included.`)) { e.preventDefault(); return; }
    const f = document.getElementById('nf-blacklist');
    if (f) f.elements.path.value = b.dataset.blacklist;
});

/* ---------- Media picker modal ---------- */
const Picker = {
    open({ kind = '', insert = false, onSelect }) {
        const m = document.createElement('div');
        m.className = 'modal';
        m.innerHTML = `
          <div class="modal-box" role="dialog" aria-modal="true" aria-label="Media library">
            <div class="modal-head">
              <h2>Media library</h2>
              <input type="search" placeholder="Search…" class="picker-search" style="padding:6px 10px;border:1px solid var(--line);border-radius:6px">
              <select class="picker-category inline-select" aria-label="Category"><option value="">All categories</option></select>
              <label class="btn btn-sm btn-secondary">Upload<input type="file" multiple hidden accept="${kind === 'image' ? 'image/*' : 'image/*,video/mp4,video/webm,application/pdf'}"></label>
              <button type="button" class="btn btn-sm btn-link" data-close>Close</button>
            </div>
            <div class="modal-body"><div class="picker-grid"><p class="muted">Loading…</p></div></div>
            <div class="modal-foot">
              ${insert ? '<input type="text" class="picker-alt" placeholder="Alt text (saved to the library)" disabled>' : '<span style="flex:1" class="muted small picker-info"></span>'}
              <button type="button" class="btn btn-primary" data-pick disabled>${insert ? 'Insert' : 'Select'}</button>
            </div>
          </div>`;
        document.body.appendChild(m);
        let items = [];
        let selected = null;
        const grid = $('.picker-grid', m);
        const altInput = $('.picker-alt', m);
        const pickBtn = $('[data-pick]', m);

        const render = () => {
            grid.innerHTML = items.length ? '' : '<p class="muted">No files yet - upload one.</p>';
            items.forEach((it) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'picker-item' + (selected?.id === it.id ? ' is-selected' : '');
                b.title = it.name;
                b.innerHTML = it.kind === 'image'
                    ? `<img src="${esc(it.url)}" alt="" loading="lazy">${it.alt ? '' : '<span class="no-alt">no alt</span>'}`
                    : it.kind === 'document' ? `<span class="media-doc" aria-hidden="true">PDF</span><span class="media-kind">${esc(it.name)}</span>`
                    : `<video src="${esc(it.url)}#t=0.5" preload="metadata" muted></video>`;
                b.addEventListener('click', () => { selected = it; render(); sync(); });
                b.addEventListener('dblclick', () => { selected = it; pick(); });
                grid.appendChild(b);
            });
        };
        const sync = () => {
            pickBtn.disabled = !selected;
            if (altInput) { altInput.disabled = !selected || selected.kind !== 'image'; altInput.value = selected?.alt || ''; }
            const info = $('.picker-info', m);
            if (info && selected) info.textContent = `${selected.name}${selected.width ? ` · ${selected.width}×${selected.height}` : ''}`;
        };
        const catSel = $('.picker-category', m);
        const load = async () => {
            const q = $('.picker-search', m).value;
            const r = await fetch(`${ADMIN}media/picker.json?kind=${encodeURIComponent(kind)}&q=${encodeURIComponent(q)}&category=${encodeURIComponent(catSel.value)}`, { headers: { Accept: 'application/json' } });
            const data = await r.json();
            items = data.items || [];
            if (catSel.options.length === 1 && data.categories) {
                data.categories.forEach((c) => catSel.add(new Option(`${c.name} (${c.items})`, c.id)));
            }
            render();
        };
        catSel.addEventListener('change', () => load());
        const close = () => m.remove();
        const pick = async () => {
            if (!selected) return;
            if (altInput && selected.kind === 'image' && altInput.value.trim() !== (selected.alt || '')) {
                selected.alt = altInput.value.trim();
                await post(`${ADMIN}media/${selected.id}/update`, { alt: selected.alt, title: '' });
            }
            onSelect(selected);
            close();
        };

        let t;
        $('.picker-search', m).addEventListener('input', () => { clearTimeout(t); t = setTimeout(load, 250); });
        $('input[type=file]', m).addEventListener('change', async (e) => {
            const fd = new FormData();
            [...e.target.files].forEach((f) => fd.append('files[]', f));
            if (catSel.value) fd.append('category_id', catSel.value); // upload into the category being browsed
            grid.insertAdjacentHTML('afterbegin', '<p class="muted">Uploading…</p>');
            const res = await post(`${ADMIN}media/upload`, fd);
            if (res.errors?.length) alert(res.errors.join('\n'));
            await load();
            if (res.uploaded?.[0]) { selected = items.find((i) => i.id === res.uploaded[0].id) || null; render(); sync(); altInput?.focus(); }
        });
        $('[data-close]', m).addEventListener('click', close);
        m.addEventListener('click', (e) => { if (e.target === m) close(); });
        document.addEventListener('keydown', function onKey(e) { if (e.key === 'Escape') { close(); document.removeEventListener('keydown', onKey); } });
        pickBtn.addEventListener('click', pick);
        load();
    },
};

/* ---------- Media field (featured image, logos) ---------- */
$$('[data-media-field]').forEach((f) => {
    const input = $('input[type=hidden]', f);
    const preview = $('.media-field-preview', f);
    const clear = $('[data-media-clear]', f);
    $('[data-media-choose]', f).addEventListener('click', () => Picker.open({
        kind: 'image',
        onSelect(it) {
            input.value = it.id;
            preview.innerHTML = `<img src="${esc(it.url)}" alt="">`;
            clear.hidden = false;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    }));
    clear.addEventListener('click', () => {
        input.value = '';
        preview.innerHTML = '<span class="muted small">No image</span>';
        clear.hidden = true;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

/* ---------- Code editor (CodeMirror 6): tabs HTML / CSS / JS, insert image, preview on demand ---------- */
$$('[data-code-editor]').forEach((ed) => {
    const CM = window.CM;
    const form = ed.closest('form');
    const views = {};

    $$('textarea[data-lang]', ed).forEach((ta) => {
        const lang = ta.dataset.lang;
        const dot = $(`[data-tab="${lang}"] [data-dot]`, ed);
        const setDot = () => { if (dot) dot.hidden = ta.value.trim() === ''; };
        setDot();
        if (!CM) { ta.addEventListener('input', setDot); return; } // fallback: plain textarea still works
        const language = lang === 'html' ? CM.html() : lang === 'css' ? CM.css() : CM.javascript();
        const ext = [
            CM.basicSetup,
            CM.keymap.of([CM.indentWithTab, { key: 'Mod-s', preventDefault: true, run: () => { form?.requestSubmit(); return true; } }]),
            CM.EditorView.lineWrapping,
            language,
            CM.EditorView.updateListener.of((u) => {
                if (!u.docChanged) return;
                ta.value = u.state.doc.toString();
                setDot();
                ta.dispatchEvent(new Event('input', { bubbles: true })); // SEO checks + unsaved-changes guard
            }),
            CM.EditorView.contentAttributes.of({ 'aria-label': `${lang.toUpperCase()} code` }),
        ];
        if (ta.hasAttribute('data-readonly')) ext.push(CM.EditorState.readOnly.of(true), CM.EditorView.editable.of(false));
        const view = new CM.EditorView({ doc: ta.value, extensions: ext });
        ta.hidden = true;
        ta.after(view.dom);
        views[lang] = view;
    });

    // Tabs (click + arrow keys).
    const tabs = $$('[data-tab]', ed);
    const show = (k, focus = true) => {
        tabs.forEach((t) => t.setAttribute('aria-selected', String(t.dataset.tab === k)));
        tabs.forEach((t) => { t.tabIndex = t.dataset.tab === k ? 0 : -1; });
        $$('[data-panel]', ed).forEach((p) => { p.hidden = p.dataset.panel !== k; });
        $$('[data-only]', ed).forEach((b) => { b.hidden = b.dataset.only !== k; });
        if (focus) views[k]?.focus();
    };
    tabs.forEach((t, i) => {
        t.addEventListener('click', () => show(t.dataset.tab));
        t.addEventListener('keydown', (e) => {
            const d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
            if (!d) return;
            const n = tabs[(i + d + tabs.length) % tabs.length];
            n.focus();
            show(n.dataset.tab, false);
        });
    });
    show(tabs[0]?.dataset.tab, false);

    // Insert an image/video from the Media library at the cursor (HTML tab).
    $('[data-insert-media]', ed)?.addEventListener('click', () => Picker.open({
        insert: true,
        onSelect(it) {
            const html = it.kind === 'image'
                ? `<img src="${esc(it.url)}" alt="${esc(it.alt)}" data-media-id="${it.id}"${it.width ? ` width="${it.width}" height="${it.height}"` : ''} loading="lazy">`
                : it.kind === 'document' ? `<a href="${esc(it.url)}">${esc(it.name.replace(/\.pdf$/i, ''))} <span class="file-meta">PDF</span></a>`
                : `<video src="${esc(it.url)}" data-media-id="${it.id}" controls preload="metadata"></video>`;
            const v = views.html;
            if (v) {
                v.dispatch(v.state.replaceSelection(html));
                v.focus();
            } else {
                const ta = $('textarea[data-lang="html"]', ed);
                ta.setRangeText(html, ta.selectionStart, ta.selectionEnd, 'end');
                ta.dispatchEvent(new Event('input', { bubbles: true }));
            }
        },
    }));

    // Preview: the form is POSTed into the dialog's sandboxed iframe (button formaction/formtarget).
    const dlg = $('[data-preview-dialog]', ed);
    if (dlg) {
        const frame = $('iframe', dlg);
        $('[data-preview]', ed).addEventListener('click', () => { if (!dlg.open) dlg.showModal(); });
        $('[data-preview-close]', dlg).addEventListener('click', () => dlg.close());
        $$('[data-width]', dlg).forEach((b) => b.addEventListener('click', () => {
            frame.style.width = b.dataset.width;
            $$('[data-width]', dlg).forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
        }));
    }
});

/* ---------- Content form: slug, SERP preview, counters, SEO checks ---------- */
const cf = $('#content-form');
if (cf) {
    const f = (n) => cf.elements[n];
    const catSel = $('[data-category-select]', cf);
    const slugTouched = { v: f('slug').value !== '' };
    const isNew = !f('id').value;
    const siteUrl = cf.dataset.siteUrl;
    const tpl = cf.dataset.titleTemplate;

    const parentSel = $('[data-parent-select]', cf);
    const prefix = () => {
        const pp = parentSel?.selectedOptions[0]?.dataset.path; // a child lives under its parent's URL
        if (pp) return pp.replace(/\/$/, '') + '/';
        const p = catSel.selectedOptions[0]?.dataset.prefix; return '/' + (p ? p + '/' : '');
    };
    parentSel?.addEventListener('change', () => update());
    const slug = () => slugify(f('slug').value || f('title').value);
    const plainBody = () => { const d = document.createElement('div'); d.innerHTML = f('body').value; return d; };

    f('slug').addEventListener('input', () => { slugTouched.v = f('slug').value !== ''; });
    f('slug').addEventListener('blur', () => { if (f('slug').value) f('slug').value = slugify(f('slug').value); update(); });

    function counter(input) {
        const c = input.closest('.field').querySelector('[data-counter]');
        if (!c) return;
        const max = +c.dataset.counter, n = input.value.length;
        c.textContent = `${n} / ${max}`;
        c.className = 'counter' + (n > max ? ' over' : n >= max * 0.6 ? ' good' : '');
    }

    function update() {
        if (isNew && !slugTouched.v) f('slug').placeholder = slugify(f('title').value) || 'auto from title';
        $('[data-slug-prefix]', cf).textContent = prefix();

        const title = f('meta_title').value || tpl.replace('{title}', f('title').value || 'Title').replace('{site}', cf.dataset.siteName).replace('{tagline}', '');
        const body = plainBody();
        const text = body.textContent.replace(/\s+/g, ' ').trim();
        const desc = f('meta_description').value || f('excerpt').value || text.slice(0, 160);
        const path = prefix() + slug();
        $('[data-serp-url]', cf).textContent = (siteUrl.replace(/^https?:\/\//, '') + path).replace(/\//g, ' › ').replace(' ›  › ', ' › ');
        $('[data-serp-title]', cf).textContent = title;
        $('[data-serp-desc]', cf).textContent = desc || 'Add a meta description to control what Google shows here.';
        counter(f('meta_title'));
        counter(f('meta_description'));

        const kw = f('focus_keyword').value.trim().toLowerCase();
        const words = text ? text.split(' ').length : 0;
        const imgs = $$('img', body);
        const firstP = (body.querySelector('p')?.textContent || '').toLowerCase();
        const robots = f('robots').value;
        const noindex = robots === 'noindex' || (robots === 'inherit' && catSel.selectedOptions[0]?.dataset.noindex === '1');
        const checks = [];
        const add = (ok, msg) => checks.push(`<li class="${ok ? 'ok' : 'warn'}">${esc(msg)}</li>`);
        if (noindex) add(false, 'This page is hidden from search engines (noindex).');
        add(f('meta_title').value.length >= 30 && f('meta_title').value.length <= 60, 'Meta title 30–60 characters');
        add(f('meta_description').value.length >= 70 && f('meta_description').value.length <= 160, 'Meta description 70–160 characters');
        add(words >= 300, `Body has ${words} words (aim for 300+)`);
        add(!$('h1', body), 'No extra H1 in body (the title is the H1)');
        add($$('h2', body).length > 0 || words < 300, 'Body uses H2 subheadings');
        add(imgs.every((i) => i.getAttribute('alt')), imgs.length ? 'All images have alt text' : 'No images (consider adding one)');
        add(!!f('featured_media_id').value, 'Featured image set (social sharing)');
        if (kw) {
            add(title.toLowerCase().includes(kw), 'Focus keyword in meta title');
            add(desc.toLowerCase().includes(kw), 'Focus keyword in meta description');
            add(slug().includes(slugify(kw)), 'Focus keyword in URL');
            add(firstP.includes(kw), 'Focus keyword in first paragraph');
        } else {
            add(false, 'Set a focus keyword to get keyword checks');
        }
        $('[data-seo-checks]', cf).innerHTML = checks.join('');
    }

    cf.addEventListener('input', update);
    cf.addEventListener('change', update);
    update();

    // Warn about unsaved changes.
    let dirty = false;
    cf.addEventListener('input', () => { dirty = true; });
    cf.addEventListener('submit', (e) => { if (!e.submitter?.hasAttribute('data-preview')) dirty = false; }); // a preview doesn't save
    addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });
}

/* ---------- Media library: inline alt editing ---------- */
$$('[data-alt-inline]').forEach((form) => {
    const input = $('input[name=alt]', form);
    let saved = input.value;
    const save = async () => {
        if (input.value.trim() === saved) return;
        const res = await post(form.action, { alt: input.value.trim(), _csrf: $('input[name=_csrf]', form).value });
        if (res.ok) {
            saved = res.alt;
            input.classList.toggle('is-missing', saved === '');
            input.classList.add('is-saved');
            setTimeout(() => input.classList.remove('is-saved'), 1200);
        }
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); save(); });
    input.addEventListener('blur', save);
});

/* ---------- Media library: drag & drop upload ---------- */
$$('[data-dropzone]').forEach((dz) => {
    const input = $('input[type=file]', dz);
    input.addEventListener('change', () => { if (input.files.length) { dz.querySelector('p').textContent = 'Uploading…'; dz.submit(); } });
    ['dragenter', 'dragover'].forEach((ev) => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.remove('is-over'); }));
    dz.addEventListener('drop', (e) => { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); });
});

/* ---------- Settings: number format preview ---------- */
const dec = $('[data-num="dec"]'), thou = $('[data-num="thou"]'), prev = $('[data-num-preview]');
if (dec && thou && prev) {
    const upd = () => {
        const t = thou.value === 'space' ? ' ' : thou.value;
        prev.textContent = '1234567'.replace(/\B(?=(\d{3})+(?!\d))/g, t) + dec.value + '89';
    };
    dec.addEventListener('change', upd); thou.addEventListener('change', upd); upd();
}

// Icon browser (Media → Icons): search Tabler icons, click to copy the {icon:name} placeholder.
$$('[data-icon-browser]').forEach(async (box) => {
    const q = box.querySelector('[data-icon-q]');
    const cat = box.querySelector('[data-icon-cat]');
    const grid = box.querySelector('[data-icon-grid]');
    const status = box.querySelector('[data-icon-status]');
    const LIMIT = 240;
    let icons = {};
    try {
        icons = await (await fetch(box.dataset.src, { credentials: 'same-origin' })).json();
    } catch (e) {
        status.textContent = 'Icons could not be loaded. Reload the page.';
        return;
    }
    const names = Object.keys(icons);
    [...new Set(names.map((n) => icons[n][0]).filter(Boolean))].sort().forEach((c) => cat.add(new Option(c, c)));
    const svg = (inner) => '<svg class="icon" xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + inner + '</svg>';
    let copied = null;
    const render = () => {
        const terms = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const c = cat.value;
        const hits = names.filter((n) => (!c || icons[n][0] === c)
            && terms.every((t) => n.includes(t) || icons[n][1].toLowerCase().includes(t)));
        // Rank: name starts with the term, then name contains it, then tag-only matches; shorter names first.
        const rank = (n) => (terms.length ? (n.startsWith(terms[0]) ? 0 : terms.every((t) => n.includes(t)) ? 1 : 2) : 0);
        if (terms.length) hits.sort((a, b) => rank(a) - rank(b) || a.length - b.length);
        grid.innerHTML = hits.slice(0, LIMIT).map((n) =>
            `<button type="button" class="icon-cell${n === copied ? ' is-copied' : ''}" data-name="${n}" title="{icon:${n}}">${svg(icons[n][2])}<span>${n}</span></button>`).join('');
        status.textContent = hits.length > LIMIT
            ? `Showing ${LIMIT} of ${hits.length} icons. Narrow the search to see more.`
            : `${hits.length} icon${hits.length === 1 ? '' : 's'}.`;
    };
    let timer;
    q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(render, 120); });
    cat.addEventListener('change', render);
    grid.addEventListener('click', async (e) => {
        const b = e.target.closest('.icon-cell');
        if (!b) return;
        copied = b.dataset.name;
        const code = `{icon:${copied}}`;
        grid.querySelectorAll('.icon-cell').forEach((x) => x.classList.toggle('is-copied', x === b));
        try {
            await navigator.clipboard.writeText(code);
            status.textContent = `Copied ${code}. Paste it into the content.`;
        } catch (err) {
            status.textContent = `Copy this placeholder: ${code}`;
        }
    });
    render();
});

// My account: ask for the current password only when the email changes; show/hide password fields; match check.
$$('#profile input[name="email"][data-original]').forEach((email) => {
    const box = $('[data-email-password]');
    const pw = box?.querySelector('input');
    const sync = () => {
        const changed = email.value.trim().toLowerCase() !== email.dataset.original.toLowerCase();
        box.hidden = !changed;
        pw.required = changed;
    };
    email.addEventListener('input', sync);
    sync();
});
$$('[data-pw-show]').forEach((cb) => cb.addEventListener('change', () => {
    cb.closest('form').querySelectorAll('input[name$="_password"]').forEach((i) => { i.type = cb.checked ? 'text' : 'password'; });
}));
$$('[data-pw-confirm]').forEach((confirm) => {
    const first = confirm.closest('form').querySelector('[data-pw-new]');
    const check = () => confirm.setCustomValidity(confirm.value && confirm.value !== first.value ? 'The passwords are not the same.' : '');
    confirm.addEventListener('input', check);
    first.addEventListener('input', check);
});

/* ---------- Filters submit on change; read-only URL fields select on click (no inline handlers: CSP) ---------- */
$$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
$$('[data-select-on-click]').forEach((el) => el.addEventListener('click', () => el.select()));
// <button data-copy="#id">: copies the field's text (Admin → API prompt).
$$('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
    const el = document.querySelector(btn.dataset.copy);
    if (!el) return;
    const label = btn.textContent;
    try { await navigator.clipboard.writeText(el.value ?? el.textContent); } catch (e) { el.select(); document.execCommand('copy'); }
    btn.textContent = 'Copied';
    setTimeout(() => { btn.textContent = label; }, 2000);
}));

/* Admin → API → Create a key: the "I understand" box only for a permanent key (required then) */
$$('[data-api-understand]').forEach((box) => {
    const radios = $$('[data-api-access]', box.form);
    const tick = box.querySelector('input');
    const sync = () => {
        const permanent = radios.some((r) => r.checked && r.value === 'permanent');
        box.hidden = !permanent;
        tick.required = permanent;
    };
    radios.forEach((r) => r.addEventListener('change', sync));
    sync();
});

/* ---------- User form: "Author" role = profile only (no email/password required) ---------- */
/* Users: "Available to contact" shows the contact fields (values are kept and saved while hidden) */
$$('[data-contact-toggle]').forEach((box) => {
    const fields = box.form.querySelector('[data-contact-fields]');
    box.addEventListener('change', () => { fields.hidden = !box.checked; });
});

$$('[data-role-select]').forEach((sel) => {
    const form = sel.form;
    const sync = () => {
        const author = sel.value === 'author';
        $$('[data-signin-only]', form).forEach((el) => { el.hidden = author; });
        $$('[data-author-only]', form).forEach((el) => { el.hidden = !author; });
        const invite = form.querySelector('[data-invite]');
        const byLink = !!(invite && invite.checked);
        $$('[data-signin-required]', form).forEach((el) => { el.required = !author && !(byLink && el.hasAttribute('data-password')); });
        $$('[data-password-field]', form).forEach((el) => { el.style.display = byLink ? 'none' : ''; });
    };
    sel.addEventListener('change', sync);
    const invite = form.querySelector('[data-invite]');
    if (invite) { invite.addEventListener('change', sync); sync(); }
});
})();

/* ---------- Session timeout (CRM pattern: "Si še tukaj?" / "Seja je potekla") ----------
   Warns 2 min before the idle session expires. If it expires, the page stays open (no redirect)
   so unsaved work isn't lost; after re-login in another tab, "Check session" refreshes the CSRF
   tokens on this page so pending forms submit normally. */
(() => {
    const body = document.body;
    if (!body.dataset.sessionRemaining) return;
    const ADMIN = body.dataset.adminBase;
    const WARN_AT = 120;
    const warn = document.getElementById('session-warning');
    const expired = document.getElementById('session-expired');
    const countdown = warn.querySelector('[data-session-countdown]');
    let deadline = Date.now() + (+body.dataset.sessionRemaining) * 1000;
    let checking = false;

    const left = () => Math.round((deadline - Date.now()) / 1000);
    const setCsrf = (t) => {
        document.querySelectorAll('input[name="_csrf"]').forEach((i) => { i.value = t; });
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', t);
    };
    const status = async () => {
        const r = await fetch(`${ADMIN}session`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        return r.json();
    };
    const apply = (s) => {
        deadline = Date.now() + s.remaining * 1000;
        if (s.authenticated) { if (s.csrf) setCsrf(s.csrf); warn.hidden = true; expired.hidden = true; }
        return s.authenticated;
    };

    setInterval(async () => {
        const l = left();
        if (!warn.hidden) countdown.textContent = Math.max(0, l);
        if (checking || !expired.hidden || l > WARN_AT) return;
        checking = true;
        try {
            const s = await status(); // another tab may have extended the session
            if (!apply(s)) { warn.hidden = true; expired.hidden = false; }
            else if (s.remaining <= WARN_AT) { warn.hidden = false; countdown.textContent = s.remaining; warn.querySelector('[data-session-extend]').focus(); }
        } catch (e) { /* offline: try again next tick */ }
        checking = false;
    }, 1000);

    warn.querySelector('[data-session-extend]').addEventListener('click', async () => {
        const fd = new FormData();
        fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
        const r = await fetch(`${ADMIN}session/extend`, { method: 'POST', body: fd, credentials: 'same-origin' });
        const s = await r.json();
        if (s.authenticated) { deadline = Date.now() + s.remaining * 1000; warn.hidden = true; }
        else { warn.hidden = true; expired.hidden = false; }
    });
    warn.querySelector('[data-session-logout]').addEventListener('click', () => {
        document.querySelector('.sidebar-user form')?.submit();
    });
    expired.querySelector('[data-session-check]').addEventListener('click', async (e) => {
        const ok = apply(await status());
        e.target.textContent = ok ? 'Session OK' : 'Still signed out - sign in first';
        setTimeout(() => { e.target.textContent = 'Check session'; }, 2000);
    });

    // API key permissions: "only content of the fixed author" needs an author.
    document.querySelectorAll('[data-api-author]').forEach(sel => {
        const form = sel.closest('form');
        const sync = () => form.querySelectorAll('[data-needs-author]').forEach(r => {
            r.disabled = sel.value === '';
            if (r.disabled && r.checked) {
                const own = form.querySelector('input[name="edit_scope"][value="own"]');
                if (own) own.checked = true;
            }
        });
        sel.addEventListener('change', sync);
        sync();
    });

    // Statistics chart (Dashboard, Admin → Statistics): ApexCharts 4.7 (MIT), loaded only when a chart is on the page.
    const statCharts = document.querySelectorAll('[data-stats-chart]');
    if (statCharts.length) {
        const draw = () => statCharts.forEach((el) => {
            const d = JSON.parse(el.dataset.statsChart);
            const nf = new Intl.NumberFormat('sl-SI');
            el.innerHTML = '';
            new window.ApexCharts(el, {
                chart: { type: 'area', height: 300, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', animations: { enabled: false } },
                series: [{ name: 'Page views', data: d.views }, { name: 'Visitors', data: d.visitors }],
                xaxis: { categories: d.days, type: 'category', tickAmount: Math.min(10, d.days.length),
                         labels: { rotate: 0, formatter: (v) => { if (!v) return ''; if (d.hourly) return `${+v}h`; const [y, m, dd] = String(v).split('-'); return `${+dd}. ${+m}.`; } } },
                yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (v) => nf.format(Math.round(v)) } },
                colors: ['#4D6070', '#B08A2A'],
                stroke: { width: [2, 2], curve: 'straight', dashArray: [0, 4] },
                fill: { type: 'solid', opacity: [0.12, 0] },
                dataLabels: { enabled: false },
                grid: { borderColor: '#E8ECEF', strokeDashArray: 3 },
                legend: { position: 'top', horizontalAlign: 'left' },
                tooltip: { shared: true, x: { formatter: (v, o) => { const s = d.days[o.dataPointIndex] || ''; if (d.hourly) return s ? `${s}:00-${s}:59` : ''; const [y, m, dd] = s.split('-'); return s ? `${+dd}. ${+m}. ${y}` : ''; } },
                           y: { formatter: (v) => nf.format(v) } },
            }).render();
        });
        if (window.ApexCharts) draw();
        else {
            const s = document.createElement('script');
            s.src = '/assets/vendor/apexcharts/apexcharts.min.js';
            s.onload = draw;
            document.head.appendChild(s);
        }
    }

    // Dashboard: current active users, refreshed every 30 s while the tab is visible.
    const live = document.querySelector('[data-active-users]');
    if (live) {
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const refresh = () => {
            if (document.visibilityState !== 'visible') return;
            fetch(live.dataset.activeUsers, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : null)).then((d) => {
                    if (!d) return;
                    live.querySelector('[data-active-count]').textContent = d.count;
                    live.querySelector('[data-active-pages]').innerHTML = d.pages.length
                        ? d.pages.map((p) => `<li><a href="${esc(p.path)}" target="_blank" rel="noopener">${esc(p.title || p.path)}</a><span class="num">${p.n}</span></li>`).join('')
                        : '<li class="muted">Nobody on the site right now.</li>';
                }).catch(() => {});
        };
        setInterval(refresh, 30000);
        document.addEventListener('visibilitychange', refresh);
    }

})();
