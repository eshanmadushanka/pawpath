<?php
declare(strict_types=1); session_start(); require __DIR__.'/app.php';
if(me()) redirect(); $cfg=config();
foreach(['first_name'=>'VARCHAR(80) NULL','last_name'=>'VARCHAR(80) NULL','town'=>'VARCHAR(120) NULL','phone'=>'VARCHAR(40) NULL','password_hash'=>'VARCHAR(255) NULL','veterinarian_status'=>'TINYINT(1) NOT NULL DEFAULT 0'] as $column=>$definition) {
    try { stmt("SELECT $column FROM users LIMIT 1"); } catch(Throwable $e) { db()->exec("ALTER TABLE users ADD COLUMN $column $definition"); }
}
try { db()->exec("UPDATE users SET veterinarian_status=1 WHERE role='vet' AND veterinarian_status=0"); } catch(Throwable $e) {}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['check_email'])) {
    verify_csrf(); header('Content-Type: application/json');
    $email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL);
    if(!$email) { echo json_encode(['ok'=>false,'message'=>'Enter a valid email address.']); exit; }
    echo json_encode(['ok'=>true,'exists'=>(bool)stmt('SELECT id FROM users WHERE email=?',[$email])->fetch(),'email'=>$email]); exit;
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['password_login'])) {
    verify_csrf();
    $wantsJson=str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT']??'')),'application/json');
    $email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL);
    $password=(string)($_POST['password']??'');
    if(!$email || strlen($password)<6) { if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Email or password is incorrect. Try again.']);exit;} flash('Email or password is incorrect. Try again.','error'); redirect('login.php'); }
    try { stmt('SELECT password_hash FROM users LIMIT 1'); } catch(Throwable $e) { db()->exec('ALTER TABLE users ADD COLUMN password_hash VARCHAR(255) NULL'); }
    $existing=stmt('SELECT * FROM users WHERE email=?',[$email])->fetch();
    if(!$existing || (empty($existing['password_hash']) || !password_verify($password,$existing['password_hash']))) { if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Email or password is incorrect. Try again.']);exit;} flash('Email or password is incorrect. Try again.','error'); redirect('login.php'); }
    $hash=password_hash($password,PASSWORD_DEFAULT);
    stmt('UPDATE users SET password_hash=? WHERE id=?',[$hash,$existing['id']]); $id=$existing['id'];
    $_SESSION['user']=stmt('SELECT * FROM users WHERE id=?',[$id])->fetch(); $_SESSION['user']['role']=((int)$_SESSION['user']['veterinarian_status']===1?'vet':'owner'); session_regenerate_id(true); if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>true,'redirect'=>'index.php']);exit;} redirect();
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['register_user'])) {
    verify_csrf();
    $email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL); $first=trim((string)($_POST['first_name']??'')); $last=trim((string)($_POST['last_name']??'')); $town=trim((string)($_POST['town']??'')); $phone=trim((string)($_POST['phone']??'')); $password=(string)($_POST['password']??'');
    if(!$email || $first==='' || $last==='' || $town==='' || $phone==='' || strlen($password)<6) { flash('Complete every registration field and use a password with at least 6 characters.','error'); redirect('login.php'); }
    if(stmt('SELECT id FROM users WHERE email=?',[$email])->fetch()) { flash('That email is already registered. Choose Sign in and enter your password.','error'); redirect('login.php'); }
    $hash=password_hash($password,PASSWORD_DEFAULT); $name=$first.' '.$last; stmt('INSERT INTO users(name,first_name,last_name,email,role,town,phone,password_hash,veterinarian_status) VALUES(?,?,?, ?,"owner",?,?,?,0)',[$name,$first,$last,$email,$town,$phone,$hash]); $id=db()->lastInsertId();
    $_SESSION['user']=stmt('SELECT * FROM users WHERE id=?',[$id])->fetch(); session_regenerate_id(true); redirect();
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['demo_role']) && $cfg['allow_demo_login']) {
    verify_csrf(); $role=$_POST['demo_role']; if(!in_array($role,ROLES,true)) exit('Invalid role.');
    $email=$role.'@pawpath.demo'; $name=$role==='vet'?'Dr. Nadeesha Perera':'Nimal Perera';
    stmt('INSERT INTO users(name,email,role,veterinarian_status) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),role=VALUES(role),veterinarian_status=VALUES(veterinarian_status)',[$name,$email,$role,$role==='vet'?1:0]);
    $_SESSION['user']=stmt('SELECT * FROM users WHERE email=?',[$email])->fetch(); session_regenerate_id(true); redirect();
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#296a57"><link rel="manifest" href="manifest.webmanifest"><link rel="stylesheet" href="assets/app.css?v=21"><title>Welcome | PawPath</title></head><body class="login-body"><main class="login"><section><a class="brand" href="login.php">Paw<span>Path</span></a><p class="eyebrow">Pet health, held with care</p><h1>Every healthy chapter starts with one clear record.</h1><p>Share trusted records, treatment guidance and progress updates between pet families and their veterinarians.</p></section><section class="login-card"><p class="eyebrow">Secure sign in</p><h2>Welcome to PawPath</h2><p>Sign in with your email, password, or Google account.</p><?php if($fl=take_flash()): ?><div class="flash <?=e($fl[1])?>"><?=e($fl[0])?></div><?php endif; ?><a class="google-button" href="auth.php">Sign in / Register</a><?php if($cfg['allow_demo_login']): ?><div class="or"><span>Demo access</span></div><form method="post" class="demo-actions"><?php form_token(); ?><button name="demo_role" value="owner" class="outline">Enter as pet owner</button><button name="demo_role" value="vet" class="outline">Enter as veterinarian</button></form><?php endif; ?><small>By continuing, you agree to use this service only for authorized pet-health information.</small></section></main><script src="assets/app.js?v=28"></script></body></html>
