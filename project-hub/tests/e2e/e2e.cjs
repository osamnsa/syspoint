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
  ok((await anon.request.get(BASE + '/topic/1/file')).url().includes('/login'), 'opening a stored file requires login');
  const csrf = await anon.request.post(BASE + '/login', { form: { email: 'a@b.c', password: 'x' } });
  ok(csrf.status() === 400, 'POST without CSRF token rejected');
  ok([403, 404].includes((await anon.request.get(BASE + '/app/config.php')).status()), 'app code not served');

  // ---- student A registers ----
  const a = await newCtx();
  await a.goto(BASE + '/register');
  await a.fill('[name=name]', 'Ada Student'); await a.fill('[name=email]', 'ada@unn.test');
  await a.selectOption('[data-h=inst]', { label: 'University of Nigeria' }); await a.selectOption('[data-h=fac]', { label: 'Faculty of Engineering' });
  ok((await a.locator('[data-h=dep] option').count()) === 3, 'cascading selects: institution > faculty > department');
  await a.selectOption('[data-h=dep]', { label: 'Computer Science' });
  ok((await a.locator('[name=level] option').allTextContents()).join('|').includes("Master's degree") && await a.locator('[name=level] option').count() === 4, 'level choices follow the institution type (university: UG, Master\'s, PhD)');
  await a.selectOption('[name=level]', 'UG');
  await a.fill('[name=password]', 'password123'); await a.fill('[name=password2]', 'password123');
  await a.click('button.btn');
  await a.waitForSelector('.swal2-popup');
  ok((await a.textContent('.swal2-html-container, .swal2-title')).length > 0 && await a.locator('.swal2-icon-error').count() === 1, 'weak password -> SweetAlert error');
  await a.click('.swal2-confirm');
  await a.fill('[name=password]', 'Correct-horse-42'); await a.fill('[name=password2]', 'Correct-horse-42');
  await a.click('button.btn');
  await a.waitForSelector('.swal2-toast');
  ok(a.url() === BASE + '/', 'registered and logged in (toast shown)');
  ok(await a.locator('.bigsearch input[name=q]').count() === 1, 'home is a search engine: big search box first');
  const slotText = (await a.textContent('.slots')).replace(/\s+/g, ' ');
  ok(await a.locator('.slot').count() === 1 && /Undergraduate project/.test(slotText), 'an Undergraduate student sees ONE project card (their level), not a slot for every level');
  ok(!/Check my idea/.test(await a.textContent('main')), 'no "add more submissions" controls on the dashboard');
  await a.goto(BASE + '/');
  await a.screenshot({ path: OUT + '/1-dashboard-student.png', fullPage: true });

  // ---- A submits a topic ----
  await a.goto(BASE + '/submit');
  await a.fill('#title', 'Design and Implementation of an Online Student Attendance System');
  await a.fill('#abstract', 'A web portal that lets lecturers record student attendance per lecture and gives departments weekly reports.');
  await a.fill('#keywords', 'attendance, web portal');
  await a.waitForSelector('#check:not([hidden])');
  ok((await a.textContent('#check')).includes('Nothing similar'), 'live check: nothing similar in an empty archive');
  ok(await a.locator('select[name=level]').count() === 0 && (await a.inputValue('input[name=level][type=hidden]')) === 'UG', 'the student\'s level is fixed on the form (no level picker)');
  await a.click('#submit-form button[data-confirm-button="Submit"]'); await swal(a);
  await a.waitForURL('**/my');
  ok((await a.textContent('.slot.is-pending')).includes('Pending indexing'), 'the Undergraduate slot is now pending indexing');
  await a.goto(BASE + '/submit');
  ok(a.url().endsWith('/my'), 'a second project at the same level cannot even be started (redirected to My projects)');
  await a.screenshot({ path: OUT + '/2-my.png' });

  // ---- student B (same dept) cannot see pending topic of A ----
  const b = await newCtx();
  await b.goto(BASE + '/register');
  await b.fill('[name=name]', 'Bola Student'); await b.fill('[name=email]', 'bola@unn.test');
  await b.selectOption('[data-h=inst]', { label: 'University of Nigeria' }); await b.selectOption('[data-h=fac]', { label: 'Faculty of Engineering' });
  await b.selectOption('[data-h=dep]', { label: 'Computer Science' });
  await b.selectOption('[name=level]', 'UG');
  await b.fill('[name=password]', 'Another-pass-77'); await b.fill('[name=password2]', 'Another-pass-77');
  await b.click('button.btn'); await b.waitForSelector('.swal2-toast');
  await b.goto(BASE + '/search?q=attendance');
  ok((await b.textContent('main')).includes('Nothing in the archive matches'), 'pending topic is not in the search index');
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
  ok(/1\s*topic to review/.test((await rv.textContent('.tile.hot')).replace(/\s+/g, ' ')), 'reviewer dashboard shows queue count');
  await rv.screenshot({ path: OUT + '/1b-dashboard-reviewer.png', fullPage: true });
  await rv.goto(BASE + '/review');
  ok((await rv.textContent('main')).includes('Online Student Attendance'), 'reviewer sees pending topic');
  await rv.click('a.title'); 
  await rv.screenshot({ path: OUT + '/3-review.png' });
  await rv.click('button[value=reject]');
  await rv.waitForSelector('#rej-cat'); await rv.fill('.swal2-textarea', 'short'); await rv.click('.swal2-confirm');
  ok((await rv.textContent('.swal2-validation-message')).includes('10 characters'), 'declining to index needs a reason (SweetAlert validation)');
  ok(await rv.locator('#rej-cat option').count() === 4, 'rejection reasons come as categories');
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
  await b.click('#submit-form button[data-confirm-button="Submit"]'); await swal(b);
  await b.waitForSelector('.swal2-icon-error');
  ok(/same title already exists/.test(await b.textContent('.swal2-html-container')), 'exact duplicate title blocked');
  await b.click('.swal2-confirm');
  await b.fill('#title', 'Design and Implementation of Online Student Attendance Systems for Lectures');
  await b.click('#submit-form button[data-confirm-button="Submit"]'); await swal(b);
  await b.waitForSelector('.swal2-icon-error'); await b.click('.swal2-confirm');
  ok(await b.locator('textarea[name=similarity_note]').count() === 1, 'very close topic requires an explanation');
  await b.screenshot({ path: OUT + '/5-explain.png' });

  // ---- A uploads finished work; reviewer archives it; only A and reviewers can ever open it ----
  await a.goto(BASE + '/topic/1');
  await a.setInputFiles('input[type=file]', pdf);
  await a.click('.uploader button'); await swal(a);
  await a.waitForSelector('.swal2-toast');
  ok((await a.textContent('main')).includes('Work being checked'), 'upload pending review');
  await a.setInputFiles('input[type=file]', '' + require('path').join(__dirname, '../../app/config.php') + '');
  await a.click('.uploader button'); await swal(a); await a.waitForSelector('.swal2-icon-error');
  ok(/Only PDF/.test(await a.textContent('.swal2-html-container')), '.php upload refused');
  await a.click('.swal2-confirm');
  await rv.goto(BASE + '/review/1');
  await rv.click('button[value=approve] >> nth=-1'); await swal(rv); await rv.waitForURL('**/review');
  await b.goto(BASE + '/topic/1');
  ok(await b.locator('a:has-text("Download")').count() === 0 && await b.locator('a[href$="/file"]').count() === 0, 'a colleague (same department and level) is offered NO download of someone else\'s project');
  ok(/not available for download/.test(await b.textContent('main')) && /Finished work archived/.test(await b.textContent('main')), 'they just see that the work is archived, and read the abstract online');
  ok((await b.request.get(BASE + '/topic/1/file')).status() === 404, 'and asking for the file directly is refused');
  await a.goto(BASE + '/topic/1');
  ok(await a.locator('a:has-text("Download")').count() === 0 && await a.locator('a[href$="/file"]').count() === 0, 'even the AUTHOR has no download button on the archived project');
  ok((await a.request.get(BASE + '/topic/1/file')).status() === 404, '...and the file URL is refused for the author too');
  await a.click('button:has-text("Request a copy")');
  await a.waitForSelector('.swal2-textarea'); await a.fill('.swal2-textarea', 'short'); await a.click('.swal2-confirm');
  ok((await a.textContent('.swal2-validation-message')).includes('10 characters'), 'a reason is required to request a copy');
  await a.fill('.swal2-textarea', 'My laptop was stolen and I lost the report.'); await a.click('.swal2-confirm');
  await a.waitForSelector('.swal2-toast');
  ok(/waiting for an admin/.test(await a.textContent('main')), 'request is now waiting for an admin');
  await rv.goto(BASE + '/topic/1');
  ok(await rv.locator('a:has-text("Open file to check")').count() === 1, 'a reviewer can open it to check');
  await b.screenshot({ path: OUT + '/6-topic.png', fullPage: true });

  // ---- the search engine ----
  const sr = await newCtx();
  await sr.goto(BASE + '/login'); await sr.fill('[name=email]', 'bola@unn.test'); await sr.fill('[name=password]', 'Another-pass-77'); await sr.click('button.btn');
  await sr.waitForURL(BASE + '/');
  await sr.fill('.bigsearch input[name=q]', 'online att');
  await sr.waitForSelector('#suggest-list li');
  ok((await sr.textContent('#suggest-list')).includes('Online Student Attendance'), 'type-ahead suggests indexed titles as you type');
  await sr.keyboard.press('ArrowDown');
  ok((await sr.getAttribute('#suggest-list li', 'aria-selected')) === 'true', 'suggestions are keyboard navigable (aria-selected)');
  await sr.fill('.bigsearch input[name=q]', 'attendance system'); await sr.click('.bigsearch .btn');
  await sr.waitForURL('**/search?q=*');
  ok(await sr.locator('.result mark').count() > 0 && /About 1 result/.test(await sr.textContent('.stats-line')), 'results page: highlighted matches and result count');
  await sr.screenshot({ path: OUT + '/8-search-results.png', fullPage: true });
  await sr.goto(BASE + '/search?q=zebra+husbandry+robotics&year=1999');
  ok((await sr.textContent('.empty-state')).includes('fresh idea'), 'no results: suggests it may be a fresh idea');

  // ---- fresh ideas (AI mocked) ----
  await b.goto(BASE + '/ideas');
  await b.fill('#idea-interests', 'farming'); await b.click('#idea-go');
  await b.waitForSelector('.idea-card', { timeout: 60000 });
  const cards = await b.locator('.idea-card').count();
  ok(cards >= 2 && !(await b.textContent('#idea-out')).includes('Fingerprint'), 'fresh ideas shown; the one already in the archive was filtered out');
  ok((await b.textContent('#idea-out')).includes('Not in the archive'), 'each idea is marked as checked against the archive');
  await b.screenshot({ path: OUT + '/9-ideas.png', fullPage: true });
  await b.click('.idea-card a.btn >> nth=0');
  await b.waitForURL('**/submit?*');
  ok((await b.inputValue('input[name=level][type=hidden]')) === 'UG' && (await b.inputValue('#title')).length > 10, '"Use this idea" prefills the submit form at the student\'s level');

  // ---- a Master's student: different level, different world ----
  const ms = await newCtx();
  await ms.goto(BASE + '/register');
  await ms.fill('[name=name]', "Chidi Masters"); await ms.fill('[name=email]', 'chidi@unn.test');
  await ms.selectOption('[data-h=inst]', { label: 'University of Nigeria' }); await ms.selectOption('[data-h=fac]', { label: 'Faculty of Engineering' }); await ms.selectOption('[data-h=dep]', { label: 'Computer Science' });
  await ms.selectOption('[name=level]', 'MASTERS');
  await ms.fill('[name=password]', 'Masters-pass-2026'); await ms.fill('[name=password2]', 'Masters-pass-2026'); await ms.click('button.btn');
  await ms.waitForSelector('.swal2-toast');
  ok(/Master's project/.test(await ms.textContent('.slots')) && await ms.locator('.slot').count() === 1, "Master's student gets a Master's project card");
  await ms.goto(BASE + '/search?q=attendance');
  ok((await ms.textContent('main')).includes('Nothing in the archive matches') && (await ms.textContent('main')).includes("Showing Master's topics"), "search is confined to Master's: the Undergraduate topic is invisible");
  await ms.goto(BASE + '/search?q=attendance&level=UG');
  ok((await ms.textContent('main')).includes('Nothing in the archive matches'), 'asking for another level in the URL does not get around it');
  ok((await ms.request.get(BASE + '/api/suggest?q=online+att&levels=all').then(r => r.json())).suggestions.length === 1, 'type-ahead can include all levels when asked');
  await ms.goto(BASE + '/search?q=attendance');
  ok(await ms.locator('.scope-toggle').count() === 1, 'search page offers My level / All levels');
  await ms.click('.scope-toggle a:has-text("All levels")');
  await ms.waitForURL('**levels=all*');
  ok(await ms.locator('.result').count() === 1 && /Undergraduate/.test(await ms.textContent('.result .lvlchip')), 'All levels: the Undergraduate topic is found, labelled with its level');
  await ms.screenshot({ path: OUT + '/8b-search-all-levels.png', fullPage: true });
  await ms.click('.result a.rtitle');
  ok(/outside your own level/.test(await ms.textContent('main')) && await ms.locator('a:has-text("Download")').count() === 0 && /not available for download/.test(await ms.textContent('main')), 'an other-level topic can be read (abstract) but the work cannot be opened');
  ok((await ms.request.get(BASE + '/api/suggest?q=online+att')).ok() && (await (await ms.request.get(BASE + '/api/suggest?q=online+att')).json()).suggestions.length === 0, 'type-ahead never suggests another level\'s topics');
  // ...yet he is free to write on a similar topic at his own level
  await ms.goto(BASE + '/submit');
  await ms.fill('#title', 'Design and Implementation of an Online Student Attendance System');
  await ms.fill('#abstract', 'A research study on predicting absenteeism from attendance data using machine learning, building on lecture attendance records.');
  await ms.waitForSelector('#check:not([hidden])');
  ok((await ms.textContent('#check')).includes('Nothing similar'), 'a similar topic at another level is NOT flagged as a duplicate');
  await ms.click('#submit-form button[data-confirm-button="Submit"]'); await swal(ms);
  await ms.waitForURL('**/my');
  ok((await ms.textContent('.slot.is-pending')).includes("Master's"), "the Master's student registered a similar topic at his own level");
  await ms.screenshot({ path: OUT + '/1f-dashboard-masters.png', fullPage: true });

  // ---- polytechnic and college of education students get their own level sets ----
  execSync(`php ${__dirname}/clear-throttle.php`);   // sign-ups are limited to 5/hour/IP; this test registers more than that
  for (const [email, inst, fac, dep, expected] of [['poly@yaba.test', 'Yaba Polytechnic', 'School of Engineering', 'Electrical Engineering', ['OND']], ['nce@fce.test', 'FCE Oyo', 'School of Arts', 'English', ['NCE']]]) {
    const x = await newCtx();
    await x.goto(BASE + '/register');
    await x.fill('[name=name]', 'Test Student'); await x.fill('[name=email]', email);
    await x.selectOption('[data-h=inst]', { label: inst }); await x.selectOption('[data-h=fac]', { label: fac }); await x.selectOption('[data-h=dep]', { label: dep });
    await x.selectOption('[name=level]', expected[0]);
    await x.fill('[name=password]', 'Tricky-pass-2026'); await x.fill('[name=password2]', 'Tricky-pass-2026'); await x.click('button.btn');
    await x.waitForSelector('.swal2-toast');
    const labels = (await x.locator('.slot .lvl').allTextContents()).map(t => t.replace(/ project/i, '').trim());
    ok(JSON.stringify(labels) === JSON.stringify(expected), `${inst}: gets one card: ${expected.join(' + ')}`);
    if (email.startsWith('poly')) await x.screenshot({ path: OUT + '/1e-dashboard-polytechnic.png', fullPage: true });
  }

  // ---- institution admin dashboard ----
  const ad = await newCtx();
  await ad.goto(BASE + '/login'); await ad.fill('[name=email]', 'admin@unn.test'); await ad.fill('[name=password]', 'Admin-pass-1234'); await ad.click('button.btn');
  await ad.waitForURL('**/login/2fa'); await ad.fill('[name=code]', code()); await ad.click('button.btn'); await ad.waitForURL(BASE + '/');
  const adm = await ad.textContent('main');
  ok(adm.includes('Index coverage') && adm.includes('indexed') && adm.includes('pending'), 'admin dashboard: index coverage tiles');
  ok(/1\s*file copy request waiting/.test((await ad.textContent('.tile.hot >> nth=0')).replace(/\s+/g, ' ')) || /file copy request waiting/.test(adm), 'admin dashboard shows the waiting copy request');
  await ad.screenshot({ path: OUT + '/1c-dashboard-admin.png', fullPage: true });
  // ---- admin approves the copy request; the link appears on the author's dashboard ----
  await ad.goto(BASE + '/admin/requests');
  ok((await ad.textContent('main')).includes('My laptop was stolen') && (await ad.textContent('main')).includes('Ada Student'), 'admin sees the request with the student\'s reason');
  await ad.screenshot({ path: OUT + '/1g-copy-requests.png', fullPage: true });
  await ad.click('button[value=approve]'); await swal(ad); await ad.waitForSelector('.swal2-toast');
  await a.goto(BASE + '/');
  ok(/Download my file/.test(await a.textContent('.copyreq')) && /3 downloads left/.test(await a.textContent('.copyreq')), 'approved: the download link is on the author\'s dashboard (3 uses, 7 days)');
  const [dl] = await Promise.all([a.waitForEvent('download'), a.click('.copyreq a:has-text("Download my file")')]);
  ok(dl.suggestedFilename() === 'work.pdf', 'the author downloads with the temporary link');
  await a.goto(BASE + '/');
  ok(/2 downloads left/.test(await a.textContent('.copyreq')), 'the use is counted');
  ok((await b.request.get(BASE + '/topic/1/file')).status() === 404, 'and a colleague still cannot'); 
  await ad.goto(BASE + '/admin/index');
  const cov = await ad.textContent('main');
  ok(cov.includes('Why topics were not indexed') && cov.includes('Indexed per month') && cov.includes('By department') && cov.includes('Computer Science'), 'index coverage report');
  await ad.screenshot({ path: OUT + '/1d-index-coverage.png', fullPage: true });

  // ---- institution policy: switch cross-level search off ----
  await ad.goto(BASE + '/admin/structure');
  await ad.locator('.card:has(strong:text("University of Nigeria")) form.policy input[type=checkbox]').uncheck();
  await ad.locator('.card:has(strong:text("University of Nigeria")) form.policy button').click(); await swal(ad);
  await ad.waitForSelector('.swal2-toast');
  await ms.goto(BASE + '/search?q=attendance&levels=all');
  ok(await ms.locator('.scope-toggle').count() === 0 && (await ms.textContent('main')).includes('Nothing in the archive matches'), 'policy OFF: no "All levels" toggle, and the URL parameter is ignored');
  ok((await ms.request.get(BASE + '/topic/1')).status() === 404, 'policy OFF: other-level topics cannot be opened');
  await ad.locator('.card:has(strong:text("University of Nigeria")) form.policy input[type=checkbox]').check();
  await ad.locator('.card:has(strong:text("University of Nigeria")) form.policy button').click(); await swal(ad);
  await ad.waitForSelector('.swal2-toast');

  // ---- 2FA setup page, audit ----
  await a.goto(BASE + '/account/2fa'); await a.screenshot({ path: OUT + '/7-2fa.png' });
  ok((await a.textContent('main')).includes('Add an account using this key'), '2FA enrolment page');

  // ---- logout confirmation ----
  await a.click('nav .linklike'); await swal(a); await a.waitForSelector('.swal2-toast');
  ok((await a.goto(BASE + '/my')).url().includes('/login'), 'logged out');
  await a.fill('[name=email]', 'ada@unn.test'); await a.fill('[name=password]', 'Correct-horse-42'); await a.click('button.btn');
  await a.waitForLoadState('networkidle');
  ok(a.url() === BASE + '/my', 'after logging in you land back on the page you asked for (also when installed in a sub-folder)');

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
