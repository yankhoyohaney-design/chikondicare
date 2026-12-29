-- Reference data required for the system to run.
-- The first administrator account is created by bin/setup.php
-- (so the password is hashed with PHP's password_hash()).

INSERT INTO roles (code, name) VALUES
    ('admin',        'Administrator'),
    ('receptionist', 'Receptionist'),
    ('attendant',    'Health Care Attendant'),
    ('doctor',       'Doctor');

INSERT INTO payment_methods (name) VALUES
    ('Cash'),
    ('Airtel Money'),
    ('TNM Mpamba'),
    ('Bank Card');

INSERT INTO clinic_settings (setting_key, setting_value) VALUES
    ('clinic_name',        'ChikondiCare Community Health Centre'),
    ('clinic_open',        '08:00'),
    ('clinic_close',       '16:30'),
    ('slot_minutes',       '30'),
    ('working_days',       '1,2,3,4,5'),     -- ISO weekday numbers: Mon=1 ... Sun=7
    ('booking_days_ahead', '30'),
    ('schema_version',     '5');
-- schema_version: see src/Core/Migrator.php
INSERT INTO clinic_settings (setting_key, setting_value) VALUES ('display_key', SUBSTRING(SHA2(CONCAT(RAND(), NOW(6)), 256), 1, 24));
