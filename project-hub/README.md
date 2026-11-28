# Project Hub

A library-style index of **approved** project topics, past and present, for schools and
(eventually) many institutions, so students can see what has been done before and avoid repeating it.

    Institution › Faculty / School / College › Department › Topics

Plain PHP 8.1+, MySQL/MariaDB, vanilla JS/CSS and SweetAlert2 (vendored). No framework, no Composer, no build step.

## How it works
1. A student submits a topic. While typing, it is checked against the archive for **same words** and **same meaning**.
2. A topic joins the archive only when a **reviewer approves** it. Pending and rejected topics are never shown to other students.
3. After approval the student uploads the finished work (PDF/DOC/DOCX). A reviewer approves the file before anyone can download it.

**Duplicate detection** works in two layers:
1. *Local, instant, free* (`app/similarity.php`): MySQL FULLTEXT fetches candidates, then PHP scores *wording* (stemmed TF-IDF + trigram
   overlap, catches typos and plurals) and *meaning* (a small built-in synonym list, now only a fallback).
2. *AI-assisted* (`app/llm.php`, optional): when `ANTHROPIC_API_KEY` is set, Claude (default `claude-haiku-5-5`, a small cheap model)
   (a) lists other ways an author might phrase the idea, which widens the database search so paraphrases are *retrieved*, and
   (b) judges the closest topics as `same_idea` / `overlapping` / `different` with a one-sentence reason shown to the student and reviewer.
   It runs when a student clicks **Check deeper with AI**, automatically on submission, and for reviewers. Capped at 30 per user per hour,
   cached by content hash, and **fails safe**: any API problem silently falls back to layer 1.

   Safeguards: only titles/keywords/descriptions are sent (no names, emails, institutions); student text is fenced and treated as data;
   the answer is forced into a JSON schema; the AI can only *raise* a score, never clear a local "high" match; a human reviewer decides.
   Note this means topic text leaves your server. Say so in your privacy notice, and check your institution's policy before enabling.

A byte-identical file already in the archive is refused, and an identical title in a department is blocked outright. A very close
match (≥ 60%) needs a written explanation, which the reviewer sees next to the similar topics.

## Roles
| Role | Can |
|---|---|
| student | submit topics, upload finished work, browse the archive |
| reviewer | approve/reject topics and files **of one department** |
| inst_admin | everything above for one institution + manage faculties, departments, users |
| super_admin | all institutions; created only with `bin/create-admin.php` |

Reviewers and admins **must** enable two-factor authentication before they can use their role.

## Setup
    cp .env.example .env            # set APP_KEY (32+ random chars) and DB_*
    mysql -e "CREATE DATABASE projecthub CHARACTER SET utf8mb4" && mysql projecthub < database/schema.sql
    php bin/create-admin.php you@school.edu "Your Name"        # asks for a password
    php -S 127.0.0.1:8000 -t public bin/dev-router.php          # local only

Production: point the web root at `public/` (the root `.htaccess` is a fallback for hosts that can't). Use HTTPS.
Set `upload_max_filesize` and `post_max_size` in php.ini to at least 26M. Keep `storage/` outside the web root if you can
(`STORAGE_DIR`). **Back up the database, `storage/` and `APP_KEY`**; without `APP_KEY` 2FA secrets cannot be decrypted.

Then, as admin: add institutions (optionally with an email domain so only e.g. `@unn.edu.ng` can sign up), faculties and
departments, and promote reviewers under **Users**.

## Security measures
- Passwords: argon2id/bcrypt, 10+ chars with a strength check; login throttled per account and IP; constant-time failure path; session ID regenerated on login.
- Sessions: HttpOnly, SameSite=Strict, Secure on HTTPS, 30-minute idle and 8-hour absolute timeout, bound to the browser's user agent.
- CSRF token on every POST (forms and the JSON check API). All SQL is prepared; all output is escaped.
- Strict CSP (`script-src 'self'; style-src 'self'`, no inline script/style), `X-Frame-Options: DENY`, `nosniff`, `no-store`, HSTS on HTTPS.
- Uploads: extension + real MIME type + magic bytes (+ DOCX structure) checked; stored outside the web root under random names with 0640 permissions; served only through an authorised PHP download as an attachment; SHA-256 recorded.
- Authorisation is checked in the data layer, not only the routes (reviewers see only their department, admins only their institution, downloads only within the institution unless enabled).
- 2FA (TOTP) with replay protection; secrets encrypted at rest (libsodium). Audit log of logins, submissions, decisions, uploads, downloads and role changes (admin → **Audit**).
- Rate limits on search, duplicate checks, submissions, uploads, downloads and sign-ups.
- Reviewers cannot decide their own submissions. No admin can be created through the website.
- `PUBLIC_INDEX=0` by default: nothing in the archive is visible without an account.

## Tests
    mysql -e "CREATE DATABASE projecthub_test CHARACTER SET utf8mb4" && mysql projecthub_test < database/schema.sql
    DB_NAME=projecthub_test DB_USER=… DB_PASS=… php tests/run.php          # 56 logic/security/AI checks (wipes that DB!)
    # browser test (needs Playwright): seed, start the server, run
    SECRET=$(php tests/e2e/seed.php); php -S 127.0.0.1:8099 -t public bin/dev-router.php &
    SECRET=$SECRET node tests/e2e/e2e.cjs                                    # 34 UI/security checks

## Not built yet (worth doing before going wide)
The AI checks are tested against a mock of the Messages API, not yet against the live API with a real key.
Email verification and password reset (needs outbound mail), QR code for 2FA enrolment (key is shown as text), virus
scanning of uploads, bulk import of historical topics (CSV), reviewer assignment across faculties, a "revise and resubmit"
step, and text-level plagiarism checks on uploaded documents.
