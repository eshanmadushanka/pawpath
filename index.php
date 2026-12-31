<?php
declare(strict_types=1); session_start(); require __DIR__.'/app.php'; $user=logged_in(); handle_action($user);
if(isset($_GET['open_notif'])) {
    $nid=(int)$_GET['open_notif'];
    $notif=stmt('SELECT link FROM notifications WHERE id=? AND user_id=?',[$nid,$user['id']])->fetch();
    if($notif) {
        stmt('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?',[$nid,$user['id']]);
        $target=(string)$notif['link'];
        redirect(str_starts_with($target,'index.php') ? $target : 'index.php');
    }
    redirect('index.php');
}
$page=$_GET['page']??'dashboard'; $pets=accessible_pets($user);
page_start(ucfirst($page),$user);
if($page==='settings' && $user['role']==='owner') { db()->exec("CREATE TABLE IF NOT EXISTS veterinarian_applications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,first_name VARCHAR(80) NOT NULL,last_name VARCHAR(80) NOT NULL,professional_email VARCHAR(190) NOT NULL,license_number VARCHAR(120) NOT NULL,licensing_country VARCHAR(100) NOT NULL,qualification VARCHAR(180) NOT NULL,years_experience VARCHAR(40) NOT NULL,clinic_name VARCHAR(180) NOT NULL,clinic_address VARCHAR(255) NOT NULL,verification_notes TEXT NULL,status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_vet_application_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB"); $vetApplication=stmt('SELECT * FROM veterinarian_applications WHERE user_id=? ORDER BY id DESC LIMIT 1',[$user['id']])->fetch(); }
if($page==='settings') { ?>
  <section class="hero compact"><div><p class="eyebrow">Account settings</p><h1>Your profile</h1><p>Manage your personal details and account security.</p></div></section>
  <section class="settings-grid"><form method="post" class="form-card"><h2>Profile details</h2><?php form_token(); ?><input type="hidden" name="action" value="profile_update"><input type="hidden" name="return" value="settings"><label>First name<input name="first_name" value="<?=e($user['first_name']??explode(' ',$user['name'])[0])?>" required></label><label>Last name<input name="last_name" value="<?=e($user['last_name']??'')?>" required></label><label>Email<input value="<?=e($user['email'])?>" disabled></label><label>Nearest town<input name="town" value="<?=e($user['town']??'')?>"></label><label>Contact number<input name="phone" value="<?=e($user['phone']??'')?>"></label><button>Save profile</button></form><div class="settings-side"><section class="card account-state"><p class="eyebrow">Account status</p><h2><?= $user['role']==='vet'?'Veterinarian account':'Normal owner account' ?></h2><p><?= $user['role']==='vet'?'You can access shared pets and create treatment plans.':'You can manage your own pet profiles and care records.' ?></p></section><section class="card device-notif-card"><p class="eyebrow">Device alerts</p><h2>Phone notifications</h2><p id="notif-perm-status" class="form-hint">Receive real-time alerts directly on your phone or desktop.</p><div class="device-notif-actions"><button type="button" id="enable-phone-notifs">Enable notifications</button><button type="button" id="test-phone-notif" class="outline">Send test alert</button></div></section><?php if($user['role']==='owner'): ?><?php if(($vetApplication['status']??'')==='pending'): ?><section class="card application-status"><p class="eyebrow">Veterinarian application</p><h2>Application under review</h2><p>We received your application. If we need more information, please contact <a href="mailto:support@pawpath.local">support@pawpath.local</a>.</p></section><?php else: ?><details class="form-card"><summary>Apply for veterinarian</summary><p class="form-hint">Please provide details we can use to verify that you are a licensed veterinarian.</p><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="vet_application_submit"><input type="hidden" name="return" value="settings"><label>First name<input name="first_name" required></label><label>Last name<input name="last_name" required></label><label>Professional email<input name="professional_email" type="email" required></label><label>License number<input name="license_number" required></label><label>Licensing country / authority<input name="licensing_country" required></label><label>Qualification<input name="qualification" required placeholder="DVM, BVSc, etc."></label><label>Years of experience<input name="years_experience" required></label><label>Clinic or hospital name<input name="clinic_name" required></label><label>Clinic address<input name="clinic_address" required></label><label>Verification notes<textarea name="verification_notes" placeholder="Registration details, website, or anything that helps verification"></textarea></label><button>Send application</button></form></details><?php endif; ?><?php endif; ?><form method="post" class="form-card"><h2>Change password</h2><?php form_token(); ?><input type="hidden" name="action" value="password_change"><input type="hidden" name="return" value="settings"><?php if(!empty($user['password_hash'])): ?><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><?php endif; ?><label>New password<input type="password" name="new_password" minlength="6" required autocomplete="new-password"></label><label>Confirm new password<input type="password" name="confirm_password" minlength="6" required autocomplete="new-password"></label><button>Change password</button></form><details class="form-card danger-zone"><summary>Delete account</summary><p class="form-hint">Permanently delete your account, pet profiles, and related records. This cannot be undone.</p><form method="post" onsubmit="return confirm('Permanently delete your account and all related data? This cannot be undone.')"><?php form_token(); ?><input type="hidden" name="action" value="account_delete"><input type="hidden" name="return" value="settings"><?php if(!empty($user['password_hash'])): ?><label>Enter your password to confirm<input type="password" name="password" required autocomplete="current-password" placeholder="Current password"></label><?php else: ?><label>Type DELETE to confirm<input name="confirm_delete" required autocomplete="off" placeholder="DELETE"></label><?php endif; ?><button class="danger">Delete my account</button></form></details></div></section>
<?php } elseif($page==='market') {
  $marketCategories = [
    'veterinarian' => ['tag' => 'Trusted Clinics', 'title' => 'Veterinarian', 'desc' => 'Find verified veterinary hospitals and licensed clinics across Sri Lanka for checkups, vaccinations and urgent care.', 'img' => 'assets/resoures/market-veterinarian.jpg', 'href' => 'index.php?page=clinics', 'cta' => 'Find clinics →', 'featured' => true],
    'buy-pets' => ['tag' => 'Companions', 'title' => 'Buy Pets', 'desc' => 'Discover healthy puppies, kittens, birds and small companions from trusted breeders and local rescues.', 'img' => 'assets/resoures/market-buy-pets.jpg', 'featured' => true],
    'toys' => ['tag' => 'Play & Enrichment', 'title' => 'Toys', 'desc' => 'Durable chew toys, interactive puzzles, ropes and plush favorites to keep pets active and joyful.', 'img' => 'assets/resoures/market-toys.jpg', 'featured' => false],
    'foods' => ['tag' => 'Nutrition', 'title' => 'Foods', 'desc' => 'Balanced kibble, wet food, organic treats and vet-recommended diets for every stage of life.', 'img' => 'assets/resoures/market-foods.jpg', 'featured' => false],
    'tournaments' => ['tag' => 'Events & Shows', 'title' => 'Tournaments', 'desc' => 'Join local agility competitions, dog shows, community walks and friendly pet tournaments near you.', 'img' => 'assets/resoures/market-tournaments.jpg', 'featured' => false],
    'medical' => ['tag' => 'Care & Pharmacy', 'title' => 'Medical', 'desc' => 'Essential flea & tick treatments, supplements, first-aid kits and vet-approved care supplies.', 'img' => 'assets/resoures/market-medical.jpg', 'featured' => false],
  ];
  $selectedSlug = $_GET['category'] ?? '';
  if ($selectedSlug && $selectedSlug !== 'veterinarian' && isset($marketCategories[$selectedSlug])) {
    $cat = $marketCategories[$selectedSlug]; ?>
  <section class="market-banner" style="background-image:linear-gradient(95deg,rgba(24,52,45,.88) 0%,rgba(24,52,45,.56) 55%,rgba(24,52,45,.18) 100%),url('<?=e($cat['img'])?>')">
    <div><a class="market-back" href="index.php?page=market">← Back to Pet Market</a><p class="eyebrow"><?=e($cat['tag'])?></p><h1><?=e($cat['title'])?></h1><p><?=e($cat['desc'])?></p></div>
  </section>
  <section class="card market-empty-detail">
    <p class="eyebrow">Coming soon</p>
    <h2><?=e($cat['title'])?> listings are being curated</h2>
    <p>Verified listings, pricing and seller details for <?=e(strtolower($cat['title']))?> will appear here soon.</p>
    <a class="market-cta-btn" href="index.php?page=market">Browse all categories</a>
  </section>
  <?php } else { ?>
  <section class="market-grid">
    <?php foreach ($marketCategories as $slug => $cat): ?>
    <a class="market-card<?=$cat['featured']?' featured':''?>" href="<?=e($cat['href'] ?? ('index.php?page=market&category='.$slug))?>" style="background-image:linear-gradient(95deg,rgba(24,52,45,.88) 0%,rgba(24,52,45,.56) 52%,rgba(24,52,45,.12) 100%),url('<?=e($cat['img'])?>')">
      <div class="market-card-content">
        <span class="market-tag"><?=e($cat['tag'])?></span>
        <h2><?=e($cat['title'])?></h2>
        <p><?=e($cat['desc'])?></p>
        <span class="market-action"><?=e($cat['cta'] ?? 'Explore →')?></span>
      </div>
    </a>
    <?php endforeach; ?>
  </section>
  <?php } ?>
<?php } elseif($page==='calendar') { require __DIR__.'/calendar_view.php'; ?>
<?php } elseif($page==='bookings') {
  $timeSlots = ['09:00 AM','10:00 AM','11:00 AM','01:00 PM','02:00 PM','03:00 PM','04:00 PM','05:00 PM'];
  if ($user['role']==='vet') {
    $allBookings = stmt('SELECT b.*,c.name clinic_name,c.clinic_code,c.doctor_name,c.phone clinic_phone,u.name owner_name,u.email owner_email,u.phone owner_phone,u.town owner_town,p.name pet_name,p.species pet_species,p.breed pet_breed,p.date_of_birth pet_dob,p.gender pet_gender,p.weight_kg pet_weight FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id JOIN users u ON u.id=b.user_id LEFT JOIN pets p ON p.id=b.pet_id WHERE c.vet_id=? ORDER BY b.preferred_date ASC, b.id DESC',[$user['id']])->fetchAll();
    $myClinicCount = (int)stmt('SELECT COUNT(*) FROM clinics WHERE vet_id=?',[$user['id']])->fetchColumn();
    $pendingBookings = array_values(array_filter($allBookings, fn($b)=>$b['status']==='Pending'));
    $approvedBookings = array_values(array_filter($allBookings, fn($b)=>$b['status']==='Approved'));
    $closedBookings = array_values(array_filter($allBookings, fn($b)=>in_array($b['status'],['Rejected','Cancelled'],true)));
    $pendingReschedules = count(array_filter($approvedBookings, fn($b)=>$b['reschedule_status']==='Pending'));
    $renderPetClinical = function(array $b) use ($user): void {
      $pid = (int)($b['pet_id'] ?? 0);
      if (!$pid) {
        echo '<div class="clinical-box"><p class="muted">No specific pet was attached to this booking.</p></div>';
        return;
      }
      $lastPlan = stmt('SELECT title,instructions,follow_up_on,created_at FROM treatment_plans WHERE pet_id=? ORDER BY id DESC LIMIT 1',[$pid])->fetch();
      $lastRec = stmt('SELECT visit_date,record_type,title,notes FROM medical_records WHERE pet_id=? ORDER BY visit_date DESC, id DESC LIMIT 1',[$pid])->fetch();
      $vaxList = stmt('SELECT vaccine_name,administered_on,due_on,clinic FROM vaccinations WHERE pet_id=? ORDER BY administered_on DESC, id DESC LIMIT 5',[$pid])->fetchAll();
      $hasShare = (bool)stmt('SELECT 1 FROM pet_access WHERE pet_id=? AND vet_id=?',[$pid,$user['id']])->fetch();
      ?>
      <div class="pet-clinical-grid">
        <div class="clinical-box">
          <h4>Pet Profile</h4>
          <p><strong><?=e($b['pet_name'])?></strong> (<?=e($b['pet_species'])?><?= !empty($b['pet_breed']) ? ' · '.e($b['pet_breed']) : '' ?>)</p>
          <p class="muted">Gender: <?=e($b['pet_gender'] ?? 'Unknown')?><?= !empty($b['pet_weight']) ? ' · Weight: '.e((string)$b['pet_weight']).' kg' : '' ?><?= !empty($b['pet_dob']) ? ' · DOB: '.date_label($b['pet_dob']) : '' ?></p>
          <?php if($hasShare): ?><a class="cal-event-link" href="index.php?page=pet&id=<?=$pid?>">Open full pet profile →</a><?php endif; ?>
        </div>
        <div class="clinical-box">
          <h4>Last Treatment / Condition</h4>
          <?php if($lastPlan): ?>
            <p><strong>Plan:</strong> <?=e($lastPlan['title'])?> <small style="display:inline">(<?=date('d M Y', strtotime($lastPlan['created_at']))?>)</small></p>
            <p class="muted"><?=nl2br(e($lastPlan['instructions']))?></p>
          <?php endif; ?>
          <?php if($lastRec): ?>
            <p style="margin-top:6px"><strong><?=e($lastRec['record_type'])?>:</strong> <?=e($lastRec['title'])?> (<?=date_label($lastRec['visit_date'])?>)</p>
            <p class="muted"><?=nl2br(e($lastRec['notes']))?></p>
          <?php endif; ?>
          <?php if(!$lastPlan && !$lastRec): ?><p class="muted">No previous treatment or medical condition recorded.</p><?php endif; ?>
        </div>
        <div class="clinical-box">
          <h4>Vaccines Used</h4>
          <?php if($vaxList): ?>
            <ul class="vax-mini-list">
              <?php foreach($vaxList as $vx): ?>
              <li><strong><?=e($vx['vaccine_name'])?></strong> — <?=date_label($vx['administered_on'])?><?= !empty($vx['due_on']) ? ' · Next due '.date_label($vx['due_on']) : '' ?></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted">No vaccinations recorded yet.</p><?php endif; ?>
        </div>
      </div>
      <?php
    };
    ?>
  <section class="hero compact"><div><p class="eyebrow">Veterinarian clinic bookings</p><h1>Clinic appointments</h1><p>Click any booking to view full customer details, pet profile, last treatment/condition, and vaccines used.</p></div><div class="hero-stat"><strong><?=count($pendingBookings)?></strong><span>pending</span></div></section>
  <?php if(!$myClinicCount): ?>
  <div class="card empty"><h3>No clinics linked to your account yet</h3><p>Add your clinic in the Clinics page so customers can book directly with you.</p><a class="market-cta-btn" href="index.php?page=clinics">Add my clinic</a></div>
  <?php endif; ?>

  <section class="booking-section">
    <div class="section-title"><div><p class="eyebrow">Action required</p><h2>Pending bookings (<?=count($pendingBookings)?>)</h2></div></div>
    <div class="bookings-list">
      <?php foreach($pendingBookings as $b): ?>
      <details class="card booking-approved-card">
        <summary class="approved-summary">
          <div class="approved-summary-main">
            <div class="clinic-meta">
              <span class="booking-status status-pending">Pending</span>
              <?php if(!empty($b['clinic_code'])): ?><span class="clinic-code"><?=e($b['clinic_code'])?></span><?php endif; ?>
            </div>
            <h3><?=e($b['clinic_name'])?> — <?=e($b['owner_name'])?><?= !empty($b['pet_name']) ? ' ('.e($b['pet_name']).')' : '' ?></h3>
            <p class="booking-when"><strong><?=date_label($b['preferred_date'])?></strong> · <?=e($b['preferred_time'])?> · <?=e($b['reason'])?></p>
          </div>
          <span class="summary-chevron">View details ▾</span>
        </summary>
        <div class="approved-body">
          <div class="customer-box">
            <strong>Customer details:</strong> <?=e($b['owner_name'])?> · <a href="mailto:<?=e($b['owner_email'])?>"><?=e($b['owner_email'])?></a><?php if(!empty($b['owner_phone'])): ?> · <a href="tel:<?=e($b['owner_phone'])?>"><?=e($b['owner_phone'])?></a><?php endif; ?><?php if(!empty($b['owner_town'])): ?> · <?=e($b['owner_town'])?><?php endif; ?>
          </div>
          <?php if(!empty($b['notes'])): ?><p class="booking-notes"><strong>Booking note:</strong> <?=nl2br(e($b['notes']))?></p><?php endif; ?>
          <?php $renderPetClinical($b); ?>
          <div class="reschedule-vet-actions" style="margin-top:14px">
            <form method="post"><?php form_token(); ?><input type="hidden" name="action" value="booking_approve"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><button class="small">Approve</button></form>
            <details class="inline-action">
              <summary class="danger-btn">Reject</summary>
              <form method="post" class="inline-action-form"><?php form_token(); ?><input type="hidden" name="action" value="booking_reject"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><textarea name="reject_reason" placeholder="Reason for rejecting (optional)"></textarea><button class="danger small">Confirm reject</button></form>
            </details>
          </div>
        </div>
      </details>
      <?php endforeach; if(!$pendingBookings): ?><p class="empty card">No pending bookings right now.</p><?php endif; ?>
    </div>
  </section>

  <section class="booking-section">
    <div class="section-title"><div><p class="eyebrow">Confirmed schedule</p><h2>Approved appointments (<?=count($approvedBookings)?>)<?php if($pendingReschedules): ?> <span class="count-alert-dot" title="<?=$pendingReschedules?> reschedule request(s)"></span><?php endif; ?></h2></div></div>
    <div class="bookings-list">
      <?php foreach($approvedBookings as $b): $hasReq = ($b['reschedule_status']==='Pending'); ?>
      <details class="card booking-approved-card<?=$hasReq?' has-alert':''?>" <?=$hasReq?'open':''?>>
        <summary class="approved-summary">
          <div class="approved-summary-main">
            <div class="clinic-meta">
              <span class="booking-status status-approved">Approved</span>
              <?php if($hasReq): ?><span class="alert-pill"><span class="red-dot"></span>Time change requested</span><?php elseif($b['reschedule_status']==='Approved'): ?><span class="booking-status status-approved">Rescheduled</span><?php elseif($b['reschedule_status']==='Rejected'): ?><span class="booking-status status-rejected">Change rejected</span><?php endif; ?>
              <?php if(!empty($b['clinic_code'])): ?><span class="clinic-code"><?=e($b['clinic_code'])?></span><?php endif; ?>
            </div>
            <h3><?=e($b['clinic_name'])?> — <?=e($b['owner_name'])?></h3>
            <p class="booking-when"><strong><?=date_label($b['preferred_date'])?></strong> · <?=e($b['preferred_time'])?> · <?=e($b['reason'])?></p>
          </div>
          <span class="summary-chevron">Details ▾</span>
        </summary>
        <div class="approved-body">
          <div class="customer-box">
            <strong>Customer details:</strong> <?=e($b['owner_name'])?> · <a href="mailto:<?=e($b['owner_email'])?>"><?=e($b['owner_email'])?></a><?php if(!empty($b['owner_phone'])): ?> · <a href="tel:<?=e($b['owner_phone'])?>"><?=e($b['owner_phone'])?></a><?php endif; ?><?php if(!empty($b['owner_town'])): ?> · <?=e($b['owner_town'])?><?php endif; ?>
          </div>
          <?php if(!empty($b['notes'])): ?><p class="booking-notes"><?=nl2br(e($b['notes']))?></p><?php endif; ?>
          <?php $renderPetClinical($b); ?>
          <?php if($b['reschedule_status']!=='None'): ?>
          <div class="reschedule-box status-border-<?=strtolower($b['reschedule_status'])?>">
            <div class="clinic-meta">
              <strong>Appointment time change request</strong>
              <span class="booking-status status-<?=strtolower($b['reschedule_status'])?>"><?=e($b['reschedule_status'])?></span>
            </div>
            <p><strong>Requested:</strong> <?=date_label($b['reschedule_date'])?> at <?=e($b['reschedule_time'])?></p>
            <?php if(!empty($b['reschedule_message'])): ?><p><strong>Message:</strong> <?=nl2br(e($b['reschedule_message']))?></p><?php endif; ?>
            <?php if(!empty($b['reschedule_reply'])): ?><p class="muted"><strong>Your response:</strong> <?=nl2br(e($b['reschedule_reply']))?></p><?php endif; ?>
            <?php if($hasReq): ?>
            <div class="reschedule-vet-actions">
              <form method="post"><?php form_token(); ?><input type="hidden" name="action" value="booking_reschedule_approve"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><button class="small">Approve new time</button></form>
              <form method="post" class="reject-reason-form"><?php form_token(); ?><input type="hidden" name="action" value="booking_reschedule_reject"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><input name="reschedule_reply" placeholder="Reason for rejecting time change" required><button class="danger small">Reject change</button></form>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </details>
      <?php endforeach; if(!$approvedBookings): ?><p class="empty card">No approved appointments yet.</p><?php endif; ?>
    </div>
  </section>

  <?php if($closedBookings): ?>
  <section class="booking-section">
    <div class="section-title"><div><p class="eyebrow">History</p><h2>Rejected &amp; cancelled (<?=count($closedBookings)?>)</h2></div></div>
    <div class="bookings-list">
      <?php foreach($closedBookings as $b): ?>
      <article class="card booking-card muted-card">
        <div class="booking-main">
          <div class="clinic-meta">
            <span class="booking-status status-<?=strtolower($b['status'])?>"><?=e($b['status'])?></span>
            <?php if(!empty($b['clinic_code'])): ?><span class="clinic-code"><?=e($b['clinic_code'])?></span><?php endif; ?>
          </div>
          <h3><?=e($b['clinic_name'])?> — <?=e($b['owner_name'])?></h3>
          <p class="booking-when"><?=date_label($b['preferred_date'])?> · <?=e($b['preferred_time'])?> · <?=e($b['reason'])?></p>
          <?php if(!empty($b['vet_reject_reason'])): ?><p class="booking-notes"><strong>Reason:</strong> <?=nl2br(e($b['vet_reject_reason']))?></p><?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
  <?php } else {
    $bookings = stmt('SELECT b.*,c.name clinic_name,c.clinic_code,c.doctor_name,c.phone clinic_phone,p.name pet_name FROM clinic_bookings b JOIN clinics c ON c.id=b.clinic_id LEFT JOIN pets p ON p.id=b.pet_id WHERE b.user_id=? ORDER BY b.preferred_date DESC, b.id DESC',[$user['id']])->fetchAll(); ?>
  <section class="hero compact"><div><p class="eyebrow">Clinic appointments</p><h1>My bookings</h1><p>Track booking status, adjust pending dates, or request a time change for approved visits.</p></div></section>
  <section class="bookings-list">
    <?php foreach($bookings as $b): ?>
    <article class="card booking-card owner-booking">
      <div class="booking-main">
        <div class="clinic-meta">
          <span class="booking-status status-<?=strtolower($b['status'])?>"><?=e($b['status'])?></span>
          <?php if(!empty($b['clinic_code'])): ?><span class="clinic-code"><?=e($b['clinic_code'])?></span><?php endif; ?>
        </div>
        <h3><?=e($b['clinic_name'])?></h3>
        <?php if(!empty($b['doctor_name'])): ?><p class="clinic-doctor"><?=e($b['doctor_name'])?></p><?php endif; ?>
        <p class="booking-when"><strong><?=date_label($b['preferred_date'])?></strong> · <?=e($b['preferred_time'])?> · <?=e($b['reason'])?></p>
        <?php if(!empty($b['pet_name'])): ?><p class="muted">Pet: <?=e($b['pet_name'])?></p><?php endif; ?>
        <?php if(!empty($b['notes'])): ?><p class="booking-notes"><?=nl2br(e($b['notes']))?></p><?php endif; ?>
        <?php if($b['status']==='Rejected' && !empty($b['vet_reject_reason'])): ?><p class="booking-notes reject-note"><strong>Rejection reason:</strong> <?=nl2br(e($b['vet_reject_reason']))?></p><?php endif; ?>

        <?php if($b['status']==='Pending'): ?>
        <div class="owner-inline-controls">
          <details class="inline-action">
            <summary class="outline-btn">Change date &amp; time</summary>
            <form method="post" class="inline-action-form grid-2"><?php form_token(); ?><input type="hidden" name="action" value="booking_update"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><label>New date<input type="date" name="preferred_date" min="<?=date('Y-m-d')?>" value="<?=e($b['preferred_date'])?>" required></label><label>New time<select name="preferred_time" required><?php foreach($timeSlots as $slot): ?><option <?=$b['preferred_time']===$slot?'selected':''?>><?=$slot?></option><?php endforeach; ?></select></label><button class="small">Save date &amp; time</button></form>
          </details>
          <form method="post" onsubmit="return confirm('Cancel this booking?')"><?php form_token(); ?><input type="hidden" name="action" value="booking_cancel"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><button class="danger small">Cancel</button></form>
        </div>
        <?php elseif($b['status']==='Approved'): ?>
          <?php if($b['reschedule_status']!=='None'): ?>
          <div class="reschedule-box status-border-<?=strtolower($b['reschedule_status'])?>">
            <div class="clinic-meta">
              <strong>Time change request</strong>
              <span class="booking-status status-<?=strtolower($b['reschedule_status'])?>"><?=e($b['reschedule_status'])?></span>
            </div>
            <p><strong>Requested:</strong> <?=date_label($b['reschedule_date'])?> at <?=e($b['reschedule_time'])?></p>
            <?php if(!empty($b['reschedule_message'])): ?><p><strong>Your message:</strong> <?=nl2br(e($b['reschedule_message']))?></p><?php endif; ?>
            <?php if(!empty($b['reschedule_reply'])): ?><p class="muted"><strong>Veterinarian note:</strong> <?=nl2br(e($b['reschedule_reply']))?></p><?php endif; ?>
          </div>
          <?php endif; ?>
          <?php if($b['reschedule_status']!=='Pending'): ?>
          <details class="inline-action" style="margin-top:12px">
            <summary class="outline-btn">Request date/time change</summary>
            <form method="post" class="inline-action-form"><?php form_token(); ?><input type="hidden" name="action" value="booking_reschedule_request"><input type="hidden" name="booking_id" value="<?=$b['id']?>"><input type="hidden" name="return" value="bookings"><p class="form-hint">Approved appointments cannot be edited directly. Send a request to your veterinarian.</p><div class="grid-2"><label>Requested date<input type="date" name="reschedule_date" min="<?=date('Y-m-d')?>" value="<?=e($b['preferred_date'])?>" required></label><label>Requested time<select name="reschedule_time" required><?php foreach($timeSlots as $slot): ?><option <?=$b['preferred_time']===$slot?'selected':''?>><?=$slot?></option><?php endforeach; ?></select></label></div><label>Message to veterinarian<textarea name="reschedule_message" placeholder="Explain why you need to move this appointment"></textarea></label><button class="small">Send request</button></form>
          </details>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
    <?php if(!$bookings): ?>
    <div class="empty card">
      <h3>No bookings yet</h3>
      <p>Visit the Clinics page to book an appointment.</p>
      <a class="market-cta-btn" href="index.php?page=clinics">Browse clinics</a>
    </div>
    <?php endif; ?>
  </section>
  <?php } ?>
<?php } elseif($page==='clinics') { $q=trim($_GET['q']??''); $like='%'.$q.'%'; $clinics=stmt('SELECT * FROM clinics WHERE name LIKE ? OR clinic_code LIKE ? OR doctor_name LIKE ? OR city LIKE ? OR district LIKE ? OR address LIKE ? ORDER BY district,name',[$like,$like,$like,$like,$like,$like])->fetchAll(); $myClinics=$user['role']==='vet'?stmt('SELECT * FROM clinics WHERE vet_id=? ORDER BY id DESC',[$user['id']])->fetchAll():[]; ?>
  <section class="hero compact"><div><p class="eyebrow">Sri Lanka clinic directory</p><h1>Find care near you</h1><p>Search by doctor name, clinic ID, city, or district.</p></div></section>
  <?php if($user['role']==='vet'):
    $pendingClinicReqs = stmt("SELECT clinic_id FROM clinic_requests WHERE vet_id=? AND status='Pending'",[$user['id']])->fetchAll(PDO::FETCH_COLUMN);
  ?>
  <section class="vet-clinics-panel card">
    <div class="section-title"><div><p class="eyebrow">Veterinarian clinic list</p><h2>My clinics (<?=count($myClinics)?>)</h2></div><a class="outline-btn" href="index.php?page=bookings">View bookings</a></div>
    <?php if($myClinics): ?>
    <div class="cards clinics my-clinics-grid"><?php foreach($myClinics as $mc): $isReqPending = in_array($mc['id'], $pendingClinicReqs); ?><article class="card"><div class="clinic-meta"><p class="tag"><?=e($mc['district'])?></p><span class="clinic-code"><?=e($mc['clinic_code'])?></span></div><h3><?=e($mc['name'])?></h3><p class="clinic-doctor"><?=e($mc['doctor_name'])?></p><p class="muted"><?=e($mc['address'])?></p><div class="clinic-actions"><a href="tel:<?=e($mc['phone'])?>"><?=e($mc['phone'])?></a><?php if($isReqPending): ?><span class="booking-status status-pending">Removal pending</span><?php else: ?><details class="inline-action"><summary class="danger-btn">Request removal</summary><form method="post" class="inline-action-form"><?php form_token(); ?><input type="hidden" name="action" value="clinic_delete_request"><input type="hidden" name="clinic_id" value="<?=$mc['id']?>"><input type="hidden" name="return" value="clinics"><textarea name="reason" placeholder="Reason for removing clinic (optional)"></textarea><button class="danger small">Send to Admin</button></form></details><?php endif; ?></div></article><?php endforeach; ?></div>
    <?php else: ?><p class="empty">You haven't added any clinics yet. Add one below so customers can book appointments directly with you.</p><?php endif; ?>
    <details class="form-card add-clinic-card"><summary>+ Add my clinic</summary><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="clinic_create"><input type="hidden" name="return" value="clinics"><div class="grid-2"><label>Clinic name<input name="name" required placeholder="e.g. Happy Paws Veterinary Clinic"></label><label>Doctor name<input name="doctor_name" value="<?=e($user['name'])?>" required></label><label>City<input name="city" required></label><label>District<input name="district" required></label><label>Address<input name="address" required></label><label>Phone<input name="phone" required></label></div><button>Add clinic</button></form></details>
  </section>
  <?php endif; ?>
  <form class="search" method="get"><input type="hidden" name="page" value="clinics"><input name="q" value="<?=e($q)?>" placeholder="Search doctor name, clinic ID (CLN-001), or location..."><button>Search</button></form>
  <div class="cards clinics"><?php foreach($clinics as $c): ?><article class="card"><div class="clinic-meta"><p class="tag"><?=e($c['district'])?></p><?php if(!empty($c['clinic_code'])): ?><span class="clinic-code"><?=e($c['clinic_code'])?></span><?php endif; ?></div><h3><?=e($c['name'])?></h3><?php if(!empty($c['doctor_name'])): ?><p class="clinic-doctor"><?=e($c['doctor_name'])?></p><?php endif; ?><p class="muted"><?=e($c['address'])?></p><div class="clinic-actions"><a href="tel:<?=e($c['phone'])?>"><?=e($c['phone'])?></a><?php if($user['role']==='owner'): ?><button type="button" class="small" data-book-clinic="<?=$c['id']?>" data-clinic-name="<?=e($c['name'])?>">Book</button><?php endif; ?></div></article><?php endforeach; if(!$clinics): ?><p>No clinics matched your search.</p><?php endif; ?></div>
  <?php if($user['role']==='owner'): ?><dialog id="book-clinic-modal"><form method="post" class="modal-form"><?php form_token(); ?><input type="hidden" name="action" value="clinic_book"><input type="hidden" name="return" value="clinics"><input type="hidden" name="clinic_id" id="book-clinic-id" value=""><div class="modal-head"><h2 id="book-clinic-title">Book appointment</h2><button type="button" class="close">×</button></div><?php if($pets): ?><label>Pet<select name="pet_id"><option value="">Select a pet (optional)</option><?php pet_options($pets); ?></select></label><?php endif; ?><label>Preferred date<input type="date" name="preferred_date" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d')?>" required></label><label>Preferred time<select name="preferred_time" required><option>09:00 AM</option><option>10:00 AM</option><option>11:00 AM</option><option>01:00 PM</option><option>02:00 PM</option><option>03:00 PM</option><option>04:00 PM</option><option>05:00 PM</option></select></label><label>Reason for visit<select name="reason" required><option>General checkup</option><option>Vaccination</option><option>Illness / injury</option><option>Follow-up</option><option>Dental / grooming</option><option>Other</option></select></label><label>Notes<textarea name="notes" placeholder="Any symptoms or details for the clinic (optional)"></textarea></label><button>Confirm booking</button></form></dialog><?php endif; ?>
<?php } elseif($page==='pet' && ($pet=pet_for_user((int)($_GET['id']??0),$user))) { $records=stmt('SELECT r.*,u.name author FROM medical_records r JOIN users u ON u.id=r.author_id WHERE pet_id=? ORDER BY visit_date DESC',[$pet['id']])->fetchAll(); $vax=stmt('SELECT * FROM vaccinations WHERE pet_id=? ORDER BY administered_on DESC',[$pet['id']])->fetchAll(); $plans=stmt('SELECT pl.*,u.name vet FROM treatment_plans pl JOIN users u ON u.id=pl.vet_id WHERE pet_id=? ORDER BY pl.created_at DESC',[$pet['id']])->fetchAll(); $updates=stmt('SELECT * FROM recovery_updates WHERE pet_id=? ORDER BY created_at DESC',[$pet['id']])->fetchAll(); $access=$user['role']==='owner'?stmt('SELECT u.* FROM pet_access a JOIN users u ON u.id=a.vet_id WHERE a.pet_id=?',[$pet['id']])->fetchAll():[]; ?>
  <div class="pet-head"><a class="back" href="index.php">← Dashboard</a><div><p class="eyebrow"><?=e($pet['species'])?> profile</p><h1><?=e($pet['name'])?></h1><p><?=e($pet['breed']?:'Breed not recorded')?> · <?=e($pet['gender'])?> · <?=e($pet['weight_kg']?:'?')?> kg</p><?php if($user['role']==='owner'): ?><details class="inline-action" style="margin-top:10px"><summary class="outline-btn">Change profile photo</summary><form method="post" enctype="multipart/form-data" class="inline-action-form"><?php form_token(); ?><input type="hidden" name="action" value="pet_photo"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Take or choose photo (JPG, PNG, WEBP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><button class="small">Update photo</button></form></details><?php endif; ?></div><span class="pet-mark"><?php if(!empty($pet['photo_path'])): ?><img src="<?=e($pet['photo_path'])?>" alt="<?=e($pet['name'])?>"><?php else: ?><?=e(strtoupper(substr($pet['name'],0,1)))?><?php endif; ?></span></div>
  <div class="tabs"><a href="#records">Medical records</a><a href="#vaccines">Vaccinations</a><a href="#plans">Treatment</a><a href="#updates">Recovery</a></div>
  <section id="records" class="split"><div><div class="section-title"><h2>Medical history</h2></div><?php foreach($records as $r): ?><article class="timeline"><span></span><div><p class="muted"><?=date_label($r['visit_date'])?> · <?=e($r['record_type'])?> · <?=e($r['author'])?></p><h3><?=e($r['title'])?></h3><p><?=nl2br(e($r['notes']))?></p><?php if($r['attachment_path']): ?><a href="<?=e($r['attachment_path'])?>" target="_blank">Open attachment</a><?php endif; ?><?php if((int)$r['author_id']===(int)$user['id']): ?><details class="inline-edit"><summary>Correct my entry</summary><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="record_edit"><input type="hidden" name="record_id" value="<?=$r['id']?>"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Title<input name="title" value="<?=e($r['title'])?>" required></label><label>Date<input name="visit_date" type="date" value="<?=e($r['visit_date'])?>" required></label><label>Type<select name="record_type"><?php foreach(['Visit','Treatment','Prescription','Allergy','Note'] as $type): ?><option <?=$r['record_type']===$type?'selected':''?>><?=$type?></option><?php endforeach; ?></select></label><label>Notes<textarea name="notes" required><?=e($r['notes'])?></textarea></label><button class="small">Save correction</button></form></details><?php endif; ?></div></article><?php endforeach; if(!$records): ?><p class="empty">No medical records yet.</p><?php endif; ?></div><details class="form-card" open><summary>Add medical record</summary><form method="post" enctype="multipart/form-data"><?php form_token(); ?><input type="hidden" name="action" value="record_add"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Title<input name="title" required></label><label>Visit date<input type="date" name="visit_date" value="<?=date('Y-m-d')?>" required></label><label>Type<select name="record_type"><option>Visit</option><option>Treatment</option><option>Prescription</option><option>Allergy</option><option>Note</option></select></label><label>Clinical notes<textarea name="notes" required></textarea></label><label>Report (PDF/JPG/PNG, max 5 MB)<input type="file" name="attachment" accept=".pdf,image/png,image/jpeg"></label><button>Add record</button></form></details></section>
  <section id="vaccines" class="split"><div><h2>Vaccinations</h2><div class="table-wrap"><table><thead><tr><th>Vaccine</th><th>Given</th><th>Next due</th><th>Clinic</th></tr></thead><tbody><?php foreach($vax as $v): ?><tr><td><?=e($v['vaccine_name'])?></td><td><?=date_label($v['administered_on'])?></td><td><?=date_label($v['due_on'])?></td><td><?=e($v['clinic'])?></td></tr><?php endforeach; ?></tbody></table></div></div><details class="form-card"><summary>Add vaccination</summary><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="vaccination_add"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Vaccine name<input name="vaccine_name" required></label><label>Administration date<input type="date" name="administered_on" value="<?=date('Y-m-d')?>" required></label><label>Next due date<input type="date" name="due_on"></label><label>Clinic<input name="clinic"></label><label>Notes<textarea name="notes"></textarea></label><button>Save vaccination</button></form></details></section>
  <section id="plans"><h2>Treatment plans</h2><?php foreach($plans as $pl): $tasks=stmt('SELECT * FROM treatment_tasks WHERE plan_id=? ORDER BY id',[$pl['id']])->fetchAll(); ?><article class="plan"><div><p class="tag">From Dr. <?=e($pl['vet'])?><?= $pl['follow_up_on']?' · Follow-up '.date_label($pl['follow_up_on']):'' ?></p><h3><?=e($pl['title'])?></h3><p><?=nl2br(e($pl['instructions']))?></p></div><ul class="tasks"><?php foreach($tasks as $t): ?><li class="<?=strtolower($t['status'])?>"><div><strong><?=e($t['title'])?></strong><small><?=e($t['instructions'])?><?= $t['due_on']?' · Due '.date_label($t['due_on']):'' ?></small></div><?php if($user['role']==='owner' && $t['status']==='Pending'): ?><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="task_complete"><input type="hidden" name="task_id" value="<?=$t['id']?>"><input type="hidden" name="return" value="pet"><button class="small">Complete</button></form><?php endif; ?></li><?php endforeach; ?></ul></article><?php endforeach; if(!$plans): ?><p class="empty">No treatment plan has been assigned.</p><?php endif; ?></section>
  <section id="updates" class="split"><div><h2>Recovery updates</h2><?php foreach($updates as $u): ?><article class="update"><p class="muted"><?=date('d M Y H:i',strtotime($u['created_at']))?></p><p><?=nl2br(e($u['message']))?></p><?php if($u['photo_path']): ?><img src="<?=e($u['photo_path'])?>" alt="Recovery update photo"><?php endif; ?><?php if($u['vet_reply']): ?><div class="reply"><strong>Veterinarian follow-up</strong><p><?=nl2br(e($u['vet_reply']))?></p></div><?php elseif($user['role']==='vet'): ?><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="recovery_reply"><input type="hidden" name="update_id" value="<?=$u['id']?>"><input type="hidden" name="return" value="pet"><textarea name="reply" placeholder="Add follow-up instructions" required></textarea><button class="small">Send instruction</button></form><?php endif; ?></article><?php endforeach; ?></div><?php if($user['role']==='owner'): ?><details class="form-card"><summary>Share recovery progress</summary><form method="post" enctype="multipart/form-data"><?php form_token(); ?><input type="hidden" name="action" value="recovery_add"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Update<textarea name="message" required placeholder="How is your pet doing today?"></textarea></label><label>Photo (JPG, PNG or WEBP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><button>Send update</button></form></details><?php endif; ?></section>
  <?php if($user['role']==='owner'): ?><section class="split access"><div><h2>Veterinarian access</h2><?php foreach($access as $v): ?><div class="access-row"><span><?=e($v['name'])?><small><?=e($v['email'])?></small></span><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="revoke_access"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="vet_id" value="<?=$v['id']?>"><button class="danger small">Revoke</button></form></div><?php endforeach; if(!$access): ?><p class="empty">No veterinarian has access yet.</p><?php endif; ?></div><details class="form-card"><summary>Grant veterinarian access</summary><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="grant_access"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><label>Veterinarian email<input name="vet_email" type="email" required></label><button>Grant access</button></form></details></section><section class="split"><details class="form-card" open><summary>Edit <?=e($pet['name'])?>'s profile</summary><form method="post" enctype="multipart/form-data"><?php form_token(); ?><input type="hidden" name="action" value="pet_save"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><input type="hidden" name="return" value="pet"><label>Name<input name="name" value="<?=e($pet['name'])?>" required></label><label>Species<select name="species"><?php foreach(['Dog','Cat','Other'] as $s): ?><option <?=$pet['species']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select></label><label>Breed<input name="breed" value="<?=e($pet['breed'])?>"></label><label>Date of birth<input name="date_of_birth" type="date" value="<?=e($pet['date_of_birth'])?>"></label><label>Gender<select name="gender"><?php foreach(['Unknown','Male','Female'] as $g): ?><option <?=$pet['gender']===$g?'selected':''?>><?=$g?></option><?php endforeach; ?></select></label><label>Weight (kg)<input name="weight_kg" type="number" step="0.01" value="<?=e((string)$pet['weight_kg'])?>"></label><label>Profile photo (take or choose)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><button>Save profile</button></form></details><details class="form-card danger-zone"><summary>Remove this pet profile</summary><p>This also removes the pet's records, plans and updates.</p><form method="post" onsubmit="return confirm('Remove this pet profile and all related records?')"><?php form_token(); ?><input type="hidden" name="action" value="pet_delete"><input type="hidden" name="pet_id" value="<?=$pet['id']?>"><button class="danger">Remove pet</button></form></details></section><?php endif; ?>
<?php } else {
  $reminders= $user['role']==='owner' ? stmt('SELECT r.*,p.name pet_name FROM reminders r JOIN pets p ON p.id=r.pet_id WHERE p.owner_id=? ORDER BY r.is_complete,r.due_on',[$user['id']])->fetchAll() : stmt('SELECT r.*,p.name pet_name FROM reminders r JOIN pet_access a ON a.pet_id=r.pet_id JOIN pets p ON p.id=r.pet_id WHERE a.vet_id=? ORDER BY r.is_complete,r.due_on',[$user['id']])->fetchAll();
  $dashNotifications=[];
  try {
      $dashNotifications=stmt('SELECT * FROM notifications WHERE user_id=? ORDER BY is_read ASC, id DESC LIMIT 6',[$user['id']])->fetchAll();
  } catch(Throwable $e) {} ?>
  <section class="hero"><div><p class="eyebrow"><?=e(ucfirst($user['role']))?> portal</p><h1>Good day, <?=e(explode(' ',$user['name'])[0])?>.</h1><p><?= $user['role']==='owner' ? 'Keep every part of your companion’s care on one calm, clear path.' : 'Review patient progress and keep care plans moving forward.' ?></p></div><div class="hero-stat"><strong><?=count($pets)?></strong><span><?=count($pets)===1?'pet in care':'pets in care'?></span></div></section>
  <section class="dashboard-grid"><div class="wide"><div class="section-title"><div><p class="eyebrow">Your patients</p><h2><?= $user['role']==='owner' ? 'Pet profiles' : 'Shared pet profiles' ?></h2></div><?php if($user['role']==='owner'): ?><button data-modal="pet-modal">+ Add pet</button><?php endif; ?></div><div class="cards pets"><?php foreach($pets as $p): ?><a class="card pet-card" href="index.php?page=pet&id=<?=$p['id']?>"><span class="pet-mark"><?php if(!empty($p['photo_path'])): ?><img src="<?=e($p['photo_path'])?>" alt="<?=e($p['name'])?>"><?php else: ?><?=e(strtoupper(substr($p['name'],0,1)))?><?php endif; ?></span><div><h3><?=e($p['name'])?></h3><p><?=e($p['species'])?><?= $p['breed']?' · '.e($p['breed']):'' ?></p><?php if(isset($p['owner_name'])): ?><small>Owner: <?=e($p['owner_name'])?></small><?php endif; ?></div><b>→</b></a><?php endforeach; if(!$pets): ?><div class="empty card"><h3>No pet profiles yet</h3><p>Add a profile to start recording care.</p></div><?php endif; ?></div></div>
  <aside class="card reminders"><div class="section-title"><div><p class="eyebrow">Care calendar</p><h2>Reminders</h2></div><?php if($user['role']==='vet' && $pets): ?><button class="icon" data-modal="reminder-modal">+</button><?php endif; ?></div>
  <?php foreach($dashNotifications as $n): ?>
    <a class="reminder notif-dash-item <?=$n['is_read']?'done read-item':(!empty($n['is_urgent'])?'unread-item urgent-item':'unread-item')?>" href="index.php?open_notif=<?=$n['id']?>">
      <span></span>
      <div><strong><?=e($n['title'])?></strong><small><?=e($n['message'])?> · <?=date('d M, h:i A', strtotime($n['created_at']))?></small></div>
      <em class="notif-state"><?=$n['is_read']?'Read':'→'?></em>
    </a>
  <?php endforeach; ?>
  <?php foreach(array_slice($reminders,0,5) as $r): ?><div class="reminder <?=$r['is_complete']?'done':(strtotime($r['due_on'])<strtotime('today')?'late':'')?>"><span></span><div><strong><?=e($r['title'])?></strong><small><?=e($r['pet_name'])?> · <?=date_label($r['due_on'])?></small></div><?php if($user['role']==='owner'&&!$r['is_complete']): ?><form method="post"><?php form_token(); ?><input type="hidden" name="action" value="reminder_complete"><input type="hidden" name="reminder_id" value="<?=$r['id']?>"><button class="small">Done</button></form><?php endif; ?></div><?php endforeach; if(!$dashNotifications && !$reminders): ?><p class="empty">Nothing due right now.</p><?php endif; ?></aside></section>
  <?php if($user['role']==='vet' && $pets): ?><section class="action-card"><div><p class="eyebrow">Clinical tools</p><h2>Make a treatment plan</h2><p>Set clear daily tasks, follow-up dates and recovery instructions for an owner.</p></div><button data-modal="plan-modal">Create plan</button></section><?php endif; ?>
  <?php if($user['role']==='owner'): ?><dialog id="pet-modal"><form method="post" enctype="multipart/form-data" class="modal-form"><?php form_token(); ?><input type="hidden" name="action" value="pet_save"><input type="hidden" name="pet_id" value=""><div class="modal-head"><h2>Add a pet</h2><button type="button" class="close">×</button></div><label>Profile photo (take or choose)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><label>Name<input name="name" required></label><label>Species<select name="species"><option>Dog</option><option>Cat</option><option>Other</option></select></label><label>Breed<input name="breed"></label><label>Date of birth<input type="date" name="date_of_birth"></label><label>Gender<select name="gender"><option>Unknown</option><option>Male</option><option>Female</option></select></label><label>Weight (kg)<input name="weight_kg" type="number" step="0.01" min="0" name="weight_kg"></label><button>Add profile</button></form></dialog><?php endif; ?>
  <?php if($user['role']==='vet'&&$pets): ?><dialog id="reminder-modal"><form method="post" class="modal-form"><?php form_token(); ?><input type="hidden" name="action" value="reminder_add"><div class="modal-head"><h2>Assign reminder</h2><button type="button" class="close">×</button></div><label>Pet<select name="pet_id"><?php pet_options($pets); ?></select></label><label>Reminder<input name="title" required></label><label>Type<select name="kind"><option>Vaccination</option><option>Medication</option><option>Follow-up</option><option>Other</option></select></label><label>Due date<input name="due_on" type="date" required></label><button>Assign reminder</button></form></dialog>
  <dialog id="plan-modal"><form method="post" class="modal-form large"><?php form_token(); ?><input type="hidden" name="action" value="plan_add"><div class="modal-head"><h2>Create treatment plan</h2><button type="button" class="close">×</button></div><label>Pet<select name="pet_id"><?php pet_options($pets); ?></select></label><label>Plan title<input name="title" required></label><label>Instructions<textarea name="instructions" required></textarea></label><label>Follow-up date<input name="follow_up_on" type="date"></label><fieldset><legend>Tasks</legend><?php for($i=0;$i<3;$i++): ?><div class="task-fields"><input name="task_title[]" placeholder="Task title" <?=$i===0?'required':''?>><input name="task_instructions[]" placeholder="Instructions"><input name="task_due[]" type="date"></div><?php endfor; ?></fieldset><button>Create plan</button></form></dialog><?php endif; ?>
<?php } page_end();
