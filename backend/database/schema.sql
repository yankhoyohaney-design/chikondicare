-- =====================================================================
-- ChikondiCare Community Health Centre - Database Schema
-- Normalised to Third Normal Form (3NF)
-- Engine: InnoDB, Charset: utf8mb4
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS payment_methods;
DROP TABLE IF EXISTS prescriptions;
DROP TABLE IF EXISTS consultations;
DROP TABLE IF EXISTS cancellations;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS next_of_kin;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS doctor_unavailability;
DROP TABLE IF EXISTS visiting_doctors;
DROP TABLE IF EXISTS doctors;
DROP TABLE IF EXISTS medicines;
DROP TABLE IF EXISTS fee_settings;
DROP TABLE IF EXISTS clinic_settings;
DROP TABLE IF EXISTS staff;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Roles & staff (FR-AUTH, FR-ADM-001..005)
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(30)  NOT NULL,           -- admin, receptionist, attendant, doctor
    name        VARCHAR(60)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username              VARCHAR(50)  NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    first_name            VARCHAR(60)  NOT NULL,
    last_name             VARCHAR(60)  NOT NULL,
    email                 VARCHAR(120) NULL,
    phone                 VARCHAR(20)  NULL,
    role_id               TINYINT UNSIGNED NOT NULL,
    is_active             TINYINT(1)   NOT NULL DEFAULT 1,
    must_change_password  TINYINT(1)   NOT NULL DEFAULT 1,
    failed_logins         TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- consecutive failures (lockout)
    locked_until          DATETIME     NULL,                     -- set after too many failures
    ui_theme              ENUM('system','light','dark') NOT NULL DEFAULT 'system',
    last_login_at         DATETIME     NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_username (username),
    UNIQUE KEY uq_staff_email (email),
    KEY idx_staff_role (role_id),
    CONSTRAINT fk_staff_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Doctors (FR-ADM-006..011)
-- Name and telephone live on `staff` (a doctor is a staff member who
-- logs in), so they are NOT repeated here - avoids redundancy.
-- Visiting-only attributes are in a subtype table (no nullable
-- columns that only apply to some rows).
-- ---------------------------------------------------------------------
CREATE TABLE doctors (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id         INT UNSIGNED NOT NULL,
    doctor_number    VARCHAR(20)  NOT NULL,
    consulting_room  VARCHAR(20)  NOT NULL,
    employment_type  ENUM('full_time','visiting') NOT NULL,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctors_staff (staff_id),
    UNIQUE KEY uq_doctors_number (doctor_number),
    CONSTRAINT fk_doctors_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visiting_doctors (
    doctor_id                 INT UNSIGNED NOT NULL,
    next_visit_date           DATE         NOT NULL,
    next_visit_start          TIME         NOT NULL,
    next_visit_duration_mins  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (doctor_id),
    CONSTRAINT fk_visiting_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
    CONSTRAINT chk_visit_duration CHECK (next_visit_duration_mins > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Days a doctor is away (leave, training). Drives FR-APP-005.
CREATE TABLE doctor_unavailability (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id   INT UNSIGNED NOT NULL,
    date_from   DATE         NOT NULL,
    date_to     DATE         NOT NULL,
    reason      VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_unavail_doctor_dates (doctor_id, date_from, date_to),
    CONSTRAINT fk_unavail_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
    CONSTRAINT chk_unavail_dates CHECK (date_to >= date_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Settings: clinic hours / slot length, and consultation fees
-- (FR-ADM-014). Fees are versioned by effective date so historic
-- payments keep their original fee.
-- ---------------------------------------------------------------------
CREATE TABLE clinic_settings (
    setting_key    VARCHAR(50)  NOT NULL,
    setting_value  VARCHAR(255) NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fee_settings (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    description     VARCHAR(100)  NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    effective_from  DATE          NOT NULL,
    created_by      INT UNSIGNED  NOT NULL,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fee_effective (effective_from),
    CONSTRAINT fk_fee_creator FOREIGN KEY (created_by) REFERENCES staff(id),
    CONSTRAINT chk_fee_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Medicine catalogue (FR-ADM-012, 013)
-- ---------------------------------------------------------------------
CREATE TABLE medicines (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(120) NOT NULL,
    form        VARCHAR(40)  NULL,     -- tablet, syrup, injection...
    strength    VARCHAR(40)  NULL,     -- 500mg, 5ml...
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_medicine (name, form, strength)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Patients (FR-PAT-001..015)
-- ---------------------------------------------------------------------
CREATE TABLE patients (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_number        VARCHAR(20)  NULL,          -- set right after insert, e.g. CC-2026-000123
    first_name            VARCHAR(60)  NOT NULL,
    last_name             VARCHAR(60)  NOT NULL,
    date_of_birth         DATE         NOT NULL,
    gender                ENUM('male','female','other') NOT NULL,
    address               VARCHAR(255) NOT NULL,
    phone                 VARCHAR(20)  NULL,
    registered_doctor_id  INT UNSIGNED NOT NULL,
    registered_by         INT UNSIGNED NOT NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_patient_number (patient_number),
    KEY idx_patient_name (last_name, first_name),
    KEY idx_patient_dob (date_of_birth),
    CONSTRAINT fk_patient_doctor FOREIGN KEY (registered_doctor_id) REFERENCES doctors(id),
    CONSTRAINT fk_patient_registrar FOREIGN KEY (registered_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE next_of_kin (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id    INT UNSIGNED NOT NULL,
    full_name     VARCHAR(120) NOT NULL,
    relationship  VARCHAR(40)  NOT NULL,
    phone         VARCHAR(20)  NOT NULL,
    PRIMARY KEY (id),
    KEY idx_nok_patient (patient_id),
    CONSTRAINT fk_nok_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Appointments (FR-APP, FR-CHK)
-- active_slot is 1 for live appointments and NULL for cancelled ones.
-- Because a UNIQUE index allows repeated NULLs, the unique key below
-- blocks double-booking (FR-APP-008/009) while letting a cancelled
-- slot be booked again (FR-APP-014). Enforced by the database itself.
-- ---------------------------------------------------------------------
CREATE TABLE appointments (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id        INT UNSIGNED NOT NULL,
    doctor_id         INT UNSIGNED NOT NULL,
    appointment_date  DATE         NOT NULL,
    start_time        TIME         NOT NULL,
    status            ENUM('booked','checked_in','completed','cancelled') NOT NULL DEFAULT 'booked',
    booked_by         INT UNSIGNED NOT NULL,
    booked_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    checked_in_at     DATETIME     NULL,
    checked_in_by     INT UNSIGNED NULL,
    called_at         DATETIME     NULL,          -- doctor called the patient in (waiting-room display)
    active_slot       TINYINT GENERATED ALWAYS AS (IF(status = 'cancelled', NULL, 1)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctor_slot (doctor_id, appointment_date, start_time, active_slot),
    KEY idx_appt_date_status (appointment_date, status),
    KEY idx_appt_patient (patient_id),
    CONSTRAINT fk_appt_patient   FOREIGN KEY (patient_id)    REFERENCES patients(id),
    CONSTRAINT fk_appt_doctor    FOREIGN KEY (doctor_id)     REFERENCES doctors(id),
    CONSTRAINT fk_appt_booker    FOREIGN KEY (booked_by)     REFERENCES staff(id),
    CONSTRAINT fk_appt_checkin   FOREIGN KEY (checked_in_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FR-APP-012: date and reason of each cancellation
CREATE TABLE cancellations (
    appointment_id  INT UNSIGNED NOT NULL,
    cancelled_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reason          VARCHAR(255) NOT NULL,
    cancelled_by    INT UNSIGNED NOT NULL,
    PRIMARY KEY (appointment_id),
    CONSTRAINT fk_cancel_appt  FOREIGN KEY (appointment_id) REFERENCES appointments(id),
    CONSTRAINT fk_cancel_staff FOREIGN KEY (cancelled_by)   REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Consultations & prescriptions (FR-CON)
-- Patient and doctor are reached through the appointment, so they are
-- not stored again here (would be a transitive dependency -> breaks 3NF).
-- ---------------------------------------------------------------------
CREATE TABLE consultations (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id  INT UNSIGNED NOT NULL,
    diagnosis       VARCHAR(255) NOT NULL,
    notes           TEXT         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_consult_appt (appointment_id),
    CONSTRAINT fk_consult_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prescriptions (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    consultation_id  INT UNSIGNED NOT NULL,
    medicine_id      INT UNSIGNED NOT NULL,
    dosage           VARCHAR(60)  NOT NULL,   -- e.g. 2 tablets
    frequency        VARCHAR(60)  NOT NULL,   -- e.g. 3 times a day
    duration         VARCHAR(60)  NOT NULL,   -- e.g. 5 days
    PRIMARY KEY (id),
    KEY idx_rx_consult (consultation_id),
    CONSTRAINT fk_rx_consult  FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE,
    CONSTRAINT fk_rx_medicine FOREIGN KEY (medicine_id)     REFERENCES medicines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Payments (FR-PAY)
-- ---------------------------------------------------------------------
CREATE TABLE payment_methods (
    id    TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name  VARCHAR(40) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_method (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_number     VARCHAR(30)   NULL,     -- set right after insert, e.g. RCT-20261205-000042
    consultation_id    INT UNSIGNED  NOT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    payment_method_id  TINYINT UNSIGNED NOT NULL,
    paid_at            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    recorded_by        INT UNSIGNED  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_receipt (receipt_number),
    UNIQUE KEY uq_payment_consult (consultation_id),
    KEY idx_payment_date (paid_at),
    CONSTRAINT fk_pay_consult FOREIGN KEY (consultation_id)   REFERENCES consultations(id),
    CONSTRAINT fk_pay_method  FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id),
    CONSTRAINT fk_pay_staff   FOREIGN KEY (recorded_by)       REFERENCES staff(id),
    CONSTRAINT chk_pay_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Audit log (FR-ADM-015)
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id            INT UNSIGNED NULL,           -- NULL when the username did not exist
    username_attempted  VARCHAR(50)  NOT NULL,
    action              ENUM('login','logout','login_failed','session_timeout','account_locked','account_unlocked','patient_viewed','record_viewed') NOT NULL,
    patient_id          INT UNSIGNED NULL,           -- whose record was viewed
    ip_address          VARCHAR(45)  NULL,
    user_agent          VARCHAR(255) NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_staff (staff_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
