# EduDesk IMS — Institute Management System (PHP + MySQL)

A multi-page **Institute Management System** built with **PHP (PDO)**, **MySQL**, **HTML5**, **CSS3**, and **JavaScript**.

## Pages & Modules (Separate Dedicated Pages)

1. **`index.php` — Institute Dashboard**
   - Live MySQL KPI summary (total students, active courses, total fees collected, pending fee dues), recent admissions, recent receipts, and database status indicator.
2. **`courses.php` — Course Page**
   - Add, edit, search, filter, and safely delete courses (blocks deletion if students are enrolled).
   - Shows duration, course fee, enrolled student counts, and total fees collected per course.
3. **`register.php` — Registration Panel**
   - Registers students with personal/guardian details, auto-generated or custom Enrollment No (`IMS-YYYY-XXXX`), course assignment, fee/discount setup, and optional initial admission fee deposit inside a single MySQL transaction.
4. **`students.php` & `student-details.php` — Student Info Page**
   - Search and filter students by course, student status (`active`, `completed`, `dropped`), and fee status (`paid`, `partial`, `unpaid`, `pending`).
   - Edit student details, view complete individual student profile and chronological fee ledger (`student-details.php?id=...`), or safely delete records with zero receipts.
5. **`fees-deposit.php` & `receipt.php` — Fees Deposit Panel**
   - Searchable student selector that dynamically fetches live student fee balance and payment history via `api/student-fee-info.php`.
   - Transaction-safe fee deposit (`SELECT ... FOR UPDATE` row lock prevents concurrent overpayment), unique receipt numbering (`RCP-YYYY-NNNNN`), and printable official fee receipts (`receipt.php?id=...`).
6. **`fee-due-list.php` & `api/export-due-list.php` — Fee Due List Generator**
   - Filter pending dues by course, due category (unpaid, partial, pending, paid), student status, minimum due amount, and admission date range.
   - Supports formatted print/PDF reports and server-side CSV export (`api/export-due-list.php`).

## Project Structure

```text
institute-management/
├── api/
│   ├── export-due-list.php     # CSV export endpoint for Fee Due List
│   ├── health.php              # JSON database connectivity & row count check
│   └── student-fee-info.php    # JSON endpoint for live student fee summary & history
├── assets/
│   ├── css/style.css           # Responsive UI + print stylesheet
│   └── js/app.js               # Fee calculators, modals, live student ledger lookup
├── config/
│   ├── config.php              # App & MySQL configuration (XAMPP defaults)
│   └── database.php            # PDO MySQL connection & health utilities
├── database/
│   ├── schema.sql              # MySQL tables (courses, students, fee_payments)
│   └── seed.sql                # Sample demonstration courses, students & receipts
├── includes/
│   ├── footer.php
│   ├── header.php
│   ├── helpers.php             # Formatting, escaping, CSRF, flash messages
│   └── repositories.php        # Prepared PDO queries & transactional logic
├── courses.php                 # Course Page
├── fee-due-list.php            # Fee Due List Generator
├── fees-deposit.php            # Fees Deposit Panel
├── index.php                   # Dashboard
├── install.php                 # One-click MySQL database & seed initializer
├── receipt.php                 # Printable Fee Receipt
├── register.php                # Registration Panel
├── student-details.php         # Individual Student Profile & Fee Ledger
└── students.php                # Student Info Directory
```

## Setup & Running Locally

### Option A: XAMPP / WAMP / Laragon (Recommended for PHP + MySQL)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy (or link) the `institute-management` folder into `C:\xampp\htdocs\institute-management`.
3. If your MySQL `root` user has a password or uses custom credentials, either set environment variables (`IMS_DB_HOST`, `IMS_DB_PORT`, `IMS_DB_NAME`, `IMS_DB_USER`, `IMS_DB_PASS`) or create `config/config.local.php`:
   ```php
   <?php
   return [
       'db' => [
           'host' => '127.0.0.1',
           'port' => 3306,
           'name' => 'institute_management',
           'user' => 'root',
           'pass' => 'your_mysql_password',
       ],
   ];
   ```
4. Open `http://localhost/institute-management/install.php` in your browser and click **Run Database Setup Now** (creates `institute_management` database, tables, and optional sample data).
   - *Manual alternative:* Import `database/schema.sql` and `database/seed.sql` via phpMyAdmin (`http://localhost/phpmyadmin`).
5. Visit `http://localhost/institute-management/`.

### Option B: PHP Built-in Web Server (CLI)
If `php` and `mysql` are installed on your system:
```powershell
cd "c:\Users\krish\Downloads\Minor Project\institute-management"
php -S localhost:8000
```
Then open `http://localhost:8000/install.php` to initialize the database and navigate to `http://localhost:8000/`.

## Verifying Database Connectivity
Visit `api/health.php` (e.g., `http://localhost/institute-management/api/health.php`) to verify live MySQL connection, server version, schema status, and table row counts.
