-- =====================================================================
-- AARYA IMS : Smile Hospitality  —  Institute Management System
-- Hotel & Restaurant Training Institute
-- Core PHP + MySQL schema and seed data
-- Import via phpMyAdmin or:  mysql -u root -p < database.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS aarya_ims CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE aarya_ims;

-- ---------------------------------------------------------------------
-- USERS (admin / staff / student login accounts)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  phone VARCHAR(20) DEFAULT NULL,
  password VARCHAR(255) NOT NULL,               -- bcrypt via password_hash()
  role ENUM('admin','staff','student') NOT NULL DEFAULT 'staff',
  status TINYINT(1) NOT NULL DEFAULT 1,         -- 1 = active, 0 = disabled
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- COURSES (Hotel + Restaurant training curriculum)
-- ---------------------------------------------------------------------
CREATE TABLE courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  department ENUM('Hotel Operations','Restaurant & Culinary','Bakery & Patisserie','Media & Content') NOT NULL DEFAULT 'Hotel Operations',
  duration_weeks INT UNSIGNED NOT NULL DEFAULT 4,
  fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  description TEXT,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- STUDENTS
-- ---------------------------------------------------------------------
CREATE TABLE students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_code VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED DEFAULT NULL,            -- optional login account (role student)
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(120) DEFAULT NULL,
  phone VARCHAR(20) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  dob DATE DEFAULT NULL,
  guardian_name VARCHAR(100) DEFAULT NULL,
  guardian_phone VARCHAR(20) DEFAULT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_student_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ENROLLMENTS (student -> course)
-- ---------------------------------------------------------------------
CREATE TABLE enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  batch VARCHAR(60) DEFAULT NULL,
  start_date DATE DEFAULT NULL,
  end_date DATE DEFAULT NULL,
  status ENUM('pending','active','completed','dropped') NOT NULL DEFAULT 'active',
  enrolled_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_enroll (student_id, course_id, batch),
  CONSTRAINT fk_enroll_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_enroll_course  FOREIGN KEY (course_id)  REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_enroll_user    FOREIGN KEY (enrolled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ATTENDANCE (per enrollment per date)
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  att_date DATE NOT NULL,
  att_status ENUM('present','absent','leave') NOT NULL DEFAULT 'present',
  remarks VARCHAR(255) DEFAULT NULL,
  marked_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_att (enrollment_id, att_date),
  CONSTRAINT fk_att_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_user    FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ASSESSMENTS (student progress tracking)
-- ---------------------------------------------------------------------
CREATE TABLE assessments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  assess_type ENUM('assignment','exam','practical','project') NOT NULL DEFAULT 'assignment',
  score DECIMAL(6,2) NOT NULL DEFAULT 0,
  max_score DECIMAL(6,2) NOT NULL DEFAULT 100,
  assess_date DATE DEFAULT NULL,
  remarks VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_assess_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- INVOICES (fee management)
-- ---------------------------------------------------------------------
CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(30) NOT NULL UNIQUE,
  enrollment_id INT UNSIGNED NOT NULL,
  issue_date DATE NOT NULL,
  due_date DATE NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  notes TEXT,
  last_reminded_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_inv_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE invoice_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_iitem_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  pay_method ENUM('cash','card','bank','online') NOT NULL DEFAULT 'cash',
  reference VARCHAR(80) DEFAULT NULL,
  received_by INT UNSIGNED DEFAULT NULL,
  paid_at DATETIME NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_inv   FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_user  FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- INVENTORY (items + stock transactions)
-- ---------------------------------------------------------------------
CREATE TABLE inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  sku VARCHAR(40) DEFAULT NULL,
  category VARCHAR(60) DEFAULT 'Kitchen Supplies',
  unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
  quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
  reorder_level DECIMAL(10,2) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
  supplier VARCHAR(120) DEFAULT NULL,
  location VARCHAR(80) DEFAULT NULL,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE inventory_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  txn_type ENUM('in','out') NOT NULL,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(10,2) DEFAULT NULL,
  txn_date DATE NOT NULL,
  reference VARCHAR(80) DEFAULT NULL,
  remarks VARCHAR(255) DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_txn_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_txn_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PASSWORD RESETS
-- ---------------------------------------------------------------------
CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- EMAIL LOG (automated notifications)
-- ---------------------------------------------------------------------
CREATE TABLE email_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient VARCHAR(120) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  body TEXT,
  status ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  error TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SETTINGS (key/value)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value TEXT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- AUDIT LOG
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(200) NOT NULL,
  details TEXT,
  ip VARCHAR(45) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- SEED DATA
-- =====================================================================

-- ---- Demo users (passwords: admin123 / staff123 / student123) --------
INSERT INTO users (full_name, username, email, phone, password, role, status) VALUES
('Aarya Admin','admin','admin@aarya-ims.com','+977 9800000001','$2b$10$T1U9Sz.XYxlwDUsQXAJ2zeGyM7hyEgqIXFUtm3ggEzAruL8hUvmr6','admin',1),
('Priya Gurung','staff','staff@aarya-ims.com','+977 9800000002','$2b$10$rfXDA5jsr8FZm6exdpG1duTwmWR4JEkM896PAe7JX/62g1py036FW','staff',1),
('Rahul Verma','student','rahul@example.com','+977 9800000003','$2b$10$eQyPo.NiIMLustsFX28izuoQz3V6/q2qaMRGF0VxEgMVzmAxvsHPa','student',1);

-- ---- Courses (from institute course list image) -----------------------
-- Fees converted to Nepali Rupees @ NRB rate 1 USD = NPR 152.19 (11 Aug 2026)
INSERT INTO courses (course_code, name, department, duration_weeks, fee, description) VALUES
('CRS-HOP-001','Housekeeping','Hotel Operations',8,68485.50,'Professional housekeeping training: room cleaning standards, linen management, guest amenities and floor supervision.'),
('CRS-HOP-002','Cleaner','Hotel Operations',4,45657.00,'Cleaning techniques, chemicals and safety, waste handling and public area maintenance.'),
('CRS-HOP-003','Introduction (Only)','Hotel Operations',2,22828.50,'Short orientation covering the basics of the hospitality industry for beginners.'),
('CRS-RC-001','Kitchen Helper','Restaurant & Culinary',4,53266.50,'Kitchen support skills: prep, washing, storage hygiene and kitchen safety.'),
('CRS-RC-002','Cook','Restaurant & Culinary',12,98923.50,'Complete cooking programme: basic to advanced kitchen techniques, menu preparation and food cost control.'),
('CRS-RC-003','Waiter','Restaurant & Culinary',6,60876.00,'Food & beverage service: table setting, order taking, serving etiquette and guest care.'),
('CRS-RC-004','Butcher','Restaurant & Culinary',8,76095.00,'Meat cutting, portioning, storage and hygiene for professional kitchens.'),
('CRS-RC-005','Bartender','Restaurant & Culinary',10,91314.00,'Mixology, bar operations, beverage service and responsible serving.'),
('CRS-RC-006','Barista','Restaurant & Culinary',8,83704.50,'Espresso preparation, latte art, coffee machine care and café service.'),
('CRS-RC-007','Sushi','Restaurant & Culinary',10,106533.00,'Traditional sushi preparation: rice, fish selection, rolling and presentation.'),
('CRS-RC-008','Pizza','Restaurant & Culinary',6,68485.50,'Dough making, sauce preparation, toppings and wood-fired oven techniques.'),
('CRS-RC-009','Warehouse Helper','Restaurant & Culinary',4,53266.50,'Goods receiving, stock storage, FIFO management and dispatch support.'),
('CRS-BAK-001','Bakery','Bakery & Patisserie',10,91314.00,'Breads, cakes, pastries and patisserie finishing for professional bakeries.'),
('CRS-MED-001','Video Making','Media & Content',12,121752.00,'Videography, editing, lighting and content production for hospitality marketing.');

-- ---- Students ----------------------------------------------------------
INSERT INTO students (student_code, user_id, full_name, email, phone, address, dob, guardian_name, guardian_phone, status) VALUES
('STU-2026-001',3,'Rahul Verma','rahul@example.com','+977 9800000003','Kathmandu, Nepal','2004-03-15','Raj Verma','+977 9800000103','active'),
('STU-2026-002',NULL,'Sita Sharma','sita@example.com','+977 9800000004','Lalitpur, Nepal','2005-07-22','Mohan Sharma','+977 9800000104','active'),
('STU-2026-003',NULL,'Kiran Tamang','kiran@example.com','+977 9800000005','Bhaktapur, Nepal','2003-11-02','Dawa Tamang','+977 9800000105','active'),
('STU-2026-004',NULL,'Aisha Khan','aisha@example.com','+977 9800000006','Pokhara, Nepal','2006-01-19','Imran Khan','+977 9800000106','active'),
('STU-2026-005',NULL,'Bikash Gurung','bikash@example.com','+977 9800000007','Butwal, Nepal','2002-09-30','Keshav Gurung','+977 9800000107','active'),
('STU-2026-006',NULL,'Nisha Thapa','nisha@example.com','+977 9800000008','Chitwan, Nepal','2005-05-11','Suresh Thapa','+977 9800000108','active'),
('STU-2026-007',NULL,'Deepak Rai','deepak@example.com','+977 9800000009','Dharan, Nepal','2004-12-08','Anil Rai','+977 9800000109','active'),
('STU-2026-008',NULL,'Maya Shrestha','maya@example.com','+977 9800000010','Kathmandu, Nepal','2005-08-25','Prakash Shrestha','+977 9800000110','active');

-- ---- Enrollments ---------------------------------------------------------
INSERT INTO enrollments (student_id, course_id, batch, start_date, end_date, status, enrolled_by) VALUES
(1,2,'Batch 2026-A','2026-06-15','2026-09-07','active',1),      -- Rahul -> Cook
(2,3,'Batch 2026-A','2026-06-15','2026-08-07','completed',1),   -- Sita -> Waiter
(3,1,'Batch 2026-A','2026-06-15','2026-07-10','completed',1),   -- Kiran -> Housekeeping
(4,7,'Batch 2026-A','2026-07-01','2026-09-10','active',1),      -- Aisha -> Bartender
(5,14,'Batch 2026-A','2026-06-22','2026-09-14','active',1),     -- Bikash -> Video Making
(6,5,'Batch 2026-A','2026-07-06','2026-08-03','pending',1),     -- Nisha -> Kitchen Helper
(7,6,'Batch 2026-B','2026-08-03','2026-10-26','active',1),      -- Deepak -> Cook (batch B)
(8,12,'Batch 2026-A','2026-07-13','2026-09-21','active',1);     -- Maya -> Bakery

-- ---- Attendance (July/August 2026 sessions, Mon-Fri) ----------------------
INSERT INTO attendance (enrollment_id, att_date, att_status, marked_by) VALUES
(1,'2026-07-13','present',2),(1,'2026-07-14','present',2),(1,'2026-07-15','present',2),(1,'2026-07-16','absent',2),(1,'2026-07-17','present',2),
(1,'2026-07-20','present',2),(1,'2026-07-21','present',2),(1,'2026-07-22','leave',2),(1,'2026-07-23','present',2),(1,'2026-07-24','present',2),
(1,'2026-07-27','present',2),(1,'2026-07-28','present',2),(1,'2026-07-29','present',2),(1,'2026-07-30','present',2),(1,'2026-07-31','absent',2),
(1,'2026-08-03','present',2),(1,'2026-08-04','present',2),(1,'2026-08-05','present',2),(1,'2026-08-06','present',2),(1,'2026-08-07','present',2),
(4,'2026-07-13','present',2),(4,'2026-07-14','present',2),(4,'2026-07-15','present',2),(4,'2026-07-16','present',2),(4,'2026-07-17','present',2),
(4,'2026-07-20','present',2),(4,'2026-07-21','present',2),(4,'2026-07-22','present',2),(4,'2026-07-23','present',2),(4,'2026-07-24','present',2),
(4,'2026-07-27','present',2),(4,'2026-07-28','present',2),(4,'2026-07-29','present',2),(4,'2026-07-30','present',2),(4,'2026-07-31','present',2),
(4,'2026-08-03','present',2),(4,'2026-08-04','present',2),(4,'2026-08-05','present',2),(4,'2026-08-06','present',2),(4,'2026-08-07','absent',2),
(5,'2026-07-13','present',2),(5,'2026-07-14','present',2),(5,'2026-07-15','present',2),(5,'2026-07-16','present',2),(5,'2026-07-17','present',2),
(5,'2026-07-20','present',2),(5,'2026-07-21','present',2),(5,'2026-07-22','present',2),(5,'2026-07-23','present',2),(5,'2026-07-24','present',2),
(5,'2026-07-27','present',2),(5,'2026-07-28','present',2),(5,'2026-07-29','present',2),(5,'2026-07-30','present',2),(5,'2026-07-31','present',2),
(5,'2026-08-03','present',2),(5,'2026-08-04','present',2),(5,'2026-08-05','present',2),(5,'2026-08-06','present',2),(5,'2026-08-07','present',2),
(7,'2026-08-03','present',2),(7,'2026-08-04','present',2),(7,'2026-08-05','present',2),(7,'2026-08-06','present',2),(7,'2026-08-07','present',2),
(8,'2026-07-13','present',2),(8,'2026-07-14','present',2),(8,'2026-07-15','present',2),(8,'2026-07-16','present',2),(8,'2026-07-17','present',2),
(8,'2026-07-20','present',2),(8,'2026-07-21','present',2),(8,'2026-07-22','present',2),(8,'2026-07-23','present',2),(8,'2026-07-24','present',2),
(8,'2026-07-27','present',2),(8,'2026-07-28','present',2),(8,'2026-07-29','present',2),(8,'2026-07-30','present',2),(8,'2026-07-31','present',2),
(8,'2026-08-03','present',2),(8,'2026-08-04','present',2),(8,'2026-08-05','present',2),(8,'2026-08-06','present',2),(8,'2026-08-07','absent',2);

-- ---- Assessments (progress) ------------------------------------------------
INSERT INTO assessments (enrollment_id, title, assess_type, score, max_score, assess_date, remarks) VALUES
(1,'Knife Skills Practical','practical',86,100,'2026-07-10','Good technique, needs speed'),
(1,'Food Safety Quiz','exam',92,100,'2026-07-24','Excellent'),
(1,'Vegetable Prep Assignment','assignment',78,100,'2026-08-05','Satisfactory'),
(4,'Cocktail Basics Practical','practical',88,100,'2026-07-24','Very good'),
(4,'Bar Math Exam','exam',74,100,'2026-08-05','Needs improvement on costing'),
(5,'Camera Operation Practical','practical',90,100,'2026-07-20','Great framing'),
(5,'Editing Project 1','project',85,100,'2026-08-01','Good pacing'),
(8,'Bread Dough Practical','practical',81,100,'2026-07-25','Good fermentation control'),
(8,'Pastry Theory Exam','exam',69,100,'2026-08-06','Revise lamination techniques'),
(2,'Service Etiquette Exam','exam',91,100,'2026-06-30','Excellent'),
(3,'Room Setup Practical','practical',84,100,'2026-07-01','Neat and systematic');

-- ---- Invoices + items + payments (NPR @ 152.19) ---------------------------
INSERT INTO invoices (invoice_no, enrollment_id, issue_date, due_date, subtotal, discount, tax_rate, tax_amount, total, paid_amount, notes) VALUES
('INV-20260615-0001',1,'2026-06-15','2026-06-30',106533.00,0,0,0,106533.00,106533.00,'Full payment'),
('INV-20260615-0002',2,'2026-06-15','2026-06-30',60876.00,0,0,0,60876.00,60876.00,''),
('INV-20260615-0003',3,'2026-06-15','2026-06-30',68485.50,0,0,0,68485.50,68485.50,''),
('INV-20260701-0004',4,'2026-07-01','2026-07-25',91314.00,0,0,0,91314.00,45657.00,'Balance pending'),
('INV-20260622-0005',5,'2026-06-22','2026-07-10',121752.00,0,0,0,121752.00,121752.00,''),
('INV-20260706-0006',6,'2026-07-06','2026-07-21',53266.50,0,0,0,53266.50,0.00,'Awaiting first instalment'),
('INV-20260803-0007',7,'2026-08-03','2026-08-18',98923.50,0,0,0,98923.50,98923.50,''),
('INV-20260713-0008',8,'2026-07-13','2026-07-28',91314.00,0,0,0,91314.00,91314.00,'');

INSERT INTO invoice_items (invoice_id, description, amount) VALUES
(1,'Course Fee - Cook',98923.50),(1,'Registration Fee',7609.50),
(2,'Course Fee - Waiter',60876.00),
(3,'Course Fee - Housekeeping',68485.50),
(4,'Course Fee - Bartender',91314.00),
(5,'Course Fee - Video Making',121752.00),
(6,'Course Fee - Kitchen Helper',53266.50),
(7,'Course Fee - Cook',98923.50),
(8,'Course Fee - Bakery',91314.00);

INSERT INTO payments (invoice_id, amount, pay_method, reference, received_by, paid_at, note) VALUES
(1,106533.00,'bank','TRX-88231',1,'2026-06-18 10:24:00','Bank transfer received'),
(2,60876.00,'cash','REC-00021',1,'2026-06-20 12:05:00','Cash at office'),
(3,68485.50,'cash','REC-00030',1,'2026-06-21 11:40:00','Cash at office'),
(4,45657.00,'cash','REC-00058',1,'2026-07-10 15:30:00','First instalment'),
(5,121752.00,'online','PAY-1120',1,'2026-06-28 09:12:00','Online gateway'),
(7,98923.50,'card','CARD-0091',1,'2026-08-05 14:00:00','Card payment'),
(8,91314.00,'bank','TRX-89012',1,'2026-07-20 10:15:00','Bank transfer');

-- ---- Inventory (costs in NPR @ 152.19) -------------------------------------
INSERT INTO inventory_items (name, sku, category, unit, quantity, reorder_level, unit_cost, supplier, location) VALUES
('All-Purpose Flour 50kg','INV-FLR-001','Bakery','bag',18,10,4261.32,'Kathmandu Flour Mills','Store A'),
('Refined Sugar 50kg','INV-SGR-001','Bakery','bag',12,8,4870.08,'Kathmandu Flour Mills','Store A'),
('Fresh Chicken (kg)','INV-CHK-001','Kitchen Supplies','kg',25,30,426.13,'Fresh Farm Supplier','Cold Room'),
('Beef Cuts (kg)','INV-BEF-001','Kitchen Supplies','kg',14,15,639.20,'Fresh Farm Supplier','Cold Room'),
('Basmati Rice 25kg','INV-RIC-001','Kitchen Supplies','bag',20,10,3652.56,'Foods Nepal','Store A'),
('Cooking Oil 15L','INV-OIL-001','Kitchen Supplies','can',9,8,2815.51,'Foods Nepal','Store B'),
('Coffee Beans 1kg','INV-CFF-001','Bar','pack',40,20,1826.28,'Himalayan Coffee','Bar Store'),
('Espresso Machine Parts Kit','INV-ESM-001','Bar','kit',2,3,12936.15,'Café Equipment Co.','Bar Store'),
('Cleaning Detergent 5L','INV-CLN-001','Housekeeping','bottle',6,10,1027.28,'CleanCare Supplies','Utility Room'),
('Disposable Gloves (box)','INV-GLV-001','Housekeeping','box',4,8,487.01,'CleanCare Supplies','Utility Room'),
('Wine Glasses (set of 6)','INV-WIN-001','Bar','set',8,5,2130.66,'Tableware House','Dining Store'),
('Paper Napkins (pack)','INV-NAP-001','Dining','pack',35,15,319.60,'Tableware House','Dining Store');

INSERT INTO inventory_transactions (item_id, txn_type, quantity, unit_cost, txn_date, reference, remarks, user_id) VALUES
(1,'in',20,4261.32,'2026-07-01','PO-101','Monthly purchase',1),
(2,'in',15,4870.08,'2026-07-01','PO-101','Monthly purchase',1),
(3,'in',40,426.13,'2026-07-02','PO-102','Weekly supply',1),
(3,'out',15,426.13,'2026-07-10','ISS-301','Kitchen usage',2),
(4,'in',20,639.20,'2026-07-02','PO-102','Weekly supply',1),
(4,'out',6,639.20,'2026-07-12','ISS-302','Kitchen usage',2),
(5,'in',20,3652.56,'2026-07-01','PO-101','Monthly purchase',1),
(6,'in',10,2815.51,'2026-07-05','PO-103','Monthly purchase',1),
(6,'out',1,2815.51,'2026-07-15','ISS-303','Kitchen usage',2),
(7,'in',50,1826.28,'2026-07-06','PO-104','Bar restock',1),
(7,'out',10,1826.28,'2026-07-20','ISS-304','Training usage',2),
(8,'in',3,12936.15,'2026-07-08','PO-105','Spare parts',1),
(8,'out',1,12936.15,'2026-07-22','ISS-305','Repair',2),
(9,'in',12,1027.28,'2026-07-09','PO-106','Housekeeping',1),
(9,'out',6,1027.28,'2026-07-25','ISS-306','Usage',2),
(10,'in',10,487.01,'2026-07-09','PO-106','Housekeeping',1),
(10,'out',6,487.01,'2026-07-26','ISS-307','Usage',2),
(11,'in',8,2130.66,'2026-07-10','PO-107','Dining restock',1),
(12,'in',35,319.60,'2026-07-10','PO-107','Dining restock',1);

-- ---- Settings -----------------------------------------------------------------
INSERT INTO settings (setting_key, setting_value) VALUES
('institute_name','Aarya Institute of Hotel & Restaurant Management'),
('system_name','Aarya IMS: Smile Hospitality'),
('tagline','Transforming Hospitality Education Through Innovation...'),
('address','Kathmandu, Nepal'),
('phone','+977 9800000000'),
('email_from','no-reply@aarya-ims.com'),
('support_email','support@aarya-ims.com'),
('currency','NPR '),
('tax_rate','0'),
('registration_fee','7609.5'),
('invoice_footer','Thank you for choosing Aarya Institute. Payment due by the due date.');

-- ---- Audit log -----------------------------------------------------------------
INSERT INTO audit_log (user_id, action, details) VALUES
(1,'SEED','Initial database seeded'),
(1,'LOGIN','Demo admin first login');
