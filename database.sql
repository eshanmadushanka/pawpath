CREATE DATABASE IF NOT EXISTS pawpath CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pawpath;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_id VARCHAR(255) UNIQUE NULL,
  name VARCHAR(120) NOT NULL,
  first_name VARCHAR(80) NULL,
  last_name VARCHAR(80) NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  role ENUM('owner','vet') NOT NULL,
  veterinarian_status TINYINT(1) NOT NULL DEFAULT 0,
  daily_booking_limit INT UNSIGNED NULL,
  town VARCHAR(120) NULL,
  phone VARCHAR(40) NULL,
  password_hash VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE pets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  share_code VARCHAR(32) UNIQUE NULL,
  name VARCHAR(80) NOT NULL,
  species ENUM('Dog','Cat','Other') NOT NULL,
  breed VARCHAR(100) NULL,
  date_of_birth DATE NULL,
  gender ENUM('Male','Female','Unknown') DEFAULT 'Unknown',
  weight_kg DECIMAL(5,2) NULL,
  photo_path VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pet_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pet_access (
  pet_id INT UNSIGNED NOT NULL,
  vet_id INT UNSIGNED NOT NULL,
  granted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pet_id, vet_id),
  CONSTRAINT fk_access_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_access_vet FOREIGN KEY (vet_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE medical_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pet_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  visit_date DATE NOT NULL,
  record_type ENUM('Visit','Treatment','Prescription','Allergy','Note') DEFAULT 'Visit',
  title VARCHAR(160) NOT NULL,
  notes TEXT NOT NULL,
  attachment_path VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_record_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE vaccinations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pet_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  vaccine_name VARCHAR(150) NOT NULL,
  administered_on DATE NOT NULL,
  due_on DATE NULL,
  clinic VARCHAR(150) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_vax_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_vax_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE reminders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pet_id INT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  due_on DATE NOT NULL,
  kind ENUM('Vaccination','Medication','Follow-up','Other') DEFAULT 'Other',
  is_complete TINYINT(1) DEFAULT 0,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reminder_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_reminder_author FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE treatment_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pet_id INT UNSIGNED NOT NULL,
  vet_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  instructions TEXT NOT NULL,
  follow_up_on DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_plan_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_plan_vet FOREIGN KEY (vet_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE treatment_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  instructions TEXT NULL,
  due_on DATE NULL,
  status ENUM('Pending','Completed') DEFAULT 'Pending',
  completed_at DATETIME NULL,
  CONSTRAINT fk_task_plan FOREIGN KEY (plan_id) REFERENCES treatment_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE treatment_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vet_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  instructions TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_template_vet FOREIGN KEY (vet_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE veterinarian_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  professional_email VARCHAR(190) NOT NULL,
  license_number VARCHAR(120) NOT NULL,
  licensing_country VARCHAR(100) NOT NULL,
  qualification VARCHAR(180) NOT NULL,
  years_experience VARCHAR(40) NOT NULL,
  clinic_name VARCHAR(180) NOT NULL,
  clinic_address VARCHAR(255) NOT NULL,
  government_id_number VARCHAR(160) NOT NULL,
  verification_document VARCHAR(255) NOT NULL,
  verification_notes TEXT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_vet_application_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recovery_updates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pet_id INT UNSIGNED NOT NULL,
  owner_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  photo_path VARCHAR(255) NULL,
  vet_reply TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  replied_at DATETIME NULL,
  CONSTRAINT fk_update_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
  CONSTRAINT fk_update_owner FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE clinics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vet_id INT UNSIGNED NULL,
  clinic_code VARCHAR(20) UNIQUE NULL,
  name VARCHAR(150) NOT NULL,
  doctor_name VARCHAR(120) NULL,
  city VARCHAR(100) NOT NULL,
  district VARCHAR(100) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  source_url VARCHAR(255) NULL,
  CONSTRAINT fk_clinic_vet FOREIGN KEY (vet_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO clinics (clinic_code, name, doctor_name, city, district, address, phone, source_url) VALUES
('CLN-001', 'Government Veterinary Hospital - Peradeniya', 'Dr. Ruwan Perera', 'Peradeniya', 'Kandy', 'Peradeniya, Kandy', '081 238 8266', 'https://daph.gov.lk/'),
('CLN-002', 'Colombo Veterinary Hospital', 'Dr. Nadeesha Jayawardena', 'Colombo', 'Colombo', 'Colombo 05', '011 250 2454', 'https://daph.gov.lk/'),
('CLN-003', 'Government Veterinary Hospital - Galle', 'Dr. Chamara Silva', 'Galle', 'Galle', 'Galle', '091 222 2313', 'https://daph.gov.lk/'),
('CLN-004', 'Municipal Veterinary Department (CMC)', 'Dr. Dilani Fernando', 'Colombo', 'Colombo', 'No. 09, White Park, Maligakanda, Colombo 10', '011 269 1607', 'https://cmc.lk/'),
('CLN-005', 'CMC Anti-Rabies Clinic', 'Dr. Kavinda Wijesinghe', 'Colombo', 'Colombo', 'No. 23, Magazine Road, Colombo 08', '011 269 2801', 'https://cmc.lk/'),
('CLN-006', 'Public Health Veterinary Services', 'Dr. Tharushi Gunasekara', 'Narahenpita', 'Colombo', '555/5 Elvitigala Mawatha, Colombo 05', '011 250 1709', 'https://rabies.gov.lk/'),
('CLN-007', 'Veterinary Teaching Hospital - Peradeniya', 'Dr. Ashan Bandara', 'Peradeniya', 'Kandy', 'Faculty of Veterinary Medicine, University of Peradeniya', '081 239 5926', 'https://vet.pdn.ac.lk/'),
('CLN-008', 'District Veterinary Office - Gampaha', 'Dr. Malini Ratnayake', 'Gampaha', 'Gampaha', 'Bandarawatta, Gampaha', '033 228 8699', 'https://daph.gov.lk/'),
('CLN-009', 'Government Veterinary Office - Matara', 'Dr. Nuwan Wickramasinghe', 'Matara', 'Matara', 'Nupe, Matara', '041 222 2336', 'https://daph.sp.gov.lk/'),
('CLN-010', 'Government Veterinary Office - Jaffna Town', 'Dr. Suresh Nadarajah', 'Jaffna', 'Jaffna', 'Pannai Road, Jaffna', '021 221 7112', 'https://daph.np.gov.lk/'),
('CLN-011', 'Government Veterinary Hospital - Ratnapura', 'Dr. Hasitha Dissanayake', 'Ratnapura', 'Ratnapura', '212 Palawela-Karawita Road, Ratnapura', '045 222 6050', 'https://daph.gov.lk/'),
('CLN-012', 'Government Veterinary Surgeon Office - Badulla', 'Dr. Sanduni Herath', 'Badulla', 'Badulla', '16 Sri Wimaladharma Road, Badulla', '055 222 2172', 'https://daph.gov.lk/'),
('CLN-013', 'Veterinary Office - Batticaloa', 'Dr. Farhan Mohamed', 'Batticaloa', 'Batticaloa', 'Batticaloa Town, Batticaloa', '065 222 2275', 'https://daph.gov.lk/');

CREATE TABLE IF NOT EXISTS clinic_bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  pet_id INT UNSIGNED NULL,
  preferred_date DATE NOT NULL,
  preferred_time VARCHAR(20) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  notes TEXT NULL,
  status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  vet_reject_reason TEXT NULL,
  reschedule_date DATE NULL,
  reschedule_time VARCHAR(20) NULL,
  reschedule_message TEXT NULL,
  reschedule_status ENUM('None','Pending','Approved','Rejected') NOT NULL DEFAULT 'None',
  reschedule_reply TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_booking_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(160) NOT NULL,
  message TEXT NOT NULL,
  link VARCHAR(255) NOT NULL DEFAULT 'index.php',
  dedup_key VARCHAR(120) UNIQUE NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  pushed_to_device TINYINT(1) NOT NULL DEFAULT 0,
  is_urgent TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clinic_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT UNSIGNED NOT NULL,
  vet_id INT UNSIGNED NOT NULL,
  reason TEXT NULL,
  status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  admin_note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_creq_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_creq_vet FOREIGN KEY (vet_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
