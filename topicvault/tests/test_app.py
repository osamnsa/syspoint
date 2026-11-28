import io, os, re, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
import similarity
from app import create_app

C = [
    {"id": 1, "title": "Design and Implementation of an Online Student Attendance System", "abstract": "A web portal to record lecture attendance.", "keywords": "attendance, web"},
    {"id": 2, "title": "Effect of Cement Replacement with Rice Husk Ash on Concrete Strength", "abstract": "", "keywords": "concrete"},
    {"id": 3, "title": "Hospital Patient Records Management Software", "abstract": "", "keywords": ""},
]


class Sim(unittest.TestCase):
    def top(self, title):
        r = similarity.find_similar(title, "", "", C)
        return r[0] if r else None

    def test_same_words(self):
        r = self.top("Design and Implementation of Online Student Attendance Systems")
        self.assertEqual(r["id"], 1); self.assertEqual(r["level"], "high")

    def test_same_meaning_different_words(self):
        r = self.top("Development of a Web-Based Pupil Attendance Register Application")
        self.assertEqual(r["id"], 1); self.assertGreater(r["meaning"], r["wording"])
        self.assertIn(r["level"], ("high", "possible"))

    def test_unrelated(self):
        self.assertIsNone(self.top("Solar Powered Irrigation Pump Controller"))

    def test_typo(self):
        r = self.top("Hospital Patient Record Managment Software")
        self.assertEqual(r["id"], 3)


class Flow(unittest.TestCase):
    def setUp(self):
        d = tempfile.mkdtemp()
        self.app = create_app({"DATABASE": d + "/t.db", "UPLOAD_DIR": d + "/up", "TESTING": True})
        self.c = self.app.test_client()

    def csrf(self, path="/login"):
        return re.search(r'name="csrf" value="(\w+)"', self.c.get(path).text).group(1)

    def post(self, path, data, path_for_csrf="/login", **kw):
        return self.c.post(path, data={**data, "csrf": self.csrf(path_for_csrf)}, **kw)

    def test_full_flow(self):
        r = self.post("/register", {"name": "Ada", "email": "a@x.com", "password": "password1"}, "/register")
        self.assertEqual(r.status_code, 302)
        for kind, name, parent in (("institution", "UNN", ""), ("faculty", "Engineering", 1), ("department", "Computer Science", 1)):
            self.post("/admin/structure", {"kind": kind, "name": name, "parent_id": parent}, "/admin/structure")
        base = {"department_id": 1, "title": "Online Student Attendance System", "author": "Ada", "abstract": "web portal"}
        r = self.post("/projects/new", base, "/projects/new")
        self.assertEqual(r.status_code, 302)
        # near-duplicate is blocked until explained
        dup = {**base, "title": "Online Student Attendance Systems"}
        self.assertIn("very close", self.post("/projects/new", dup, "/projects/new").text)
        self.assertEqual(self.post("/projects/new", {**dup, "override_note": "Uses biometrics"}, "/projects/new").status_code, 302)
        # live check api
        j = self.c.post("/api/check", json={"department_id": 1, "title": "Web based pupil attendance register"},
                        headers={"X-CSRF": self.csrf("/projects/new")}).json
        self.assertTrue(j["matches"])
        # upload
        r = self.post("/projects/1/upload", {"file": (io.BytesIO(b"%PDF-1.4"), "work.pdf")}, "/projects/1", content_type="multipart/form-data")
        self.assertEqual(r.status_code, 302)
        self.assertEqual(self.c.get("/projects/1/download").data, b"%PDF-1.4")
        bad = self.post("/projects/1/upload", {"file": (io.BytesIO(b"x"), "evil.exe")}, "/projects/1", content_type="multipart/form-data", follow_redirects=True)
        self.assertIn("Only PDF", bad.text)
        self.assertEqual(self.c.get("/browse?q=attendance").status_code, 200)

    def test_csrf_required(self):
        self.assertEqual(self.c.post("/login", data={"email": "a", "password": "b"}).status_code, 400)


if __name__ == "__main__":
    unittest.main()
