# Aarya IMS: Smile Hospitality — Institute Management System

**Tab Heading:** Aarya Institute Management System
**System:** Aarya IMS: Smile Hospitality — Hotel & Restaurant Training Institute Management System

Built with **core PHP (PDO)** + **MySQL** + **Bootstrap 5** (responsive UI), styled to match the Aarya HMS / Aarya RMS login-page design references.

---

## Features

| Module | What it does |
|---|---|
| **Authentication** | Split-screen branded login (dark navy branding panel + white login card), roles: admin / staff / student, forgot-password via email, bcrypt hashing, login throttling, CSRF tokens |
| **Courses** | All 14 institute courses from the course-list image, organised by department (Hotel Operations, Restaurant & Culinary, Bakery & Patisserie, Media & Content) — includes the restaurant training curriculum |
| **Students** | Registration (auto student codes), profiles, guardians, view page with enrollments & invoices |
| **Enrollments** | Enroll students into course + batch with dates; status workflow pending → active → completed / dropped; duplicate-active protection |
| **Admin Dashboard** | KPI cards (students, enrollments, courses, monthly revenue, outstanding fees, low stock), revenue trend + department charts, recent enrollments/payments, low-stock & overdue alerts |
| **Inventory Tracking** | Items (SKU, category, unit, reorder level, supplier, location), stock-in/stock-out transactions with quantity updates, low-stock alerts |
| **Attendance** | Mark present/absent/leave per course + batch + date (upsert), recent records log |
| **Student Progress** | Attendance %, assessment scores (assignment/exam/practical/project), overall progress = 40% attendance + 60% assessment average, progress board + per-student detail |
| **Fees & Invoices** | Invoice generation (course fee + registration fee + tax + discount), unique INV-YYYYMMDD-NNNN numbers, payment recording (cash/card/bank/online), outstanding balances, printable A4 invoice, overdue status |
| **Automated Emails** | Invoice issued, payment receipt, overdue reminders (manual button + daily cron script); every email logged in `email_log` |
| **Reports** | Monthly revenue summary (by month, method, top courses, 6-month chart) + attendance summary (per course/month, per student), CSV export |
| **Student Portal** | Self-service view of progress, attendance, invoices, balances, printable invoices, change password |
| **Security** | 100% PDO prepared statements (SQL-injection safe), escaped output (XSS-safe), bcrypt passwords, CSRF on every form, role guards, .htaccess protection |

---

## Requirements

- PHP **7.4+** (8.x recommended) with extensions: `pdo_mysql`, `mbstring` (optional), `openssl` (for random_bytes)
- MySQL **5.7+** / MariaDB
- Apache (for `.htaccess`) or Nginx (see note below) — or XAMPP / WAMP / Laragon
- Internet access for Bootstrap / Font Awesome / Chart.js CDNs (or vendor them locally)

---

## Installation (XAMPP / WAMP / any PHP+MySQL server)

1. **Copy the project** into your web root, e.g. `C:\xampp\htdocs\aarya-ims` or `/var/www/html/aarya-ims`.
2. **Start Apache + MySQL** in XAMPP.
3. **Configure the database credentials** in `config/db.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'aarya_ims');
   define('DB_USER', 'root');
   define('DB_PASS', '');          // XAMPP default is empty; set your MySQL password
   ```
4. **Install** — either:
   - **Option A (recommended):** open `http://localhost/aarya-ims/install.php` — it creates the database and imports all tables + demo data, then sends you to the login page. Delete `install.php` afterwards for security.
   - **Option B (manual):** import `sql/database.sql` via phpMyAdmin or:
     ```bash
     mysql -u root -p < sql/database.sql
     ```
5. **Login** with a demo account (see below).

### Demo accounts

| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Staff | `staff` | `staff123` |
| Student | `student` | `student123` |

> Change these passwords immediately after first login (Profile → Change Password).

---

## Email notifications (fee payments, receipts, reminders)

The app sends emails via PHP `mail()` and records every attempt in **Settings → Email Notification Log**.

- **Automatic:** invoice issued → student gets the invoice email; payment recorded → receipt email.
- **Manual:** Fees & Invoices → envelope icon → sends an overdue reminder for that invoice.
- **Automatic daily reminders (cron):**
  ```bash
  # Linux/Mac crontab — every day at 9:00 AM
  0 9 * * * php /var/www/html/aarya-ims/cron/daily_reminders.php >> /var/www/html/aarya-ims/cron/reminders.log 2>&1
  ```
  Windows: use Task Scheduler to run `php C:\xampp\htdocs\aarya-ims\cron\daily_reminders.php` daily.
- Reminders are sent at most once every 3 days per overdue invoice.

> **Production tip:** `mail()` depends on the server's sendmail configuration. For reliable delivery (e.g. Gmail SMTP), replace the body of `send_email()` in `includes/mailer.php` with PHPMailer using the addresses already stored in Settings. No other code changes are needed.

---

## Project structure

```
aarya-ims/
├── index.php                 # role-based redirect
├── login.php                 # branded split-screen login (reference design)
├── forgot_password.php       # email reset link
├── reset_password.php        # token-based password reset
├── logout.php
├── install.php               # one-click installer (delete after use!)
├── dashboard.php             # admin dashboard (KPIs + charts)
├── courses.php               # course CRUD (hotel + restaurant curriculum)
├── students.php              # student CRUD + profiles
├── enrollments.php           # enrollment management
├── attendance.php            # daily attendance marking
├── progress.php              # student progress tracking
├── inventory.php             # inventory items + stock in/out
├── fees.php                  # invoices, payments, reminders, balances
├── invoice_print.php         # printable A4 invoice
├── reports.php               # revenue + attendance summaries, CSV export
├── portal.php                # student self-service portal
├── settings.php              # institute settings + email log (admin)
├── profile.php               # change password
├── config/db.php             # PDO connection (edit credentials here)
├── includes/                 # functions, auth, mailer, layout
├── assets/css/style.css      # theme
├── assets/js/app.js
├── sql/database.sql          # schema + seed data
├── cron/daily_reminders.php  # automated overdue reminders
└── .htaccess                 # directory protection
```

---

## Security notes

- **SQL injection:** every query uses PDO prepared statements with bound parameters — user input never reaches SQL strings.
- **XSS:** all dynamic output passes through `h()` (htmlspecialchars).
- **CSRF:** every POST form carries a per-session token, verified server-side.
- **Passwords:** bcrypt via `password_hash()` / `password_verify()`.
- **Sessions:** session ID regenerated on login; throttled login attempts (5 tries per IP).
- **Access control:** role guards on every page; students are confined to the portal.
- **Files:** `config/`, `includes/`, `sql/`, `cron/` are denied via `.htaccess` (Apache). On Nginx add equivalent `location` deny rules or move the project outside the web root's `sql/includes/config` paths.

---

## Nginx note

If you use Nginx, `.htaccess` is ignored — add to your server block:

```nginx
location ~ ^/(config|includes|sql|cron)/ { deny all; }
```

---

## Currency

All amounts are in **Nepali Rupees (NPR)**. Seed/demo data (course fees, invoices, payments, inventory costs) was converted from USD at the official **Nepal Rastra Bank rate of 1 USD = NPR 152.19 (11 Aug 2026)**. The currency symbol is stored in **Settings → Currency Symbol** — change it there at any time without touching code.

---

## Customisation

- **Courses / departments / fees:** Courses → Add/Edit (or edit seed data in `sql/database.sql`).
- **Currency, tax rate, registration fee, branding:** Settings (admin).
- **Look & feel:** `assets/css/style.css` (brand colours match the reference images: navy `#0b1f3c`, accent `#3fa9f5`).

© 2026 Aarya Institute of Hotel & Restaurant Management. All rights reserved.
