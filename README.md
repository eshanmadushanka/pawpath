# PawPath

PawPath is a responsive PHP/MySQL pet-health portal. Pet owners keep profiles and care records, while approved veterinarians can access shared pets, create treatment plans, assign reminders, and respond to recovery updates.

This document is the hand-off guide for another developer who needs to run, maintain, or extend the project.

## Technology stack

- PHP 8.1+ with PDO and PHP sessions
- MySQL/MariaDB
- HTML5, CSS3, and vanilla JavaScript (no frontend framework)
- Composer Google API client for optional Google OAuth
- PWA manifest and service worker
- XAMPP-compatible Apache/MySQL deployment

## Local installation with XAMPP

The current project folder is `C:\xampp\htdocs\pawpath`.

1. Start Apache and MySQL in XAMPP.
2. Create/import the database:

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE IF NOT EXISTS pawpath CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   C:\xampp\mysql\bin\mysql.exe -uroot pawpath < C:\xampp\htdocs\pawpath\database.sql
   ```

3. Check `config.php` (`base_url`, PDO DSN, database credentials, OAuth values, and `allow_demo_login`).
4. Open [http://localhost/pawpath/login.php](http://localhost/pawpath/login.php).

Composer is only required for Google OAuth:

```powershell
cd C:\xampp\htdocs\pawpath
composer install
```

For OAuth, configure the callback URL `http://localhost/pawpath/auth.php` in Google Cloud Console. Disable demo login before production deployment.

## Main files

| File | Responsibility |
| --- | --- |
| `login.php` | Email check, owner registration, password login, demo access, sessions, role routing |
| `index.php` | Dashboard, settings, market, clinics, bookings, calendar router, pet profiles, medical sections |
| `calendar_view.php` | Interactive Sri Lankan calendar (`Asia/Colombo`, Poya & public holidays, day detail panel) |
| `admin.php` | Standalone admin portal (users, vet approvals, clinic removal requests, daily booking limits, alerts) |
| `app.php` | Shared PDO/session helpers, CSRF, layout, notifications, POST action handlers |
| `api.php` | JSON endpoints for QR codes, QR claims, vet templates, and device notification polling |
| `auth.php` | Optional Google OAuth callback |
| `role.php` | Google account role selection |
| `logout.php` | Destroys the session |
| `database.sql` | Initial schema (15 tables) and Sri Lankan clinic seed data |
| `sw.js` | Service worker for offline cache and notification click routing |
| `uploads/.htaccess` | Blocks PHP execution and directory listing inside `uploads/` |
| `assets/app.js` | Modals, breed suggestions, QR UI & camera scanner, device notifications, templates |
| `assets/app.css` | Main layout, typography, cards, forms, dashboard styles |
| `assets/backgrounds.css` | Hero images, market cards, calendar, bookings, mobile responsive overrides |
| `assets/resoures` | Generated images (heroes + market category cards) and visual assets; spelling is intentionally `resoures` |

## Authentication and roles

New email registrations are always inserted as `role = owner` and `veterinarian_status = 0`. Passwords use PHP `password_hash()` and are checked with `password_verify()`.

The authoritative portal flag is:

- `veterinarian_status = 0`: normal owner portal
- `veterinarian_status = 1`: veterinarian portal

The sample local veterinarian account is:

```text
Email:    sample.vet@pawpath.demo
Password: VetDemo!2026
```

## Database tables

### `users`

Stores owners and veterinarians: names, email, role, `veterinarian_status`, `daily_booking_limit` (optional max bookings per day for vets), town, phone, password hash, optional Google ID, and creation time.

### `pets`

Pet profiles owned by a user: name, species, breed, birth date, gender, weight, and unique QR `share_code`.

### `pet_access`

Many-to-many sharing table connecting veterinarians to pets they may access.

### `medical_records`

Visit, treatment, prescription, allergy, and note records with optional PDF/JPG/PNG attachment.

### `vaccinations`

Vaccine name, administered date, next due date, clinic, notes, and author.

### `reminders`

Veterinarian-created reminders with type, due date, completion state, and timestamps.

### `treatment_plans` and `treatment_tasks`

Plans belong to a veterinarian and pet. Tasks belong to a plan; owners can complete pending tasks.

### `treatment_templates`

Private reusable templates. Every row has a `vet_id`, so the API only returns templates belonging to the logged-in veterinarian.

### `recovery_updates`

Owner recovery messages/photos and veterinarian replies.

### `veterinarian_applications`

Pending approval applications containing professional details, government ID number, uploaded verification document path, and `pending`/`approved`/`rejected` status.

### `clinics`

Sri Lankan clinic directory data (13 seeded clinics) with `clinic_code` (`CLN-001`–`CLN-013`), `doctor_name`, optional linked `vet_id`, city, district, address, and phone.

### `clinic_bookings`

Clinic appointment requests linking `clinic_id`, `user_id`, and optional `pet_id`. Tracks `status` (`Pending`, `Approved`, `Rejected`, `Cancelled`), `vet_reject_reason`, and customer reschedule requests (`reschedule_date`, `reschedule_time`, `reschedule_message`, `reschedule_status`, `reschedule_reply`).

### `clinic_requests`

Veterinarian clinic removal requests (`clinic_id`, `vet_id`, `reason`, `status`, `admin_note`) reviewed by the administrator in `admin.php`.

### `notifications`

User notification queue (`type`, `title`, `message`, `link`, `dedup_key`, `is_read`, `pushed_to_device`, `is_urgent`). Powers browser/phone push notifications, dashboard Reminders feed items, and guided red dots in the menu.

## QR sharing & camera scanner workflow

1. Owner creates a pet; it is saved in `pets` (displayed in a 1-column list ordered newest-first).
2. The QR button calls `api.php?action=pet_code`.
3. A 10-character uppercase `share_code` is generated and stored if needed.
4. The QR popup displays both an image and readable code.
5. Veterinarian either enters the code or clicks **Scan QR** in **Connect to a pet by QR code** to scan with their device camera (`BarcodeDetector` with `jsQR` fallback).
6. `api.php?action=claim_pet` validates CSRF, inserts `pet_access`, and returns `pet_id` so the veterinarian is redirected straight into that pet's profile.

## Treatment plans and templates

Treatment access is inside the pet profile, not on the dashboard. A veterinarian opens a shared pet, selects **Treatment**, and clicks **Create plan**. The **Templates** button opens a veterinarian-private template manager. **Create template** saves a reusable title/instruction pair; **Use** copies it into the current plan form.

## Veterinarian applications

Only normal owner accounts see **Apply for veterinarian** in Settings. The application requests first/last name, professional email, license number, licensing country/authority, qualification, experience, clinic information, government registration/ID number, and a required government verification document. Accepted document formats are PDF, JPG, JPEG, and PNG, with the shared 5 MB upload limit.

After submit, the user receives a pending-approval message and contact guidance. Veterinarian accounts do not see this option. An administrator can approve an application with:

```sql
UPDATE users
SET veterinarian_status = 1, role = 'vet'
WHERE email = 'doctor@example.com';
```

## Market, Clinics, Bookings & Calendar

- **Pet Market (`index.php?page=market`):** Visual category cards with custom backgrounds in `assets/resoures/`: **Veterinarian** (links to `Clinics`), **Buy Pets**, **Toys**, **Foods**, **Tournaments**, and **Medical**.
- **Clinics (`index.php?page=clinics`):** Searchable by doctor name, clinic ID (`CLN-001`), clinic name, city, or district. Owners can click **Book** on any clinic card (enforces the doctor's `daily_booking_limit` if set). Veterinarians can add clinics and submit **Request removal** for admin approval instead of deleting clinics directly.
- **Bookings (`index.php?page=bookings`):** Owners see booking status, can edit pending booking dates/times, or request a date/time change with a message for approved bookings. Veterinarians see full customer details, pet profile, last treatment/condition, and vaccines used when clicking any booking, and can approve/reject bookings or reschedule requests.
- **Sri Lankan Calendar (`index.php?page=calendar`):** Uses `Asia/Colombo` timezone with Sri Lankan Poya days and public holidays (2026–2027), showing booked appointments and reminders per day.

## Notifications & Dashboard Reminders

- **Browser/Phone Notifications:** Prompts for browser notification permission on first visit (and via **Settings → Phone notifications**). `api.php?action=poll_notifications` delivers unread alerts via `sw.js` (`notificationclick` opens the target page).
- **Dashboard Reminders & Guided Red Dots:** Unread notifications appear at the top of the Dashboard **Reminders** card (clicking opens the target page and marks the item as read/muted). Unread booking or calendar alerts also display guided red dots on the header avatar and inside the profile menu (`Bookings` / `Calendar`).

## Standalone Admin Portal (`admin.php`)

Not linked from the main site navigation. Uses fixed credentials from `config.php` (`admin_user` / `admin_password`, default `admin` / `PawPathAdmin!2026`):

- Overview KPIs (all users, pets, vet requests, vets, owners, clinics, clinic removal requests, bookings)
- Searchable user directory and per-user/per-doctor detail pages (`admin.php?user_id=<id>`) with edit, delete, booking stats, and `daily_booking_limit` configuration
- Veterinarian application approvals and clinic removal approvals
- Clinic directory management (linked by Doctor ID)
- Broadcast or single-user **Special Red Alert** notifications (`is_urgent = 1` + browser push)

## Navigation and settings

The header contains Dashboard and Market. Clicking the avatar opens a popup containing Settings, Clinics, Bookings, Calendar, Market, and Log out. Clicking outside closes the popup.

Settings provides editable name/town/phone, read-only email, account state, phone notification controls, password change, the owner-only veterinarian application, and **Delete account** (requires current password or `DELETE` confirmation for passwordless accounts).

## Visual design

The primary palette is:

| Token | Color |
| --- | --- |
| Ink | `#18342d` |
| Green | `#296a57` |
| Mint | `#e4f0e9` |
| Cream | `#f7f5ed` |
| Muted | `#688078` |
| Border | `#dce5df` |
| Error | `#a6443e` |

Cards use white backgrounds, thin green-gray borders, rounded corners, and soft shadows. Desktop/mobile hero images are `Sunlit Garden of Playful Pets.png` and `Sunlit Garden Pet Gathering.png` in `assets/resoures`.

## Security and production notes

- POST forms use a session CSRF token.
- Passwords are hashed and never stored as plaintext.
- Database values use PDO prepared statements.
- Pet access is checked by owner ID or `pet_access`.
- Uploads are MIME-checked and size-limited by `upload()` in `app.php`.
- Keep `config.php` and OAuth secrets out of source control.
- Set `allow_demo_login` to `false` and change `admin_password` in `config.php` before deployment.
- Replace `support@pawpath.local` with a monitored support email.
- `uploads/.htaccess` blocks PHP execution and directory indexing inside `uploads/`.
- The current QR image uses a remote QRServer endpoint; use a local QR library if required.

## Useful SQL checks

Pending veterinarian applications:

```sql
SELECT a.*, u.email
FROM veterinarian_applications a
JOIN users u ON u.id = a.user_id
WHERE a.status = 'pending'
ORDER BY a.created_at DESC;
```

QR connections:

```sql
SELECT p.name AS pet, u.email AS veterinarian
FROM pet_access a
JOIN pets p ON p.id = a.pet_id
JOIN users u ON u.id = a.vet_id;
```

## Verification checklist

- Owner registration and password login
- Wrong-password retry message
- Pet creation saved to MySQL
- QR generation and veterinarian QR claim
- Veterinarian treatment plans inside pet profiles
- Veterinarian-private treatment templates
- Profile popup and outside-click close
- Market page and settings page
- Owner-only veterinarian application
- Government verification document upload

