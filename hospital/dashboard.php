
<?php
require dirname(__DIR__) . '/config.php';
require_role('hospital');

/* =========================================
   GET LOGGED-IN HOSPITAL
========================================= */

$hospitalQuery = $pdo->prepare("
    SELECT h.*
    FROM users u
    JOIN hospital_requests hr ON hr.email = u.email
    JOIN hospitals h ON h.registration_no = hr.registration_no
    WHERE u.id = ?
      AND u.role = 'hospital'
      AND hr.status = 'approved'
    LIMIT 1
");

$hospitalQuery->execute([(int)$_SESSION['uid']]);
$hospital = $hospitalQuery->fetch(PDO::FETCH_ASSOC);

page_open('Hospital Dashboard', 'hospital', 'Hospital Dashboard');

if (!$hospital) {
    http_response_code(404);
    echo '<div class="alert alert-warning">
        This hospital account is not linked to an approved hospital.
        Please contact an administrator.
    </div>';
    page_close('hospital');
    exit;
}

$hospitalId = (int)$hospital['id'];

/* =========================================
   HOSPITAL STATISTICS
========================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM appointments
    WHERE hospital_id = ?
");
$stmt->execute([$hospitalId]);
$totalAppointments = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM doctors
    WHERE hospital_id = ?
");
$stmt->execute([$hospitalId]);
$totalDoctors = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT vaccine_id)
    FROM hospital_vaccines
    WHERE hospital_id = ?
");
$stmt->execute([$hospitalId]);
$totalVaccines = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(stock), 0)
    FROM hospital_vaccines
    WHERE hospital_id = ?
");
$stmt->execute([$hospitalId]);
$totalStock = (int)$stmt->fetchColumn();

/* =========================================
   APPOINTMENT STATUS
========================================= */

$stmt = $pdo->prepare("
    SELECT status, COUNT(*) AS total
    FROM appointments
    WHERE hospital_id = ?
    GROUP BY status
");
$stmt->execute([$hospitalId]);

$appointmentStats = [
    'Pending' => 0,
    'Approved' => 0,
    'Completed' => 0,
    'Cancelled' => 0
];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
    $status = $item['status'];

    if (isset($appointmentStats[$status])) {
        $appointmentStats[$status] = (int)$item['total'];
    }
}

/* =========================================
   RECENT APPOINTMENTS
========================================= */

$appointments = $pdo->prepare("
    SELECT a.*, u.name AS patient,
           c.full_name AS child_name,
           v.name AS vaccine,
           d.name AS doctor
    FROM appointments a
    JOIN users u ON u.id = a.user_id
    LEFT JOIN children c ON c.id = a.child_id
    JOIN vaccines v ON v.id = a.vaccine_id
    LEFT JOIN doctors d ON d.id = a.doctor_id
    WHERE a.hospital_id = ?
    ORDER BY a.appt_date DESC, a.appt_time DESC
    LIMIT 50
");

$appointments->execute([$hospitalId]);
$rows = $appointments->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   HOSPITAL DOCTORS
========================================= */
$doctorQuery = $pdo->prepare("
    SELECT id, name, designation, specialization,
           qualification, experience_years, phone, email,
           available_days, start_time, end_time
    FROM doctors
    WHERE hospital_id = ?
    ORDER BY name
");

$doctorQuery->execute([$hospitalId]);
$doctors = $doctorQuery->fetchAll(PDO::FETCH_ASSOC);
$doctorQuery->execute([$hospitalId]);
$doctors = $doctorQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   HOSPITAL VACCINE STOCK
========================================= */

$vaccineQuery = $pdo->prepare("
    SELECT v.name, COALESCE(SUM(hv.stock), 0) AS stock
    FROM hospital_vaccines hv
    JOIN vaccines v ON v.id = hv.vaccine_id
    WHERE hv.hospital_id = ?
    GROUP BY v.id, v.name
    ORDER BY stock ASC, v.name
");

$vaccineQuery->execute([$hospitalId]);
$vaccines = $vaccineQuery->fetchAll(PDO::FETCH_ASSOC);

?>

<style>
/* =========================================
   HOSPITAL ADMIN DASHBOARD
   Scoped styles - this page only
========================================= */

.ha-dashboard {
    color: #173c50;
    padding-bottom: 25px;
}

.ha-welcome {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 35px;
    margin-bottom: 28px;
    border-radius: 20px;
    color: #fff;
    background: linear-gradient(120deg, #063d59, #087d85);
    box-shadow: 0 12px 28px rgba(5, 65, 85, .16);
}

.ha-welcome::after {
    content: "";
    position: absolute;
    width: 260px;
    height: 260px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    right: 8%;
    top: -130px;
}

.ha-welcome-content {
    position: relative;
    z-index: 2;
}

.ha-eyebrow {
    display: inline-block;
    color: #a8f1df;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 12px;
}

.ha-welcome h1 {
    color: #fff;
    font-size: clamp(25px, 3vw, 35px);
    font-weight: 850;
    margin: 0 0 10px;
}

.ha-welcome p {
    color: #d7edf0;
    font-size: 14px;
    margin: 0 0 20px;
    line-height: 1.7;
}

.ha-welcome-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.ha-welcome-buttons a {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 11px 16px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 800;
    transition: .25s ease;
}

.ha-btn-white {
    background: #fff;
    color: #07536b !important;
}

.ha-btn-outline {
    border: 1px solid rgba(255,255,255,.55);
    color: #fff !important;
    background: rgba(255,255,255,.08);
}

.ha-welcome-buttons a:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 15px rgba(0,0,0,.16);
}

.ha-welcome-icon {
    position: relative;
    z-index: 1;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    width: 105px;
    height: 105px;
    border-radius: 25px;
    color: #b8fff0;
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.18);
    font-size: 48px;
}

.ha-section {
    margin-bottom: 29px;
}

.ha-section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 16px;
}

.ha-kicker {
    display: block;
    color: #078b8a;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 1.7px;
    margin-bottom: 5px;
}

.ha-section-heading h2 {
    color: #123e53;
    font-size: 21px;
    font-weight: 850;
    margin: 0;
}

.ha-section-heading p {
    color: #71858e;
    font-size: 12px;
    margin: 5px 0 0;
}

.ha-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
}

.ha-stat-card {
    position: relative;
    overflow: hidden;
    padding: 19px;
    min-height: 145px;
    border: 1px solid #e2edf0;
    border-radius: 15px;
    background: linear-gradient(145deg, #fff, #f3fbfa);
    box-shadow: 0 5px 18px rgba(14, 63, 80, .045);
    transition: .25s ease;
}

.ha-stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 23px rgba(14, 63, 80, .10);
}

.ha-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.ha-stat-icon {
    display: grid;
    place-items: center;
    width: 43px;
    height: 43px;
    border-radius: 12px;
    font-size: 18px;
}

.ha-icon-teal {
    color: #087f83;
    background: #dcf6f0;
}

.ha-icon-blue {
    color: #2875b8;
    background: #e4f0ff;
}

.ha-icon-purple {
    color: #8057b8;
    background: #f0e9ff;
}

.ha-icon-orange {
    color: #bc7821;
    background: #fff1d9;
}

.ha-stat-card strong {
    display: block;
    color: #103e55;
    font-size: 28px;
    font-weight: 850;
    margin-top: 11px;
}

.ha-stat-card span:last-child {
    color: #73858e;
    font-size: 12px;
    font-weight: 650;
}

.ha-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}

.ha-panel {
    min-width: 0;
    padding: 21px;
    border: 1px solid #e3edf0;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(14, 63, 80, .045);
}

.ha-panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 17px;
}

.ha-panel-heading h3 {
    color: #143f54;
    font-size: 16px;
    font-weight: 850;
    margin: 0;
}

.ha-panel-heading p {
    color: #82929a;
    font-size: 11px;
    margin: 5px 0 0;
}

.ha-contact-line {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #edf2f4;
}

.ha-contact-line:last-child {
    border-bottom: 0;
}

.ha-contact-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 35px;
    height: 35px;
    border-radius: 10px;
    color: #078b8a;
    background: #e5f7f3;
}

.ha-contact-line small {
    display: block;
    color: #87969c;
    font-size: 10px;
    margin-bottom: 3px;
}

.ha-contact-line strong {
    color: #24485a;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.ha-doctor-item,
.ha-vaccine-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #edf2f4;
}

.ha-doctor-item:last-child,
.ha-vaccine-item:last-child {
    border-bottom: 0;
}

.ha-item-left {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.ha-item-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    color: #087e83;
    background: #e5f7f3;
}

.ha-item-name {
    color: #24485a;
    font-size: 12px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.ha-stock-number {
    color: #087f83;
    font-size: 13px;
    font-weight: 850;
}

.ha-stock-low {
    color: #c47a19;
}

.ha-status-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 18px;
}

.ha-status-box {
    text-align: center;
    padding: 13px 7px;
    border-radius: 11px;
    background: #f3f8fa;
}

.ha-status-box strong {
    display: block;
    color: #153f54;
    font-size: 22px;
    font-weight: 850;
}

.ha-status-box span {
    color: #758891;
    font-size: 10px;
    font-weight: 700;
}

.ha-table-wrap {
    overflow-x: auto;
}

.ha-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

.ha-table th {
    padding: 13px 12px;
    color: #6d818b;
    background: #f3f8fa;
    font-size: 10px;
    font-weight: 850;
    text-align: left;
    white-space: nowrap;
}

.ha-table td {
    padding: 13px 12px;
    color: #385767;
    border-bottom: 1px solid #edf2f4;
    font-size: 12px;
}

.ha-table tr:last-child td {
    border-bottom: 0;
}

.ha-empty {
    text-align: center;
    padding: 25px;
    color: #82939a;
    font-size: 12px;
}

.ha-footer {
    text-align: center;
    padding: 17px;
    border-radius: 12px;
    color: #6d8790;
    background: #eff8f7;
    font-size: 11px;
    font-weight: 650;
}

.ha-footer i {
    color: #078b8a;
    margin-right: 6px;
}

@media(max-width: 1050px) {
    .ha-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 650px) {
    .ha-welcome {
        padding: 23px;
    }

    .ha-welcome-icon {
        display: none;
    }

    .ha-info-grid {
        grid-template-columns: 1fr;
    }

    .ha-status-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .ha-section-heading h2 {
        font-size: 18px;
    }

    .ha-stat-card {
        padding: 15px;
    }

    .ha-stat-card strong {
        font-size: 24px;
    }
}

@media(max-width: 380px) {
    .ha-stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="ha-dashboard">

    <!-- WELCOME SECTION -->
    <section class="ha-welcome">

        <div class="ha-welcome-content">

            <span class="ha-eyebrow">
                eVACCINE · HOSPITAL ADMINISTRATION
            </span>

            <h1>
                Welcome, <?= e($hospital['name']) ?>
            </h1>

            <p>
                Manage your hospital's vaccination services,
                monitor vaccine inventory and keep track
                of patient appointments from one place.
            </p>

            <div class="ha-welcome-buttons">

                <a href="#ha-appointments" class="ha-btn-white">
                    <i class="fa-solid fa-calendar-check"></i>
                    View Appointments
                </a>

                <a href="#ha-inventory" class="ha-btn-outline">
                    <i class="fa-solid fa-syringe"></i>
                    View Vaccine Stock
                </a>
                <a href="#ha-doctor-management" class="ha-btn-outline">
    <i class="fa-solid fa-user-plus"></i>
    Add Doctor
</a>

            </div>

        </div>

        <div class="ha-welcome-icon">
            <i class="fa-solid fa-hospital"></i>
        </div>

    </section>

    <!-- STATISTICS -->
    <section class="ha-section">

        <div class="ha-section-heading">
            <div>
                <span class="ha-kicker">HOSPITAL OVERVIEW</span>
                <h2>Your Hospital at a Glance</h2>
            </div>
        </div>

        <div class="ha-stats-grid">

            <div class="ha-stat-card">
                <div class="ha-stat-top">
                    <div class="ha-stat-icon ha-icon-teal">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                </div>
                <strong><?= number_format($totalAppointments) ?></strong>
                <span>Total Appointments</span>
            </div>

            <div class="ha-stat-card">
                <div class="ha-stat-top">
                    <div class="ha-stat-icon ha-icon-blue">
                        <i class="fa-solid fa-user-doctor"></i>
                    </div>
                </div>
                <strong><?= number_format($totalDoctors) ?></strong>
                <span>Hospital Doctors</span>
            </div>

            <div class="ha-stat-card">
                <div class="ha-stat-top">
                    <div class="ha-stat-icon ha-icon-purple">
                        <i class="fa-solid fa-syringe"></i>
                    </div>
                </div>
                <strong><?= number_format($totalVaccines) ?></strong>
                <span>Vaccine Types</span>
            </div>

            <div class="ha-stat-card">
                <div class="ha-stat-top">
                    <div class="ha-stat-icon ha-icon-orange">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                </div>
                <strong><?= number_format($totalStock) ?></strong>
                <span>Available Vaccine Doses</span>
            </div>

        </div>

    </section>

    <!-- HOSPITAL INFORMATION AND DOCTORS -->
    <section class="ha-section">

        <div class="ha-section-heading">
            <div>
                <span class="ha-kicker">HOSPITAL DETAILS</span>
                <h2>Hospital Information</h2>
            </div>
        </div>

        <div class="ha-info-grid">

            <!-- HOSPITAL DETAILS -->
            <div class="ha-panel">

                <div class="ha-panel-heading">
                    <div>
                        <h3>Hospital Profile</h3>
                        <p>Your registered hospital information</p>
                    </div>
                    <i class="fa-solid fa-hospital-user"
                       style="color:#078b8a;font-size:22px"></i>
                </div>

                <div class="ha-contact-line">
                    <span class="ha-contact-icon">
                        <i class="fa-solid fa-hospital"></i>
                    </span>
                    <div>
                        <small>Hospital Name</small>
                        <strong><?= e($hospital['name']) ?></strong>
                    </div>
                </div>

                <div class="ha-contact-line">
                    <span class="ha-contact-icon">
                        <i class="fa-solid fa-location-dot"></i>
                    </span>
                    <div>
                        <small>City</small>
                        <strong><?= e($hospital['city'] ?? 'Not provided') ?></strong>
                    </div>
                </div>

                <div class="ha-contact-line">
                    <span class="ha-contact-icon">
                        <i class="fa-solid fa-phone"></i>
                    </span>
                    <div>
                        <small>Contact Number</small>
                        <strong><?= e($hospital['phone'] ?? 'Not provided') ?></strong>
                    </div>
                </div>

                <div class="ha-contact-line">
                    <span class="ha-contact-icon">
                        <i class="fa-solid fa-map-location-dot"></i>
                    </span>
                    <div>
                        <small>Hospital Address</small>
                        <strong><?= e($hospital['address'] ?? 'Not provided') ?></strong>
                    </div>
                </div>

                <div class="ha-contact-line">
                    <span class="ha-contact-icon">
                        <i class="fa-solid fa-calendar-days"></i>
                    </span>
                    <div>
                        <small>Working Days</small>
                        <strong><?= e($hospital['working_days'] ?? 'Not provided') ?></strong>
                    </div>
                </div>

            </div>

            <!-- DOCTORS -->
            <div class="ha-panel">

                <div class="ha-panel-heading">
                    <div>
                        <h3>Hospital Doctors</h3>
                        <p><?= $totalDoctors ?> registered doctors</p>
                    </div>
                    <i class="fa-solid fa-user-doctor"
                       style="color:#078b8a;font-size:22px"></i>
                </div>

                <?php if ($doctors): ?>

                    <?php foreach ($doctors as $doctor): ?>

                        <div class="ha-doctor-item">

                            <div class="ha-item-left">
                                <span class="ha-item-icon">
                                    <i class="fa-solid fa-user-doctor"></i>
                                </span>

                                <span class="ha-item-name">
                                    <?= e($doctor['name']) ?>
                                </span>
                            </div>

                            <i class="fa-solid fa-circle-check"
                               style="color:#0b9c85"></i>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="ha-empty">
                        <i class="fa-solid fa-user-doctor"></i>
                        <p>No doctors registered yet.</p>
                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>
<!-- DOCTOR MANAGEMENT -->
<section class="ha-section" id="ha-doctor-management">

    <div class="ha-section-heading">

        <div>
            <span class="ha-kicker">TEAM MANAGEMENT</span>
            <h2>Doctor Management</h2>
            <p>Add doctors and manage your hospital's medical team.</p>
        </div>
    </div>

    <div class="ha-panel">

        <div class="ha-panel-heading">
            <div>
                <h3><i class="fa-solid fa-user-plus"></i> Add New Doctor</h3>
                <p>Enter the doctor's professional information.</p>
            </div>
        </div>

        <form method="POST"
              action="<?= e(rtrim(BASE, '/')) ?>/hospital/doctor_save.php">

            <?= csrf() ?>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Doctor Name *</label>
                    <input type="text" name="name"
                           class="form-control"
                           placeholder="Enter doctor name" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Designation</label>
                    <input type="text" name="designation"
                           class="form-control"
                           placeholder="e.g. Senior Doctor">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Specialization</label>
                    <input type="text" name="specialization"
                           class="form-control"
                           placeholder="e.g. Pediatrician">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Job Title</label>
                    <input type="text" name="job_title"
                           class="form-control"
                           placeholder="Enter job title">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Qualification</label>
                    <input type="text" name="qualification"
                           class="form-control"
                           placeholder="e.g. MBBS, FCPS">
                </div>

                <div class="col-md-6">
                    <label class="form-label">University</label>
                    <input type="text" name="university"
                           class="form-control"
                           placeholder="University name">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Training</label>
                    <input type="text" name="training"
                           class="form-control"
                           placeholder="Professional training">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Experience (Years)</label>
                    <input type="number" name="experience_years"
                           class="form-control"
                           min="0" max="60" value="0">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Medical License Number</label>
                    <input type="text" name="license_no"
                           class="form-control"
                           placeholder="PMDC / License number">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone"
                           class="form-control"
                           placeholder="Doctor contact number">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email"
                           class="form-control"
                           placeholder="doctor@example.com">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Available Days</label>
                    <input type="text" name="available_days"
                           class="form-control"
                           placeholder="e.g. Monday - Friday">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Duty Start Time *</label>
                    <input type="time" name="start_time"
                           class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Duty End Time *</label>
                    <input type="time" name="end_time"
                           class="form-control" required>
                </div>

            </div>

            <button type="submit" class="btn btn-primary mt-4">
                <i class="fa-solid fa-plus"></i>
                Add Doctor
            </button>

        </form>

    </div>

</section>
<?php if (($_GET['success'] ?? '') === 'doctor_added'): ?>
    <div class="alert alert-success">
        Doctor added successfully to your hospital!
    </div>
<?php elseif (isset($_GET['error'])): ?>
    <div class="alert alert-danger">
        <?php
        $messages = [
            'csrf' => 'Security verification failed. Please try again.',
            'required' => 'Please enter doctor name and duty timings.',
            'time' => 'End time must be later than start time.',
            'email' => 'Please enter a valid email address.',
            'save' => 'Doctor could not be saved. Please check the database columns.'
        ];
        echo e($messages[$_GET['error']] ?? 'Something went wrong.');
        ?>
    </div>
<?php endif; ?>
    <!-- APPOINTMENT OVERVIEW -->
    <section class="ha-section" id="ha-appointments">

        <div class="ha-section-heading">
            <div>
                <span class="ha-kicker">PATIENT BOOKINGS</span>
                <h2>Appointment Overview</h2>
                <p>Appointment statistics for your hospital.</p>
            </div>
        </div>

        <div class="ha-panel">

            <div class="ha-status-grid">

                <div class="ha-status-box">
                    <strong><?= $appointmentStats['Pending'] ?></strong>
                    <span>Pending</span>
                </div>

                <div class="ha-status-box">
                    <strong><?= $appointmentStats['Approved'] ?></strong>
                    <span>Approved</span>
                </div>

                <div class="ha-status-box">
                    <strong><?= $appointmentStats['Completed'] ?></strong>
                    <span>Completed</span>
                </div>

                <div class="ha-status-box">
                    <strong><?= $appointmentStats['Cancelled'] ?></strong>
                    <span>Cancelled</span>
                </div>

            </div>

            <div class="ha-panel-heading">
                <div>
                    <h3>Recent Appointments</h3>
                    <p>Latest patient bookings at your hospital</p>
                </div>
            </div>

            <?php if ($rows): ?>

                <div class="ha-table-wrap">

                    <table class="ha-table">

                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Child</th>
                                <th>Vaccine</th>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($rows as $row): ?>

                            <tr>
                                <td><?= e($row['patient']) ?></td>

                                <td>
                                    <?= e($row['child_name'] ?: '—') ?>
                                </td>

                                <td><?= e($row['vaccine']) ?></td>

                                <td>
                                    <?= e($row['doctor'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd M Y',
                                        strtotime($row['appt_date'])
                                    )) ?>
                                </td>

                                <td><?= badge($row['status']) ?></td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="ha-empty">
                    <i class="fa-solid fa-calendar-xmark"></i>
                    <strong>No appointments yet</strong>
                    <p>Bookings for this hospital will appear here.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- VACCINE INVENTORY -->
    <section class="ha-section" id="ha-inventory">

        <div class="ha-section-heading">
            <div>
                <span class="ha-kicker">INVENTORY MANAGEMENT</span>
                <h2>Vaccine Stock Overview</h2>
                <p>Current vaccine availability at your hospital.</p>
            </div>
        </div>

        <div class="ha-panel">

            <div class="ha-panel-heading">
                <div>
                    <h3>Available Vaccines</h3>
                    <p><?= $totalVaccines ?> vaccine types registered</p>
                </div>
                <i class="fa-solid fa-syringe"
                   style="color:#078b8a;font-size:22px"></i>
            </div>

            <?php if ($vaccines): ?>

                <?php foreach ($vaccines as $vaccine): ?>

                    <?php
                    $stock = (int)$vaccine['stock'];
                    ?>

                    <div class="ha-vaccine-item">

                        <div class="ha-item-left">

                            <span class="ha-item-icon">
                                <i class="fa-solid fa-syringe"></i>
                            </span>

                            <span class="ha-item-name">
                                <?= e($vaccine['name']) ?>
                            </span>

                        </div>

                        <span class="ha-stock-number <?= $stock <= 10 ? 'ha-stock-low' : '' ?>">
                            <?= number_format($stock) ?> Doses
                        </span>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="ha-empty">
                    <i class="fa-solid fa-box-open"></i>
                    <p>No vaccine stock records found.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- FOOTER -->
    <div class="ha-footer">
        <i class="fa-solid fa-shield-heart"></i>
        eVaccine · Hospital Administration Portal
        · Secure Hospital Management
    </div>

</div>

<?php page_close('hospital'); ?>
