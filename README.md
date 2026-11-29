# CREDORA 2.0 — Smarter Schools. Better Management

One platform for Cameroonian schools and educators, built from the *CREDORA Full System SRS v2.0*:

| Subsystem | What it covers |
|---|---|
| **School Management (SMS)** | 5 roles: Administrator, School Owner (Promoteur), Finance, Teacher, Parent. Admissions, students, staff, classes, curriculum, timetable solver, attendance, lessons, assignments, exams, marks workflow, report cards, fees/receipts/Mobile Money, payroll, communication, reports, audit. |
| **CREDORA Connect** | Free professional network for every teacher: profile, feed, stories, network, messaging, communities, resources (free/paid), events & training, notifications, Connect Pro billing. |
| **CREDORA Careers** | Verified school vacancies, applications pipeline (kanban), job alerts, institution pages & verification, recruiter plans, honest AI CV builder. |
| **CREDORA AI** | Metered credits, versioned prompt registry, pseudonymisation, offline template fallback, mandatory human review. |
| **My School (SSO)** | OIDC authorisation code + PKCE gateway from Connect into every school a teacher works for — the school stays the authority; passwords are never shared. |

Developed by **CodeRoot Technologies** with Bime Claude & 3T Tech.

---

## 1. Requirements

* PHP **8.1+** (8.3 recommended) with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `json` (`curl` for Campay / AI / OR-Tools)
* MySQL **8** or MariaDB **10.6+**
* Apache with `mod_rewrite` (XAMPP/WAMP/LAMP) — or any server that can serve `index.php`
* Optional: Python 3.10+ with `ortools` for the CP-SAT timetable service

No Composer, no Node build. All front-end assets (Bootstrap 5.3, Bootstrap Icons, Chart.js, QR code, Inter/Poppins fonts) are vendored in `assets/vendor/` so the app works fully offline and on a LAN.

## 2. Installation

### Option A — XAMPP / web installer
1. Copy the `eduvora` folder to `C:\xampp\htdocs\eduvora` (or `/opt/lampp/htdocs/eduvora`).
2. Start Apache and MySQL. Create an empty database `eduvora` (utf8mb4) in phpMyAdmin — or let the installer create it if the DB user has rights.
3. Open **http://localhost/eduvora/install.php**.
4. Enter the base URL, database credentials, the platform administrator email/password and tick **Load demo data** if you want the demo schools.
5. The installer writes `config/config.php` with random secrets, creates ~90 tables and seeds reference data (plans, AI prompts, platform admin).
6. **Delete or rename `install.php`** after installation (it refuses to re-run unless `--force` is used, but remove it in production).

### Option B — command line
```bash
php install.php --base=http://localhost/eduvora \
  --db-host=127.0.0.1 --db-user=root --db-pass= --db-name=eduvora \
  --admin-email=admin@eduvora.cm --admin-pass='Admin@2026' --demo
# add --force to drop and re-create an existing install
```

### Quick local run without Apache
```bash
php -S 127.0.0.1:8080 -t /path/to/eduvora
# then open http://127.0.0.1:8080/index.php
```

## 3. Demo accounts (password `Demo@2026`)

| Area | Email | Role |
|---|---|---|
| Platform | `admin@eduvora.cm` | Platform admin (password = the one given to the installer) |
| School (CREDORA Demo College, code `DEMO`) | `admin@demo.cm` | Administrator |
| | `owner@demo.cm` | School Owner / Promoteur |
| | `finance@demo.cm` | Finance |
| | `tabi@demo.cm`, `ngwa@demo.cm` … | Teachers |
| | `parent@demo.cm` | Parent of two children (one has an outstanding bus fee) |
| | `parent2@demo.cm` | Parent with a pending (unverified) link |
| Second school (Collège Saint Michel, code `CSM`) | `admin@csm.cm` | Administrator (tenant isolation demo) |
| Connect | `tabi@connect.cm` | Teacher already linked to the demo school via My School |
| | `grace@`, `amina@`, `eric@`, `sonia@`, `paul@connect.cm` | Teachers |
| Careers | `recruit@demo.cm` | Verified institution recruiter |
| | `hr@brightfuture.cm` | Verified institution |
| | `admin@horizon.cm` | Institution pending verification |

School staff sign in at **School sign in**; teachers/institutions at **CREDORA Connect**. Switch **EN / FR** from the top bar at any time.

## 4. Configuration (`config/config.php`)

| Key | Notes |
|---|---|
| `base_url` | Public URL without trailing slash. |
| `app_key` | Random secret used to sign links/tokens. Never share; rotating it invalidates signed links. |
| `default_language` | `en` or `fr`. Users can switch; the full French dictionary is `lang/fr.php`. |
| `mail.driver` | `log` (writes `storage/logs/mail.log`) or `mail` (PHP `mail()`/sendmail). |
| `sms.driver` | `log` by default; plug a gateway into `app/core/notify.php`. |
| `payments.mode` | `simulate` (full offline flow, no money moves), `sandbox` (demo.campay.net) or `live` (`campay_base` → `https://www.campay.net/api`). |
| `payments.campay_user/pass` | Campay app username/password. |
| `payments.webhook_secret` | Campay **webhook key**. Set the callback URL in Campay to `BASE_URL/index.php?r=api/payment_webhook`. |
| `ai.provider` | `none` (offline templates), `openai` (any OpenAI-compatible endpoint) or `anthropic`. Set `api_key`, `model`, `endpoint`. |
| `solver.engine` | `php` (built-in CSP solver) or `ortools` (Python service). Falls back to `php` automatically if the service is down. |
| `security.*` | Login attempt lockout, idle session timeout, My School launch-token TTL. |

### OR-Tools timetable service (optional)
```bash
pip install ortools
EDV_SOLVER_TOKEN=your-token python3 solver/solver.py --port 8765
# self-test: python3 solver/solver.py --file problem.json
```
Set `solver.engine = 'ortools'`, `solver.url = 'http://127.0.0.1:8765/solve'`, `solver.token = 'your-token'`.

### Payments flow
Parent → *Pay fees* → MoMo/Orange number → Campay collect → callback is signature-checked, idempotent (a duplicate callback never creates a second payment/receipt) → receipt issued, invoice balance updated, parent and finance notified. Finance can also record cash/bank payments, reconcile, and request refunds/reversals (owner approval; originals are never edited).

## 5. Architecture

```
index.php            front controller: index.php?r=<area>/<module>&a=<action>
app/bootstrap.php    loads config, session, core libraries
app/core/            db, auth, rbac, i18n, audit, csrf/helpers, view, upload, jwt, plans, payments, ai, solver, notify
app/modules/sms/     School Management pages        app/modules/connect/  Connect
app/modules/careers/ Careers                       app/modules/oidc/     My School (OIDC IdP + RP)
app/modules/api/     REST v1 + payment webhooks    app/modules/platform/ Platform admin
database/schema.sql  ~90 tables                    database/seed.php     reference + demo data
lang/fr.php          French dictionary              solver/solver.py      OR-Tools CP-SAT service
tests/               smoke.php, acceptance.php      docs/                 openapi.yaml, traceability
```
Routes are whitelisted by regex; files starting with `_` are libraries and cannot be routed to.

## 6. Security notes

* **Tenant isolation**: every school query is scoped by `school_id`; record lookups go through `tfind()`, which denies and audits cross-tenant access (`security.cross_tenant_access`).
* **RBAC**: permission matrix per role + explicit per-user grants; owners are read-only on finance unless granted.
* Argon2id password hashing, session ID rotation on login, session epochs (role change / password change signs out other sessions), CSRF tokens on every POST, login rate-limiting and lockout.
* Private uploads are stored outside the public path logic and served only through **signed, expiring URLs**; MIME sniffing against the extension.
* Security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`) and an audit log for every sensitive action.
* **My School**: authorisation code + PKCE S256, signed request object, single-use launch token (jti), `nonce`/`state` checks; the school's `sso_grants` table is the authority — revoking ends sessions immediately.
* **AI**: personal data pseudonymised before leaving the server; outputs are labelled drafts and must be reviewed before export (AI-FR-006). The CV builder only uses profile facts.

**Production checklist**: HTTPS only · `env = production` · remove `install.php` · protect `config/` and `storage/` (the shipped `.htaccess` files do this on Apache; on Nginx deny them explicitly) · set real Campay and webhook secrets · nightly `mysqldump` + `storage/uploads` backup · run PHP-FPM with `opcache`.

## 7. Tests

```bash
php tests/smoke.php http://127.0.0.1:8080        # crawls every page for every demo role
php tests/acceptance.php http://127.0.0.1:8080   # SRS acceptance criteria AC-001 … AC-014
```

See `docs/TRACEABILITY.md` for the requirement → implementation map and `docs/openapi.yaml` for the REST API.

---
© CodeRoot Technologies — CREDORA 2.0
