<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/app.php';

$cfg = config();
$adminUser = (string)($cfg['admin_user'] ?? 'admin');
$adminPass = (string)($cfg['admin_password'] ?? 'PawPathAdmin!2026');

function admin_csrf(): string {
    return $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32));
}
function admin_verify_csrf(): void {
    if (!hash_equals($_SESSION['admin_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Invalid admin request token.');
    }
}
function admin_flash(string $msg, string $type = 'success'): void {
    $_SESSION['admin_flash'] = [$msg, $type];
}

// Handle Admin Logout
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_auth']);
    header('Location: admin.php');
    exit;
}

// Handle Admin Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    admin_verify_csrf();
    $u = trim((string)($_POST['username'] ?? ''));
    $p = (string)($_POST['password'] ?? '');
    if (hash_equals($adminUser, $u) && hash_equals($adminPass, $p)) {
        $_SESSION['admin_auth'] = $adminUser;
        session_regenerate_id(true);
        header('Location: admin.php');
        exit;
    }
    admin_flash('Invalid admin username or password.', 'error');
    header('Location: admin.php');
    exit;
}

$isAuthed = !empty($_SESSION['admin_auth']);
if (!$isAuthed) {
    $fl = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="assets/app.css?v=19">
  <title>Admin Login | PawPath</title>
</head>
<body class="login-body">
  <main class="role-card" style="max-width:440px">
    <p class="eyebrow">Restricted access</p>
    <h1>PawPath Admin</h1>
    <p class="muted">Sign in with your fixed administrator credentials.</p>
    <?php if ($fl): ?><div class="flash <?=e($fl[1])?>"><?=e($fl[0])?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
      <input type="hidden" name="admin_login" value="1">
      <label>Admin Username<input name="username" required autocomplete="username"></label>
      <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
      <button type="submit">Sign in to Admin</button>
    </form>
  </main>
</body>
</html>
<?php exit;
}

// Handle Admin POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();
    $action = trim((string)($_POST['action'] ?? ''));
    $returnUrl = trim((string)($_POST['return_url'] ?? 'admin.php'));
    try {
        if ($action === 'user_update') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
            $town = trim((string)($_POST['town'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $role = ($_POST['role'] ?? 'owner') === 'vet' ? 'vet' : 'owner';
            $vetStatus = $role === 'vet' ? 1 : 0;
            $limitRaw = trim((string)($_POST['daily_booking_limit'] ?? ''));
            $limit = ($role === 'vet' && $limitRaw !== '' && (int)$limitRaw > 0) ? (int)$limitRaw : null;
            if (!$uid || $name === '' || !$email) throw new RuntimeException('Name and valid email are required.');
            stmt(
                'UPDATE users SET name=?, email=?, town=?, phone=?, role=?, veterinarian_status=?, daily_booking_limit=? WHERE id=?',
                [$name, $email, $town ?: null, $phone ?: null, $role, $vetStatus, $limit, $uid]
            );
            admin_flash('User #' . $uid . ' updated.');
        } elseif ($action === 'user_delete') {
            $uid = (int)($_POST['user_id'] ?? 0);
            if (!$uid) throw new RuntimeException('Invalid user ID.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                stmt('DELETE FROM recovery_updates WHERE owner_id=?', [$uid]);
                stmt('DELETE FROM medical_records WHERE author_id=?', [$uid]);
                stmt('DELETE FROM vaccinations WHERE author_id=?', [$uid]);
                stmt('DELETE FROM reminders WHERE created_by=?', [$uid]);
                stmt('DELETE FROM treatment_plans WHERE vet_id=?', [$uid]);
                stmt('DELETE FROM pets WHERE owner_id=?', [$uid]);
                stmt('DELETE FROM users WHERE id=?', [$uid]);
                $pdo->commit();
            } catch (Throwable $txe) {
                $pdo->rollBack();
                throw $txe;
            }
            admin_flash('User #' . $uid . ' and their owned records were removed.');
            $returnUrl = 'admin.php';
        } elseif ($action === 'vet_app_decide') {
            $appId = (int)($_POST['app_id'] ?? 0);
            $decision = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
            $app = stmt('SELECT * FROM veterinarian_applications WHERE id=?', [$appId])->fetch();
            if (!$app) throw new RuntimeException('Application not found.');
            stmt('UPDATE veterinarian_applications SET status=? WHERE id=?', [$decision, $appId]);
            if ($decision === 'approved') {
                stmt("UPDATE users SET role='vet', veterinarian_status=1 WHERE id=?", [$app['user_id']]);
                stmt(
                    'INSERT INTO notifications(user_id,type,title,message,link,is_urgent) VALUES(?,?,?,?,?,1)',
                    [(int)$app['user_id'], 'admin_alert', 'Veterinarian account approved!', 'Your veterinarian verification was approved. Please sign out and sign back in to use the Vet Portal.', 'index.php', 1]
                );
            } else {
                stmt(
                    'INSERT INTO notifications(user_id,type,title,message,link,is_urgent) VALUES(?,?,?,?,?,1)',
                    [(int)$app['user_id'], 'admin_alert', 'Veterinarian application update', 'Your veterinarian application was not approved. Contact support@pawpath.local for details.', 'index.php?page=settings', 1]
                );
            }
            admin_flash('Application #' . $appId . ' marked as ' . $decision . '.');
        } elseif ($action === 'send_notification') {
            $target = trim((string)($_POST['target'] ?? 'all'));
            $targetUserId = (int)($_POST['target_user_id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $message = trim((string)($_POST['message'] ?? ''));
            $link = trim((string)($_POST['link'] ?? 'index.php'));
            $urgent = !empty($_POST['is_urgent']) ? 1 : 0;
            if ($title === '' || $message === '') throw new RuntimeException('Notification title and message are required.');
            if (!str_starts_with($link, 'index.php')) $link = 'index.php';

            $recipients = [];
            if ($target === 'single') {
                if (!$targetUserId || !stmt('SELECT id FROM users WHERE id=?', [$targetUserId])->fetch()) {
                    throw new RuntimeException('Target user ID not found.');
                }
                $recipients = [$targetUserId];
            } elseif ($target === 'vets') {
                $recipients = stmt("SELECT id FROM users WHERE role='vet' OR veterinarian_status=1")->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($target === 'owners') {
                $recipients = stmt("SELECT id FROM users WHERE role='owner' AND veterinarian_status=0")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $recipients = stmt('SELECT id FROM users')->fetchAll(PDO::FETCH_COLUMN);
            }
            $ins = db()->prepare('INSERT INTO notifications(user_id,type,title,message,link,is_urgent) VALUES(?,?,?,?,?,?)');
            foreach ($recipients as $rid) {
                $ins->execute([(int)$rid, $urgent ? 'admin_urgent' : 'admin_notice', $title, $message, $link, $urgent]);
            }
            admin_flash('Notification sent to ' . count($recipients) . ' user(s)' . ($urgent ? ' (Urgent Red Alert + Browser Push).' : '.'));
        } elseif ($action === 'clinic_save') {
            $cid = (int)($_POST['clinic_id'] ?? 0);
            $vetIdRaw = trim((string)($_POST['vet_id'] ?? ''));
            $vetId = $vetIdRaw !== '' ? (int)$vetIdRaw : null;
            if ($vetId !== null) {
                $vetRow = stmt("SELECT id FROM users WHERE id=? AND (role='vet' OR veterinarian_status=1)", [$vetId])->fetch();
                if (!$vetRow) throw new RuntimeException('Doctor ID #' . $vetId . ' was not found or is not a veterinarian account.');
            }
            $code = strtoupper(trim((string)($_POST['clinic_code'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            $doctor = trim((string)($_POST['doctor_name'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            $district = trim((string)($_POST['district'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            if ($name === '' || $city === '' || $district === '' || $address === '' || $phone === '') {
                throw new RuntimeException('Complete all required clinic fields.');
            }
            if ($cid) {
                stmt(
                    'UPDATE clinics SET vet_id=?, clinic_code=?, name=?, doctor_name=?, city=?, district=?, address=?, phone=? WHERE id=?',
                    [$vetId, $code ?: null, $name, $doctor ?: null, $city, $district, $address, $phone, $cid]
                );
                admin_flash('Clinic #' . $cid . ' updated.');
            } else {
                if ($code === '') {
                    $next = (int)stmt('SELECT COALESCE(MAX(id),0)+1 FROM clinics')->fetchColumn();
                    $code = 'CLN-' . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
                }
                stmt(
                    'INSERT INTO clinics(vet_id,clinic_code,name,doctor_name,city,district,address,phone) VALUES(?,?,?,?,?,?,?,?)',
                    [$vetId, $code, $name, $doctor ?: null, $city, $district, $address, $phone]
                );
                admin_flash('Clinic added (' . $code . ').');
            }
        } elseif ($action === 'clinic_delete') {
            $cid = (int)($_POST['clinic_id'] ?? 0);
            stmt('DELETE FROM clinics WHERE id=?', [$cid]);
            admin_flash('Clinic #' . $cid . ' removed.');
        } elseif ($action === 'clinic_request_decide') {
            $reqId = (int)($_POST['request_id'] ?? 0);
            $decision = ($_POST['decision'] ?? '') === 'approve' ? 'Approved' : 'Rejected';
            $note = trim((string)($_POST['admin_note'] ?? ''));
            $req = stmt('SELECT r.*, c.name clinic_name, c.clinic_code FROM clinic_requests r JOIN clinics c ON c.id=r.clinic_id WHERE r.id=?', [$reqId])->fetch();
            if (!$req) throw new RuntimeException('Clinic request not found.');
            if ($decision === 'Approved') {
                stmt(
                    'INSERT INTO notifications(user_id,type,title,message,link,is_urgent) VALUES(?,?,?,?,?,1)',
                    [(int)$req['vet_id'], 'admin_alert', 'Clinic removal approved', 'Your clinic '.$req['clinic_name'].' ('.$req['clinic_code'].') was removed as requested.', 'index.php?page=clinics', 1]
                );
                stmt('DELETE FROM clinics WHERE id=?', [$req['clinic_id']]);
                admin_flash('Clinic removal approved and clinic deleted.');
            } else {
                stmt('UPDATE clinic_requests SET status="Rejected", admin_note=? WHERE id=?', [$note ?: null, $reqId]);
                stmt(
                    'INSERT INTO notifications(user_id,type,title,message,link,is_urgent) VALUES(?,?,?,?,?,1)',
                    [(int)$req['vet_id'], 'admin_alert', 'Clinic removal rejected', 'Your request to remove '.$req['clinic_name'].' was rejected.'.($note ? ' Note: '.$note : ''), 'index.php?page=clinics', 1]
                );
                admin_flash('Clinic removal request rejected.');
            }
        }
    } catch (Throwable $e) {
        admin_flash($e->getMessage(), 'error');
    }
    header('Location: ' . $returnUrl);
    exit;
}

$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// Overview Stats
$stats = [
    'total_users' => (int)stmt('SELECT COUNT(*) FROM users')->fetchColumn(),
    'vets' => (int)stmt("SELECT COUNT(*) FROM users WHERE role='vet' OR veterinarian_status=1")->fetchColumn(),
    'owners' => (int)stmt("SELECT COUNT(*) FROM users WHERE role='owner' AND veterinarian_status=0")->fetchColumn(),
    'pets' => (int)stmt('SELECT COUNT(*) FROM pets')->fetchColumn(),
    'pending_requests' => 0,
    'total_requests' => 0,
    'clinics' => (int)stmt('SELECT COUNT(*) FROM clinics')->fetchColumn(),
    'bookings' => (int)stmt('SELECT COUNT(*) FROM clinic_bookings')->fetchColumn(),
];
try {
    $stats['pending_requests'] = (int)stmt("SELECT COUNT(*) FROM veterinarian_applications WHERE status='pending'")->fetchColumn();
    $stats['total_requests'] = (int)stmt('SELECT COUNT(*) FROM veterinarian_applications')->fetchColumn();
} catch (Throwable $e) {}

$allVets = stmt("SELECT id, name, email FROM users WHERE role='vet' OR veterinarian_status=1 ORDER BY name")->fetchAll();
$selectedUserId = (int)($_GET['user_id'] ?? 0);
$detailUser = $selectedUserId ? stmt('SELECT * FROM users WHERE id=?', [$selectedUserId])->fetch() : null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="assets/app.css?v=19">
  <title>Admin Portal | PawPath</title>
  <style>
    .admin-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin:20px 0 28px}
    .stat-box{background:#fff;border:1px solid #dce5df;border-radius:14px;padding:18px;box-shadow:0 5px 18px #18342d08}
    .stat-box strong{display:block;font:700 32px/1.1 Fraunces,serif;color:#296a57}
    .stat-box span{font-size:12px;color:#688078;font-weight:600;text-transform:uppercase;letter-spacing:.6px}
    .admin-section{margin-top:32px}
    .admin-grid{display:grid;grid-template-columns:1.2fr .8fr;gap:22px;align-items:start}
    .admin-table{width:100%;border-collapse:collapse;font-size:13px;background:#fff}
    .admin-table th,.admin-table td{padding:10px 10px;border-bottom:1px solid #dce5df;text-align:left;vertical-align:top}
    .admin-table th{background:#f7faf8;font-size:11px;text-transform:uppercase;letter-spacing:.5px;color:#516860}
    .admin-link{color:#296a57;font-weight:700;text-decoration:none}
    .admin-link:hover{text-decoration:underline}
    .pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;text-transform:uppercase}
    .pill-vet{background:#e4f0e9;color:#296a57}
    .pill-owner{background:#eef2f7;color:#355070}
    .pill-pending{background:#fff3e0;color:#c87920}
    .pill-approved{background:#e4f0e9;color:#296a57}
    .pill-rejected,.pill-cancelled{background:#fff0f0;color:#a6443e}
    .urgent-check{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;color:#b3261e;margin:10px 0 14px}
    .urgent-check input{width:auto;margin:0}
    .inline-row-form{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
    @media(max-width:860px){.admin-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
<header>
  <a class="brand" href="admin.php">Paw<span>Path</span> <small style="display:inline;font-size:12px;color:#688078">Admin</small></a>
  <nav>
    <a href="admin.php">Overview</a>
    <a href="admin.php#users">Users</a>
    <a href="admin.php#clinics">Clinics</a>
    <a href="admin.php#notify">Send Alert</a>
    <a href="admin.php?logout=1" style="color:#a6443e">Log out</a>
  </nav>
</header>
<main>
  <?php if ($flash): ?><div class="flash <?=e($flash[1])?>"><?=e($flash[0])?></div><?php endif; ?>

  <?php if ($detailUser):
    $isVet = ($detailUser['role'] === 'vet' || (int)$detailUser['veterinarian_status'] === 1);
    $uid = (int)$detailUser['id'];
    $notifFormReturn = 'admin.php?user_id=' . $uid;
  ?>
  <p><a class="admin-link" href="admin.php">← Back to Admin Overview</a></p>
  <section class="hero compact">
    <div>
      <p class="eyebrow">User #<?=$uid?> · <?= $isVet ? 'Veterinarian account' : 'Normal owner account' ?></p>
      <h1><?=e($detailUser['name'])?></h1>
      <p><?=e($detailUser['email'])?><?= !empty($detailUser['phone']) ? ' · ' . e($detailUser['phone']) : '' ?><?= !empty($detailUser['town']) ? ' · ' . e($detailUser['town']) : '' ?></p>
    </div>
    <div class="hero-stat">
      <strong>#<?=$uid?></strong>
      <span><?= $isVet ? 'Doctor' : 'Owner' ?></span>
    </div>
  </section>

  <?php if ($isVet):
    $sharedPets = stmt('SELECT p.*, u.name owner_name, u.id owner_id FROM pets p JOIN pet_access a ON a.pet_id=p.id JOIN users u ON u.id=p.owner_id WHERE a.vet_id=? ORDER BY p.name', [$uid])->fetchAll();
    $vetClinics = stmt('SELECT * FROM clinics WHERE vet_id=? ORDER BY id DESC', [$uid])->fetchAll();
    $vetBookings = stmt('SELECT b.*, c.name clinic_name, c.clinic_code, u.name customer_name, u.email customer_email, u.phone customer_phone, p.name pet_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id JOIN users u ON u.id=b.user_id LEFT JOIN pets p ON p.id=b.pet_id WHERE c.vet_id=? ORDER BY b.preferred_date DESC, b.id DESC', [$uid])->fetchAll();
    $vetPending = array_filter($vetBookings, fn($b) => $b['status'] === 'Pending');
    $vetApproved = array_filter($vetBookings, fn($b) => $b['status'] === 'Approved');
    $vetReports = (int)stmt('SELECT COUNT(*) FROM medical_records WHERE author_id=?', [$uid])->fetchColumn();
  ?>
  <section class="admin-stats">
    <div class="stat-box"><strong><?=count($sharedPets)?></strong><span>Patients in care</span></div>
    <div class="stat-box"><strong><?=count($vetClinics)?></strong><span>Clinics owned</span></div>
    <div class="stat-box"><strong><?=count($vetBookings)?></strong><span>Total bookings</span></div>
    <div class="stat-box"><strong><?=count($vetPending)?></strong><span>Pending bookings</span></div>
    <div class="stat-box"><strong><?=count($vetApproved)?></strong><span>Approved bookings</span></div>
    <div class="stat-box"><strong><?=$vetReports?></strong><span>Reports authored</span></div>
    <div class="stat-box"><strong><?= !empty($detailUser['daily_booking_limit']) ? (int)$detailUser['daily_booking_limit'] : '∞' ?></strong><span>Daily booking limit</span></div>
  </section>

  <section class="admin-grid">
    <div class="card">
      <h2>Bookings &amp; Pending Orders (<?=count($vetBookings)?>)</h2>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>Date &amp; Time</th><th>Customer</th><th>Clinic</th><th>Pet / Reason</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($vetBookings as $b): ?>
            <tr>
              <td><strong><?=date_label($b['preferred_date'])?></strong><small><?=e($b['preferred_time'])?></small></td>
              <td><a class="admin-link" href="admin.php?user_id=<?=$b['user_id']?>"><?=e($b['customer_name'])?></a><small><?=e($b['customer_email'])?></small></td>
              <td><?=e($b['clinic_name'])?><small><?=e($b['clinic_code'] ?? '')?></small></td>
              <td><?=e($b['pet_name'] ?: '—')?><small><?=e($b['reason'])?></small></td>
              <td><span class="pill pill-<?=strtolower($b['status'])?>"><?=e($b['status'])?></span></td>
            </tr>
            <?php endforeach; if (!$vetBookings): ?><tr><td colspan="5" class="muted">No bookings yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>

      <h2 style="margin-top:24px">Owned Clinics (<?=count($vetClinics)?>)</h2>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>ID</th><th>Clinic</th><th>Location</th><th>Phone</th></tr></thead>
          <tbody>
            <?php foreach ($vetClinics as $vc): ?>
            <tr><td><strong><?=e($vc['clinic_code'])?></strong></td><td><?=e($vc['name'])?></td><td><?=e($vc['city'])?>, <?=e($vc['district'])?></td><td><?=e($vc['phone'])?></td></tr>
            <?php endforeach; if (!$vetClinics): ?><tr><td colspan="4" class="muted">No clinics assigned.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="settings-side">
      <form method="post" class="form-card">
        <h2>Edit Doctor &amp; Daily Limit</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="user_update">
        <input type="hidden" name="user_id" value="<?=$uid?>">
        <input type="hidden" name="return_url" value="<?=e($notifFormReturn)?>">
        <label>Name<input name="name" value="<?=e($detailUser['name'])?>" required></label>
        <label>Email<input name="email" type="email" value="<?=e($detailUser['email'])?>" required></label>
        <label>Town<input name="town" value="<?=e($detailUser['town'] ?? '')?>"></label>
        <label>Phone<input name="phone" value="<?=e($detailUser['phone'] ?? '')?>"></label>
        <label>Role<select name="role"><option value="vet" selected>Veterinarian</option><option value="owner">Normal Owner</option></select></label>
        <label>Max bookings per day (leave blank for unlimited)<input name="daily_booking_limit" type="number" min="1" value="<?=e((string)($detailUser['daily_booking_limit'] ?? ''))?>" placeholder="Unlimited"></label>
        <button>Save changes</button>
      </form>

      <form method="post" class="form-card">
        <h2>Send Notification to Doctor</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="send_notification">
        <input type="hidden" name="target" value="single">
        <input type="hidden" name="target_user_id" value="<?=$uid?>">
        <input type="hidden" name="return_url" value="<?=e($notifFormReturn)?>">
        <label>Title<input name="title" required placeholder="Notice from PawPath Admin"></label>
        <label>Message<textarea name="message" required></textarea></label>
        <label>Link<input name="link" value="index.php?page=bookings"></label>
        <label class="urgent-check"><input type="checkbox" name="is_urgent" value="1" checked> Urgent Red Alert + Browser Push</label>
        <button>Send notification</button>
      </form>

      <form method="post" class="form-card danger-zone" onsubmit="return confirm('Permanently remove this doctor account?')">
        <h2>Remove Account</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="user_delete">
        <input type="hidden" name="user_id" value="<?=$uid?>">
        <button class="danger">Remove user #<?=$uid?></button>
      </form>
    </div>
  </section>

  <?php else:
    $userPets = stmt('SELECT * FROM pets WHERE owner_id=? ORDER BY id DESC', [$uid])->fetchAll();
    $userBookings = stmt('SELECT b.*, c.name clinic_name, c.clinic_code, c.doctor_name, c.vet_id, p.name pet_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id LEFT JOIN pets p ON p.id=b.pet_id WHERE b.user_id=? ORDER BY b.preferred_date DESC, b.id DESC', [$uid])->fetchAll();
    $cntApproved = count(array_filter($userBookings, fn($b) => $b['status'] === 'Approved'));
    $cntPending = count(array_filter($userBookings, fn($b) => $b['status'] === 'Pending'));
    $cntRejected = count(array_filter($userBookings, fn($b) => $b['status'] === 'Rejected'));
    $cntReports = (int)stmt('SELECT COUNT(*) FROM medical_records mr JOIN pets p ON p.id=mr.pet_id WHERE p.owner_id=?', [$uid])->fetchColumn();
  ?>
  <section class="admin-stats">
    <div class="stat-box"><strong><?=count($userPets)?></strong><span>Pet profiles</span></div>
    <div class="stat-box"><strong><?=$cntReports?></strong><span>Medical reports</span></div>
    <div class="stat-box"><strong><?=$cntApproved?></strong><span>Approved bookings</span></div>
    <div class="stat-box"><strong><?=$cntPending?></strong><span>Pending bookings</span></div>
    <div class="stat-box"><strong><?=$cntRejected?></strong><span>Rejected bookings</span></div>
  </section>

  <section class="admin-grid">
    <div class="card">
      <h2>Bookings &amp; Orders (<?=count($userBookings)?>)</h2>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>Date &amp; Time</th><th>Clinic &amp; Doctor</th><th>Pet / Reason</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($userBookings as $b): ?>
            <tr>
              <td><strong><?=date_label($b['preferred_date'])?></strong><small><?=e($b['preferred_time'])?></small></td>
              <td>
                <?=e($b['clinic_name'])?>
                <?php if (!empty($b['vet_id'])): ?>
                  <small>Doctor: <a class="admin-link" href="admin.php?user_id=<?=$b['vet_id']?>"><?=e($b['doctor_name'] ?: ('Vet #' . $b['vet_id']))?></a></small>
                <?php elseif (!empty($b['doctor_name'])): ?>
                  <small><?=e($b['doctor_name'])?></small>
                <?php endif; ?>
              </td>
              <td><?=e($b['pet_name'] ?: '—')?><small><?=e($b['reason'])?></small></td>
              <td><span class="pill pill-<?=strtolower($b['status'])?>"><?=e($b['status'])?></span></td>
            </tr>
            <?php endforeach; if (!$userBookings): ?><tr><td colspan="4" class="muted">No bookings placed yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>

      <h2 style="margin-top:24px">Pets (<?=count($userPets)?>)</h2>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>Name</th><th>Species &amp; Breed</th><th>Share Code</th></tr></thead>
          <tbody>
            <?php foreach ($userPets as $up): ?>
            <tr><td><strong><?=e($up['name'])?></strong></td><td><?=e($up['species'])?><?= $up['breed'] ? ' · ' . e($up['breed']) : '' ?></td><td><code><?=e($up['share_code'] ?: '—')?></code></td></tr>
            <?php endforeach; if (!$userPets): ?><tr><td colspan="3" class="muted">No pets added yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="settings-side">
      <form method="post" class="form-card">
        <h2>Edit User Details</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="user_update">
        <input type="hidden" name="user_id" value="<?=$uid?>">
        <input type="hidden" name="return_url" value="<?=e($notifFormReturn)?>">
        <label>Name<input name="name" value="<?=e($detailUser['name'])?>" required></label>
        <label>Email<input name="email" type="email" value="<?=e($detailUser['email'])?>" required></label>
        <label>Town<input name="town" value="<?=e($detailUser['town'] ?? '')?>"></label>
        <label>Phone<input name="phone" value="<?=e($detailUser['phone'] ?? '')?>"></label>
        <label>Role<select name="role"><option value="owner" selected>Normal Owner</option><option value="vet">Veterinarian</option></select></label>
        <button>Save changes</button>
      </form>

      <form method="post" class="form-card">
        <h2>Send Notification to User</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="send_notification">
        <input type="hidden" name="target" value="single">
        <input type="hidden" name="target_user_id" value="<?=$uid?>">
        <input type="hidden" name="return_url" value="<?=e($notifFormReturn)?>">
        <label>Title<input name="title" required placeholder="Important update from PawPath"></label>
        <label>Message<textarea name="message" required></textarea></label>
        <label>Link<input name="link" value="index.php?page=bookings"></label>
        <label class="urgent-check"><input type="checkbox" name="is_urgent" value="1" checked> Urgent Red Alert + Browser Push</label>
        <button>Send notification</button>
      </form>

      <form method="post" class="form-card danger-zone" onsubmit="return confirm('Permanently remove this user and all their pets?')">
        <h2>Remove Account</h2>
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="user_delete">
        <input type="hidden" name="user_id" value="<?=$uid?>">
        <button class="danger">Remove user #<?=$uid?></button>
      </form>
    </div>
  </section>
  <?php endif; ?>

  <?php else:
    $q = trim((string)($_GET['q'] ?? ''));
    $roleFilter = trim((string)($_GET['role'] ?? 'all'));
    $sql = "SELECT u.*, (SELECT COUNT(*) FROM pets p WHERE p.owner_id=u.id) pet_count, (SELECT COUNT(*) FROM clinic_bookings b WHERE b.user_id=u.id) booking_count FROM users u WHERE 1=1";
    $params = [];
    if ($q !== '') {
        $sql .= " AND (CAST(u.id AS CHAR)=? OR u.name LIKE ? OR u.email LIKE ?)";
        $params[] = $q;
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    if ($roleFilter === 'vet') {
        $sql .= " AND (u.role='vet' OR u.veterinarian_status=1)";
    } elseif ($roleFilter === 'owner') {
        $sql .= " AND (u.role='owner' AND u.veterinarian_status=0)";
    }
    $sql .= " ORDER BY u.id DESC";
    $usersList = stmt($sql, $params)->fetchAll();

    $vetApps = [];
    try {
        $vetApps = stmt("SELECT a.*, u.email account_email FROM veterinarian_applications a JOIN users u ON u.id=a.user_id ORDER BY FIELD(a.status,'pending','approved','rejected'), a.id DESC")->fetchAll();
    } catch (Throwable $e) {}

    $clinicReqs = [];
    try {
        $clinicReqs = stmt("SELECT r.*, c.name clinic_name, c.clinic_code, c.district, u.name vet_name, u.email vet_email FROM clinic_requests r JOIN clinics c ON c.id=r.clinic_id JOIN users u ON u.id=r.vet_id ORDER BY FIELD(r.status,'Pending','Approved','Rejected'), r.id DESC")->fetchAll();
    } catch (Throwable $e) {}
    $pendingClinicReqCount = count(array_filter($clinicReqs, fn($cr) => $cr['status'] === 'Pending'));

    $clinicsList = stmt('SELECT c.*, u.name vet_account_name FROM clinics c LEFT JOIN users u ON u.id=c.vet_id ORDER BY c.id ASC')->fetchAll();
  ?>
  <section class="hero compact">
    <div>
      <p class="eyebrow">Standalone Administration</p>
      <h1>PawPath Control Center</h1>
      <p>Manage users, veterinarian approvals, clinics, daily booking limits, and urgent broadcast alerts.</p>
    </div>
  </section>

  <section class="admin-stats">
    <div class="stat-box"><strong><?=$stats['total_users']?></strong><span>All Users</span></div>
    <div class="stat-box"><strong><?=$stats['pets']?></strong><span>Pet Profiles</span></div>
    <div class="stat-box"><strong><?=$stats['pending_requests']?> / <?=$stats['total_requests']?></strong><span>Vet Requests</span></div>
    <div class="stat-box"><strong><?=$stats['vets']?></strong><span>Veterinarians</span></div>
    <div class="stat-box"><strong><?=$stats['owners']?></strong><span>Normal Users</span></div>
    <div class="stat-box"><strong><?=$stats['clinics']?></strong><span>Clinics</span></div>
    <div class="stat-box"><strong><?=$pendingClinicReqCount?></strong><span>Clinic Removal Reqs</span></div>
    <div class="stat-box"><strong><?=$stats['bookings']?></strong><span>Total Bookings</span></div>
  </section>

  <section id="notify" class="admin-section card">
    <p class="eyebrow">Broadcast &amp; Targeted Alerts</p>
    <h2>Send Special Notification (Website Alert + Browser Push)</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
      <input type="hidden" name="action" value="send_notification">
      <div class="grid-2">
        <label>Target Audience
          <select name="target">
            <option value="all">All Users (<?=$stats['total_users']?>)</option>
            <option value="owners">Normal Users Only (<?=$stats['owners']?>)</option>
            <option value="vets">Veterinarians Only (<?=$stats['vets']?>)</option>
            <option value="single">Specific User ID</option>
          </select>
        </label>
        <label>Specific User ID (only if selected above)<input name="target_user_id" type="number" min="1" placeholder="e.g. 12"></label>
      </div>
      <div class="grid-2">
        <label>Alert Title<input name="title" required placeholder="e.g. Urgent Clinic Schedule Notice"></label>
        <label>Redirect Link<input name="link" value="index.php?page=bookings"></label>
      </div>
      <label>Message<textarea name="message" required placeholder="Write the notification message..."></textarea></label>
      <label class="urgent-check"><input type="checkbox" name="is_urgent" value="1" checked> Mark as Special Red Alert (shows in red text + triggers browser/phone push notification)</label>
      <button>Send Notification</button>
    </form>
  </section>

  <?php if ($clinicReqs): ?>
  <section class="admin-section card">
    <p class="eyebrow">Clinic Changes</p>
    <h2>Clinic Removal Requests (<?=count($clinicReqs)?>)</h2>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Doctor</th><th>Clinic</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <?php foreach ($clinicReqs as $cr): ?>
          <tr>
            <td><a class="admin-link" href="admin.php?user_id=<?=$cr['vet_id']?>"><?=e($cr['vet_name'])?></a><small><?=e($cr['vet_email'])?></small></td>
            <td><strong><?=e($cr['clinic_name'])?></strong><small><?=e($cr['clinic_code'])?> · <?=e($cr['district'])?></small></td>
            <td><?=e($cr['reason'] ?: '—')?><?php if (!empty($cr['admin_note'])): ?><small>Admin note: <?=e($cr['admin_note'])?></small><?php endif; ?></td>
            <td><span class="pill pill-<?=strtolower($cr['status'])?>"><?=e($cr['status'])?></span></td>
            <td>
              <?php if ($cr['status'] === 'Pending'): ?>
              <div class="inline-row-form">
                <form method="post" onsubmit="return confirm('Approve removal and delete this clinic?')"><input type="hidden" name="csrf" value="<?=e(admin_csrf())?>"><input type="hidden" name="action" value="clinic_request_decide"><input type="hidden" name="request_id" value="<?=$cr['id']?>"><input type="hidden" name="decision" value="approve"><button class="small">Approve &amp; Delete</button></form>
                <form method="post" class="inline-row-form"><input type="hidden" name="csrf" value="<?=e(admin_csrf())?>"><input type="hidden" name="action" value="clinic_request_decide"><input type="hidden" name="request_id" value="<?=$cr['id']?>"><input type="hidden" name="decision" value="reject"><input name="admin_note" placeholder="Reject note (optional)" style="width:140px;margin:0"><button class="danger small">Reject</button></form>
              </div>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($vetApps): ?>
  <section class="admin-section card">
    <p class="eyebrow">Verification Queue</p>
    <h2>Veterinarian Applications (<?=count($vetApps)?>)</h2>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Applicant</th><th>License / Gov ID</th><th>Clinic</th><th>Document</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <?php foreach ($vetApps as $va): ?>
          <tr>
            <td><a class="admin-link" href="admin.php?user_id=<?=$va['user_id']?>"><?=e($va['first_name'] . ' ' . $va['last_name'])?></a><small><?=e($va['professional_email'])?></small></td>
            <td><?=e($va['license_number'])?><small>ID: <?=e($va['government_id_number'] ?? '—')?></small></td>
            <td><?=e($va['clinic_name'])?><small><?=e($va['clinic_address'])?></small></td>
            <td><?php if (!empty($va['verification_document'])): ?><a class="admin-link" href="<?=e($va['verification_document'])?>" target="_blank">View Doc</a><?php else: ?>—<?php endif; ?></td>
            <td><span class="pill pill-<?=strtolower($va['status'])?>"><?=e($va['status'])?></span></td>
            <td>
              <?php if ($va['status'] === 'pending'): ?>
              <div class="inline-row-form">
                <form method="post"><input type="hidden" name="csrf" value="<?=e(admin_csrf())?>"><input type="hidden" name="action" value="vet_app_decide"><input type="hidden" name="app_id" value="<?=$va['id']?>"><input type="hidden" name="decision" value="approve"><button class="small">Approve</button></form>
                <form method="post"><input type="hidden" name="csrf" value="<?=e(admin_csrf())?>"><input type="hidden" name="action" value="vet_app_decide"><input type="hidden" name="app_id" value="<?=$va['id']?>"><input type="hidden" name="decision" value="reject"><button class="danger small">Reject</button></form>
              </div>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <section id="users" class="admin-section card">
    <div class="section-title">
      <div><p class="eyebrow">Directory</p><h2>All Users (<?=count($usersList)?>)</h2></div>
    </div>
    <form class="search" method="get" style="margin-bottom:16px">
      <input name="q" value="<?=e($q)?>" placeholder="Search by User ID, name, or email...">
      <select name="role" style="width:auto;margin:0">
        <option value="all" <?=$roleFilter==='all'?'selected':''?>>All roles</option>
        <option value="vet" <?=$roleFilter==='vet'?'selected':''?>>Veterinarians</option>
        <option value="owner" <?=$roleFilter==='owner'?'selected':''?>>Normal Users</option>
      </select>
      <button>Search</button>
    </form>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Pets</th><th>Bookings</th><th>Daily Limit</th><th>Details</th></tr></thead>
        <tbody>
          <?php foreach ($usersList as $u): $uVet = ($u['role']==='vet' || (int)$u['veterinarian_status']===1); ?>
          <tr>
            <td><strong>#<?=$u['id']?></strong></td>
            <td><a class="admin-link" href="admin.php?user_id=<?=$u['id']?>"><?=e($u['name'])?></a></td>
            <td><?=e($u['email'])?></td>
            <td><span class="pill <?=$uVet?'pill-vet':'pill-owner'?>"><?=$uVet?'Veterinarian':'Normal User'?></span></td>
            <td><?=(int)$u['pet_count']?></td>
            <td><?=(int)$u['booking_count']?></td>
            <td><?= $uVet ? (!empty($u['daily_booking_limit']) ? (int)$u['daily_booking_limit'].'/day' : '∞') : '—' ?></td>
            <td><a class="admin-link" href="admin.php?user_id=<?=$u['id']?>">Open →</a></td>
          </tr>
          <?php endforeach; if (!$usersList): ?><tr><td colspan="8" class="muted">No users matched your search.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section id="clinics" class="admin-section card">
    <p class="eyebrow">Directory Management</p>
    <h2>All Listed Clinics (<?=count($clinicsList)?>)</h2>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Code</th><th>Clinic &amp; Address</th><th>Doctor &amp; Linked Account</th><th>District</th><th>Phone</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($clinicsList as $cl): ?>
          <tr>
            <td><strong><?=e($cl['clinic_code'] ?: ('#'.$cl['id']))?></strong></td>
            <td><?=e($cl['name'])?><small><?=e($cl['address'])?></small></td>
            <td>
              <?=e($cl['doctor_name'] ?: '—')?>
              <?php if (!empty($cl['vet_id'])): ?>
                <small>Account: <a class="admin-link" href="admin.php?user_id=<?=$cl['vet_id']?>"><?=e($cl['vet_account_name'] ?: ('Vet #'.$cl['vet_id']))?></a></small>
              <?php endif; ?>
            </td>
            <td><?=e($cl['city'])?>, <?=e($cl['district'])?></td>
            <td><?=e($cl['phone'])?></td>
            <td>
              <div class="inline-row-form">
                <details class="inline-action">
                  <summary class="outline-btn">Edit</summary>
                  <form method="post" class="inline-action-form" style="min-width:300px">
                    <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
                    <input type="hidden" name="action" value="clinic_save">
                    <input type="hidden" name="clinic_id" value="<?=$cl['id']?>">
                    <input type="hidden" name="return_url" value="admin.php#clinics">
                    <label>Code<input name="clinic_code" value="<?=e($cl['clinic_code'] ?? '')?>"></label>
                    <label>Name<input name="name" value="<?=e($cl['name'])?>" required></label>
                    <label>Doctor Name<input name="doctor_name" value="<?=e($cl['doctor_name'] ?? '')?>"></label>
                    <label>Linked Doctor ID (optional)<input name="vet_id" type="number" min="1" value="<?=e((string)($cl['vet_id'] ?? ''))?>" placeholder="Enter Doctor User ID (e.g. 43)"></label>
                    <div class="grid-2">
                      <label>City<input name="city" value="<?=e($cl['city'])?>" required></label>
                      <label>District<input name="district" value="<?=e($cl['district'])?>" required></label>
                    </div>
                    <label>Address<input name="address" value="<?=e($cl['address'])?>" required></label>
                    <label>Phone<input name="phone" value="<?=e($cl['phone'])?>" required></label>
                    <button class="small">Save Clinic</button>
                  </form>
                </details>
                <form method="post" onsubmit="return confirm('Remove this clinic?')"><input type="hidden" name="csrf" value="<?=e(admin_csrf())?>"><input type="hidden" name="action" value="clinic_delete"><input type="hidden" name="clinic_id" value="<?=$cl['id']?>"><input type="hidden" name="return_url" value="admin.php#clinics"><button class="danger small">Remove</button></form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <details class="form-card add-clinic-card">
      <summary>+ Add New Clinic</summary>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=e(admin_csrf())?>">
        <input type="hidden" name="action" value="clinic_save">
        <input type="hidden" name="return_url" value="admin.php#clinics">
        <div class="grid-2">
          <label>Clinic Code (optional, auto-generated if empty)<input name="clinic_code" placeholder="CLN-014"></label>
          <label>Clinic Name<input name="name" required></label>
          <label>Doctor Name<input name="doctor_name"></label>
          <label>Linked Doctor ID (optional)<input name="vet_id" type="number" min="1" placeholder="Enter Doctor User ID (e.g. 43)"></label>
          <label>City<input name="city" required></label>
          <label>District<input name="district" required></label>
          <label>Address<input name="address" required></label>
          <label>Phone<input name="phone" required></label>
        </div>
        <button>Add Clinic</button>
      </form>
    </details>
  </section>
  <?php endif; ?>
</main>
</body>
</html>
