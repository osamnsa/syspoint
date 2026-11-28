# TopicVault

An archive of project topics (past and present) for a school, so students can see what has
been done before and avoid repeating it. Built to scale from one school to many:

    Institution › Faculty / School / College › Department › Projects

## Features
- **Duplicate detection** while registering a topic, reported as two scores:
  - *Same words*: stemmed TF-IDF plus character-trigram overlap (catches plurals, typos, rewording).
  - *Same meaning*: words are mapped to concept groups (design/develop/build, pupil/student,
    web-based/online…) before comparison. An embedding model can be plugged in with
    `similarity.set_embedder(fn)` for deeper semantic matching.
- Very close matches are blocked unless the student explains how theirs differs (stored on the record).
- Check against your department, faculty or the whole institution.
- Upload the finished work (PDF/DOC/DOCX, 25 MB); uploading marks the project *completed*.
  Downloads require login.
- Search/browse by idea, status, year and any level of the hierarchy.
- Roles: the first account is **admin** (manages institutions/faculties/departments); staff and students register topics.

## Run
    python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
    SECRET_KEY=change-me .venv/bin/python app.py      # http://localhost:5000
    .venv/bin/python -m unittest discover -s tests

Env: `SECRET_KEY`, `DATABASE` (SQLite path), `UPLOAD_DIR`, `PORT`. SQLite keeps setup simple; swap in
Postgres when you outgrow it.

## Ideas for next steps
Import existing past-project lists (CSV), approval workflow by supervisors, embeddings model for
meaning, plagiarism check on uploaded text, per-institution admins.
