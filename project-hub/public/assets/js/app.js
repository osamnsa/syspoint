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
    if (form.dataset.passed) return;                                    // already confirmed: let it through
    const needsReason = sub && sub.hasAttribute('data-needs-reason');
    const msg = (sub && sub.dataset.confirm) || form.dataset.confirm;
    if (!needsReason && !msg) return lock(form);
    ev.preventDefault();

    let res;
    if (needsReason) {
      res = await Swal.fire({
        title: 'Reason for rejecting', text: 'The student will see this.', input: 'textarea', inputAttributes: { maxlength: 1000, 'aria-label': 'Reason' },
        inputValidator: v => ((v || '').trim().length < 10 ? 'Please give at least 10 characters.' : undefined),
        showCancelButton: true, confirmButtonText: 'Reject', customClass: { confirmButton: 'swal-danger' },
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
    sel.inst.onchange = () => { fill(sel.fac, faculties(), 'Select…'); sel.fac.onchange(); };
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

  /* ---- copy buttons ---- */
  document.addEventListener('click', async ev => {
    const b = ev.target.closest('[data-copy]');
    if (!b) return;
    try { await navigator.clipboard.writeText($(b.dataset.copy).textContent.replace(/\s+/g, '')); toast('success', 'Copied'); } catch { toast('info', 'Select the key and copy it manually.'); }
  });
})();
