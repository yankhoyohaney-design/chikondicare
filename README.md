# ChikondiCare — Community Health Centre System

Web Programming Assignment 1 · **Group 8**

**Backend:** PHP 8.1+ (OOP) REST API · MySQL/MariaDB via PDO prepared statements · Dompdf · PhpSpreadsheet
**Frontend:** HTML, CSS (Bootstrap 5, Carbon/OpenMRS 3 style) and plain JavaScript modules — no build step
**Integration:** JSON over HTTP (RESTful API) · Git

---

## Team & module ownership

| Member | Reg. no. | Module | Requirements | Report |
|---|---|---|---|---|
| Yankho Yohane | BICT4224 | Core (REST framework, login, access control), **Appointments**, live updates, waiting-room screen, Ctrl+K | FR-AUTH, FR-APP, FR-SRCH | Daily appointment list (PDF + Excel) |
| Sharon Banda | BSDS0524 | **System administration**: staff, roles, doctors, medicines, fees, clinic settings | FR-ADM | Visiting doctor schedule (PDF) |
| Grace Moyo | BICT3024 | **Patients, check-in, payments** (Attendant) | FR-PAT, FR-CHK, FR-PAY | Payment receipt (PDF) |
| Isaac Nkhata | BSDS3424 | **Consultations & prescriptions** (Doctor) | FR-CON | Patient prescription record (PDF) |

Everyone must be able to demo and explain their own module — both its **API endpoints** and its **screens**.

---

## Architecture: a separate frontend and backend, joined by a REST API

```
chikondicare/
├── frontend/                 THE FRONTEND - what runs in the browser
│   ├── index.html            the app shell (header, menu); every screen is drawn into it
│   ├── login.html            login screen
│   ├── display.html          waiting-room TV screen
│   ├── js/
│   │   ├── app.js            starts the app, router (#/patients/5 -> the right screen), page shell
│   │   ├── login.js, display.js
│   │   ├── core/api.js       THE ONLY FILE THAT TALKS TO THE BACKEND (fetch + JSON + CSRF header)
│   │   ├── core/ui.js        safe HTML templates, formatting, toasts, form errors, pagination
│   │   ├── core/…            menu, live polling, Ctrl+K palette, shared components
│   │   └── pages/*.js        one file per module's screens
│   └── assets/               CSS, Bootstrap, icons, fonts (all local - works offline)
│
├── backend/                  THE BACKEND - a JSON REST API, no HTML at all
│   ├── public/index.php      single entry point: every /api/... request arrives here
│   ├── routes/*.php          endpoint list per module (method + path + roles)
│   ├── src/Core/             Router, ApiController, Auth, Csrf, Validator, Database, Migrator…
│   ├── src/Controllers/      read the request, call models, return arrays (sent as JSON)
│   ├── src/Models/           all SQL (prepared statements) and business rules
│   ├── views/reports/        PDF layouts (reports are API resources too: …/receipt.pdf)
│   ├── database/             schema.sql (3NF) + seed.sql
│   ├── bin/setup.php         creates the database (with demo or 2,000-patient sample data)
│   └── config/               config.php (your own settings) from config.example.php
│
└── INSTALL.bat               one-click setup on Windows/XAMPP
```

**How one action travels** (attendant registers a patient):

1. `frontend/js/pages/patients.js` reads the form and calls `api.post('/patients', data)`.
2. `core/api.js` sends `POST /chikondicare/backend/public/api/patients` with a JSON body and the `X-CSRF-Token` header.
3. `backend/public/index.php` → `Router` finds `POST /patients` in `routes/patients.php`, checks the session (401 if not logged in), the role (403 if not an attendant/admin) and the CSRF token.
4. `PatientController::store()` validates the JSON (422 with per-field messages if wrong), calls `Patient::register()` (a transaction: patient + next of kin), and returns the new record with **201 Created**.
5. The frontend shows a toast with the new patient number and opens `#/patients/{id}`, which loads `GET /api/patients/{id}`.

**HTTP methods and status codes used**

| Method | Meaning | | Status | Meaning |
|---|---|---|---|---|
| `GET` | read | | `200` / `201` / `204` | OK / Created / OK, nothing to return |
| `POST` | create (or an action, e.g. `/check-in`) | | `401` | not logged in / session timed out |
| `PUT` | update a whole record | | `403` | wrong role, or expired security token (`code: csrf`) |
| `PATCH` | change one part (e.g. `/status`) | | `404` / `405` | no such record / method not allowed |
| `DELETE` | remove | | `409` | conflicts with current state (slot taken, already paid) |
| | | | `422` | validation failed, with `errors` per field |

Every error has the same JSON shape: `{"error": "message", "code": "…", "errors": {"field": ["…"]}}`.

**Security**
- Login is a server-side session (HttpOnly, SameSite cookie). Passwords are bcrypt hashes; 5 wrong passwords lock the account for 15 minutes.
- Every request that changes data must send the session's CSRF token in `X-CSRF-Token` (`GET /api/session` hands it out).
- Roles are checked on **every endpoint** by the backend; the frontend only hides what a role can't use. Doctors are further limited to their own appointments and patients.
- All SQL uses prepared statements (no SQL injection). The frontend escapes every value it puts on screen (no XSS).
- Apache only serves `frontend/` and `backend/public/`; code, config, database scripts and libraries return 403 (`.htaccess`).
- Inactivity timeout (15 min): the live dashboard and TV screen poll in the background but do **not** count as activity.

---

## Setup (XAMPP on Windows)

1. Install **XAMPP** (PHP 8.1 or newer). Start **Apache** and **MySQL**.
2. Extract the project so you have `C:\xampp\htdocs\chikondicare\INSTALL.bat`.
3. Double-click **`INSTALL.bat`** and choose **2** (realistic data, 2,000 patients) or **1** (small demo set).
4. Open **http://localhost/chikondicare/** (forwards to `/chikondicare/frontend/`).

### Demo accounts (password for all: `ChangeMe123`)

| Username | Role | Note |
|---|---|---|
| `admin` | Administrator | Must change password on first login (FR-AUTH-005) |
| `reception` | Receptionist | |
| `attendant` | Health Care Attendant | |
| `dr.mwale`, `dr.chirwa` | Doctor (full-time) | `dr.msiska`, `dr.kumwenda` too with sample data |
| `dr.nyirenda` | Doctor (visiting) | |

`INSTALL.bat` (and `backend\bin\setup.php`) **drops and recreates the database**. Run it any time you want a clean start.

### Trying the API directly
- `http://localhost/chikondicare/backend/public/api/` lists every endpoint, its method and who may call it.
- In the browser, log in, then open e.g. `…/api/patients?q=banda&per_page=10` to see the raw JSON a screen receives.

---

## API reference (72 endpoints)

All paths start with `/chikondicare/backend/public`.
**Login session, dashboard, search, display, audit (Yankho)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/` | public |
| `GET` | `/api/session` | public |
| `POST` | `/api/session` | public |
| `GET` | `/api/display` | public |
| `DELETE` | `/api/session` | any staff |
| `PUT` | `/api/session/password` | any staff |
| `PUT` | `/api/session/theme` | any staff |
| `GET` | `/api/dashboard` | any staff |
| `GET` | `/api/search/patients` | any staff |
| `GET` | `/api/audit-logs` | admin |

**Patients (Grace)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/patients` | attendant, receptionist, admin |
| `POST` | `/api/patients` | attendant, admin |
| `GET` | `/api/patients/form-options` | attendant, admin |
| `GET` | `/api/patients/{id}` | attendant, receptionist, admin |
| `PUT` | `/api/patients/{id}` | attendant, admin |

**Appointments and check-in (Yankho; check-in: Grace)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/appointments` | receptionist, admin, doctor |
| `POST` | `/api/appointments` | receptionist |
| `GET` | `/api/appointments/patient-lookup` | receptionist |
| `GET` | `/api/appointments/availability` | receptionist |
| `GET` | `/api/appointments/today` | attendant, receptionist, admin |
| `GET` | `/api/appointments/daily` | receptionist, admin, doctor |
| `GET` | `/api/appointments/daily.pdf` | receptionist, admin, doctor |
| `GET` | `/api/appointments/daily.xlsx` | receptionist, admin, doctor |
| `GET` | `/api/appointments/{id}` | receptionist, admin, doctor |
| `GET` | `/api/appointments/{id}/confirmation.pdf` | receptionist, admin |
| `POST` | `/api/appointments/{id}/reschedule` | receptionist |
| `POST` | `/api/appointments/{id}/cancellation` | receptionist |
| `POST` | `/api/appointments/{id}/check-in` | attendant |

**Consultations and records (Isaac)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/consultations/queue` | doctor |
| `GET` | `/api/consultations/new` | doctor |
| `POST` | `/api/consultations` | doctor |
| `POST` | `/api/appointments/{id}/call` | doctor |
| `GET` | `/api/records` | doctor |
| `GET` | `/api/records/{id}` | doctor, admin |
| `GET` | `/api/records/{id}/prescriptions.pdf` | doctor, admin |

**Payments (Grace)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/payments` | attendant, admin |
| `POST` | `/api/payments` | attendant |
| `GET` | `/api/payments/pending` | attendant |
| `GET` | `/api/payments/new` | attendant |
| `GET` | `/api/payments/{id}` | attendant, admin |
| `GET` | `/api/payments/{id}/receipt.pdf` | attendant, admin |

**Administration (Sharon)**

| Method | Endpoint | Who may call it |
|---|---|---|
| `GET` | `/api/staff` | admin |
| `POST` | `/api/staff` | admin |
| `GET` | `/api/staff/roles` | admin |
| `GET` | `/api/staff/{id}` | admin |
| `PUT` | `/api/staff/{id}` | admin |
| `PATCH` | `/api/staff/{id}/status` | admin |
| `POST` | `/api/staff/{id}/password-reset` | admin |
| `POST` | `/api/staff/{id}/unlock` | admin |
| `DELETE` | `/api/staff/{id}` | admin |
| `GET` | `/api/doctors/active` | any staff |
| `GET` | `/api/doctors` | admin |
| `GET` | `/api/doctors/visiting-schedule.pdf` | receptionist, admin |
| `POST` | `/api/doctors` | admin |
| `GET` | `/api/doctors/{id}` | admin |
| `PUT` | `/api/doctors/{id}` | admin |
| `PATCH` | `/api/doctors/{id}/status` | admin |
| `DELETE` | `/api/doctors/{id}` | admin |
| `POST` | `/api/doctors/{id}/unavailability` | admin |
| `DELETE` | `/api/doctors/{id}/unavailability/{away_id}` | admin |
| `GET` | `/api/medicines` | admin |
| `POST` | `/api/medicines` | admin |
| `GET` | `/api/medicines/{id}` | admin |
| `PUT` | `/api/medicines/{id}` | admin |
| `PATCH` | `/api/medicines/{id}/status` | admin |
| `DELETE` | `/api/medicines/{id}` | admin |
| `GET` | `/api/fees` | admin |
| `POST` | `/api/fees` | admin |
| `DELETE` | `/api/fees/{id}` | admin |
| `GET` | `/api/settings` | admin |
| `PUT` | `/api/settings` | admin |
| `POST` | `/api/settings/display-key` | admin |

---

## Where each module lives (study yours before the demo!)

| Module | Presenter | Backend: routes · controller · models | Frontend screens |
|---|---|---|---|
| Core, login, access control, audit log, dashboard, search, live updates, TV screen | Yankho | `routes/00_core.php` · `SessionController`, `DashboardController`, `SearchController`, `DisplayController`, `AuditLogController` · `Staff`, `AuditLog`; `src/Core/*` | `js/app.js`, `js/core/*`, `login.js`, `display.js`, `pages/dashboard.js`, `pages/password.js`, `pages/audit-log.js` |
| Appointments + daily list report | Yankho | `routes/appointments.php` · `AppointmentController` · `Appointment`, `Services/SlotService` | `pages/appointments.js`, `pages/booking.js` |
| Administration | Sharon | `routes/admin.php` · `Admin/StaffController`, `DoctorController`, `MedicineController`, `FeeController`, `SettingsController` · `Staff`, `Doctor`, `Medicine`, `FeeSetting`, `ClinicSetting` | `pages/admin-*.js`, `core/admin.js` |
| Patients, check-in, payments + receipt | Grace | `routes/patients.php`, `checkin.php`, `payments.php` · `PatientController`, `CheckInController`, `PaymentController` · `Patient`, `Payment` | `pages/patients.js`, `pages/checkin.js`, `pages/payments.js` |
| Consultations, prescriptions + prescription record | Isaac | `routes/consultations.php` · `ConsultationController` · `Consultation`, `Medicine`, `PatientTimeline` | `pages/consultations.js` |

Backend paths are under `backend/`, frontend paths under `frontend/js/`.

### Demo walkthrough (one patient, every role)

1. **admin** → Doctors: full-time vs visiting; add an away period. Medicines, Fees, Staff (create account → one-time temporary password), Audit log. Show `GET /api/` in a tab.
2. **attendant** → Patients → Register patient → note the generated patient number.
3. **reception** → Book appointment → enter the number → own doctor's slots → book → PDF confirmation. Try the same slot again (409 Conflict). Reschedule, then cancel with a reason.
4. **doctor** (second browser window) → Today's patients, left open.
5. **attendant** → Check-in → number → verify → Check in. The doctor's screen chimes and shows the patient within 5 seconds.
6. **doctor** → Call (TV screen announces it) → Start consultation → diagnosis, notes, medicines → Save. Record → Prescription record PDF. Daily list → PDF/Excel.
7. **attendant** → Take payment → fee pre-filled → method → receipt PDF. Payments: search, filter, paginate.

### Features beyond the brief
- **REST API + separate frontend** (this document).
- **Live updates**: dashboards and the doctor's queue refresh every 5 s without reloading; new rows glow; a chime and toast announce arrivals.
- **Waiting-room TV screen** (`frontend/display.html?key=…`, link in Clinic settings): per-room queues, "Now calling", spoken announcements, privacy-safe names.
- **Ctrl+K command palette**: jump to any page or find a patient from the keyboard.
- **Clinic settings**, **reschedule** in one transaction, **account lockout**, **automatic database upgrades** (`Migrator`), **2,000-patient sample data**.
- **Design**: OpenMRS 3 / IBM Carbon look, patient banner and timeline, dark mode saved per user, cinematic login, motion that respects "reduce motion".

### Business rules worth explaining
- Double booking blocked by the database itself: `active_slot` generated column + `UNIQUE(doctor_id, date, time, active_slot)`; the API answers **409 Conflict**.
- Visiting doctors only bookable inside their visit window; away periods remove a doctor's slots and reception is offered other doctors.
- Check-in only for today's *booked* appointments; consultation only for *checked-in* ones; one payment per consultation (UNIQUE key).
- Staff, doctors and medicines with history are **deactivated**, never deleted, so records stay intact.
- Fees are versioned by effective date, so changing the fee never alters past receipts.

---

