
<?php
require dirname(__DIR__) . '/config.php';
require_role('hospital');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . rtrim(BASE, '/') . '/hospital/dashboard.php');
    exit;
}

$redirect = rtrim(BASE, '/') . '/hospital/dashboard.php#ha-doctor-management';

if (!csrf_ok()) {
    header('Location: ' . $redirect . '&error=csrf');
    exit;
}

/* Find the approved hospital of logged-in admin */
$stmt = $pdo->prepare("
    SELECT h.id
    FROM users u
    JOIN hospital_requests hr ON hr.email = u.email
    JOIN hospitals h ON h.registration_no = hr.registration_no
    WHERE u.id = ?
      AND u.role = 'hospital'
      AND hr.status = 'approved'
    LIMIT 1
");
$stmt->execute([(int)$_SESSION['uid']]);
$hospital = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$hospital) {
    http_response_code(403);
    exit('Approved hospital account not found.');
}

$hospitalId = (int)$hospital['id'];

$name = trim($_POST['name'] ?? '');
$startTime = trim($_POST['start_time'] ?? '');
$endTime = trim($_POST['end_time'] ?? '');

if ($name === '' || $startTime === '' || $endTime === '') {
    header('Location: ' . $redirect . '&error=required');
    exit;
}

if (strtotime($endTime) <= strtotime($startTime)) {
    header('Location: ' . $redirect . '&error=time');
    exit;
}

$email = trim($_POST['email'] ?? '');

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: ' . $redirect . '&error=email');
    exit;
}

$experience = max(0, min(60, (int)($_POST['experience_years'] ?? 0)));

try {
    $insert = $pdo->prepare("
        INSERT INTO doctors (
            hospital_id,
            name,
            designation,
            job_title,
            specialization,
            qualification,
            university,
            training,
            experience_years,
            license_no,
            phone,
            email,
            available_days,
            start_time,
            end_time
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $insert->execute([
        $hospitalId,
        $name,
        trim($_POST['designation'] ?? ''),
        trim($_POST['job_title'] ?? ''),
        trim($_POST['specialization'] ?? ''),
        trim($_POST['qualification'] ?? ''),
        trim($_POST['university'] ?? ''),
        trim($_POST['training'] ?? ''),
        $experience,
        trim($_POST['license_no'] ?? ''),
        trim($_POST['phone'] ?? ''),
        $email,
        trim($_POST['available_days'] ?? ''),
        $startTime,
        $endTime
    ]);

    header('Location: ' . $redirect . '&success=doctor_added');
    exit;

} catch (PDOException $e) {
    error_log($e->getMessage());
    header('Location: ' . $redirect . '&error=save');
    exit;
}
