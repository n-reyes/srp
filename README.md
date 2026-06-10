<<<<<<< HEAD
# Supplies Requisition Portal (SRP)

A centralized PHP/MySQL portal for submitting, approving, consolidating, and reporting on
supplies requisition requests across departments. Built per the SRP project documentation.

**Stack:** PHP 8 (procedural) · MySQL 5.7+ · Bootstrap 5 · Lucide Icons · Chart.js · PHPMailer (optional)

---

## 1. Setup on XAMPP / WAMP

### a. Copy the project
Place this entire folder inside your web root, e.g.:

```
C:\xampp\htdocs\srp\
```

Then start Apache and MySQL from XAMPP control panel.

### b. Create the database
Open phpMyAdmin → click **Import** → choose `schema.sql` → Go.

This creates the `srp_db` database, all tables, and seed data (sample departments, users, items).

### c. Configure the connection
Edit `config/db.php` if your MySQL credentials differ from defaults:

```php
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'srp_db');
```

Also adjust `APP_BASE_URL` if you installed under a different folder name than `/srp`.

### d. Make the uploads folder writable
On Windows/XAMPP this is usually already writable. On Linux:

```bash
chmod -R 775 uploads/
```

### e. Open the app
Visit: <http://localhost/srp/>

---

## 2. Demo accounts

All demo users share the password **`Password123!`**

| Role | Email |
|------|-------|
| Super Admin / Purchasing | `superadmin@srp.local` |
| Admin Department Head | `adminhead@srp.local` |
| Department Head Approver (IT) | `ithead@srp.local` |
| Department Head Approver (HR) | `hrhead@srp.local` |
| Department Head Approver (Finance) | `finhead@srp.local` |
| Requestor (IT) | `itreq@srp.local` |
| Requestor (HR) | `hrreq@srp.local` |
| Requestor (Finance) | `finreq@srp.local` |

---

## 3. Trying the end-to-end flow

1. Sign in as **superadmin** → *Admin → Submission Window* → click **Open Window Manually** (set close time a few hours from now).
2. Sign in as **itreq** → *Requestor → New Request* → pick items, attach any test image, click **Submit for Approval**.
3. Sign in as **ithead** → *Approvals → Pending Approvals* → review and **Approve**.
4. Back as **superadmin** → *Procurement → Consolidate* → tick the approved requests → **Create & Submit for Final Approval**.
5. Sign in as **adminhead** → *Final Approval → Pending Consolidated* → **Approve & Generate PRF**.
6. A PRF reference is generated, all source requests roll up to `PRF Generated`, and notifications are sent at every step.

---

## 4. Submission window scheduler

The system opens the submission window every 8th of the month (or next working day, skipping
weekends and any dates in `holidays`), keeps it open for 2 days, and closes at 12:00 NN on day 2.

The scheduler is in `cron/run_scheduler.php`. Run it every 5 minutes:

### Windows Task Scheduler
```
Program:   C:\xampp\php\php.exe
Arguments: C:\xampp\htdocs\srp\cron\run_scheduler.php
Trigger:   Daily, repeat every 5 minutes
```

### Linux cron
```
*/5 * * * *  /usr/bin/php /var/www/html/srp/cron/run_scheduler.php >> /var/log/srp_cron.log 2>&1
```

The scheduler can also be triggered manually from *Admin → Submission Window → Schedule Next (auto)*.

---

## 5. Email notifications (PHPMailer)

By default, notifications are written to the `notifications` table (visible via the bell icon).
To enable real email, install PHPMailer:

```
composer require phpmailer/phpmailer
```

…or drop the `src/` folder from a PHPMailer release into `lib/PHPMailer/src/`.

Then set SMTP credentials in *Admin → Settings → SMTP*.

---

## 6. PRF Portal integration

When the Admin Department Head approves a consolidated request, `api/prf_integration.php` runs:

* Builds a JSON payload with all consolidated line items.
* POSTs it to the URL in *Admin → Settings → PRF API Endpoint*.
* Records the response in the `prf_log` table.
* Tags the consolidation with a `PRF-YYYYMMDD-XXXXXX` reference and updates all source request
  statuses to `prf_generated`.

If the endpoint is empty or unreachable, the PRF reference is still generated locally so the
workflow can continue — the request will be in `pending` PRF state and can be retried.

---

## 7. Folder structure

```
srp/
├── schema.sql                      MySQL schema + seed data
├── index.php                       Login
├── logout.php
├── dashboard.php                   Role-based dashboard
├── notifications.php
├── config/
│   ├── db.php
│   └── mailer.php
├── includes/
│   ├── auth.php
│   ├── functions.php               Audit, notify, window helpers, CSRF, formatting
│   ├── header.php                  Sidebar + topbar layout
│   └── footer.php
├── assets/css/style.css
├── uploads/                        Inventory evidence pictures
├── requestor/
│   ├── create_request.php
│   ├── edit_request.php
│   ├── my_requests.php
│   └── view_request.php
├── approver/                       Department Head Approver
│   ├── pending_approvals.php
│   ├── review_request.php
│   └── department_history.php
├── admin/                          Super Admin / Purchasing
│   ├── requests_inbox.php
│   ├── consolidate.php
│   ├── consolidation_view.php
│   ├── consolidation_history.php
│   ├── consolidation_export.php    (CSV download)
│   ├── view_request.php
│   ├── items.php                   Master item list
│   ├── users.php
│   ├── departments.php
│   ├── submission_window.php
│   ├── holidays.php
│   ├── settings.php
│   └── audit_log.php
├── admin_head/                     Admin Department Head
│   ├── pending_consolidated.php
│   ├── review_consolidated.php
│   └── consolidation_history.php
├── reports/
│   ├── department_summary.php
│   ├── item_summary.php
│   ├── budget_utilization.php
│   ├── monthly_comparison.php
│   ├── trend_analysis.php
│   └── approval_history.php
├── api/
│   └── prf_integration.php
├── cron/
│   └── run_scheduler.php
└── lib/
    └── (PHPMailer goes here if installing manually)
```

---

## 8. Mapping to the SRP documentation

| Doc section | Implementation |
|--|--|
| 4.1 Super Admin / Purchasing | `admin/*` — users, items, departments, consolidation, settings, audit log |
| 4.2 Admin Department Head | `admin_head/*` — final approval, PRF trigger |
| 4.3 Department Head Approver | `approver/*` — review, approve/return/reject with remarks |
| 4.4 Requestor | `requestor/*` — create, edit/resubmit, view; mandatory image upload |
| 5.1 System Opening Schedule | `cron/run_scheduler.php`, `admin/submission_window.php`, `admin/holidays.php` |
| 5.2 Request Submission Process | `requestor/create_request.php` — blocks submission without attachment |
| 5.3 Dept Approval Process | `approver/review_request.php` |
| 5.4 Consolidation Process | `admin/consolidate.php` — auto-aggregates duplicates with dept breakdown |
| 5.5 Final Approval Process | `admin_head/review_consolidated.php` |
| 5.6 Automatic PRF Generation | `api/prf_integration.php` — POSTs to PRF endpoint, logs response |
| 5.7 Monitoring & Reporting | `dashboard.php`, `reports/*` (CSV export on each) |
| 5.8 Audit Trail | `includes/functions.php` (srp_audit), `admin/audit_log.php` |

---

## 9. Security notes

* All POST forms use CSRF tokens (`srp_csrf_field` / `srp_csrf_check`).
* SQL uses mysqli prepared statements throughout.
* Passwords stored as bcrypt (`password_hash` / `password_verify`).
* Upload folder rejects PHP execution via `.htaccess`.
* Sessions are restricted; logout destroys the session.
* For production, also: enable HTTPS, set `session.cookie_secure = 1`, change all seed passwords,
  restrict MySQL user privileges, and configure a real SMTP relay.
=======
# srp
SRPv2
>>>>>>> 30f289f1608300d6f5b1968174213f14cb929bab
