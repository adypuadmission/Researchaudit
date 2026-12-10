# ADYPU Research Audit — Approval Workflow & Audit System for every research parameter

An audit-ready copy of `adypu-research.fast-page.org`, with the same six publication types and IQAC fields,
plus a four-level approval workflow, a live status tracker, school-wise reports and a tamper-evident audit trail.

## Approval route

Faculty submits → **L1 School Research Head** → **L2 School Dean** → **L3 University Research Dean** → **L4 IQAC** → Approved

At every level the reviewer can:

| Action | Effect | Comment |
|---|---|---|
| Approve & forward | Moves to the next level (IQAC = final approval) | optional, but required if any checklist item is left unticked |
| Return to faculty | Faculty edits and resubmits; it comes back to the level that returned it | required |
| Send back to previous level | For example, the Research Dean asks the School Dean to re-check | required |
| Reject | Final | required |
| Add comment | No status change | — |

## Audit features

- **Hash-chained audit log.** Every login, submission, decision, comment, download, export and admin change is stored as SHA-256 linked records. Editing or deleting any old record shows a red "chain broken" banner on the Audit page.
- **Proof fingerprint.** Each uploaded proof gets a SHA-256 hash, which is re-checked every time the submission is opened.
- **Version history with a diff.** Each resubmission is kept as a new version, with the changed fields highlighted.
- **Reviewer checklist.** Covers affiliation, indexing, proof, duplicate and predatory-journal checks, and is saved with every decision.
- **Duplicate detection.** Flags the same DOI or a near-identical title, for example co-authors claiming the same paper twice.
- **Audit-readiness score (0–100)** on every record, with what is missing.
- **SLA timers and OVERDUE flags** per level. Set them in `config.php`.
- **Reference numbers**, for example `ADYPU/ENG/2026-27/JOUR/0001`.
- **Approval certificate with QR code** and a public `verify.php` page, so anyone can check a certificate with its reference number and 12-character code.
- **Reports.** School-wise, department-wise, type × indexing, SDG mapping, and an audit register (CSV/Excel) listing who approved each level and when.
- **Live tracker.** University pipeline, a school × stage heat board, bottleneck detection, smart insights, turnaround against SLA, a monthly trend, and who each oldest item is waiting on.
- **Security.** Login throttling (5 failures in 15 minutes), CSRF tokens, password hashing, protected `uploads/` and `data/`, and role- and school-scoped access.

## Research parameters covered (17 record types)

| Group | Record types | Key details captured |
|---|---|---|
| 📚 Publications | Journal paper, conference paper, book, book chapter | IQAC fields, indexing, quartile, DOI, ADYPU affiliation |
| 💡 Patents & IPR | Patent, copyright, design registration | **Patent:** inventors, applicants, jurisdiction (Indian/Foreign/PCT), provisional/complete, application no., filing / publication / examination / FER / grant dates, Patent Office Journal issue, IPC, ownership, fees paid by, licensing and revenue. **Copyright:** class of work as per the Copyright Office, diary no., ROC no., filing and registration dates, status, applicant/owner, revenue. **Design:** Locarno class, application no., status |
| 💰 Funding & Consultancy | Funded research project (incl. seed money), consultancy project, corporate training / EDP | PI/Co-PI, agency and type (Govt/Non-Govt/International/Seed), scheme, sanction order, duration, ₹ sanctioned and received, client, agreement no., ₹ revenue, participants |
| 🎓 Research Profile | Ph.D. guidance, award / recognition, invited talk / keynote, editorial / reviewer role | Scholar, thesis, PRN, status (ongoing/submitted/awarded), award level and body, talk role and level, editorial role and indexing |
| 🔗 Extension & Collaboration | Conference / workshop organised, collaboration / MoU, startup / tech transfer | Event type and NAAC 3.2.2 theme, participants, sponsorship ₹, partner type, nature of activity, startup stage, DPIIT/CIN, funding raised |
| 🆔 Faculty research identity | On *My account* | ORCID, Scopus ID, WoS ResearcherID, Vidwan ID, Google Scholar URL, h-index, i10, citations (audit-logged) |

**Reports:** a research-parameter matrix (school × 36 NIRF/NAAC parameters, with ₹ totals, downloadable as CSV), plus one-click NAAC Criterion III exports: **3.1.1** grants, seed money, **3.2.2** workshops on RM/IPR/entrepreneurship, **3.3.1** awards, **3.4.2** Ph.D. guidance, **3.4.3** patents, copyrights, **3.4.5** journal papers, **3.4.6** books/chapters/proceedings, **3.5.1** consultancy and corporate training, **3.7.1** collaborations and **3.7.2** MoUs.

## Innovation layer

| Feature | What it does |
|---|---|
| ⚡ **DOI quick-fill** | Faculty paste a DOI; title, authors, journal, ISSN, volume, issue, pages and date are fetched from Crossref and filled in (filled fields turn green). |
| 🔬 **Live DOI verification** | On the approval page, the entered details are compared with the official Crossref record (title similarity, journal, year, ISSN, author count), with ✅/⚠️ for each. |
| ⚡ **One-click checks** | Reviewers open SJR, Scopus Sources, UGC CARE, Web of Science MJL, Google Scholar, Retraction Watch and InPASS, pre-searched for the item. |
| 🚩 **Journal watchlist** | IQAC keeps a list of cloned or predatory journals, publishers and ISSNs (`watchlist.php`). New entries are screened automatically and existing open items are re-screened whenever the list changes. |
| ⏰ **SLA auto-escalation** | Overdue items remind the approver and escalate one level up (Research Head → Dean → Research Dean → IQAC → Admin). Runs hourly, logged in the timeline, the audit trail and the tracker's escalation log. |
| 🤝 **Delegation (out of office)** | A reviewer hands approvals to a colleague for set dates (*My account*). The delegate gets a "Delegated to you" queue, and decisions are recorded as "Name (on behalf of …)". |
| 🗂️ **Mission control board** | A Kanban view of every item by level, with SLA age bars and glowing overdue cards. |
| 🧭 **Journey bar** | Shows exactly how many days each submission spent at each level, or with the faculty. |
| 🎓 **Public research showcase** | `showcase.php` lists approved work only, with a school leaderboard, top contributors and an SDG count. It is visible without login; switch off with `public_showcase` in `config.php`. |
| 🏅 **Faculty portfolio & badges** | An auto-generated CV of verified outputs in IEEE or APA style (copy or print) and achievement badges (Q1 Achiever, Scopus Scholar, Innovator, SDG Champion, Clean Record…). |
| 📑 **NAAC exports** | One-click CSV in the NAAC SSR templates for 3.4.5 (journal papers), 3.4.6 (books, chapters and proceedings) and 3.4.3 (patents and copyrights), approved items only. |

## Deploy from GitHub to Render (Docker) — production

1. Create a free MySQL database (TiDB Cloud Serverless or Aiven). Note the host, port, database, user and password. SSL is used automatically.
2. On render.com choose **New → Blueprint**, pick this repository, then **Apply**. Render reads `render.yaml` and asks for:
   `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` and `ADMIN_PASSWORD` (the first password for all role accounts).
   `APP_SECRET` is generated for you, and `DEMO_MODE=0` starts the portal clean.
3. Tables are created on the first visit. Proof files are stored inside MySQL (`FILES_IN_DB=1`), so nothing is lost when Render restarts the free instance.
4. Sign in as the `ADMIN_EMAIL` account (here `associatedeanacademic@adypu.edu.in`) with `ADMIN_PASSWORD`, change it under **My account**, then rename the role accounts (`iqac@`, `urd@`, `srh.<school>@`, `dean.<school>@adypu.edu.in`) to the real people and add faculty.

Free-plan notes: the service sleeps after 15 minutes without visits, and the first visit after that takes about a minute. Every push to `main` redeploys automatically.

| Variable | Purpose |
|---|---|
| `DEMO_MODE` | `0` = clean real use, `1` = demo data and demo logins |
| `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL` | MySQL connection (`DB_SSL=1` for cloud MySQL) |
| `ADMIN_PASSWORD` | First password of the base role accounts (clean mode) |
| `APP_SECRET` | Signs certificate verification codes, so keep it unchanged |
| `FILES_IN_DB`, `MAX_UPLOAD_MB` | Store proofs in MySQL; maximum proof size (default 5 MB) |
| `ADMIN_EMAIL` | Login email of the administrator account |
| `ACCOUNT_DOMAIN` | Email domain of the base role accounts (default `adypu.edu.in`) |

## Install (fast-page.org / any PHP host)

1. Needs **PHP 8.1+** with PDO SQLite (or PDO MySQL).
2. Upload the whole folder, for example to `/public_html/workflow/`.
3. Make `data/` and `uploads/` writable (755 or 775).
4. Open the folder in a browser. The database is created on the first visit.

**MySQL instead of SQLite:** create an empty database, then in `config.php` set `'db_driver' => 'mysql'` and fill in the credentials.

## Demo accounts (password `Adypu@123`)

| Role | Login |
|---|---|
| Faculty (ENG) | faculty1@adypu.demo … faculty12@adypu.demo |
| Delegate of the ENG Dean (this week) | assocdean.eng@adypu.demo |
| School Research Head | srh.eng@adypu.demo, srh.mgt@… srh.law@… srh.des@… srh.sci@… srh.arc@… srh.hos@… srh.la@… srh.fm@… |
| School Dean | dean.eng@adypu.demo, dean.mgt@… (same pattern) |
| University Research Dean | urd@adypu.demo |
| IQAC | iqac@adypu.demo |
| Admin | admin@adypu.demo |

## Go-live checklist

1. Set the environment variable `DEMO_MODE=0`, or in `config.php` set `seed_demo_data => false` and `show_demo_logins => false`.
   Also clear the demo watchlist entries.
2. Delete `data/research.sqlite` (and `data/secret.key`) so the system starts clean. The base role accounts are recreated.
3. Sign in as `admin@adypu.demo`, change its password in **My account**, then rename the role accounts in **Users & schools** to the real Research Heads, Deans, Research Dean and IQAC.
4. Add faculty accounts (ERP ID + email). The Admin page warns you if any school is missing a Research Head or Dean.
5. Take regular backups of `data/` and `uploads/`.
