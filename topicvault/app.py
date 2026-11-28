import os
import secrets
import sqlite3
from functools import wraps

from flask import (Flask, abort, flash, g, jsonify, redirect, render_template, request,
                   send_from_directory, session, url_for)
from werkzeug.security import check_password_hash, generate_password_hash
from werkzeug.utils import secure_filename

import similarity

BASE = os.path.dirname(os.path.abspath(__file__))
ALLOWED_EXT = {"pdf", "doc", "docx"}


def create_app(config=None):
    app = Flask(__name__)
    app.config.update(
        SECRET_KEY=os.environ.get("SECRET_KEY", "dev-only-change-me"),
        DATABASE=os.environ.get("DATABASE", os.path.join(BASE, "topicvault.db")),
        UPLOAD_DIR=os.environ.get("UPLOAD_DIR", os.path.join(BASE, "uploads")),
        MAX_CONTENT_LENGTH=25 * 1024 * 1024,
        SESSION_COOKIE_HTTPONLY=True,
        SESSION_COOKIE_SAMESITE="Lax",
    )
    if config:
        app.config.update(config)
    os.makedirs(app.config["UPLOAD_DIR"], exist_ok=True)

    # ---------- db ----------
    def db():
        if "db" not in g:
            g.db = sqlite3.connect(app.config["DATABASE"])
            g.db.row_factory = sqlite3.Row
            g.db.execute("PRAGMA foreign_keys = ON")
        return g.db

    @app.teardown_appcontext
    def close_db(_):
        d = g.pop("db", None)
        if d:
            d.close()

    with app.app_context():
        with open(os.path.join(BASE, "schema.sql")) as fh:
            db().executescript(fh.read())

    # ---------- auth / csrf ----------
    @app.before_request
    def load_user():
        g.user = None
        if session.get("uid"):
            g.user = db().execute("SELECT * FROM users WHERE id=?", (session["uid"],)).fetchone()
        if request.method == "POST":
            tok = request.headers.get("X-CSRF") or request.form.get("csrf")
            if not tok or tok != session.get("csrf"):
                abort(400, "Bad CSRF token")

    @app.context_processor
    def inject():
        session.setdefault("csrf", secrets.token_hex(16))
        return {"user": g.user, "csrf": session["csrf"]}

    def login_required(f):
        @wraps(f)
        def w(*a, **k):
            if not g.user:
                return redirect(url_for("login", next=request.path))
            return f(*a, **k)
        return w

    def admin_required(f):
        @wraps(f)
        @login_required
        def w(*a, **k):
            if g.user["role"] != "admin":
                abort(403)
            return f(*a, **k)
        return w

    @app.route("/register", methods=["GET", "POST"])
    def register():
        if request.method == "POST":
            f = request.form
            email, name, pw = f.get("email", "").strip().lower(), f.get("name", "").strip(), f.get("password", "")
            if not email or not name or len(pw) < 8:
                flash("Name, email and a password of at least 8 characters are required.", "err")
            elif db().execute("SELECT 1 FROM users WHERE email=?", (email,)).fetchone():
                flash("That email is already registered.", "err")
            else:
                first = db().execute("SELECT COUNT(*) c FROM users").fetchone()["c"] == 0
                role = "admin" if first else ("staff" if f.get("role") == "staff" else "student")
                dept = f.get("department_id") or None
                cur = db().execute(
                    "INSERT INTO users(email,name,password_hash,role,department_id) VALUES(?,?,?,?,?)",
                    (email, name, generate_password_hash(pw), role, dept))
                db().commit()
                session.clear()
                session["uid"] = cur.lastrowid
                flash("Welcome! " + ("You are the first user, so you are the site admin." if first else ""), "ok")
                return redirect(url_for("index"))
        return render_template("register.html", tree=tree())

    @app.route("/login", methods=["GET", "POST"])
    def login():
        if request.method == "POST":
            u = db().execute("SELECT * FROM users WHERE email=?",
                             (request.form.get("email", "").strip().lower(),)).fetchone()
            if u and check_password_hash(u["password_hash"], request.form.get("password", "")):
                session.clear()
                session["uid"] = u["id"]
                nxt = request.args.get("next", "")
                return redirect(nxt if nxt.startswith("/") and not nxt.startswith("//") else url_for("index"))
            flash("Wrong email or password.", "err")
        return render_template("login.html")

    @app.post("/logout")
    def logout():
        session.clear()
        return redirect(url_for("index"))

    # ---------- hierarchy ----------
    def tree():
        rows = db().execute("""
            SELECT i.id iid, i.name iname, f.id fid, f.name fname, d.id did, d.name dname,
                   (SELECT COUNT(*) FROM projects p WHERE p.department_id=d.id) n
            FROM institutions i LEFT JOIN faculties f ON f.institution_id=i.id
            LEFT JOIN departments d ON d.faculty_id=f.id ORDER BY i.name,f.name,d.name""").fetchall()
        out = {}
        for r in rows:
            inst = out.setdefault(r["iid"], {"id": r["iid"], "name": r["iname"], "faculties": {}})
            if r["fid"]:
                fac = inst["faculties"].setdefault(r["fid"], {"id": r["fid"], "name": r["fname"], "departments": []})
                if r["did"]:
                    fac["departments"].append({"id": r["did"], "name": r["dname"], "n": r["n"]})
        return list(out.values())

    @app.route("/admin/structure", methods=["GET", "POST"])
    @admin_required
    def structure():
        if request.method == "POST":
            kind, name = request.form.get("kind"), request.form.get("name", "").strip()
            parent = request.form.get("parent_id")
            try:
                if not name:
                    raise ValueError("Name is required.")
                if kind == "institution":
                    db().execute("INSERT INTO institutions(name,short_name) VALUES(?,?)",
                                 (name, request.form.get("short_name", "").strip() or None))
                elif kind == "faculty":
                    db().execute("INSERT INTO faculties(institution_id,name) VALUES(?,?)", (parent, name))
                elif kind == "department":
                    db().execute("INSERT INTO departments(faculty_id,name) VALUES(?,?)", (parent, name))
                else:
                    abort(400)
                db().commit()
                flash(f"Added {kind}: {name}", "ok")
            except (sqlite3.IntegrityError, ValueError) as e:
                flash(str(e) if isinstance(e, ValueError) else "That already exists.", "err")
            return redirect(url_for("structure"))
        return render_template("structure.html", tree=tree())

    # ---------- browse / search ----------
    def project_scope_sql(args):
        where, params = [], []
        for key, col in (("department", "d.id"), ("faculty", "f.id"), ("institution", "i.id")):
            if args.get(key):
                where.append(f"{col}=?")
                params.append(args[key])
        if args.get("status") in ("ongoing", "completed"):
            where.append("p.status=?")
            params.append(args["status"])
        if args.get("year"):
            where.append("p.year=?")
            params.append(args["year"])
        return where, params

    BASE_Q = """SELECT p.*, d.name dname, f.name fname, i.name iname FROM projects p
                JOIN departments d ON d.id=p.department_id JOIN faculties f ON f.id=d.faculty_id
                JOIN institutions i ON i.id=f.institution_id"""

    @app.route("/")
    def index():
        recent = db().execute(BASE_Q + " ORDER BY p.id DESC LIMIT 6").fetchall()
        stats = db().execute("SELECT COUNT(*) total, SUM(status='completed') done FROM projects").fetchone()
        return render_template("index.html", recent=recent, stats=stats, tree=tree())

    @app.route("/browse")
    def browse():
        where, params = project_scope_sql(request.args)
        q = request.args.get("q", "").strip()
        rows = db().execute(BASE_Q + (" WHERE " + " AND ".join(where) if where else "") +
                            " ORDER BY p.year DESC, p.title", params).fetchall()
        ranked = None
        if q:
            cands = [dict(r) for r in rows]
            ranked = similarity.find_similar(q, "", "", cands, limit=50, min_score=0.12)
            # also keep plain substring hits
            ids = {r["id"] for r in ranked}
            ranked += [{**c, "score": 0, "level": "low"} for c in cands
                       if c["id"] not in ids and q.lower() in (c["title"] + " " + (c["keywords"] or "")).lower()]
        return render_template("browse.html", rows=ranked if ranked is not None else rows,
                               q=q, tree=tree(), args=request.args)

    # ---------- duplicate check ----------
    def candidates(dept_id, scope):
        d = db().execute("""SELECT d.id, f.id fid, i.id iid FROM departments d JOIN faculties f ON f.id=d.faculty_id
                            JOIN institutions i ON i.id=f.institution_id WHERE d.id=?""", (dept_id,)).fetchone()
        if not d:
            abort(400, "Choose a department")
        col = {"department": ("d.id", d["id"]), "faculty": ("f.id", d["fid"]),
               "institution": ("i.id", d["iid"])}.get(scope)
        sql = BASE_Q + (f" WHERE {col[0]}=?" if col else "")
        return [dict(r) for r in db().execute(sql, (col[1],) if col else ())]

    @app.post("/api/check")
    @login_required
    def api_check():
        j = request.get_json(silent=True) or {}
        title = (j.get("title") or "").strip()
        if len(title) < 5:
            return jsonify(matches=[])
        res = similarity.find_similar(title, j.get("abstract", ""), j.get("keywords", ""),
                                      candidates(j.get("department_id"), j.get("scope", "institution")))
        keep = ("id", "title", "author", "year", "level", "status", "dname", "iname",
                "wording", "meaning", "score", "level")
        return jsonify(matches=[{k: m.get(k) for k in keep} for m in res])

    # ---------- projects ----------
    def save_file(file):
        if not file or not file.filename:
            return None, None
        name = secure_filename(file.filename)
        ext = name.rsplit(".", 1)[-1].lower() if "." in name else ""
        if ext not in ALLOWED_EXT:
            raise ValueError("Only PDF, DOC or DOCX files are allowed.")
        stored = secrets.token_hex(16) + "." + ext
        file.save(os.path.join(app.config["UPLOAD_DIR"], stored))
        return stored, name

    @app.route("/projects/new", methods=["GET", "POST"])
    @login_required
    def new_project():
        if request.method == "POST":
            f = request.form
            title, dept = f.get("title", "").strip(), f.get("department_id")
            if not title or not dept or not f.get("author", "").strip():
                flash("Title, department and author are required.", "err")
            else:
                top = similarity.find_similar(title, f.get("abstract", ""), f.get("keywords", ""),
                                              candidates(dept, "institution"), limit=1)
                if top and top[0]["level"] == "high" and not f.get("override_note", "").strip():
                    flash(f"This looks very close to “{top[0]['title']}”. Change your topic, or explain "
                          "below how yours differs and submit again.", "err")
                    return render_template("new_project.html", tree=tree(), form=f, force=True)
                try:
                    stored, orig = save_file(request.files.get("file"))
                except ValueError as e:
                    flash(str(e), "err")
                    return render_template("new_project.html", tree=tree(), form=f)
                status = "completed" if stored else ("completed" if f.get("status") == "completed" else "ongoing")
                cur = db().execute(
                    """INSERT INTO projects(department_id,title,abstract,keywords,author,supervisor,year,level,
                       status,file_path,file_name,submitted_by,override_note) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)""",
                    (dept, title, f.get("abstract", "").strip(), f.get("keywords", "").strip(),
                     f["author"].strip(), f.get("supervisor", "").strip(), f.get("year") or None,
                     f.get("level", "").strip(), status, stored, orig, g.user["id"],
                     f.get("override_note", "").strip() or None))
                db().commit()
                flash("Topic registered.", "ok")
                return redirect(url_for("project", pid=cur.lastrowid))
        return render_template("new_project.html", tree=tree(), form={"author": g.user["name"],
                               "department_id": g.user["department_id"]})

    def get_project(pid):
        p = db().execute(BASE_Q + " WHERE p.id=?", (pid,)).fetchone()
        if not p:
            abort(404)
        return p

    def can_edit(p):
        return g.user and (g.user["role"] in ("admin", "staff") or p["submitted_by"] == g.user["id"])

    @app.route("/projects/<int:pid>")
    def project(pid):
        p = get_project(pid)
        others = [dict(r) for r in db().execute(BASE_Q + " WHERE p.id<>? AND p.department_id=?",
                                                (pid, p["department_id"]))]
        sim = similarity.find_similar(p["title"], p["abstract"], p["keywords"], others, limit=5, min_score=0.3)
        return render_template("project.html", p=p, similar=sim, can_edit=can_edit(p))

    @app.post("/projects/<int:pid>/upload")
    @login_required
    def upload(pid):
        p = get_project(pid)
        if not can_edit(p):
            abort(403)
        try:
            stored, orig = save_file(request.files.get("file"))
            if not stored:
                raise ValueError("Choose a file to upload.")
        except ValueError as e:
            flash(str(e), "err")
            return redirect(url_for("project", pid=pid))
        if p["file_path"]:
            try:
                os.remove(os.path.join(app.config["UPLOAD_DIR"], p["file_path"]))
            except OSError:
                pass
        db().execute("UPDATE projects SET file_path=?,file_name=?,status='completed' WHERE id=?", (stored, orig, pid))
        db().commit()
        flash("Project work uploaded and marked completed.", "ok")
        return redirect(url_for("project", pid=pid))

    @app.route("/projects/<int:pid>/download")
    @login_required
    def download(pid):
        p = get_project(pid)
        if not p["file_path"]:
            abort(404)
        return send_from_directory(app.config["UPLOAD_DIR"], p["file_path"], as_attachment=True,
                                   download_name=p["file_name"])

    @app.post("/projects/<int:pid>/delete")
    @admin_required
    def delete(pid):
        p = get_project(pid)
        if p["file_path"]:
            try:
                os.remove(os.path.join(app.config["UPLOAD_DIR"], p["file_path"]))
            except OSError:
                pass
        db().execute("DELETE FROM projects WHERE id=?", (pid,))
        db().commit()
        flash("Project removed.", "ok")
        return redirect(url_for("index"))

    return app


if __name__ == "__main__":
    create_app().run(debug=os.environ.get("DEBUG") == "1", port=int(os.environ.get("PORT", 5000)))
