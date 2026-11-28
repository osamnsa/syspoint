/* Project Hub front-end. Vanilla JS + SweetAlert2. No inline scripts (strict CSP). */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const el = (tag, attrs = {}, ...kids) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) k === 'class' ? (n.className = v) : n.setAttribute(k, v);
    kids.flat().forEach(c => n.append(c));
    return n;
  };
  // A toast must never replace a dialog the user is reading (SweetAlert shows one popup at a time).
  const toast = (icon, title) => (Swal.isVisible() && !Swal.getPopup().classList.contains('swal2-toast')) ? Promise.resolve() : Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 4500, timerProgressBar: true });

  /* ---- server flash messages ---- */
  (async () => {
    let msgs = [];
    try { msgs = JSON.parse($('#flash-data')?.dataset.flash || '[]'); } catch { /* ignore */ }
    for (const [type, text] of msgs) {
      if (type === 'error') await Swal.fire({ icon: 'error', title: 'Please check', text, confirmButtonText: 'OK' });
      else await toast(type === 'success' ? 'success' : 'info', text);
    }
  })();

  /* ---- confirmations, rejection reasons, double-submit guard ---- */
  document.addEventListener('submit', async ev => {
    const form = ev.target, sub = ev.submitter;
    if (ev.defaultPrevented || form.dataset.passed) return;             // handled elsewhere, or already confirmed
    const needsReason = sub && sub.hasAttribute('data-needs-reason');
    const msg = (sub && sub.dataset.confirm) || form.dataset.confirm;
    if (!needsReason && !msg) return lock(form);
    ev.preventDefault();

    let res;
    if (needsReason && sub.dataset.categories) {
      const cats = JSON.parse(sub.dataset.categories);
      const sel = el('select', { id: 'rej-cat', class: 'swal2-select', 'aria-label': 'Reason category' }, ...Object.entries(cats).map(([k, v]) => el('option', { value: k }, v)));
      const ta = el('textarea', { id: 'rej-note', class: 'swal2-textarea', maxlength: 1000, 'aria-label': 'Explanation', placeholder: 'Tell the student what to change' });
      res = await Swal.fire({
        title: 'Why not index this topic?', text: 'The student will see this.', html: el('div', {}, sel, ta), showCancelButton: true, confirmButtonText: 'Do not index', customClass: { confirmButton: 'swal-danger' },
        preConfirm: () => { if (ta.value.trim().length < 10) { Swal.showValidationMessage('Please give at least 10 characters.'); return false; } return { cat: sel.value, note: ta.value.trim() }; },
      });
      if (res.isConfirmed) { form.elements.note.value = res.value.note; form.elements.category.value = res.value.cat; }
    } else if (needsReason) {
      res = await Swal.fire({
        title: sub.dataset.reasonTitle || 'Reason for rejecting', text: sub.dataset.reasonText || 'The student will see this.', input: 'textarea', inputAttributes: { maxlength: 500, 'aria-label': 'Reason' },
        inputValidator: v => ((v || '').trim().length < 10 ? 'Please give at least 10 characters.' : undefined),
        showCancelButton: true, confirmButtonText: sub.dataset.reasonButton || 'Reject', customClass: sub.hasAttribute('data-reason-neutral') ? {} : { confirmButton: 'swal-danger' },
      });
      if (res.isConfirmed) form.elements.note.value = res.value.trim();
    } else {
      const danger = form.hasAttribute('data-danger') || (sub && sub.hasAttribute('data-danger'));
      res = await Swal.fire({
        title: msg, icon: danger ? 'warning' : 'question', showCancelButton: true,
        confirmButtonText: (sub && sub.dataset.confirmButton) || form.dataset.confirmButton || 'Yes',
        customClass: danger ? { confirmButton: 'swal-danger' } : {},
      });
    }
    if (!res.isConfirmed) return;
    form.dataset.passed = '1';
    sub ? form.requestSubmit(sub) : form.requestSubmit();
    lock(form);
  });
  function lock(form) { setTimeout(() => $$('button', form).forEach(b => (b.disabled = true)), 0); }
  window.addEventListener('pageshow', e => { if (e.persisted) $$('form').forEach(f => { delete f.dataset.passed; $$('button', f).forEach(b => (b.disabled = false)); }); });

  /* ---- Institution > Faculty > Department selects ---- */
  $$('[data-hier]').forEach(box => {
    let tree = [];
    try { tree = JSON.parse($('#tree-data').textContent); } catch { /* ignore */ }
    const sel = { inst: $('[data-h=inst]', box), fac: $('[data-h=fac]', box), dep: $('[data-h=dep]', box) };
    const fill = (s, items, ph) => {
      s.replaceChildren(el('option', { value: '' }, ph), ...items.map(x => el('option', { value: x.id }, x.name)));
    };
    const faculties = () => (tree.find(i => String(i.id) === sel.inst.value) || { faculties: [] }).faculties;
    const depts = () => (faculties().find(f => String(f.id) === sel.fac.value) || { departments: [] }).departments;
    const levelSel = $('[data-level-select]', box.closest('form') || document);
    const setLevels = () => {
      if (!levelSel) return;
      const inst = tree.find(i => String(i.id) === sel.inst.value);
      const keep = levelSel.value || levelSel.dataset.selectedLevel || '';
      levelSel.replaceChildren(el('option', { value: '' }, inst ? 'Choose your level' : 'Choose your institution first'), ...(inst ? inst.levels : []).map(l => el('option', { value: l.code }, l.label)));
      if ([...levelSel.options].some(o => o.value === keep)) levelSel.value = keep;
    };
    sel.inst.onchange = () => { fill(sel.fac, faculties(), 'Select…'); setLevels(); sel.fac.onchange(); };
    sel.fac.onchange = () => { fill(sel.dep, depts(), 'Select…'); sel.dep.dispatchEvent(new Event('change', { bubbles: true })); };
    fill(sel.inst, tree, 'Select…');
    const want = box.dataset.selected;
    if (want) for (const i of tree) for (const f of i.faculties) if (f.departments.some(d => String(d.id) === want)) {
      sel.inst.value = i.id; sel.inst.onchange(); sel.fac.value = f.id; sel.fac.onchange(); sel.dep.value = want;
    }
    if (!sel.inst.value && tree.length === 1) { sel.inst.value = tree[0].id; sel.inst.onchange(); }
    if (!sel.fac.value && sel.fac.options.length === 2) { sel.fac.value = sel.fac.options[1].value; sel.fac.onchange(); }
    if (!sel.dep.value && sel.dep.options.length === 2) sel.dep.value = sel.dep.options[1].value;
  });

  /* ---- live duplicate check on the submit page ---- */
  const cfg = $('#check-config');
  if (cfg) {
    const box = $('#check'), dep = $('#department_id');
    let timer, ctl, warned = false;
    const bar = (label, v) => el('span', { class: 'mrow' }, label + ' ', el('meter', { min: 0, max: 1, value: v, low: .4, high: .6, optimum: 0 }), ` ${Math.round(v * 100)}%`);
    const render = (d, auto = false) => {
      box.replaceChildren();
      if (d.exact) box.append(el('p', { class: 'notice err' }, `A topic with this title already exists in the department: “${d.exact.title}”. You cannot submit it again.`));
      if (d.pending_conflict) box.append(el('p', { class: 'notice' }, 'A very similar topic is already waiting for review. A reviewer will compare them.'));
      if (!d.matches.length && !d.exact && !d.pending_conflict) { box.append(el('p', { class: 'ok' }, '✓ Nothing similar found in the archive.')); return; }
      if (d.matches.length) box.append(el('h2', {}, 'Similar work already in the archive'));
      d.matches.forEach(m => box.append(el('div', { class: 'sim ' + m.band },
        el('a', { href: cfg.dataset.topic + m.id, target: '_blank', rel: 'noopener' }, m.title),
        el('span', { class: 'badge b-' + m.band }, { high: 'Very close', possible: 'Possible match', low: 'Weak match' }[m.band]),
        el('div', { class: 'muted small' }, `${m.author}${m.year ? ' · ' + m.year : ''} · ${m.dname}, ${m.iname}`),
        el('div', { class: 'small' }, bar('Same words', m.wording), ' ', bar('Same meaning', m.meaning)),
        m.ai_reason ? el('div', { class: 'small ai' }, '🤖 ' + m.ai_reason) : '')));
      if (d.ai) box.prepend(el('p', { class: 'small muted' }, '🤖 AI-assisted check'));
      if (d.matches.some(m => m.band === 'high') && !warned && !auto) { warned = true; toast('warning', 'This looks very close to existing work.'); }
    };
    const run = async (auto = false, deep = false) => {
      const title = $('#title').value.trim();
      if (!dep.value || title.length < 6) { box.hidden = true; return; }
      ctl?.abort(); ctl = new AbortController();
      try {
        const r = await fetch(cfg.dataset.url, {
          method: 'POST', signal: ctl.signal, credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF': cfg.dataset.csrf },
          body: JSON.stringify({ department_id: dep.value, scope: $('#scope').value, deep, title, abstract: $('#abstract').value, keywords: $('#keywords').value }),
        });
        if (r.status === 429) { box.hidden = false; box.replaceChildren(el('p', { class: 'muted' }, 'Too many checks. Wait a moment.')); return; }
        if (!r.ok) return;
        const d = await r.json();
        box.hidden = false; render(d, auto);
        if (deep && d.ai_limited) toast('info', 'AI checks are limited per hour. Showing the quick check.');
      } catch (e) { if (e.name !== 'AbortError') box.hidden = true; }
    };
    const later = () => { clearTimeout(timer); timer = setTimeout(() => run(), 500); };
    ['#title', '#abstract', '#keywords'].forEach(s => $(s).addEventListener('input', later));
    $('#scope').addEventListener('change', () => run());
    dep.addEventListener('change', () => run());
    if ($('#title').value) run(true);
    const deepBtn = $('#deep');
    if (deepBtn) deepBtn.addEventListener('click', async () => {
      deepBtn.disabled = true; const old = deepBtn.textContent; deepBtn.textContent = 'Checking…';
      await run(false, true); deepBtn.textContent = old; deepBtn.disabled = false;
    });
  }

  /* ---- search type-ahead (combobox) ---- */
  $$('form[data-suggest]').forEach(form => {
    const input = $('input[name=q]', form), list = $('.suggest', form);
    let timer, ctl, items = [], active = -1;
    const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; input.removeAttribute('aria-activedescendant'); };
    const mark = i => {
      active = i;
      $$('li', list).forEach((li, n) => li.setAttribute('aria-selected', n === i ? 'true' : 'false'));
      i >= 0 ? input.setAttribute('aria-activedescendant', 'sg-' + i) : input.removeAttribute('aria-activedescendant');
    };
    const open = rows => {
      items = rows;
      list.replaceChildren(...rows.map((r, i) => {
        const li = el('li', { id: 'sg-' + i, role: 'option', 'aria-selected': 'false' }, r.title);
        li.addEventListener('mousedown', e => { e.preventDefault(); location.href = form.dataset.topic + r.id; });
        return li;
      }));
      list.hidden = !rows.length; input.setAttribute('aria-expanded', rows.length ? 'true' : 'false'); active = -1;
    };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) return close();
      timer = setTimeout(async () => {
        ctl?.abort(); ctl = new AbortController();
        try {
          const all = (form.elements.levels && (form.elements.levels.type === 'checkbox' ? form.elements.levels.checked : form.elements.levels.value === 'all')) ? '&levels=all' : '';
          const r = await fetch(form.dataset.suggest + '?q=' + encodeURIComponent(q) + all, { signal: ctl.signal, credentials: 'same-origin' });
          if (r.ok) open((await r.json()).suggestions);
        } catch { /* aborted or offline: no suggestions */ }
      }, 150);
    });
    input.addEventListener('keydown', e => {
      if (list.hidden) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); mark((active + 1) % items.length); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark((active - 1 + items.length) % items.length); }
      else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); location.href = form.dataset.topic + items[active].id; }
      else if (e.key === 'Escape') close();
    });
    input.addEventListener('blur', () => setTimeout(close, 120));
  });

  /* ---- fresh topic ideas ---- */
  const ideas = $('#ideas-form');
  if (ideas) {
    const out = $('#idea-out'), go = $('#idea-go');
    ideas.addEventListener('submit', async ev => {
      ev.preventDefault();
      go.disabled = true; out.replaceChildren();
      Swal.fire({ title: 'Thinking up topics…', text: 'Checking each one against the archive.', allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading() });
      let r, d;
      try {
        r = await fetch(ideas.dataset.url, {
          method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': ideas.dataset.csrf },
          body: JSON.stringify({ level: $('#idea-level').value, interests: $('#idea-interests').value }),
        });
        d = await r.json();
      } catch { r = { ok: false, status: 0 }; d = {}; }
      go.disabled = false;
      if (!r.ok) {
        const limited = r.status === 429;
        return Swal.fire({
          icon: limited ? 'info' : 'error', title: limited ? 'Slow down a little' : 'Something went wrong',
          text: limited ? 'You have asked for ideas several times this hour. Try again later, or search the archive.' : 'Could not get ideas right now. Please try again in a moment.',
        });
      }
      Swal.close();
      if (!d.ideas.length) { out.append(el('div', { class: 'card notice' }, 'Every idea we came up with already exists in the archive. Try different interests.')); return; }
      out.append(el('p', { class: 'muted small' }, `${d.ideas.length} fresh idea${d.ideas.length === 1 ? '' : 's'}. ${d.dropped} other suggestion${d.dropped === 1 ? ' was' : 's were'} discarded because something similar is already indexed.`));
      d.ideas.forEach(i => {
        const q = new URLSearchParams({ level: $('#idea-level').value, title: i.title, abstract: i.abstract, keywords: i.keywords });
        out.append(el('article', { class: 'card idea-card' },
          el('h3', {}, i.title), el('p', {}, i.abstract), el('p', { class: 'muted small' }, 'Keywords: ' + i.keywords),
          el('p', { class: 'small' },
            el('span', { class: 'badge b-approved' }, `✓ Not in the archive (checked ${d.checked} indexed topic${d.checked === 1 ? '' : 's'})`),
            i.closest ? el('span', { class: 'muted' }, ' Closest existing: ', el('a', { href: ideas.dataset.topic + i.closest.id, target: '_blank', rel: 'noopener' }, i.closest.title), ` (${Math.round(i.closest.score * 100)}% similar)`) : ''),
          el('a', { class: 'btn small', href: ideas.dataset.submit + '?' + q.toString() }, 'Use this idea')));
      });
      go.textContent = 'Suggest more';
    });
  }

  /* ---- copy buttons ---- */
  document.addEventListener('click', async ev => {
    const b = ev.target.closest('[data-copy]');
    if (!b) return;
    try { await navigator.clipboard.writeText($(b.dataset.copy).textContent.replace(/\s+/g, '')); toast('success', 'Copied'); } catch { toast('info', 'Select the key and copy it manually.'); }
  });
})();
