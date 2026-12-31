<?php
declare(strict_types=1); session_start(); require __DIR__.'/app.php'; $cfg=config();
if ($cfg['google_client_id']==='YOUR_GOOGLE_CLIENT_ID') { flash('Google Sign-In is not configured yet. Please sign in with email and password.','error'); redirect('login.php'); }
require __DIR__.'/vendor/autoload.php';
$client=new Google\Client(); $client->setClientId($cfg['google_client_id']); $client->setClientSecret($cfg['google_client_secret']); $client->setRedirectUri($cfg['base_url'].'/auth.php'); $client->addScope(['email','profile']);
if (!isset($_GET['code'])) { $_SESSION['oauth_state']=bin2hex(random_bytes(24)); $client->setState($_SESSION['oauth_state']); header('Location: '.$client->createAuthUrl()); exit; }
if (!hash_equals($_SESSION['oauth_state']??'',$_GET['state']??'')) exit('Invalid OAuth state.');
$token=$client->fetchAccessTokenWithAuthCode($_GET['code']); if(isset($token['error'])) exit('Google authentication failed.'); $client->setAccessToken($token); $payload=$client->verifyIdToken();
if(!$payload || empty($payload['email']) || empty($payload['email_verified'])) exit('Google account email could not be verified.');
$existing=stmt('SELECT * FROM users WHERE google_id=? OR email=?',[$payload['sub'],$payload['email']])->fetch();
if(!$existing) { $_SESSION['pending_google']=['google_id'=>$payload['sub'],'name'=>$payload['name']??$payload['email'],'email'=>$payload['email']]; redirect('role.php'); }
stmt('UPDATE users SET google_id=?,name=? WHERE id=?',[$payload['sub'],$payload['name']??$existing['name'],$existing['id']]); $_SESSION['user']=stmt('SELECT * FROM users WHERE id=?',[$existing['id']])->fetch(); $_SESSION['user']['role']=((int)($_SESSION['user']['veterinarian_status']??0)===1?'vet':'owner'); session_regenerate_id(true); redirect();
