CREATE DATABASE IF NOT EXISTS contentlab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE contentlab;
CREATE TABLE users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, login VARCHAR(32) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, full_name VARCHAR(160) NOT NULL, phone VARCHAR(20) NOT NULL, email VARCHAR(254) NOT NULL UNIQUE, role ENUM('client','admin') NOT NULL DEFAULT 'client', consent_at TIMESTAMP NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE rooms (id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE, hourly_rate DECIMAL(9,2) UNSIGNED NOT NULL, description VARCHAR(255) NOT NULL) ENGINE=InnoDB;
CREATE TABLE bookings (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, room_id TINYINT UNSIGNED NOT NULL, starts_at DATETIME NOT NULL, options ENUM('none','basic_light','rgb','smoke') NOT NULL DEFAULT 'none', payment_method ENUM('onsite','sbp') NOT NULL, status ENUM('new','scheduled','completed','cancelled') NOT NULL DEFAULT 'new', payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_booking_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_booking_room FOREIGN KEY(room_id) REFERENCES rooms(id), INDEX idx_booking_status_date(status,starts_at), INDEX idx_booking_room_date(room_id,starts_at)) ENGINE=InnoDB;
CREATE TABLE reviews (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, booking_id BIGINT UNSIGNED NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL CHECK(rating BETWEEN 1 AND 5), comment TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_review_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE, CONSTRAINT fk_review_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB;
INSERT INTO rooms(name,hourly_rate,description) VALUES
('Зал с циклорамой',2500,'Светлый зал с белой циклорамой для фото- и видеосъёмки.'),
('Неоновая комната',3000,'Неоновый свет и выразительная атмосфера для яркого контента.'),
('Интерьерный зал',2000,'Уютный интерьерный зал для съёмок и предметного контента.');


-- Assignment 2 tables and upgrades for a fresh installation.
-- ContentLab assignment #2 upgrade.
-- Run once against the existing ContentLab database after schema.sql.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '',
  price DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE promo_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  discount_type ENUM('percent','fixed') NOT NULL,
  discount_value DECIMAL(10,2) UNSIGNED NOT NULL,
  valid_from DATETIME NOT NULL,
  valid_until DATETIME NOT NULL,
  usage_limit INT UNSIGNED NULL,
  usage_count INT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_promo_validity (is_active, valid_from, valid_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE rooms
  ADD COLUMN area_m2 DECIMAL(7,2) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN ceiling_height_m DECIMAL(4,2) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN basic_equipment TEXT NULL,
  ADD COLUMN studio_rules TEXT NULL,
  ADD COLUMN photo_url VARCHAR(512) NULL,
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE bookings
  ADD COLUMN duration_hours TINYINT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN total_price DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN discount_amount DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN promo_id BIGINT UNSIGNED NULL,
  ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  ADD INDEX idx_booking_interval (room_id, starts_at, status);

ALTER TABLE reviews
  ADD COLUMN moderation_status ENUM('pending','approved','hidden') NOT NULL DEFAULT 'pending',
  ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  ADD INDEX idx_review_moderation (moderation_status, created_at);

CREATE TABLE room_schedule (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id TINYINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  open_time TIME NOT NULL,
  close_time TIME NOT NULL,
  is_closed TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_room_schedule_day (room_id, weekday),
  CONSTRAINT fk_schedule_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_blocks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id TINYINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_room_blocks_interval (room_id, starts_at, ends_at),
  CONSTRAINT fk_block_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_block_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_gallery (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id TINYINT UNSIGNED NOT NULL,
  image_url VARCHAR(512) NOT NULL,
  alt_text VARCHAR(180) NOT NULL DEFAULT '',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_gallery_room (room_id, sort_order),
  CONSTRAINT fk_gallery_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_services (
  booking_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  unit_price DECIMAL(10,2) UNSIGNED NOT NULL,
  PRIMARY KEY (booking_id, service_id),
  CONSTRAINT fk_booking_services_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_services_service FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) UNSIGNED NOT NULL,
  method ENUM('onsite','sbp') NOT NULL,
  status ENUM('pending','paid','refunded','failed') NOT NULL DEFAULT 'pending',
  reference VARCHAR(120) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payments_status (status, created_at),
  CONSTRAINT fk_payment_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE promo_redemptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  promo_id BIGINT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  discount_amount DECIMAL(10,2) UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_redemption_promo FOREIGN KEY (promo_id) REFERENCES promo_codes(id),
  CONSTRAINT fk_redemption_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_redemption_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(500) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_unread (user_id, is_read, created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pricing_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  day_type ENUM('weekday','weekend','any') NOT NULL,
  starts_at TIME NOT NULL,
  ends_at TIME NOT NULL,
  multiplier DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 1.00,
  priority SMALLINT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE bookings
  ADD CONSTRAINT fk_booking_promo FOREIGN KEY (promo_id) REFERENCES promo_codes(id) ON DELETE SET NULL;

INSERT IGNORE INTO room_schedule (room_id, weekday, open_time, close_time, is_closed)
SELECT r.id, d.weekday, '09:00:00', '23:00:00', 0
FROM rooms r
CROSS JOIN (
  SELECT 0 AS weekday UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL
  SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
) d;

INSERT IGNORE INTO services (name, description, price) VALUES
  ('Basic light', 'Basic studio lighting set', 0.00),
  ('RGB light', 'Color RGB lighting kit', 700.00),
  ('Smoke machine', 'Smoke machine with one fluid tank', 900.00);

INSERT IGNORE INTO pricing_rules (name, day_type, starts_at, ends_at, multiplier, priority) VALUES
  ('Weekday daytime', 'weekday', '09:00:00', '18:00:00', 1.00, 10),
  ('Weekday evening', 'weekday', '18:00:00', '23:00:00', 1.20, 20),
  ('Weekend', 'weekend', '09:00:00', '23:00:00', 1.15, 30);

UPDATE bookings b JOIN rooms r ON r.id = b.room_id
SET b.total_price = r.hourly_rate * b.duration_hours
WHERE b.total_price = 0;
