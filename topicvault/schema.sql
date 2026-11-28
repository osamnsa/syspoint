CREATE TABLE IF NOT EXISTS institutions (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, short_name TEXT);
CREATE TABLE IF NOT EXISTS faculties (
  id INTEGER PRIMARY KEY, institution_id INTEGER NOT NULL REFERENCES institutions(id) ON DELETE CASCADE,
  name TEXT NOT NULL, UNIQUE(institution_id, name));
CREATE TABLE IF NOT EXISTS departments (
  id INTEGER PRIMARY KEY, faculty_id INTEGER NOT NULL REFERENCES faculties(id) ON DELETE CASCADE,
  name TEXT NOT NULL, UNIQUE(faculty_id, name));
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE, name TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'student' CHECK (role IN ('student','staff','admin')),
  department_id INTEGER REFERENCES departments(id), created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS projects (
  id INTEGER PRIMARY KEY,
  department_id INTEGER NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
  title TEXT NOT NULL, abstract TEXT, keywords TEXT,
  author TEXT NOT NULL, supervisor TEXT, year INTEGER,
  level TEXT,  -- e.g. ND, HND, BSc, MSc, PhD
  status TEXT NOT NULL DEFAULT 'ongoing' CHECK (status IN ('ongoing','completed')),
  file_path TEXT, file_name TEXT,
  submitted_by INTEGER REFERENCES users(id),
  override_note TEXT,  -- reason given when submitted despite a high similarity warning
  created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS idx_projects_dept ON projects(department_id);
