<?php
/**
 * Realistic sample data at the scale described in the case study
 * (over 2,000 patients), for demonstrations and testing.
 *
 * Run AFTER a fresh setup:   php bin/setup.php --demo --sample
 * (or on its own after `php bin/setup.php --demo`: php bin/seed_sample_data.php)
 *
 * Creates: 2 more doctors, 10 more medicines, a fee history, 2,000 patients with
 * next of kin, ~3 months of past appointments (completed / cancelled / no-show),
 * today's clinic in progress, 2 weeks of future bookings, consultations with
 * prescriptions, and payments with receipts. Uses a fixed random seed, so
 * every run produces the same data.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run from the command line.');
}

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;

mt_srand(2026);
$db  = Database::getInstance();
$pdo = $db->pdo();
$t0  = microtime(true);

$PATIENTS   = 2000;
$DAYS_BACK  = 90;
$DAYS_AHEAD = 14;

if ((int) $db->fetchValue('SELECT COUNT(*) FROM patients') > 50) {
    exit("The database already has sample data. Run `php bin/setup.php --demo --sample` for a fresh copy.\n");
}

function pick(array $a): mixed { return $a[mt_rand(0, count($a) - 1)]; }
function chance(int $percent): bool { return mt_rand(1, 100) <= $percent; }

// ---------------------------------------------------------------------------
// Names and places (Malawi)
// ---------------------------------------------------------------------------
$female = ['Tadala', 'Alinafe', 'Tamanda', 'Lusungu', 'Thandiwe', 'Tiwonge', 'Towera', 'Wezi', 'Grace', 'Mercy', 'Esther',
           'Ruth', 'Patricia', 'Memory', 'Loveness', 'Agness', 'Faith', 'Precious', 'Chisomo', 'Chikondi', 'Madalitso',
           'Pemphero', 'Takondwa', 'Fatsani', 'Tiyamike', 'Chimwemwe', 'Mphatso', 'Thokozani', 'Yamikani', 'Chifundo',
           'Mwayi', 'Natasha', 'Martha', 'Ellen', 'Dorothy', 'Bertha', 'Eneless', 'Stella', 'Annie', 'Mary'];
$male   = ['Kondwani', 'Limbani', 'Dalitso', 'Wongani', 'Zikomo', 'Mayamiko', 'Mtendere', 'Kumbukani', 'Lonjezo', 'Mavuto',
           'Yohane', 'Joseph', 'John', 'Peter', 'James', 'Charles', 'Moses', 'Isaac', 'Felix', 'Hastings', 'Brian',
           'Innocent', 'Steven', 'Gift', 'Blessings', 'Chikondi', 'Mphatso', 'Thokozani', 'Yamikani', 'Chisomo',
           'Ulemu', 'Mike', 'Patrick', 'Daniel', 'Emmanuel', 'Francis', 'George', 'Henry', 'Paul', 'Samuel'];
$last   = ['Banda', 'Phiri', 'Mwale', 'Chirwa', 'Nyirenda', 'Gondwe', 'Kumwenda', 'Mhango', 'Zulu', 'Tembo', 'Mbewe',
           'Kamanga', 'Msiska', 'Nkhoma', 'Chibambo', 'Kaunda', 'Mkandawire', 'Munthali', 'Mvula', 'Ngwira', 'Chisale',
           'Moyo', 'Jere', 'Lungu', 'Kachingwe', 'Kalua', 'Kanyenda', 'Nkhata', 'Ziba', 'Mzumara', 'Chavula', 'Luhanga',
           'Mwanza', 'Bwanali', 'Chikoti', 'Mlenga', 'Gama', 'Soko', 'Sakala', 'Kapalamula', 'Chinyama', 'Mumba'];
$places = ['Chibavi, Mzuzu', 'Katoto, Mzuzu', 'Luwinga, Mzuzu', 'Chiputula, Mzuzu', 'Masasa, Mzuzu', 'Mchengautuwa, Mzuzu',
           'Zolozolo, Mzuzu', 'Katawa, Mzuzu', 'Area 1B, Mzuzu', 'Lupaso, Mzuzu', 'Chibanja, Mzuzu', 'Nkhorongo, Mzuzu',
           'Mzilawaingwe, Mzuzu', 'Ekwendeni', 'Rumphi Boma', 'Mzambazi', 'Mchinji Boma', 'Area 25, Lilongwe',
           'Area 49, Lilongwe', 'Kauma, Mzuzu', 'Geisha, Mzuzu', 'Msongwe, Mzuzu'];

// ---------------------------------------------------------------------------
// Staff: two more full-time doctors (password ChangeMe123)
// ---------------------------------------------------------------------------
$pdo->beginTransaction();
$hash       = password_hash('ChangeMe123', PASSWORD_DEFAULT);
$doctorRole = (int) $db->fetchValue("SELECT id FROM roles WHERE code = 'doctor'");
foreach ([['dr.msiska', 'Lusungu', 'Msiska', '0888555004', 'DOC-004', 'Room 4'],
          ['dr.kumwenda', 'Wongani', 'Kumwenda', '0999555005', 'DOC-005', 'Room 5']] as [$u, $f, $l, $ph, $num, $room]) {
    $sid = $db->insert(
        'INSERT INTO staff (username, password_hash, first_name, last_name, email, phone, role_id, must_change_password) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
        [$u, $hash, $f, $l, "$u@chikondicare.mw", $ph, $doctorRole]
    );
    $db->insert('INSERT INTO doctors (staff_id, doctor_number, consulting_room, employment_type) VALUES (?, ?, ?, ?)', [$sid, $num, $room, 'full_time']);
}

$receptionId = (int) $db->fetchValue("SELECT id FROM staff WHERE username = 'reception'");
$attendantId = (int) $db->fetchValue("SELECT id FROM staff WHERE username = 'attendant'");
$adminId     = (int) $db->fetchValue("SELECT id FROM staff WHERE username = 'admin'");
$doctors     = $db->fetchAll('SELECT d.id, d.employment_type FROM doctors d ORDER BY d.id');
$fullTime    = array_values(array_filter($doctors, fn($d) => $d['employment_type'] === 'full_time'));
$visiting    = array_values(array_filter($doctors, fn($d) => $d['employment_type'] === 'visiting'));

// Dr Chirwa away on leave next Thursday-Friday (shows "other doctors offered" when booking)
$thu = date('Y-m-d', strtotime('next thursday'));
$db->insert('INSERT INTO doctor_unavailability (doctor_id, date_from, date_to, reason) VALUES (?, ?, ?, ?)',
    [(int) $fullTime[1]['id'], $thu, date('Y-m-d', strtotime("$thu +1 day")), 'Annual leave']);

// ---------------------------------------------------------------------------
// Medicines + fee history
// ---------------------------------------------------------------------------
foreach ([['Amlodipine', 'Tablet', '5mg'], ['Hydrochlorothiazide', 'Tablet', '25mg'], ['Cetirizine', 'Tablet', '10mg'],
          ['Chloramphenicol', 'Eye drops', '0.5%'], ['Albendazole', 'Tablet', '400mg'], ['Folic Acid', 'Tablet', '5mg'],
          ['Clotrimazole', 'Cream', '1%'], ['Omeprazole', 'Capsule', '20mg'], ['Zinc Sulphate', 'Tablet', '20mg'],
          ['Salbutamol', 'Inhaler', '100mcg']] as $m) {
    $db->insert('INSERT INTO medicines (name, form, strength) VALUES (?, ?, ?)', $m);
}
$med = array_column($db->fetchAll('SELECT id, name FROM medicines'), 'id', 'name');

$db->execute('DELETE FROM fee_settings');
$fees = [['2025-07-01', 3500.00], [date('Y-m-d', strtotime('-60 days')), 5000.00]];
foreach ($fees as [$from, $amount]) {
    $db->insert('INSERT INTO fee_settings (description, amount, effective_from, created_by) VALUES (?, ?, ?, ?)',
        ['Standard consultation', $amount, $from, $adminId]);
}
$feeOn = function (string $date) use ($fees): float {
    $fee = $fees[0][1];
    foreach ($fees as [$from, $amount]) {
        if ($from <= $date) {
            $fee = $amount;
        }
    }
    return $fee;
};
$pdo->commit();

// ---------------------------------------------------------------------------
// Patients + next of kin
// ---------------------------------------------------------------------------
echo "Creating $PATIENTS patients...\n";
$pdo->beginTransaction();
$insP   = $pdo->prepare('INSERT INTO patients (first_name, last_name, date_of_birth, gender, address, phone, registered_doctor_id, registered_by, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$setNum = $pdo->prepare('UPDATE patients SET patient_number = ? WHERE id = ?');
$insK   = $pdo->prepare('INSERT INTO next_of_kin (patient_id, full_name, relationship, phone) VALUES (?, ?, ?, ?)');
$phone  = fn() => pick(['0888', '0999', '0995', '0884', '0881', '0997']) . str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);

$patients = [];   // id => registered date
for ($i = 0; $i < $PATIENTS; $i++) {
    $g     = chance(53) ? 'female' : 'male';
    $first = pick($g === 'female' ? $female : $male);
    $sur   = pick($last);
    $band  = mt_rand(1, 100);
    $age   = $band <= 25 ? mt_rand(0, 17) : ($band <= 90 ? mt_rand(18, 64) : mt_rand(65, 90));
    $dob   = date('Y-m-d', strtotime("-$age years -" . mt_rand(0, 364) . ' days'));
    $reg   = date('Y-m-d H:i:s', strtotime('-' . mt_rand(1, 540) . ' days ' . mt_rand(8, 15) . ':' . mt_rand(10, 59)));
    $insP->execute([$first, $sur, $dob, $g, pick($places), chance(85) && $age >= 16 ? $phone() : null,
                    (int) pick($fullTime)['id'], $attendantId, $reg]);
    $id = (int) $pdo->lastInsertId();
    $setNum->execute([sprintf('CC-%s-%06d', substr($reg, 0, 4), $id), $id]);

    if ($age < 18) {
        $rel = pick(['Mother', 'Mother', 'Father', 'Guardian']);
        $kinFirst = pick($rel === 'Father' ? $male : $female);
    } else {
        $rel = pick(['Spouse', 'Brother', 'Sister', 'Mother', 'Son', 'Daughter', 'Relative']);
        $kinFirst = pick(in_array($rel, ['Brother', 'Son'], true) ? $male : (in_array($rel, ['Sister', 'Mother', 'Daughter'], true) ? $female : array_merge($male, $female)));
    }
    $insK->execute([$id, $kinFirst . ' ' . ($rel === 'Relative' ? pick($last) : $sur), $rel, $phone()]);
    $patients[$id] = ['reg' => substr($reg, 0, 10), 'g' => $g, 'age' => $age];
}
$pdo->commit();

// ---------------------------------------------------------------------------
// Appointments, consultations, prescriptions, payments
// ---------------------------------------------------------------------------
$diagnoses = [
    ['Uncomplicated malaria', 'Fever and headache for 3 days. mRDT positive.', [['Lumefantrine/Artemether (LA)', '4 tablets', 'Twice a day', '3 days'], ['Paracetamol', '2 tablets', '3 times a day', '3 days']]],
    ['Upper respiratory tract infection', 'Cough, sore throat and runny nose. Chest clear.', [['Cough Syrup (Dextromethorphan)', '10ml', '3 times a day', '5 days'], ['Paracetamol', '2 tablets', '3 times a day', '3 days']]],
    ['Pneumonia', 'Productive cough, fever, crackles right lower zone.', [['Amoxicillin', '1 capsule', '3 times a day', '7 days'], ['Paracetamol', '2 tablets', '3 times a day', '5 days']]],
    ['Acute gastroenteritis', 'Diarrhoea and vomiting since yesterday. Mild dehydration.', [['Oral Rehydration Salts', '1 sachet', 'After each loose stool', '3 days'], ['Zinc Sulphate', '1 tablet', 'Once a day', '10 days']]],
    ['Hypertension review', 'BP 150/95. Advised on salt and exercise.', [['Amlodipine', '1 tablet', 'Once a day', '1 month'], ['Hydrochlorothiazide', '1 tablet', 'Once a day', '1 month']]],
    ['Type 2 diabetes review', 'Fasting glucose 8.9 mmol/L. Diet counselling given.', [['Metformin', '1 tablet', 'Twice a day', '1 month']]],
    ['Urinary tract infection', 'Burning urination, frequency. Urine dipstick positive for nitrites.', [['Ciprofloxacin', '1 tablet', 'Twice a day', '5 days']]],
    ['Allergic rhinitis', 'Sneezing and itchy eyes, worse in the morning.', [['Cetirizine', '1 tablet', 'Once a day', '14 days']]],
    ['Bacterial conjunctivitis', 'Red eye with discharge, both eyes.', [['Chloramphenicol', '1 drop', '4 times a day', '7 days']]],
    ['Intestinal worms', 'Abdominal discomfort; deworming given.', [['Albendazole', '1 tablet', 'Once', '1 day']]],
    ['Iron deficiency anaemia', 'Fatigue, pale conjunctivae. Hb 9.8 g/dL.', [['Ferrous Sulphate', '1 tablet', 'Once a day', '1 month'], ['Folic Acid', '1 tablet', 'Once a day', '1 month']]],
    ['Fungal skin infection', 'Itchy ring-shaped rash on the arm.', [['Clotrimazole', 'Apply thinly', 'Twice a day', '14 days']]],
    ['Gastritis', 'Epigastric pain after meals.', [['Omeprazole', '1 capsule', 'Once a day', '14 days']]],
    ['Asthma', 'Wheeze on exertion. Inhaler technique shown.', [['Salbutamol', '2 puffs', 'When needed', 'Ongoing']]],
    ['Lower back pain', 'Mechanical back pain after lifting. No red flags.', [['Ibuprofen', '1 tablet', '3 times a day', '5 days']]],
    ['Child wellness review', 'Growth and development normal for age.', []],
    ['Antenatal check', 'Routine antenatal visit, foetal heart heard.', [['Ferrous Sulphate', '1 tablet', 'Once a day', '1 month'], ['Folic Acid', '1 tablet', 'Once a day', '1 month']]],
];
$cancelReasons = ['Patient travelling', 'Feeling better', 'Clashes with work', 'Transport problem', 'Funeral in the family', 'Patient requested another day'];
$methods       = [1 => 50, 2 => 25, 3 => 20, 4 => 5];   // method id => share %
$pickMethod    = function () use ($methods): int {
    $r = mt_rand(1, 100);
    foreach ($methods as $id => $p) {
        if (($r -= $p) <= 0) {
            return $id;
        }
    }
    return 1;
};

$insA = $pdo->prepare('INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, status, booked_by, booked_at, checked_in_at, checked_in_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$insX = $pdo->prepare('INSERT INTO cancellations (appointment_id, cancelled_at, reason, cancelled_by) VALUES (?, ?, ?, ?)');
$insC = $pdo->prepare('INSERT INTO consultations (appointment_id, diagnosis, notes, created_at) VALUES (?, ?, ?, ?)');
$insR = $pdo->prepare('INSERT INTO prescriptions (consultation_id, medicine_id, dosage, frequency, duration) VALUES (?, ?, ?, ?, ?)');
$insY = $pdo->prepare('INSERT INTO payments (consultation_id, amount, payment_method_id, paid_at, recorded_by) VALUES (?, ?, ?, ?, ?)');
$setR = $pdo->prepare('UPDATE payments SET receipt_number = ? WHERE id = ?');

$ids    = array_keys($patients);
$now    = time();
$today  = date('Y-m-d');
$counts = ['appointments' => 0, 'consultations' => 0, 'prescriptions' => 0, 'payments' => 0];

echo "Creating appointments, consultations and payments...\n";
$pdo->beginTransaction();
for ($offset = -$DAYS_BACK; $offset <= $DAYS_AHEAD; $offset++) {
    $date = date('Y-m-d', strtotime("$offset days"));
    $dow  = (int) date('N', strtotime($date));
    if ($dow > 5) {
        continue;
    }
    $usedToday = [];

    // Which doctors work this day, with their slot times
    $schedule = [];
    foreach ($fullTime as $d) {
        $times = [];
        for ($m = 8 * 60; $m + 30 <= 16 * 60 + 30; $m += 30) {
            $times[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }
        $schedule[] = [$d['id'], $times, mt_rand(6, $offset > 0 ? 9 : 13)];
    }
    if ($visiting && $dow === 3) {   // visiting doctor comes on Wednesdays, 09:00-13:00
        $schedule[] = [$visiting[0]['id'], ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30'], mt_rand(4, 7)];
    }

    foreach ($schedule as [$doctorId, $times, $n]) {
        shuffle($times);
        $chosen = array_slice($times, 0, $n);
        sort($chosen);
        foreach ($chosen as $time) {
            // A patient who was registered by then, and not already booked today
            for ($try = 0; $try < 20; $try++) {
                $pid = $ids[mt_rand(0, count($ids) - 1)];
                if ($patients[$pid]['reg'] <= $date && !isset($usedToday[$pid])) {
                    break;
                }
            }
            $usedToday[$pid] = true;
            $start   = strtotime("$date $time");
            $bookedAt = date('Y-m-d H:i:s', min($now - mt_rand(1, 72) * 3600, $start - mt_rand(1, 14) * 86400 - mt_rand(0, 6) * 3600));

            // Status depends on whether the slot is in the past, today, or the future
            if ($start < $now - 3600) {
                $r = mt_rand(1, 100);
                $status = $r <= 82 ? 'completed' : ($r <= 91 ? 'cancelled' : 'booked');   // booked in the past = no-show
                if ($date === $today && $status === 'completed' && chance(20)) {
                    $status = 'checked_in';
                }
            } elseif ($start < $now) {
                $status = chance(50) ? 'checked_in' : 'booked';
            } else {
                $status = chance(8) ? 'cancelled' : 'booked';
            }

            $checkedAt = in_array($status, ['checked_in', 'completed'], true) ? date('Y-m-d H:i:s', $start - mt_rand(5, 40) * 60) : null;
            $insA->execute([$pid, $doctorId, $date, $time, $status, $receptionId, $bookedAt, $checkedAt, $checkedAt ? $attendantId : null]);
            $aid = (int) $pdo->lastInsertId();
            $counts['appointments']++;

            if ($status === 'cancelled') {
                $insX->execute([$aid, date('Y-m-d H:i:s', min($start - 3600, strtotime($bookedAt) + mt_rand(1, 72) * 3600)), pick($cancelReasons), $receptionId]);
            }

            if ($status === 'completed') {
                // Diagnosis that fits the patient (no antenatal visits for men, wellness reviews for children...)
                $pt = $patients[$pid];
                $fits = array_values(array_filter($diagnoses, function ($d) use ($pt) {
                    return match ($d[0]) {
                        'Antenatal check'        => $pt['g'] === 'female' && $pt['age'] >= 16 && $pt['age'] <= 45,
                        'Child wellness review'  => $pt['age'] < 12,
                        'Hypertension review', 'Type 2 diabetes review' => $pt['age'] >= 35,
                        'Lower back pain'        => $pt['age'] >= 18,
                        default                  => true,
                    };
                }));
                [$dx, $notes, $rx] = pick($fits);
                if ($pt['age'] < 12) {   // child doses
                    $rx = array_map(fn($r) => $r[0] === 'Paracetamol' ? ['Paracetamol', '1/2 tablet', $r[2], $r[3]] : $r, $rx);
                }
                $consultAt = date('Y-m-d H:i:s', $start + mt_rand(10, 40) * 60);
                $insC->execute([$aid, $dx, $notes, $consultAt]);
                $cid = (int) $pdo->lastInsertId();
                $counts['consultations']++;
                foreach ($rx as [$name, $dose, $freq, $dur]) {
                    $insR->execute([$cid, (int) $med[$name], $dose, $freq, $dur]);
                    $counts['prescriptions']++;
                }
                // Most patients pay straight after; some of today's are still at the payment desk
                if (chance($date === $today ? 60 : 96)) {
                    $paidAt = date('Y-m-d H:i:s', strtotime($consultAt) + mt_rand(5, 45) * 60);
                    $insY->execute([$cid, $feeOn($date), $pickMethod(), $paidAt, $attendantId]);
                    $payId = (int) $pdo->lastInsertId();
                    $setR->execute([sprintf('RCT-%s-%06d', date('Ymd', strtotime($paidAt)), $payId), $payId]);
                    $counts['payments']++;
                }
            }
        }
    }
}
$pdo->commit();

printf("Done in %.1fs: %d patients, %d appointments, %d consultations, %d prescriptions, %d payments.\n",
    microtime(true) - $t0, $PATIENTS, $counts['appointments'], $counts['consultations'], $counts['prescriptions'], $counts['payments']);
echo "Extra doctor logins: dr.msiska, dr.kumwenda (password ChangeMe123)\n";
