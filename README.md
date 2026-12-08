# EaseBank (Group BEEPO)

EaseBank is a banking and bill-payment web app built for the **DBSYS32 final project**.
Customers send money, link subscription bills (Spotify, Netflix, Manila Water, Globe) and pay them;
administrators and users can freeze or unfreeze accounts and inspect the audit log.

**Group members:** Rjean A. Villagonzalo, Rigel Opinggo, Nathaniel Ricacho, Justine Kaye P. Cape, Vince Cadayuna

**Final version:** tag `final`

## What the system does

- Sign up, log in and log out with bcrypt-hashed passwords and 4-digit PINs, secure PHP sessions and CSRF protection
- Transfer money (PIN-protected, atomic via stored procedures) and pay bills from the account balance
- Transaction history with filters, spending summary charts, CSV export and a live MongoDB activity feed
- Account security: freeze/unfreeze accounts and automatic account lock after 3 wrong PIN attempts
- All money rules are enforced **inside MySQL** (constraints, stored procedures, functions, triggers)
- **MongoDB Atlas** stores flexible activity logs and notifications (`easebank.activity_logs`)

## Repository layout

| Folder | Contents | Milestone |
|---|---|---|
| `/docs` | Proposal, data model, test evidence, MongoDB evidence, walkthrough, final documentation (PDFs) | M1 to M6 |
| `/database` | `BEEPO_M3_Database.sql`: 9-table 3NF schema, sample data, 5 procedures, 3 functions, 4 triggers, 44 tests | M3 |
| `/nosql` | `BEEPO_M4_Queries.js`: MongoDB Atlas CRUD, filter, pagination, and aggregation queries | M4 |
| `/app` | Working PHP + Tailwind CSS application with Node.js MongoDB Atlas bridge | M5 |

Git tags: `m1`, `m2`, `m3`, `m4`, `m5`, `final`.

## How to run it

1. **MySQL (XAMPP / phpMyAdmin):**
   - Start Apache and MySQL in XAMPP.
   - Import `database/BEEPO_M3_Database.sql` (for the 9-table 3NF test database `easebank_beepo`) or import the live `easebank` dump with stored procedures and triggers into phpMyAdmin.
2. **Configuration:**
   - Inside `/app`, copy `config.example.php` to `config.php` and enter your local MySQL settings and MongoDB Atlas URI (`config.php` is listed in `.gitignore`).
3. **MongoDB Atlas Bridge:**
   - Open a terminal inside `/app`, run `npm.cmd install mongodb`, then start the bridge with `node mongo_bridge.js`.
4. **Open the App:**
   - Visit `http://localhost/easebank/index.php` in your browser.
   - Sample logins: `rjean` / `beepo` (or register a new account via `signup.php`).

## Screen-to-Database Mapping

| Screen | File | Database(s) Used |
|---|---|---|
| Home | `index.php` | Session state |
| Sign Up | `signup.php` -> `api/register.php` | **MySQL** (`sp_register_user`) + **MongoDB Atlas** (`activity_logs`) |
| Log In | `login.php` -> `api/login.php` | **MySQL** (`users`, `accounts`) + **MongoDB Atlas** (`activity_logs`) |
| Dashboard | `dashboard.php` | **MySQL** (`accounts`, `subscriptions`, `transactions`) |
| Transfer Funds | `dashboard.php#transfer` -> `api/transfer.php` | **MySQL** (`sp_transfer_funds`, `trg_transactions_bi/ai`) + **MongoDB Atlas** |
| Bills & Subscriptions | `dashboard.php` (Bills Modal) -> `api/pay_bills.php` | **MySQL** (`sp_pay_subscription`, `biller_payments`) + **MongoDB Atlas** |
| History, Reports & Activity | `dashboard.php#history` -> `api/report.php`, `api/activity.php` | **MySQL** (JOIN summaries) + **MongoDB Atlas** (`activity_logs` read) |
| Settings & Security | `dashboard.php#settings` -> `api/profile.php` | **MySQL** (`sp_set_account_status`, `trg_accounts_au`) + **MongoDB Atlas** |

## Technologies

PHP 8 · Node.js (`mongodb` driver bridge) · MySQL via XAMPP/phpMyAdmin · MongoDB Atlas (free tier) · HTML/CSS/JavaScript · GitHub

## Security

No secrets are committed: database credentials and Atlas connection strings live in `config.php`, which is ignored by `.gitignore` (only `config.example.php` with `********` is committed). Passwords and PINs are hashed with bcrypt, SQL queries use prepared statements, output is escaped, and MongoDB never stores passwords, PINs or balances.

## Changes after feedback

Each milestone's feedback and what we fixed.

| Milestone | Instructor feedback | What we fixed |
|---|---|---|
| **M1 Proposal** | Scope and rules reviewed before modeling | Business rules BR4, BR7 and BR10 were refined to match the final database design (only an active account can send money or pay bills; every transfer, payment, freeze and lock is audited). Tools table clarified: MySQL managed in phpMyAdmin, MongoDB Atlas used for activity logs and notifications. |
| **M2 Data Model** | Align schema with live system and eliminate transitive dependencies | Rebuilt the model from the live database into 9 tables in 3NF. Removed transitive dependencies in `subscriptions` and `checkout_sessions` by adding `providers` and `provider_plans`; linked `bill_payments` to `transactions`; enforced `UNIQUE` on `accounts.user_id`; added `audit_log`. |
| **M3 Relational Build** | Ensure every test explicitly maps to a business rule and covers admin status changes | Rebuilt `BEEPO_M3_Database.sql` on the 9-table model. Added `-- TEST Txx: enforces BRx` comments above all 44 tests, added `sp_set_account_status` and `trg_accounts_au` for freeze/lock auditing, and documented all 44 test outputs with screenshots. |
| **M4 NoSQL** | Ensure deterministic pagination and strict separation of sensitive fields | Added a compound sort (`timestamp` and `_id`) to pagination queries so pages never repeat documents, stripped sensitive fields (passwords, PINs, balances) from all log documents, and documented the embed vs. reference design. |
| **M5 App Integration** | Connect PHP frontend to MySQL procedures/triggers and MongoDB Atlas securely | Wired PHP endpoints (`api/register.php`, `api/transfer.php`, `api/pay_bills.php`, `api/helpers.php`, `api/profile.php`) to call MySQL stored procedures and surface trigger `SIGNAL` errors in the UI. Added `mongo_bridge.js` to read/write Atlas `activity_logs` and moved secrets to a gitignored `config.php`. |

## Documentation

- `docs/BEEPO_M1_Proposal.pdf`
- `docs/BEEPO_M2_DataModel.pdf`
- `docs/BEEPO_M3_Tests.pdf`
- `docs/BEEPO_M4_Evidence.pdf`
- `docs/BEEPO_M5_Walkthrough.pdf`
- `docs/BEEPO_Final_Documentation.pdf`
