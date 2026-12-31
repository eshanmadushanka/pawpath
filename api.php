<?php
declare(strict_types=1);
session_start(); require __DIR__.'/app.php';
header('Content-Type: application/json');
$user=me(); if(!$user){http_response_code(401); echo json_encode(['ok'=>false,'message'=>'Please sign in first.']); exit;}
function ensure_share_code_schema(): void {
    try { stmt('SELECT share_code FROM pets LIMIT 1'); }
    catch(Throwable $e) { db()->exec('ALTER TABLE pets ADD COLUMN share_code VARCHAR(32) UNIQUE NULL'); }
}
function new_share_code(): string { return strtoupper(substr(bin2hex(random_bytes(8)),0,10)); }
ensure_share_code_schema(); $action=$_GET['action']??$_POST['action']??'';
function ensure_template_schema(): void {
    db()->exec('CREATE TABLE IF NOT EXISTS treatment_templates (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, vet_id INT UNSIGNED NOT NULL, title VARCHAR(150) NOT NULL, instructions TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_template_vet FOREIGN KEY (vet_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
}
if(in_array($action,['template_list','template_create'],true)) ensure_template_schema();
if($action==='template_list' && $user['role']==='vet') {
    $templates=stmt('SELECT id,title,instructions,created_at FROM treatment_templates WHERE vet_id=? ORDER BY title',[$user['id']])->fetchAll();
    echo json_encode(['ok'=>true,'templates'=>$templates]); exit;
}
if($action==='template_create' && $user['role']==='vet') {
    if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Invalid request token.']);exit;}
    $title=trim((string)($_POST['title']??'')); $instructions=trim((string)($_POST['instructions']??''));
    if($title===''||$instructions===''){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Enter a template title and instructions.']);exit;}
    stmt('INSERT INTO treatment_templates(vet_id,title,instructions) VALUES(?,?,?)',[$user['id'],$title,$instructions]);
    echo json_encode(['ok'=>true,'message'=>'Template created.']); exit;
}
if($action==='pet_code') {
    $id=(int)($_GET['pet_id']??0);
    $sql=$user['role']==='owner'?'SELECT * FROM pets WHERE id=? AND owner_id=?':'SELECT p.* FROM pets p JOIN pet_access a ON a.pet_id=p.id WHERE p.id=? AND a.vet_id=?';
    $pet=stmt($sql,[$id,$user['id']])->fetch(); if(!$pet){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Pet not found.']);exit;}
    if(empty($pet['share_code'])){$pet['share_code']=new_share_code();stmt('UPDATE pets SET share_code=? WHERE id=?',[$pet['share_code'],$id]);}
    echo json_encode(['ok'=>true,'code'=>$pet['share_code'],'pet'=>$pet['name']]); exit;
}
if($action==='claim_pet' && $user['role']==='vet') {
    if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Invalid request token.']);exit;}
    $raw=str_ireplace('PAWPATH-PET:','',(string)($_POST['share_code']??''));
    $code=strtoupper(preg_replace('/[^A-Z0-9]/','',$raw)); $pet=stmt('SELECT id,name FROM pets WHERE share_code=?',[$code])->fetch();
    if(!$pet){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'No pet was found for that code.']);exit;}
    stmt('INSERT IGNORE INTO pet_access(pet_id,vet_id) VALUES(?,?)',[$pet['id'],$user['id']]); echo json_encode(['ok'=>true,'pet'=>$pet['name'],'pet_id'=>(int)$pet['id']]); exit;
}
if($action==='poll_notifications') {
    sync_due_reminder_notifications($user);
    $rows=stmt('SELECT id,type,title,message,link,created_at FROM notifications WHERE user_id=? AND pushed_to_device=0 ORDER BY id ASC LIMIT 10',[$user['id']])->fetchAll();
    if($rows) {
        $ids=array_map(fn($r)=>(int)$r['id'],$rows);
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        stmt("UPDATE notifications SET pushed_to_device=1 WHERE user_id=? AND id IN ($placeholders)",array_merge([(int)$user['id']],$ids));
    }
    echo json_encode(['ok'=>true,'notifications'=>$rows]); exit;
}
http_response_code(400); echo json_encode(['ok'=>false,'message'=>'Unknown request.']);
