<?php
/**
 * One-command database setup.
 *
 *   php bin/setup.php            -> create DB, tables, reference data, admin account
 *   php bin/setup.php --demo     -> the above + demo staff/doctors/patients/medicines
 *   php bin/setup.php --demo --sample -> the above + 2,000 patients and 3 months of activity
 *
 * WARNING: drops and recreates all tables.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run from the command line: php bin/setup.php');
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;

$sample = in_array('--sample', $argv, true);
$demo   = $sample || in_array('--demo', $argv, true);
$defaultPassword = 'ChangeMe123';

// ---- 1. Create the database if needed --------------------------------
$name = (string) Config::get('db.name');
if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
    exit("Invalid database name in config.\n");
}
$server = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', Config::get('db.host'), (int) Config::get('db.port', 3306)),
    Config::get('db.user'),
    Config::get('db.password'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
// Start from an EMPTY database: setup is documented as a full reset, and tables left
// behind by any other project (old foreign keys to "roles", "staff"...) would block ours.
$server->exec("DROP DATABASE IF EXISTS `$name`");
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("USE `$name`");
echo "✓ Database `$name` created fresh\n";

// ---- 2. Schema + reference data --------------------------------------
foreach (['schema.sql', 'seed.sql'] as $file) {
    $sql = file_get_contents(BASE_PATH . '/database/' . $file);
    // Strip comments and split on ";" at end of line (no stored procedures here).
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') {
            $server->exec($statement);
        }
    }
    echo "✓ Ran database/$file\n";
}

$roleId = fn(string $code): int => (int) $server->query("SELECT id FROM roles WHERE code = " . $server->quote($code))->fetchColumn();

$insertStaff = $server->prepare(
    'INSERT INTO staff (username, password_hash, first_name, last_name, email, phone, role_id, must_change_password)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$addStaff = function (string $username, string $first, string $last, string $role, ?string $phone = null, bool $mustChange = true)
    use ($insertStaff, $roleId, $server, $defaultPassword): int {
    $insertStaff->execute([
        $username,
        password_hash($defaultPassword, PASSWORD_DEFAULT),
        $first,
        $last,
        $username . '@chikondicare.mw',
        $phone,
        $roleId($role),
        $mustChange ? 1 : 0,
    ]);
    return (int) $server->lastInsertId();
};

// ---- 3. First administrator ------------------------------------------
$adminId = $addStaff('admin', 'Esther', 'Kalua', 'admin', '0888000001');
$server->prepare('INSERT INTO fee_settings (description, amount, effective_from, created_by) VALUES (?, ?, ?, ?)')
       ->execute(['Standard consultation', 5000, date('Y-m-01'), $adminId]);
echo "✓ Admin account: admin / $defaultPassword (must change on first login)\n";

// ---- 4. Optional demo data -------------------------------------------
if ($demo) {
    // Demo accounts skip the forced password change so the team can test quickly.
    $addStaff('reception', 'Chisomo', 'Banda', 'receptionist', '0999111222', false);
    $addStaff('attendant', 'Thoko',   'Phiri', 'attendant',    '0888333444', false);

    $doctorStmt = $server->prepare(
        'INSERT INTO doctors (staff_id, doctor_number, consulting_room, employment_type) VALUES (?, ?, ?, ?)'
    );
    $doctors = [
        ['dr.mwale',  'Kondwani', 'Mwale',  'full_time', 'DOC-001', 'Room 1', '0888555001'],
        ['dr.chirwa', 'Tiwonge',  'Chirwa', 'full_time', 'DOC-002', 'Room 2', '0999555002'],
        ['dr.nyirenda','Mphatso', 'Nyirenda','visiting', 'DOC-003', 'Room 3', '0888555003'],
    ];
    $doctorIds = [];
    foreach ($doctors as [$u, $f, $l, $type, $num, $room, $phone]) {
        $sid = $addStaff($u, $f, $l, 'doctor', $phone, false);
        $doctorStmt->execute([$sid, $num, $room, $type]);
        $doctorIds[] = (int) $server->lastInsertId();
    }
    // Visiting doctor comes next Wednesday 09:00 for 4 hours.
    $server->prepare('INSERT INTO visiting_doctors (doctor_id, next_visit_date, next_visit_start, next_visit_duration_mins) VALUES (?, ?, ?, ?)')
           ->execute([$doctorIds[2], date('Y-m-d', strtotime('next wednesday')), '09:00:00', 240]);

    $med = $server->prepare('INSERT INTO medicines (name, form, strength) VALUES (?, ?, ?)');
    foreach ([
        ['Paracetamol', 'Tablet', '500mg'], ['Amoxicillin', 'Capsule', '500mg'], ['Ibuprofen', 'Tablet', '400mg'],
        ['Lumefantrine/Artemether (LA)', 'Tablet', '20/120mg'], ['Oral Rehydration Salts', 'Sachet', '20.5g'],
        ['Metformin', 'Tablet', '500mg'], ['Cotrimoxazole', 'Tablet', '480mg'], ['Ferrous Sulphate', 'Tablet', '200mg'],
        ['Cough Syrup (Dextromethorphan)', 'Syrup', '15mg/5ml'], ['Ciprofloxacin', 'Tablet', '500mg'],
    ] as $m) {
        $med->execute($m);
    }

    $attendantId = (int) $server->query("SELECT id FROM staff WHERE username = 'attendant'")->fetchColumn();
    $pat = $server->prepare(
        'INSERT INTO patients (first_name, last_name, date_of_birth, gender, address, phone, registered_doctor_id, registered_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $setNumber = $server->prepare('UPDATE patients SET patient_number = ? WHERE id = ?');
    $nok = $server->prepare('INSERT INTO next_of_kin (patient_id, full_name, relationship, phone) VALUES (?, ?, ?, ?)');
    $patients = [
        ['Grace', 'Kamanga', '1990-04-12', 'female', 'Area 25, Lilongwe', '0888100200', 'John Kamanga', 'Husband', '0999100200'],
        ['Peter', 'Gondwe', '1985-11-03', 'male', 'Chibavi, Mzuzu', '0999300400', 'Mary Gondwe', 'Wife', '0888300400'],
        ['Alinafe', 'Mbewe', '2012-06-21', 'female', 'Mchinji Boma', '0888500600', 'Esther Mbewe', 'Mother', '0888500601'],
        ['Yamikani', 'Zulu', '1978-01-30', 'male', 'Katoto, Mzuzu', null, 'Ruth Zulu', 'Sister', '0999700800'],
        ['Chikondi', 'Phiri', '2001-09-15', 'female', 'Luwinga, Mzuzu', '0997900100', 'James Phiri', 'Father', '0888900100'],
    ];
    foreach ($patients as $i => [$f, $l, $dob, $g, $addr, $ph, $kn, $kr, $kp]) {
        $pat->execute([$f, $l, $dob, $g, $addr, $ph, $doctorIds[$i % 2], $attendantId]);
        $pid = (int) $server->lastInsertId();
        $setNumber->execute([sprintf('CC-%s-%06d', date('Y'), $pid), $pid]);
        $nok->execute([$pid, $kn, $kr, $kp]);
    }

    echo "✓ Demo data loaded. All demo passwords: $defaultPassword\n";
    echo "    reception  (Receptionist)\n    attendant  (Health Care Attendant)\n";
    echo "    dr.mwale, dr.chirwa (full-time doctors), dr.nyirenda (visiting doctor)\n";
}

if ($sample) {
    echo "\n";
    require BASE_PATH . '/bin/seed_sample_data.php';
}

echo "\nDone. Open http://localhost/chikondicare/frontend/ in your browser.\n";
