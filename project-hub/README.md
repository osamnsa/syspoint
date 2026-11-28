# Project Hub

A library-style index of **approved** project topics, past and present, for schools and
(eventually) many institutions, so students can see what has been done before and avoid repeating it.

    Institution › Faculty / School / College › Department › Topics

Plain PHP 8.1+, MySQL/MariaDB, vanilla JS/CSS and SweetAlert2 (vendored). No framework, no Composer, no build step.

## What it is
**First, a search engine** for project topics: type an idea and get ranked results with highlighted snippets, type-ahead suggestions
and filters (institution, level, year, status). With the AI key set it also matches topics that say the same thing in different words.

**Second, an index**, like a search engine's: a topic only appears in search once a reviewer has **indexed** it. Statuses are
*pending indexing*, *indexed* and *not indexed* (with a reason category). Admins get an **Index coverage** report (indexed / pending /
not indexed, why topics were declined, indexed per month, per department, anything stuck for over a week).

## Levels
What a student can register depends on the institution type (set when the institution is created):

| Institution type | Levels |
|---|---|
| University | Undergraduate, Master's, Doctorate |
| Polytechnic | OND, HND |
| College of Education | NCE |

**A student chooses their level at sign-up and, by default, is confined to it.** They only see, search, get suggestions for and open
topics at that level, and they register their project at that level. The dashboard shows one project card. Staff (reviewers and
admins) see every level. A student can hold only one live (pending or approved) project at a level, enforced by a unique key in the
database so a double-click or two tabs cannot create two. A topic that is not indexed lets the student submit a new one; a pending one
can be withdrawn.

**Optional "All levels" search.** Students can opt in per search (a toggle on the results page, or a checkbox on the home search)
to search, and read the title, abstract, level and year of, topics at every level; results from other levels are labelled with their
level. This is for reference and literature review. It is deliberately **read-only**: abstracts are read online, and duplicate checks, "fresh ideas" and registration all stay within the
student's level.
An institution admin can switch the whole feature off for their institution (**Admin > Structure**), in which case students stay
confined and the URL parameter is ignored.

**Duplicates are judged within a level only.** An OND, HND and Master's student can legitimately write on a similar theme at
different depth, so a similar topic at another level never blocks anyone. The exception is a student's *own* earlier work: if a new
topic is very close to their own project at another level (the OND topic resubmitted as HND), they must explain how it goes further,
and the reviewer sees the flag. Identical files are refused across all levels.

The level is self-declared at sign-up (there is no student-records check), so moving up, or correcting a wrong choice, is done by an
institution admin under **Users**. An admin can only set a level the institution offers.

## How a topic gets in
1. A student registers a topic for a free level. While typing, it is checked against the archive for **same words** and **same meaning**.
2. A reviewer indexes it (or declines it with a category and a reason). Nothing pending or declined is ever visible to other students.
3. After indexing, the student uploads the finished work (PDF/DOC/DOCX) so it is **archived** with the topic. A reviewer checks the file first.

**Nothing is downloadable.** The archive exists so students can read abstracts online and see what has been done. Finished work is
stored, but there is no download button for anyone, including its author. Two narrow exceptions:
- **Reviewers/admins** responsible for a topic can open its file to check it.
- **An author who has lost their own file** applies to an admin (**Request a copy**, with a reason). If approved, a download link appears
  on their dashboard for 7 days and 3 downloads, and every use is logged. Admins see requests under **Admin > File requests**
  (scoped to their institution; a platform admin sees all). A student can make at most 3 requests a day, and one may be waiting per project.

## Fresh topic ideas
Students who need a topic use **Find a fresh topic**: Claude proposes ideas for their department and level, then *every* idea is
checked against the whole archive (all institutions) and against topics still waiting for review. Anything that already exists at that level, or is
close to something that does, is thrown away; if too few survive, a second round is requested. Each idea shows what the closest existing
topic was. "Use this idea" pre-fills the registration form. Capped at 10 requests per user per hour; needs `ANTHROPIC_API_KEY`.

## Roles
| Role | Can |
|---|---|
| student | submit topics, upload finished work, browse the archive |
| reviewer | approve/reject topics and files **of one department** |
| inst_admin | everything above for one institution + manage faculties, departments, users |
| super_admin | all institutions; created only with `bin/create-admin.php` |

Reviewers and admins **must** enable two-factor authentication before they can use their role.

## Installing on XAMPP (Windows)
See **docs/Project-Hub-XAMPP-Install-Guide.pdf** for a step-by-step guide written for non-technical users. After any install, run
`php bin/check-requirements.php`: it checks PHP version and extensions, upload limits, the `.env` file, the database and tables, the
upload folder and whether an admin exists, and says how to fix each problem. For a full description of the system see
**docs/Project-Hub-How-It-Works.pdf**.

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
- Uploads: extension + real MIME type + magic bytes (+ DOCX structure) checked; stored outside the web root under random names with 0640 permissions; opened only through an authorised PHP route (reviewers/admins in scope, or the author while holding an approved, expiring, use-limited copy link), as an attachment; SHA-256 recorded (an identical file already in the archive is refused).
- Authorisation is checked in the data layer, not only the routes (reviewers see only their department, admins only their institution, a stored file only by responsible reviewers, or by its author while they hold an approved copy request).
- 2FA (TOTP) with replay protection; secrets encrypted at rest (libsodium). Audit log of logins, submissions, decisions, uploads, file opens and role changes (admin → **Audit**).
- Rate limits on search, duplicate checks, submissions, uploads, file opens and sign-ups.
- Reviewers cannot decide their own submissions. No admin can be created through the website.
- `PUBLIC_INDEX=0` by default: nothing in the archive is visible without an account.

## Tests
    mysql -e "CREATE DATABASE projecthub_test CHARACTER SET utf8mb4" && mysql projecthub_test < database/schema.sql
    DB_NAME=projecthub_test DB_USER=… DB_PASS=… php tests/run.php          # 123 logic/security/AI checks (wipes that DB!)
    # browser test (needs Playwright): seed, start the server, run
    SECRET=$(php tests/e2e/seed.php)
    php -S 127.0.0.1:18780 tests/mock_anthropic.php &                         # stand-in for the Claude API
    ANTHROPIC_API_KEY=test-key ANTHROPIC_BASE_URL=http://127.0.0.1:18780 php -S 127.0.0.1:8099 -t public bin/dev-router.php &
    SECRET=$SECRET node tests/e2e/e2e.cjs                                    # 75 UI/security checks

## Not built yet (worth doing before going wide)
The AI checks are tested against a mock of the Messages API, not yet against the live API with a real key.
Email verification and password reset (needs outbound mail), QR code for 2FA enrolment (key is shown as text), virus
scanning of uploads, bulk import of historical topics (CSV), reviewer assignment across faculties, a "revise and resubmit"
step, and text-level plagiarism checks on uploaded documents.
