<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Colombo');

const ROLES = ['owner', 'vet'];

function config(): array {
    static $config;
    if (!$config) {
        $file = __DIR__ . '/config.php';
        if (!file_exists($file)) { $file = __DIR__ . '/config.example.php'; }
        $config = require $file;
    }
    return $config;
}

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $c = config();
        $pdo = new PDO($c['db_dsn'], $c['db_user'], $c['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function stmt(string $sql, array $values = []): PDOStatement { $s = db()->prepare($sql); $s->execute($values); return $s; }
function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function h(string $key, string $fallback = ''): string { return trim((string)($_POST[$key] ?? $fallback)); }
function me(): ?array { return $_SESSION['user'] ?? null; }
function logged_in(): array { if (!me()) { header('Location: login.php'); exit; } return me(); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function verify_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid request token. Please return and try again.'); } }
function flash(string $message, string $type='success'): void { $_SESSION['flash'] = [$message, $type]; }
function take_flash(): ?array { $v=$_SESSION['flash']??null; unset($_SESSION['flash']); return $v; }
function redirect(string $to='index.php'): never { header('Location: ' . $to); exit; }
function date_label(?string $date): string { return $date ? date('d M Y', strtotime($date)) : 'Not set'; }

function pet_for_user(int $petId, array $user): ?array {
    $sql = 'SELECT p.*, u.name owner_name FROM pets p JOIN users u ON u.id=p.owner_id WHERE p.id=? AND ' .
        ($user['role']==='owner' ? 'p.owner_id=?' : 'EXISTS(SELECT 1 FROM pet_access a WHERE a.pet_id=p.id AND a.vet_id=?)');
    return stmt($sql, [$petId, $user['id']])->fetch() ?: null;
}
function owner_pets(int $ownerId): array { return stmt('SELECT * FROM pets WHERE owner_id=? ORDER BY created_at DESC, id DESC', [$ownerId])->fetchAll(); }
function accessible_pets(array $user): array {
    if ($user['role']==='owner') return owner_pets((int)$user['id']);
    return stmt('SELECT p.*, u.name owner_name FROM pets p JOIN pet_access a ON a.pet_id=p.id JOIN users u ON u.id=p.owner_id WHERE a.vet_id=? ORDER BY a.granted_at DESC, p.id DESC', [$user['id']])->fetchAll();
}
function upload(string $field, array $allowed): ?string {
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f=$_FILES[$field]; $c=config();
    if ($f['error']!==UPLOAD_ERR_OK || $f['size']>$c['max_upload_bytes']) throw new RuntimeException('Upload failed or exceeds 5 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('This file type is not allowed.');
    if (!is_dir($c['uploads_path'])) mkdir($c['uploads_path'], 0755, true);
    $name=bin2hex(random_bytes(16)).'.'.$allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $c['uploads_path'].'/'.$name)) throw new RuntimeException('Could not save uploaded file.');
    return 'uploads/'.$name;
}
function notify(int $userId, string $type, string $title, string $message, string $link='index.php?page=bookings', ?string $dedupKey=null): void {
    if ($userId <= 0) return;
    try {
        stmt('INSERT IGNORE INTO notifications(user_id,type,title,message,link,dedup_key) VALUES(?,?,?,?,?,?)', [$userId,$type,$title,$message,$link,$dedupKey]);
    } catch (Throwable $e) {}
}
function sync_due_reminder_notifications(array $user): void {
    // Only owners receive reminder-day notifications (doctors never receive appointment-time spam).
    if (($user['role'] ?? '') !== 'owner') return;
    try {
        $today = date('Y-m-d');
        $due = stmt('SELECT r.id,r.title,r.kind,r.due_on,p.name pet_name FROM reminders r JOIN pets p ON p.id=r.pet_id WHERE p.owner_id=? AND r.is_complete=0 AND r.due_on<=?', [$user['id'],$today])->fetchAll();
        foreach ($due as $r) {
            $status = $r['due_on'] < $today ? 'Overdue' : 'Due today';
            notify(
                (int)$user['id'],
                'reminder_due',
                $status . ': ' . $r['title'],
                $r['pet_name'] . ' · ' . $r['kind'] . ' reminder (' . date_label($r['due_on']) . ').',
                'index.php?page=calendar&date=' . rawurlencode($r['due_on']),
                'rem-' . $r['id'] . '-' . $today
            );
        }
    } catch (Throwable $e) {}
}
function page_start(string $title, array $user): void {
    $flash=take_flash();
    sync_due_reminder_notifications($user);
    $currentPage = $_GET['page'] ?? '';
    $bookingDot=false;
    $calendarDot=false;
    try {
        if ($currentPage==='bookings') {
            stmt("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0 AND link LIKE '%page=bookings%'",[$user['id']]);
        } elseif ($currentPage==='calendar') {
            stmt("UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0 AND link LIKE '%page=calendar%'",[$user['id']]);
        }
        $rescheduleAlert=false;
        if ($user['role']==='vet') {
            $rescheduleAlert=(bool)stmt("SELECT 1 FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE c.vet_id=? AND b.status='Approved' AND b.reschedule_status='Pending' LIMIT 1",[$user['id']])->fetch();
        }
        $bookingDot=$rescheduleAlert || (bool)stmt("SELECT 1 FROM notifications WHERE user_id=? AND is_read=0 AND link LIKE '%page=bookings%' LIMIT 1",[$user['id']])->fetch();
        $calendarDot=(bool)stmt("SELECT 1 FROM notifications WHERE user_id=? AND is_read=0 AND link LIKE '%page=calendar%' LIMIT 1",[$user['id']])->fetch();
    } catch(Throwable $e) {}
    $avatarDot = $bookingDot || $calendarDot;
    ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#296a57"><meta name="csrf-token" content="<?=e(csrf())?>"><link rel="manifest" href="manifest.webmanifest"><link rel="stylesheet" href="assets/app.css?v=22"><title><?=e($title)?> | PawPath</title></head><body data-role="<?=e($user['role'])?>">
<header><a class="brand" href="index.php">Paw<span>Path</span></a><nav><a href="index.php">Dashboard</a><a href="index.php?page=market">Market</a></nav>
<details class="profile-menu"><summary class="avatar" aria-label="Open profile menu"><?=e(strtoupper(substr($user['name'],0,1)))?><?php if($avatarDot): ?><span class="nav-dot" title="You have unread updates"></span><?php endif; ?></summary><div class="profile-panel"><a href="index.php?page=settings">Settings</a><a href="index.php?page=clinics">Clinics</a><a href="index.php?page=bookings">Bookings<?php if($bookingDot): ?><span class="inline-dot" title="New booking updates"></span><?php endif; ?></a><a href="index.php?page=calendar">Calendar<?php if($calendarDot): ?><span class="inline-dot" title="New calendar or reminder updates"></span><?php endif; ?></a><a href="index.php?page=market">Market</a><a href="logout.php">Log out</a></div></details></header>
<main><?php if($flash): ?><div class="flash <?=e($flash[1])?>"><?=e($flash[0])?></div><?php endif; ?>
<?php }
function page_end(): void { ?><style>.empty.card{padding:20px!important}.profile-menu{position:relative;margin-left:18px}.profile-menu>summary{list-style:none;cursor:pointer}.profile-menu>summary::-webkit-details-marker{display:none}.profile-panel{position:absolute;right:0;top:46px;z-index:20;min-width:180px;padding:8px;background:#fff;border:1px solid #dce5df;border-radius:12px;box-shadow:0 12px 30px rgba(24,52,45,.2)}.profile-panel a{display:block!important;padding:10px 14px!important;color:#18342d!important;text-decoration:none!important;border-radius:8px;font-weight:600;white-space:nowrap}.profile-panel a:hover{background:#e4f0e9!important;color:#296a57!important}</style></main><script src="assets/app.js?v=29"></script></body></html><?php }
function pet_options(array $pets, ?int $selected=null): void { foreach($pets as $p): ?><option value="<?=$p['id']?>" <?=$selected===$p['id']?'selected':''?>><?=e($p['name'])?> - <?=e($p['species'])?></option><?php endforeach; }
function form_token(): void { ?><input type="hidden" name="csrf" value="<?=csrf()?>"><?php }

function handle_action(array $user): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    verify_csrf(); $action=h('action');
    try {
        if ($action==='pet_save' && $user['role']==='owner') {
            $id=(int)h('pet_id'); $data=[h('name'),h('species'),h('breed'),h('date_of_birth')?:null,h('gender','Unknown'),h('weight_kg')?:null];
            if (!in_array($data[1],['Dog','Cat','Other'],true) || $data[0]==='') throw new RuntimeException('Name and species are required.');
            $photo=upload('photo',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp']);
            if ($id) {
                if (!pet_for_user($id,$user)) throw new RuntimeException('Pet not found.');
                if ($photo) { stmt('UPDATE pets SET name=?, species=?, breed=?, date_of_birth=?, gender=?, weight_kg=?, photo_path=? WHERE id=?',[...$data, $photo, $id]); }
                else { stmt('UPDATE pets SET name=?, species=?, breed=?, date_of_birth=?, gender=?, weight_kg=? WHERE id=?',[...$data, $id]); }
                flash('Pet profile updated.');
            } else {
                stmt('INSERT INTO pets (owner_id,name,species,breed,date_of_birth,gender,weight_kg,photo_path) VALUES (?,?,?,?,?,?,?,?)',array_merge([$user['id']],$data,[$photo]));
                flash('Pet profile created.');
            }
        } elseif ($action==='pet_photo' && $user['role']==='owner') {
            $id=(int)h('pet_id');
            if (!pet_for_user($id,$user)) throw new RuntimeException('Pet not found.');
            $photo=upload('photo',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp']);
            if (!$photo) throw new RuntimeException('Choose a JPG, PNG, or WEBP photo.');
            stmt('UPDATE pets SET photo_path=? WHERE id=?',[$photo,$id]);
            flash('Pet profile photo updated.');
        } elseif ($action==='pet_delete' && $user['role']==='owner') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('Pet not found.');
            stmt('DELETE FROM pets WHERE id=?',[$pet['id']]); flash('Pet profile and its related records were removed.'); redirect();
        } elseif ($action==='grant_access' && $user['role']==='owner') {
            $pet=pet_for_user((int)h('pet_id'),$user); $email=filter_var(h('vet_email'),FILTER_VALIDATE_EMAIL); $vet=stmt('SELECT id FROM users WHERE email=? AND role="vet"',[$email])->fetch();
            if(!$pet || !$vet) throw new RuntimeException('Use an existing veterinarian email and one of your pets.'); stmt('INSERT IGNORE INTO pet_access(pet_id,vet_id) VALUES (?,?)',[$pet['id'],$vet['id']]); flash('Veterinarian access granted.');
        } elseif ($action==='revoke_access' && $user['role']==='owner') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('Pet not found.'); stmt('DELETE FROM pet_access WHERE pet_id=? AND vet_id=?',[$pet['id'],(int)h('vet_id')]); flash('Veterinarian access revoked.');
        } elseif ($action==='record_add') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('You do not have access to this pet.');
            $file=upload('attachment',['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png']); stmt('INSERT INTO medical_records(pet_id,author_id,visit_date,record_type,title,notes,attachment_path) VALUES (?,?,?,?,?,?,?)',[$pet['id'],$user['id'],h('visit_date'),h('record_type','Visit'),h('title'),h('notes'),$file]); flash('Medical record added.');
        } elseif ($action==='record_edit') {
            $record=stmt('SELECT r.*,p.id pet_id FROM medical_records r JOIN pets p ON p.id=r.pet_id WHERE r.id=? AND r.author_id=?',[(int)h('record_id'),$user['id']])->fetch();
            if(!$record || !pet_for_user((int)$record['pet_id'],$user)) throw new RuntimeException('You can only correct records you authored.');
            stmt('UPDATE medical_records SET visit_date=?,record_type=?,title=?,notes=? WHERE id=?',[h('visit_date'),h('record_type'),h('title'),h('notes'),$record['id']]); flash('Your medical record was corrected.');
        } elseif ($action==='vaccination_add') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('You do not have access to this pet.'); stmt('INSERT INTO vaccinations(pet_id,author_id,vaccine_name,administered_on,due_on,clinic,notes) VALUES(?,?,?,?,?,?,?)',[$pet['id'],$user['id'],h('vaccine_name'),h('administered_on'),h('due_on')?:null,h('clinic')?:null,h('notes')?:null]); flash('Vaccination saved.');
        } elseif ($action==='reminder_add' && $user['role']==='vet') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('You do not have access to this pet.');
            stmt('INSERT INTO reminders(pet_id,created_by,title,due_on,kind) VALUES(?,?,?,?,?)',[$pet['id'],$user['id'],h('title'),h('due_on'),h('kind','Other')]);
            notify((int)$pet['owner_id'],'reminder_new','New reminder: '.h('title'),$pet['name'].' · Due '.date_label(h('due_on')).' ('.h('kind','Other').')','index.php?page=calendar&date='.rawurlencode(h('due_on')));
            flash('Reminder assigned.');
        } elseif ($action==='reminder_complete' && $user['role']==='owner') {
            $id=(int)h('reminder_id'); $r=stmt('SELECT r.* FROM reminders r JOIN pets p ON p.id=r.pet_id WHERE r.id=? AND p.owner_id=?',[$id,$user['id']])->fetch(); if(!$r) throw new RuntimeException('Reminder not found.'); stmt('UPDATE reminders SET is_complete=1,completed_at=NOW() WHERE id=?',[$id]); flash('Reminder marked complete.');
        } elseif ($action==='plan_add' && $user['role']==='vet') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('You do not have access to this pet.'); stmt('INSERT INTO treatment_plans(pet_id,vet_id,title,instructions,follow_up_on) VALUES(?,?,?,?,?)',[$pet['id'],$user['id'],h('title'),h('instructions'),h('follow_up_on')?:null]); $plan=(int)db()->lastInsertId(); $taskTitles=$_POST['task_title']??[]; $taskDates=$_POST['task_due']??[]; foreach($taskTitles as $i=>$task) if(trim($task)!=='') stmt('INSERT INTO treatment_tasks(plan_id,title,instructions,due_on) VALUES(?,?,?,?)',[$plan,trim($task),trim($_POST['task_instructions'][$i]??''),$taskDates[$i]?:null]); flash('Treatment plan and tasks created.');
        } elseif ($action==='task_complete' && $user['role']==='owner') {
            $id=(int)h('task_id'); $t=stmt('SELECT t.id FROM treatment_tasks t JOIN treatment_plans pl ON pl.id=t.plan_id JOIN pets p ON p.id=pl.pet_id WHERE t.id=? AND p.owner_id=?',[$id,$user['id']])->fetch(); if(!$t) throw new RuntimeException('Task not found.'); stmt("UPDATE treatment_tasks SET status='Completed',completed_at=NOW() WHERE id=?",[$id]); flash('Task marked complete.');
        } elseif ($action==='recovery_add' && $user['role']==='owner') {
            $pet=pet_for_user((int)h('pet_id'),$user); if(!$pet) throw new RuntimeException('Pet not found.'); $photo=upload('photo',['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp']); stmt('INSERT INTO recovery_updates(pet_id,owner_id,message,photo_path) VALUES(?,?,?,?)',[$pet['id'],$user['id'],h('message'),$photo]); flash('Recovery update sent to your veterinarian.');
        } elseif ($action==='recovery_reply' && $user['role']==='vet') {
            $id=(int)h('update_id'); $u=stmt('SELECT ru.id FROM recovery_updates ru JOIN pet_access a ON a.pet_id=ru.pet_id WHERE ru.id=? AND a.vet_id=?',[$id,$user['id']])->fetch(); if(!$u) throw new RuntimeException('Update not found.'); stmt('UPDATE recovery_updates SET vet_reply=?,replied_at=NOW() WHERE id=?',[h('reply'),$id]); flash('Follow-up instruction sent.');
        } elseif ($action==='profile_update') {
            $first=h('first_name'); $last=h('last_name'); $town=h('town'); $phone=h('phone'); if($first===''||$last==='') throw new RuntimeException('First and last name are required.'); $name=$first.' '.$last; stmt('UPDATE users SET name=?,first_name=?,last_name=?,town=?,phone=? WHERE id=?',[$name,$first,$last,$town,$phone,$user['id']]); $_SESSION['user']=stmt('SELECT * FROM users WHERE id=?',[$user['id']])->fetch(); flash('Profile details updated.');
        } elseif ($action==='password_change') {
            $current=(string)($_POST['current_password']??''); $new=(string)($_POST['new_password']??''); $confirm=(string)($_POST['confirm_password']??''); $stored=(string)($user['password_hash']??''); if($stored!==''&&!password_verify($current,$stored)) throw new RuntimeException('Current password is incorrect.'); if(strlen($new)<6) throw new RuntimeException('New password must be at least 6 characters.'); if($new!==$confirm) throw new RuntimeException('New passwords do not match.'); stmt('UPDATE users SET password_hash=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$user['id']]); $_SESSION['user']=stmt('SELECT * FROM users WHERE id=?',[$user['id']])->fetch(); flash('Password changed successfully.');
        } elseif ($action==='account_delete') {
            $fresh=stmt('SELECT * FROM users WHERE id=?',[$user['id']])->fetch();
            if(!$fresh) throw new RuntimeException('Account not found.');
            $stored=(string)($fresh['password_hash']??'');
            if($stored!=='') {
                $password=(string)($_POST['password']??'');
                if($password==='' || !password_verify($password,$stored)) throw new RuntimeException('Incorrect password. Your account was not deleted.');
            } else {
                if(strtoupper(trim((string)($_POST['confirm_delete']??'')))!=='DELETE') throw new RuntimeException('Type DELETE to confirm account deletion.');
            }
            $pdo=db();
            $pdo->beginTransaction();
            try {
                stmt('DELETE FROM recovery_updates WHERE owner_id=?',[$user['id']]);
                stmt('DELETE FROM medical_records WHERE author_id=?',[$user['id']]);
                stmt('DELETE FROM vaccinations WHERE author_id=?',[$user['id']]);
                stmt('DELETE FROM reminders WHERE created_by=?',[$user['id']]);
                stmt('DELETE FROM treatment_plans WHERE vet_id=?',[$user['id']]);
                stmt('DELETE FROM pets WHERE owner_id=?',[$user['id']]);
                stmt('DELETE FROM users WHERE id=?',[$user['id']]);
                $pdo->commit();
            } catch (Throwable $txe) {
                $pdo->rollBack();
                throw $txe;
            }
            $_SESSION=[];
            if (ini_get('session.use_cookies')) {
                $params=session_get_cookie_params();
                setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
            }
            session_destroy();
            redirect('login.php');
        } elseif ($action==='clinic_create' && $user['role']==='vet') {
            $name=h('name'); $city=h('city'); $district=h('district'); $address=h('address'); $phone=h('phone');
            $doctor=h('doctor_name') ?: $user['name'];
            if($name===''||$city===''||$district===''||$address===''||$phone==='') throw new RuntimeException('Please complete all required clinic fields.');
            $next=(int)stmt('SELECT COALESCE(MAX(id),0)+1 FROM clinics')->fetchColumn();
            $code='CLN-'.str_pad((string)$next,3,'0',STR_PAD_LEFT);
            while(stmt('SELECT id FROM clinics WHERE clinic_code=?',[$code])->fetch()){ $next++; $code='CLN-'.str_pad((string)$next,3,'0',STR_PAD_LEFT); }
            stmt('INSERT INTO clinics(vet_id,clinic_code,name,doctor_name,city,district,address,phone) VALUES(?,?,?,?,?,?,?,?)',[$user['id'],$code,$name,$doctor,$city,$district,$address,$phone]);
            flash('Clinic added to your list with ID '.$code.'.');
        } elseif ($action==='clinic_delete_request' && $user['role']==='vet') {
            $id=(int)h('clinic_id');
            $row=stmt('SELECT id,name FROM clinics WHERE id=? AND vet_id=?',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Clinic not found or not owned by your account.');
            $exists=stmt("SELECT id FROM clinic_requests WHERE clinic_id=? AND vet_id=? AND status='Pending'",[$id,$user['id']])->fetch();
            if($exists) throw new RuntimeException('A removal request for this clinic is already pending admin approval.');
            stmt('INSERT INTO clinic_requests(clinic_id,vet_id,reason,status) VALUES(?,?,?,"Pending")',[$id,$user['id'],h('reason')?:null]);
            flash('Clinic removal request for '.$row['name'].' sent to Admin for approval.');
        } elseif ($action==='notifications_read_all') {
            stmt('UPDATE notifications SET is_read=1 WHERE user_id=?',[$user['id']]);
            flash('All notifications marked as read.');
        } elseif ($action==='clinic_book' && $user['role']==='owner') {
            $clinicId=(int)h('clinic_id');
            $clinic=stmt('SELECT id,name,vet_id FROM clinics WHERE id=?',[$clinicId])->fetch();
            if(!$clinic) throw new RuntimeException('Selected clinic was not found.');
            $petId=(int)h('pet_id') ?: null;
            if($petId && !pet_for_user($petId,$user)) throw new RuntimeException('You do not have access to the selected pet.');
            $date=h('preferred_date'); $time=h('preferred_time'); $reason=h('reason');
            if($date===''||$time===''||$reason==='') throw new RuntimeException('Please choose a date, time, and reason for your visit.');
            if(!empty($clinic['vet_id'])) {
                $limit=(int)stmt('SELECT COALESCE(daily_booking_limit,0) FROM users WHERE id=?',[$clinic['vet_id']])->fetchColumn();
                if($limit>0) {
                    $dayCount=(int)stmt("SELECT COUNT(*) FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE c.vet_id=? AND b.preferred_date=? AND b.status IN ('Pending','Approved')",[$clinic['vet_id'],$date])->fetchColumn();
                    if($dayCount>=$limit) throw new RuntimeException('This doctor has reached their daily booking limit ('.$limit.') for '.date_label($date).'. Please choose another date.');
                }
            }
            stmt('INSERT INTO clinic_bookings(clinic_id,user_id,pet_id,preferred_date,preferred_time,reason,notes,status) VALUES(?,?,?,?,?,?,?,"Pending")',[$clinicId,$user['id'],$petId,$date,$time,$reason,h('notes')?:null]);
            if(!empty($clinic['vet_id'])) {
                notify((int)$clinic['vet_id'],'booking_new','New booking request',$user['name'].' requested '.date_label($date).' at '.$time.' ('.$clinic['name'].').','index.php?page=bookings');
            }
            flash('Appointment request sent to '.$clinic['name'].' for '.date_label($date).' at '.$time.'.');
        } elseif ($action==='booking_update' && $user['role']==='owner') {
            $id=(int)h('booking_id'); $date=h('preferred_date'); $time=h('preferred_time');
            if($date===''||$time==='') throw new RuntimeException('Choose a new date and time.');
            $row=stmt('SELECT b.id,c.vet_id,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND b.user_id=? AND b.status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Only pending bookings can be edited directly. Use a reschedule request for approved appointments.');
            stmt('UPDATE clinic_bookings SET preferred_date=?,preferred_time=? WHERE id=?',[$date,$time,$id]);
            if(!empty($row['vet_id'])) {
                notify((int)$row['vet_id'],'booking_changed','Pending booking updated',$user['name'].' moved their booking at '.$row['clinic_name'].' to '.date_label($date).' at '.$time.'.','index.php?page=bookings');
            }
            flash('Booking date and time updated.');
        } elseif ($action==='booking_cancel') {
            $id=(int)h('booking_id');
            $row=$user['role']==='vet'
                ? stmt('SELECT b.id,b.user_id,b.preferred_date,c.vet_id,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND c.vet_id=? AND b.status="Pending"',[$id,$user['id']])->fetch()
                : stmt('SELECT b.id,b.user_id,b.preferred_date,c.vet_id,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND b.user_id=? AND b.status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Booking not found or cannot be cancelled.');
            stmt('UPDATE clinic_bookings SET status="Cancelled" WHERE id=?',[$id]);
            if($user['role']==='owner' && !empty($row['vet_id'])) {
                notify((int)$row['vet_id'],'booking_cancelled','Booking cancelled',$user['name'].' cancelled their pending booking at '.$row['clinic_name'].' ('.date_label($row['preferred_date']).').','index.php?page=bookings');
            } elseif($user['role']==='vet') {
                notify((int)$row['user_id'],'booking_cancelled','Booking cancelled','Your booking at '.$row['clinic_name'].' ('.date_label($row['preferred_date']).') was cancelled.','index.php?page=bookings');
            }
            flash('Booking cancelled.');
        } elseif ($action==='booking_approve' && $user['role']==='vet') {
            $id=(int)h('booking_id');
            $row=stmt('SELECT b.id,b.user_id,b.preferred_date,b.preferred_time,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND c.vet_id=? AND b.status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Pending booking not found for your clinics.');
            stmt('UPDATE clinic_bookings SET status="Approved",vet_reject_reason=NULL WHERE id=?',[$id]);
            notify((int)$row['user_id'],'booking_approved','Booking approved!','Your appointment at '.$row['clinic_name'].' on '.date_label($row['preferred_date']).' at '.$row['preferred_time'].' is approved.','index.php?page=bookings');
            flash('Appointment approved.');
        } elseif ($action==='booking_reject' && $user['role']==='vet') {
            $id=(int)h('booking_id'); $reason=h('reject_reason');
            $row=stmt('SELECT b.id,b.user_id,b.preferred_date,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND c.vet_id=? AND b.status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Pending booking not found for your clinics.');
            stmt('UPDATE clinic_bookings SET status="Rejected",vet_reject_reason=? WHERE id=?',[$reason?:null,$id]);
            notify((int)$row['user_id'],'booking_rejected','Booking rejected','Your booking at '.$row['clinic_name'].' ('.date_label($row['preferred_date']).') was rejected.'.($reason?' Reason: '.$reason:''),'index.php?page=bookings');
            flash('Appointment rejected.');
        } elseif ($action==='booking_reschedule_request' && $user['role']==='owner') {
            $id=(int)h('booking_id'); $newDate=h('reschedule_date'); $newTime=h('reschedule_time'); $msg=h('reschedule_message');
            if($newDate===''||$newTime==='') throw new RuntimeException('Please choose a requested date and time.');
            $row=stmt('SELECT b.id,c.vet_id,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND b.user_id=? AND b.status="Approved"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Reschedule requests can only be sent for approved appointments.');
            stmt('UPDATE clinic_bookings SET reschedule_date=?,reschedule_time=?,reschedule_message=?,reschedule_status="Pending",reschedule_reply=NULL WHERE id=?',[$newDate,$newTime,$msg?:null,$id]);
            if(!empty($row['vet_id'])) {
                notify((int)$row['vet_id'],'reschedule_request','Time change request',$user['name'].' requested '.date_label($newDate).' at '.$newTime.' ('.$row['clinic_name'].').'.($msg?' "'.$msg.'"':''),'index.php?page=bookings');
            }
            flash('Reschedule request sent to the veterinarian.');
        } elseif ($action==='booking_reschedule_approve' && $user['role']==='vet') {
            $id=(int)h('booking_id');
            $row=stmt('SELECT b.id,b.user_id,b.reschedule_date,b.reschedule_time,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND c.vet_id=? AND b.status="Approved" AND b.reschedule_status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Pending reschedule request not found for your clinics.');
            stmt('UPDATE clinic_bookings SET preferred_date=?,preferred_time=?,reschedule_status="Approved",reschedule_reply=? WHERE id=?',[$row['reschedule_date'],$row['reschedule_time'],h('reschedule_reply')?:null,$id]);
            notify((int)$row['user_id'],'reschedule_approved','Time change approved','Your '.$row['clinic_name'].' appointment moved to '.date_label($row['reschedule_date']).' at '.$row['reschedule_time'].'.','index.php?page=bookings');
            flash('Reschedule request approved. Appointment time updated.');
        } elseif ($action==='booking_reschedule_reject' && $user['role']==='vet') {
            $id=(int)h('booking_id'); $reply=h('reschedule_reply');
            if($reply==='') throw new RuntimeException('Please enter a reason for rejecting the reschedule request.');
            $row=stmt('SELECT b.id,b.user_id,c.name clinic_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id WHERE b.id=? AND c.vet_id=? AND b.status="Approved" AND b.reschedule_status="Pending"',[$id,$user['id']])->fetch();
            if(!$row) throw new RuntimeException('Pending reschedule request not found for your clinics.');
            stmt('UPDATE clinic_bookings SET reschedule_status="Rejected",reschedule_reply=? WHERE id=?',[$reply,$id]);
            notify((int)$row['user_id'],'reschedule_rejected','Time change rejected','Your reschedule request for '.$row['clinic_name'].' was rejected. Reason: '.$reply,'index.php?page=bookings');
            flash('Reschedule request rejected with reason.');
        } elseif ($action==='vet_application_submit' && $user['role']==='owner') {
            db()->exec("CREATE TABLE IF NOT EXISTS veterinarian_applications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,first_name VARCHAR(80) NOT NULL,last_name VARCHAR(80) NOT NULL,professional_email VARCHAR(190) NOT NULL,license_number VARCHAR(120) NOT NULL,licensing_country VARCHAR(100) NOT NULL,qualification VARCHAR(180) NOT NULL,years_experience VARCHAR(40) NOT NULL,clinic_name VARCHAR(180) NOT NULL,clinic_address VARCHAR(255) NOT NULL,verification_notes TEXT NULL,status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_vet_application_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
            foreach(['government_id_number'=>"VARCHAR(160) NOT NULL DEFAULT ''",'verification_document'=>"VARCHAR(255) NOT NULL DEFAULT ''"] as $column=>$definition){try{stmt("SELECT $column FROM veterinarian_applications LIMIT 1");}catch(Throwable $e){db()->exec("ALTER TABLE veterinarian_applications ADD COLUMN $column $definition");}}
            $existing=stmt("SELECT id FROM veterinarian_applications WHERE user_id=? AND status='pending'",[$user['id']])->fetch(); if($existing) throw new RuntimeException('Your veterinarian application is already under review.');
            $fields=['first_name','last_name','professional_email','license_number','licensing_country','qualification','years_experience','clinic_name','clinic_address','government_id_number']; foreach($fields as $field) if(trim((string)($_POST[$field]??''))==='') throw new RuntimeException('Please complete every required veterinarian verification field.');
            $document=upload('verification_document',['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png']); if(!$document) throw new RuntimeException('Upload a government verification document (PDF, JPG or PNG).');
            stmt('INSERT INTO veterinarian_applications(user_id,first_name,last_name,professional_email,license_number,licensing_country,qualification,years_experience,clinic_name,clinic_address,government_id_number,verification_document,verification_notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$user['id'],h('first_name'),h('last_name'),h('professional_email'),h('license_number'),h('licensing_country'),h('qualification'),h('years_experience'),h('clinic_name'),h('clinic_address'),h('government_id_number'),$document,h('verification_notes')]); flash('We received your veterinarian application and verification document for approval. If we need more information, please contact support@pawpath.local.');
        } else throw new RuntimeException('That action is not allowed.');
    } catch (Throwable $e) { flash($e->getMessage(),'error'); }
    $return = h('return');
    if ($return === 'pet') {
        $petId = (int) h('pet_id');
        if (!$petId && isset($_SERVER['HTTP_REFERER'])) {
            parse_str((string) parse_url($_SERVER['HTTP_REFERER'], PHP_URL_QUERY), $query);
            $petId = (int) ($query['id'] ?? 0);
        }
        redirect('index.php?page=pet&id=' . $petId);
    }
    redirect($return ? 'index.php?page='.rawurlencode($return) : 'index.php');
}
