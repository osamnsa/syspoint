<?php
/** Seeds the TEST database for the browser test. Prints the reviewer's 2FA secret. */
declare(strict_types=1);
putenv('DB_NAME=' . (getenv('DB_NAME') ?: 'projecthub_test'));
require __DIR__ . '/../../app/bootstrap.php';
if (!str_contains((string) getenv('DB_NAME'), 'test')) exit("Refusing: not a test database\n");
db()->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['file_requests', 'llm_cache', 'throttle', 'audit_log', 'topics', 'users', 'departments', 'faculties', 'institutions'] as $t) db()->exec("TRUNCATE TABLE $t");
db()->exec('SET FOREIGN_KEY_CHECKS = 1');
db()->exec("INSERT INTO institutions (id,name,short_name,type) VALUES (1,'University of Nigeria','UNN','university'),(2,'Yaba Polytechnic','YABATECH','polytechnic'),(3,'FCE Oyo','FCE','college_of_education')");
db()->exec("INSERT INTO faculties (id,institution_id,name) VALUES (1,1,'Faculty of Engineering'),(2,2,'School of Engineering'),(3,3,'School of Arts')");
db()->exec("INSERT INTO departments (id,faculty_id,name) VALUES (1,1,'Computer Science'),(2,1,'Civil Engineering'),(3,2,'Electrical Engineering'),(4,3,'English')");
$secret = totp_new_secret();
db()->prepare("INSERT INTO users (email,name,password_hash,role,institution_id,department_id,totp_secret,totp_enabled) VALUES ('reviewer@unn.test','Dr Reviewer',?,'reviewer',1,1,?,1)")
    ->execute([hash_password('Reviewer-pass-1'), encrypt_str($secret)]);
db()->prepare("INSERT INTO users (email,name,password_hash,role,institution_id,totp_secret,totp_enabled) VALUES ('admin@unn.test','Prof Admin',?,'inst_admin',1,?,1)")
    ->execute([hash_password('Admin-pass-1234'), encrypt_str($secret)]);
echo $secret;
