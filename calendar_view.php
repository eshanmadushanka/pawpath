<?php
declare(strict_types=1);
// Included from index.php when $page === 'calendar'

$today = date('Y-m-d');
$selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : $today;
$monthParam = (string)($_GET['month'] ?? substr($selectedDate, 0, 7));
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthParam = date('Y-m');
}
$firstOfMonth = new DateTimeImmutable($monthParam . '-01');
$monthStart = $firstOfMonth->format('Y-m-01');
$monthEnd = $firstOfMonth->format('Y-m-t');
$prevMonth = $firstOfMonth->modify('-1 month')->format('Y-m');
$nextMonth = $firstOfMonth->modify('+1 month')->format('Y-m');
$daysInMonth = (int)$firstOfMonth->format('t');
$startWeekday = (int)$firstOfMonth->format('w'); // 0 = Sun

// Sri Lankan Poya days & major public holidays (2026-2027)
$slHolidays = [
    '2026-01-03' => 'Duruthu Full Moon Poya Day',
    '2026-01-15' => 'Tamil Thai Pongal Day',
    '2026-02-01' => 'Navam Full Moon Poya Day',
    '2026-02-04' => 'Independence Day',
    '2026-03-02' => 'Medin Full Moon Poya Day',
    '2026-04-01' => 'Bak Full Moon Poya Day',
    '2026-04-03' => 'Good Friday',
    '2026-04-13' => 'Day prior to Sinhala & Tamil New Year',
    '2026-04-14' => 'Sinhala & Tamil New Year Day',
    '2026-05-01' => 'Vesak Full Moon Poya / May Day',
    '2026-05-02' => 'Day following Vesak Poya',
    '2026-05-30' => 'Poson Full Moon Poya Day',
    '2026-06-29' => 'Adhi Poson Full Moon Poya Day',
    '2026-07-29' => 'Esala Full Moon Poya Day',
    '2026-08-27' => 'Nikini Full Moon Poya Day',
    '2026-09-26' => 'Binara Full Moon Poya Day',
    '2026-10-25' => 'Vap Full Moon Poya Day',
    '2026-11-24' => 'Il Full Moon Poya Day',
    '2026-12-23' => 'Unduvap Full Moon Poya Day',
    '2026-12-25' => 'Christmas Day',
    '2027-01-15' => 'Tamil Thai Pongal Day',
    '2027-01-22' => 'Duruthu Full Moon Poya Day',
    '2027-02-04' => 'Independence Day',
    '2027-02-20' => 'Navam Full Moon Poya Day',
    '2027-03-22' => 'Medin Full Moon Poya Day',
    '2027-04-13' => 'Day prior to Sinhala & Tamil New Year',
    '2027-04-14' => 'Sinhala & Tamil New Year Day',
    '2027-04-20' => 'Bak Full Moon Poya Day',
    '2027-05-01' => 'May Day',
    '2027-05-20' => 'Vesak Full Moon Poya Day',
    '2027-05-21' => 'Day following Vesak Poya',
    '2027-06-18' => 'Poson Full Moon Poya Day',
    '2027-07-18' => 'Esala Full Moon Poya Day',
    '2027-08-16' => 'Nikini Full Moon Poya Day',
    '2027-09-15' => 'Binara Full Moon Poya Day',
    '2027-10-15' => 'Vap Full Moon Poya Day',
    '2027-11-13' => 'Il Full Moon Poya Day',
    '2027-12-13' => 'Unduvap Full Moon Poya Day',
    '2027-12-25' => 'Christmas Day',
];

if ($user['role'] === 'vet') {
    $monthBookings = stmt(
        'SELECT b.id,b.preferred_date,b.preferred_time,b.reason,b.notes,b.status,b.reschedule_status,b.reschedule_date,b.reschedule_time,b.reschedule_message,
                c.name clinic_name,c.clinic_code,c.doctor_name,
                u.name owner_name,u.email owner_email,u.phone owner_phone,u.town owner_town,
                p.name pet_name,p.species pet_species
         FROM clinic_bookings b
         JOIN clinics c ON c.id=b.clinic_id
         JOIN users u ON u.id=b.user_id
         LEFT JOIN pets p ON p.id=b.pet_id
         WHERE c.vet_id=? AND b.preferred_date BETWEEN ? AND ?
         ORDER BY b.preferred_date ASC, b.preferred_time ASC',
        [$user['id'], $monthStart, $monthEnd]
    )->fetchAll();

    $monthReminders = stmt(
        'SELECT r.id,r.title,r.due_on,r.kind,r.is_complete,p.name pet_name,p.species pet_species
         FROM reminders r
         JOIN pets p ON p.id=r.pet_id
         WHERE (r.created_by=? OR EXISTS(SELECT 1 FROM pet_access a WHERE a.pet_id=p.id AND a.vet_id=?))
           AND r.due_on BETWEEN ? AND ?
         ORDER BY r.due_on ASC, r.is_complete ASC',
        [$user['id'], $user['id'], $monthStart, $monthEnd]
    )->fetchAll();
} else {
    $monthBookings = stmt(
        'SELECT b.id,b.preferred_date,b.preferred_time,b.reason,b.notes,b.status,b.vet_reject_reason,b.reschedule_status,b.reschedule_date,b.reschedule_time,
                c.name clinic_name,c.clinic_code,c.doctor_name,c.phone clinic_phone,
                p.name pet_name,p.species pet_species
         FROM clinic_bookings b
         JOIN clinics c ON c.id=b.clinic_id
         LEFT JOIN pets p ON p.id=b.pet_id
         WHERE b.user_id=? AND b.preferred_date BETWEEN ? AND ?
         ORDER BY b.preferred_date ASC, b.preferred_time ASC',
        [$user['id'], $monthStart, $monthEnd]
    )->fetchAll();

    $monthReminders = stmt(
        'SELECT r.id,r.title,r.due_on,r.kind,r.is_complete,p.name pet_name,p.species pet_species
         FROM reminders r
         JOIN pets p ON p.id=r.pet_id
         WHERE p.owner_id=? AND r.due_on BETWEEN ? AND ?
         ORDER BY r.due_on ASC, r.is_complete ASC',
        [$user['id'], $monthStart, $monthEnd]
    )->fetchAll();
}

$eventsByDay = [];
foreach ($monthBookings as $b) {
    $d = $b['preferred_date'];
    $eventsByDay[$d]['bookings'][] = $b;
}
foreach ($monthReminders as $r) {
    $d = $r['due_on'];
    $eventsByDay[$d]['reminders'][] = $r;
}
$monthHolidays = [];
foreach ($slHolidays as $hd => $hn) {
    if ($hd >= $monthStart && $hd <= $monthEnd) {
        $monthHolidays[$hd] = $hn;
    }
}
?>
<section class="hero compact">
  <div>
    <p class="eyebrow">Sri Lanka calendar · Asia/Colombo</p>
    <h1><?=$firstOfMonth->format('F Y')?></h1>
    <p><?= $user['role']==='vet' ? 'Click any date to inspect appointments, customer details, and reminders for your clinics.' : 'View your booked appointment days, doctor reminders, and Sri Lankan Poya & public holidays.' ?></p>
  </div>
  <div class="hero-stat">
    <strong><?=count($monthBookings) + count($monthReminders)?></strong>
    <span>events this month</span>
  </div>
</section>

<div class="cal-layout">
  <section class="card cal-card">
    <div class="cal-toolbar">
      <div class="cal-nav">
        <a class="outline-btn" href="index.php?page=calendar&month=<?=e($prevMonth)?>">← Prev</a>
        <a class="outline-btn" href="index.php?page=calendar&month=<?=date('Y-m')?>&date=<?=e($today)?>">Today</a>
        <a class="outline-btn" href="index.php?page=calendar&month=<?=e($nextMonth)?>">Next →</a>
      </div>
      <div class="cal-legend">
        <span><i class="dot dot-approved"></i>Approved</span>
        <span><i class="dot dot-pending"></i>Pending</span>
        <span><i class="dot dot-reminder"></i>Reminder</span>
        <span><i class="dot dot-holiday"></i>Poya / Holiday</span>
      </div>
    </div>

    <div class="cal-weekdays">
      <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
    </div>

    <div class="cal-grid">
      <?php for ($i = 0; $i < $startWeekday; $i++): ?>
      <div class="cal-cell empty-cell"></div>
      <?php endfor; ?>

      <?php for ($day = 1; $day <= $daysInMonth; $day++):
        $dateStr = $firstOfMonth->format('Y-m-') . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
        $dayBookings = $eventsByDay[$dateStr]['bookings'] ?? [];
        $dayReminders = $eventsByDay[$dateStr]['reminders'] ?? [];
        $holiday = $monthHolidays[$dateStr] ?? null;
        $isToday = ($dateStr === $today);
        $isSelected = ($dateStr === $selectedDate);
        $hasApproved = (bool)array_filter($dayBookings, fn($x)=>$x['status']==='Approved');
        $hasPending = (bool)array_filter($dayBookings, fn($x)=>$x['status']==='Pending');
        $hasAlert = (bool)array_filter($dayBookings, fn($x)=>($x['reschedule_status']??'')==='Pending');
        $classes = 'cal-cell';
        if ($isToday) $classes .= ' is-today';
        if ($isSelected) $classes .= ' is-selected';
        if ($holiday) $classes .= ' is-holiday';
      ?>
      <button type="button" class="<?=$classes?>" data-cal-date="<?=e($dateStr)?>">
        <span class="cal-day-num"><?=$day?></span>
        <?php if ($hasAlert): ?><span class="cal-alert-dot" title="Reschedule request pending"></span><?php endif; ?>
        <?php if ($holiday): ?><span class="cal-holiday-tag" title="<?=e($holiday)?>"><?=e(str_contains($holiday, 'Poya') ? 'Poya' : 'Holiday')?></span><?php endif; ?>
        <div class="cal-dots">
          <?php if ($hasApproved): ?><i class="dot dot-approved" title="Approved appointment"></i><?php endif; ?>
          <?php if ($hasPending): ?><i class="dot dot-pending" title="Pending booking"></i><?php endif; ?>
          <?php if ($dayReminders): ?><i class="dot dot-reminder" title="Reminder"></i><?php endif; ?>
        </div>
        <?php if ($dayBookings || $dayReminders): ?>
        <span class="cal-count"><?=count($dayBookings) + count($dayReminders)?></span>
        <?php endif; ?>
      </button>
      <?php endfor; ?>
    </div>
  </section>

  <aside class="card cal-detail" id="cal-detail-panel">
    <p class="eyebrow">Selected day</p>
    <h2 id="cal-detail-title"><?=date('l, d M Y', strtotime($selectedDate))?></h2>
    <div id="cal-detail-body"></div>
  </aside>
</div>

<script>
(function(){
  const role = <?=json_encode($user['role'])?>;
  const csrf = <?=json_encode(csrf())?>;
  const eventsByDay = <?=json_encode($eventsByDay, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)?>;
  const holidays = <?=json_encode($monthHolidays, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)?>;
  const initialDate = <?=json_encode($selectedDate)?>;
  const titleEl = document.getElementById('cal-detail-title');
  const bodyEl = document.getElementById('cal-detail-body');

  function esc(v){
    return String(v ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
  }
  function formatDateHeading(iso){
    const d = new Date(iso + 'T00:00:00');
    return d.toLocaleDateString('en-LK', { weekday:'long', day:'2-digit', month:'short', year:'numeric' });
  }
  function renderDay(iso){
    document.querySelectorAll('.cal-cell.is-selected').forEach(el => el.classList.remove('is-selected'));
    const activeBtn = document.querySelector('.cal-cell[data-cal-date="' + iso + '"]');
    if (activeBtn) activeBtn.classList.add('is-selected');
    titleEl.textContent = formatDateHeading(iso);

    let html = '';
    if (holidays[iso]) {
      html += `<div class="cal-holiday-banner"><strong>Sri Lanka Holiday:</strong> ${esc(holidays[iso])}</div>`;
    }

    const day = eventsByDay[iso] || {};
    const bookings = day.bookings || [];
    const reminders = day.reminders || [];

    html += `<div class="cal-section"><h3>Appointments (${bookings.length})</h3>`;
    if (!bookings.length) {
      html += `<p class="muted">No appointments on this day.</p>`;
    } else {
      bookings.forEach(b => {
        const st = String(b.status || '').toLowerCase();
        const alertBadge = b.reschedule_status === 'Pending' ? `<span class="alert-pill"><span class="red-dot"></span>Time change requested</span>` : '';
        html += `<div class="cal-event-card">
          <div class="clinic-meta">
            <span class="booking-status status-${esc(st)}">${esc(b.status)}</span>
            ${alertBadge}
            ${b.clinic_code ? `<span class="clinic-code">${esc(b.clinic_code)}</span>` : ''}
          </div>
          <strong>${esc(b.preferred_time)} · ${esc(b.reason)}</strong>
          <p class="cal-event-sub">${esc(b.clinic_name)}${b.doctor_name ? ' · ' + esc(b.doctor_name) : ''}</p>
          ${role === 'vet' ? `<p class="cal-event-meta"><strong>Customer:</strong> ${esc(b.owner_name)}${b.owner_phone ? ' · ' + esc(b.owner_phone) : ''}<br>${esc(b.owner_email)}${b.owner_town ? ' · ' + esc(b.owner_town) : ''}</p>` : ''}
          ${b.pet_name ? `<p class="cal-event-meta"><strong>Pet:</strong> ${esc(b.pet_name)}${b.pet_species ? ' (' + esc(b.pet_species) + ')' : ''}</p>` : ''}
          ${b.notes ? `<p class="cal-event-note">${esc(b.notes)}</p>` : ''}
          ${b.vet_reject_reason ? `<p class="cal-event-note reject"><strong>Reason:</strong> ${esc(b.vet_reject_reason)}</p>` : ''}
          ${b.reschedule_status === 'Pending' ? `<p class="cal-event-note alert"><strong>Requested:</strong> ${esc(b.reschedule_date)} at ${esc(b.reschedule_time)}${b.reschedule_message ? ' — ' + esc(b.reschedule_message) : ''}</p>` : ''}
          <a class="cal-event-link" href="index.php?page=bookings">Manage in Bookings →</a>
        </div>`;
      });
    }
    html += `</div>`;

    html += `<div class="cal-section"><h3>Reminders (${reminders.length})</h3>`;
    if (!reminders.length) {
      html += `<p class="muted">No reminders due on this day.</p>`;
    } else {
      reminders.forEach(r => {
        const done = Number(r.is_complete) === 1;
        html += `<div class="cal-event-card reminder-item${done ? ' is-done' : ''}">
          <div class="clinic-meta">
            <span class="booking-status ${done ? 'status-approved' : 'status-reminder'}">${done ? 'Completed' : esc(r.kind)}</span>
          </div>
          <strong>${esc(r.title)}</strong>
          <p class="cal-event-sub">Pet: ${esc(r.pet_name)}${r.pet_species ? ' (' + esc(r.pet_species) + ')' : ''}</p>
          ${role === 'owner' && !done ? `<form method="post" style="margin-top:8px"><input type="hidden" name="csrf" value="${esc(csrf)}"><input type="hidden" name="action" value="reminder_complete"><input type="hidden" name="reminder_id" value="${esc(r.id)}"><input type="hidden" name="return" value="calendar"><button class="small">Mark done</button></form>` : ''}
        </div>`;
      });
    }
    html += `</div>`;

    if (role === 'owner') {
      html += `<a class="market-cta-btn cal-book-link" href="index.php?page=clinics">Book an appointment</a>`;
    }

    bodyEl.innerHTML = html;
  }

  document.querySelectorAll('.cal-cell[data-cal-date]').forEach(btn => {
    btn.addEventListener('click', () => renderDay(btn.dataset.calDate));
  });
  renderDay(initialDate);
})();
</script>
