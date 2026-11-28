/* Browser test:  node tests/e2e/e2e.cjs   (server on $BASE, seeded by seed.php, $SECRET = reviewer 2FA secret) */
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8099';
const SECRET = process.env.SECRET;
const OUT = process.env.OUT || '/tmp/claude-0/shots';
fs.mkdirSync(OUT, { recursive: true });
let pass = 0, fail = 0;
const ok = (c, n) => { c ? pass++ : fail++; console.log((c ? '  ok   ' : '  FAIL ') + n); };
const code = () => execSync(`php ${__dirname}/totp.php ${SECRET}`).toString().trim();
const pdf = '/tmp/claude-0/work.pdf';
fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n' + ' '.repeat(200));

(async () => {
  const browser = await chromium.launch();
  const problems = [];
  const newCtx = async () => {
    const ctx = await browser.newContext({ viewport: { width: 1100, height: 800 }, deviceScaleFactor: 1, acceptDownloads: true });
    const page = await ctx.newPage();
    page.on('console', m => { if (['error', 'warning'].includes(m.type())) problems.push(m.type() + ': ' + m.text()); });
    page.on('pageerror', e => problems.push('pageerror: ' + e.message));
    return page;
  };
  const swal = async (p, btn = '.swal2-confirm') => { await p.waitForSelector('.swal2-popup.swal2-show:not(.swal2-toast)', { state: 'visible' }); await p.click(btn); };

  // ---- anonymous ----
  const anon = await newCtx();
  let r = await anon.goto(BASE + '/');
  const h = r.headers();
  ok(/script-src 'self'/.test(h['content-security-policy'] || '') && !/unsafe-inline/.test(h['content-security-policy']), 'strict CSP, no unsafe-inline');
  ok(h['x-frame-options'] === 'DENY' && h['x-content-type-options'] === 'nosniff' && /no-store/.test(h['cache-control']), 'security headers + no-store');
  await anon.goto(BASE + '/browse');
  ok(/\/login/.test(anon.url()), '/browse requires login');
  ok((await anon.goto(BASE + '/review')).url().includes('/login'), '/review requires login');
  ok((await anon.request.get(BASE + '/topic/1/download')).url().includes('/login'), 'download requires login');
  const csrf = await anon.request.post(BASE + '/login', { form: { email: 'a@b.c', password: 'x' } });
  ok(csrf.status() === 400, 'POST without CSRF token rejected');
  ok((await anon.request.get(BASE + '/app/config.php')).status() === 404, 'app code not served');

  // ---- student A registers ----
  const a = await newCtx();
  await a.goto(BASE + '/register');
  await a.fill('[name=name]', 'Ada Student'); await a.fill('[name=email]', 'ada@unn.test');
  ok((await a.locator('[data-h=dep] option').count()) === 3, 'cascading selects filled (single institution/faculty auto-picked)');
  await a.selectOption('[data-h=dep]', { label: 'Computer Science' });
  await a.fill('[name=password]', 'password123'); await a.fill('[name=password2]', 'password123');
  await a.click('button.btn');
  await a.waitForSelector('.swal2-popup');
  ok((await a.textContent('.swal2-html-container, .swal2-title')).length > 0 && await a.locator('.swal2-icon-error').count() === 1, 'weak password -> SweetAlert error');
  await a.click('.swal2-confirm');
  await a.fill('[name=password]', 'Correct-horse-42'); await a.fill('[name=password2]', 'Correct-horse-42');
  await a.click('button.btn');
  await a.waitForSelector('.swal2-toast');
  ok(a.url() === BASE + '/', 'registered and logged in (toast shown)');
  ok((await a.textContent('main')).includes('Check my idea') && (await a.textContent('main')).includes('Get started'), 'student dashboard: idea box + get-started');
  await a.fill('#idea', 'Online pupil attendance register'); await a.click('form.idea .btn');
  await a.waitForURL('**/submit?title=*');
  ok((await a.inputValue('#title')) === 'Online pupil attendance register', 'dashboard idea box prefills the submit form');
  await a.goto(BASE + '/');
  await a.screenshot({ path: OUT + '/1-dashboard-student.png', fullPage: true });

  // ---- A submits a topic ----
  await a.goto(BASE + '/submit');
  await a.fill('#title', 'Design and Implementation of an Online Student Attendance System');
  await a.fill('#abstract', 'A web portal that lets lecturers record student attendance per lecture and gives departments weekly reports.');
  await a.fill('#keywords', 'attendance, web portal');
  await a.waitForSelector('#check:not([hidden])');
  ok((await a.textContent('#check')).includes('Nothing similar'), 'live check: nothing similar in an empty archive');
  await a.click('#submit-form button.btn'); await swal(a);
  await a.waitForURL('**/my');
  ok((await a.textContent('main')).includes('Awaiting review'), 'topic is pending review');
  await a.screenshot({ path: OUT + '/2-my.png' });

  // ---- student B (same dept) cannot see pending topic of A ----
  const b = await newCtx();
  await b.goto(BASE + '/register');
  await b.fill('[name=name]', 'Bola Student'); await b.fill('[name=email]', 'bola@unn.test');
  await b.selectOption('[data-h=dep]', { label: 'Computer Science' });
  await b.fill('[name=password]', 'Another-pass-77'); await b.fill('[name=password2]', 'Another-pass-77');
  await b.click('button.btn'); await b.waitForSelector('.swal2-toast');
  await b.goto(BASE + '/browse?q=attendance');
  ok((await b.textContent('main')).includes('0 results'), 'pending topic invisible in the archive');
  ok((await b.request.get(BASE + '/topic/1')).status() === 404, 'pending topic page 404 for another student');
  await b.goto(BASE + '/review'); ok((await b.textContent('main')).includes('not have access'), 'student cannot open /review');

  // ---- reviewer: password + 2FA, approve ----
  const rv = await newCtx();
  await rv.goto(BASE + '/login');
  await rv.fill('[name=email]', 'reviewer@unn.test'); await rv.fill('[name=password]', 'Reviewer-pass-1'); await rv.click('button.btn');
  await rv.waitForURL('**/login/2fa');
  await rv.fill('[name=code]', '000000'); await rv.click('button.btn');
  await rv.waitForSelector('.swal2-icon-error'); await rv.click('.swal2-confirm');
  ok(rv.url().includes('/login/2fa'), 'wrong 2FA code refused');
  await rv.fill('[name=code]', code()); await rv.click('button.btn');
  await rv.waitForURL(BASE + '/');
  ok(/1\s*topic waiting for your review/.test((await rv.textContent('.tile.hot')).replace(/\s+/g, ' ')), 'reviewer dashboard shows queue count');
  await rv.screenshot({ path: OUT + '/1b-dashboard-reviewer.png', fullPage: true });
  await rv.goto(BASE + '/review');
  ok((await rv.textContent('main')).includes('Online Student Attendance'), 'reviewer sees pending topic');
  await rv.click('a.title'); 
  await rv.screenshot({ path: OUT + '/3-review.png' });
  await rv.click('button[value=reject]');
  await rv.waitForSelector('.swal2-textarea'); await rv.fill('.swal2-textarea', 'short'); await rv.click('.swal2-confirm');
  ok((await rv.textContent('.swal2-validation-message')).includes('10 characters'), 'reject requires a reason (SweetAlert validation)');
  await rv.click('.swal2-cancel'); await rv.waitForSelector('.swal2-container', { state: 'detached' });
  await rv.click('button[value=approve]'); await swal(rv);
  await rv.waitForURL('**/review');
  ok((await rv.textContent('main')).includes('Nothing waiting'), 'approved: queue empty');

  // ---- B: meaning-based duplicate detection against the approved topic ----
  await b.goto(BASE + '/submit');
  await b.fill('#title', 'Development of a Web-Based Pupil Attendance Register Application');
  await b.fill('#abstract', 'A website for teachers to take the register of pupils in each class and see attendance reports.');
  await b.waitForSelector('#check .sim');
  const panel = await b.textContent('#check');
  ok(/Same meaning/.test(panel) && /Online Student Attendance/.test(panel), 'live check finds same idea in different words');
  await b.screenshot({ path: OUT + '/4-duplicate-check.png' });
  await b.fill('#title', 'Design and Implementation of an Online Student Attendance System');
  await b.click('#submit-form button.btn'); await swal(b);
  await b.waitForSelector('.swal2-icon-error');
  ok(/same title already exists/.test(await b.textContent('.swal2-html-container')), 'exact duplicate title blocked');
  await b.click('.swal2-confirm');
  await b.fill('#title', 'Design and Implementation of Online Student Attendance Systems for Lectures');
  await b.click('#submit-form button.btn'); await swal(b);
  await b.waitForSelector('.swal2-icon-error'); await b.click('.swal2-confirm');
  ok(await b.locator('textarea[name=similarity_note]').count() === 1, 'very close topic requires an explanation');
  await b.screenshot({ path: OUT + '/5-explain.png' });

  // ---- A uploads finished work; reviewer approves; B downloads ----
  await a.goto(BASE + '/topic/1');
  await a.setInputFiles('input[type=file]', pdf);
  await a.click('.uploader button'); await swal(a);
  await a.waitForSelector('.swal2-toast');
  ok((await a.textContent('main')).includes('Awaiting review'), 'upload pending review');
  await a.setInputFiles('input[type=file]', '' + require('path').join(__dirname, '../../app/config.php') + '');
  await a.click('.uploader button'); await swal(a); await a.waitForSelector('.swal2-icon-error');
  ok(/Only PDF/.test(await a.textContent('.swal2-html-container')), '.php upload refused');
  await a.click('.swal2-confirm');
  await rv.goto(BASE + '/review/1');
  await rv.click('button[value=approve] >> nth=-1'); await swal(rv); await rv.waitForURL('**/review');
  await b.goto(BASE + '/topic/1');
  const [dl] = await Promise.all([b.waitForEvent('download'), b.click('a:has-text("Download")')]);
  ok(dl.suggestedFilename() === 'work.pdf', 'colleague downloads approved work');
  await b.screenshot({ path: OUT + '/6-topic.png', fullPage: true });

  // ---- institution admin dashboard ----
  const ad = await newCtx();
  await ad.goto(BASE + '/login'); await ad.fill('[name=email]', 'admin@unn.test'); await ad.fill('[name=password]', 'Admin-pass-1234'); await ad.click('button.btn');
  await ad.waitForURL('**/login/2fa'); await ad.fill('[name=code]', code()); await ad.click('button.btn'); await ad.waitForURL(BASE + '/');
  const adm = await ad.textContent('main');
  ok(adm.includes('Departments') && adm.includes('Recent activity') && adm.includes('approved a topic'), 'admin dashboard: departments table + activity feed');
  await ad.screenshot({ path: OUT + '/1c-dashboard-admin.png', fullPage: true });

  // ---- 2FA setup page, audit ----
  await a.goto(BASE + '/account/2fa'); await a.screenshot({ path: OUT + '/7-2fa.png' });
  ok((await a.textContent('main')).includes('Add an account using this key'), '2FA enrolment page');

  // ---- logout confirmation ----
  await a.click('nav .linklike'); await swal(a); await a.waitForSelector('.swal2-toast');
  ok((await a.goto(BASE + '/my')).url().includes('/login'), 'logged out');

  // ---- mobile layout ----
  const m = await browser.newContext({ viewport: { width: 390, height: 800 } }); const mp = await m.newPage();
  await mp.goto(BASE + '/login');
  ok(await mp.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'no horizontal scroll at 390px');

  const csp = problems.filter(p => /Content Security Policy|Refused to/i.test(p));
  ok(csp.length === 0, 'no CSP violations' + (csp.length ? ': ' + csp.join(' | ') : ''));
  const other = problems.filter(p => !/Content Security Policy|Refused to|status of (400|401|403|404|429)/i.test(p));
  ok(other.length === 0, 'no console errors' + (other.length ? ': ' + other.join(' | ') : ''));
  await browser.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
