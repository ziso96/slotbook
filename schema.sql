-- Barber booking system: MySQL schema (MySQL 5.7+ / MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  `key`   VARCHAR(64)  NOT NULL PRIMARY KEY,
  `value` TEXT         NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS barbers (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  phone      VARCHAR(30)  NULL,
  bio        VARCHAR(255) NULL,
  photo      VARCHAR(255) NULL,
  slot_step  SMALLINT     NULL,               -- slot interval (min), NULL = global setting
  buffer_min SMALLINT     NOT NULL DEFAULT 0, -- break between customers (min)
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  sort       INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(100)  NOT NULL,
  description  VARCHAR(255)  NULL,
  duration_min SMALLINT      NOT NULL DEFAULT 30,
  price        DECIMAL(8,2)  NOT NULL DEFAULT 0,
  active       TINYINT(1)    NOT NULL DEFAULT 1,
  sort         INT           NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which barber offers which service
CREATE TABLE IF NOT EXISTS barber_services (
  barber_id  INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (barber_id, service_id),
  FOREIGN KEY (barber_id)  REFERENCES barbers(id)  ON DELETE CASCADE,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Weekly working hours. weekday: 1=Mon ... 7=Sun. No row means a day off.
CREATE TABLE IF NOT EXISTS working_hours (
  barber_id   INT UNSIGNED NOT NULL,
  weekday     TINYINT      NOT NULL,
  start_time  TIME         NOT NULL,
  end_time    TIME         NOT NULL,
  break_start TIME         NULL,
  break_end   TIME         NULL,
  PRIMARY KEY (barber_id, weekday),
  FOREIGN KEY (barber_id) REFERENCES barbers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Holidays / sick days / closed days
CREATE TABLE IF NOT EXISTS time_off (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  barber_id INT UNSIGNED NOT NULL,
  date_from DATE         NOT NULL,
  date_to   DATE         NULL,               -- when repeating, empty = forever
  repeat_rule ENUM('none','weekly','monthly') NOT NULL DEFAULT 'none', -- weekly: the weekday of date_from; monthly: the day of the month
  time_from TIME         NULL,               -- empty = the whole day
  time_to   TIME         NULL,
  note      VARCHAR(150) NULL,
  KEY (barber_id, date_from, date_to),
  FOREIGN KEY (barber_id) REFERENCES barbers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code           VARCHAR(12)  NOT NULL,     -- 000001, 000002 … (1000000 after 999999)
  token          CHAR(32)     NOT NULL,
  barber_id      INT UNSIGNED NOT NULL,
  service_id     INT UNSIGNED NOT NULL,       -- main (first) service
  summary        VARCHAR(255) NULL,           -- "Haircut ×2, Beard"
  customer_name  VARCHAR(100) NOT NULL,
  customer_phone VARCHAR(30)  NOT NULL,
  note           VARCHAR(255) NULL,
  start_at       DATETIME     NOT NULL,
  end_at         DATETIME     NOT NULL,
  price          DECIMAL(8,2) NOT NULL DEFAULT 0,
  status         ENUM('booked','done','cancelled','no_show') NOT NULL DEFAULT 'booked',
  source         ENUM('online','admin') NOT NULL DEFAULT 'online',
  is_demo        TINYINT(1)   NOT NULL DEFAULT 0,
  arrived_at     DATETIME     NULL,         -- "Came" pressed at
  finished_at    DATETIME     NULL,         -- "Finished" pressed at
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (code),
  UNIQUE KEY (token),
  KEY (barber_id, start_at),
  KEY (customer_phone),
  FOREIGN KEY (barber_id)  REFERENCES barbers(id),
  FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Panel users: admin (owner) or barber (own schedule only)
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','barber') NOT NULL DEFAULT 'admin',
  barber_id     INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (barber_id) REFERENCES barbers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Services in a booking (several people / several services)
CREATE TABLE IF NOT EXISTS appointment_items (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NOT NULL,
  service_id     INT UNSIGNED NOT NULL,
  qty            TINYINT UNSIGNED NOT NULL DEFAULT 1,
  price          DECIMAL(8,2) NOT NULL DEFAULT 0,
  duration_min   SMALLINT NOT NULL DEFAULT 0,
  KEY (appointment_id),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Counter for sequential booking codes
CREATE TABLE IF NOT EXISTS code_counter (
  id   TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  last BIGINT UNSIGNED  NOT NULL DEFAULT 0
) ENGINE=InnoDB;
INSERT IGNORE INTO code_counter (id, last) VALUES (1, 0);

-- Panel notifications: time to start / time is up / not finished
CREATE TABLE IF NOT EXISTS notifications (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NOT NULL,
  barber_id      INT UNSIGNED NOT NULL,
  type           ENUM('start','end','finish') NOT NULL,
  created_at     DATETIME NOT NULL,
  UNIQUE KEY (appointment_id, type),
  KEY (barber_id, id),
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notification_reads (
  notification_id INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  PRIMARY KEY (notification_id, user_id),
  FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Improvement suggestions (from the site and the panel)
CREATE TABLE IF NOT EXISTS feedback (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(100) NULL,
  role       ENUM('customer','barber','other') NOT NULL DEFAULT 'customer',
  contact    VARCHAR(100) NULL,
  message    TEXT NOT NULL,
  source     ENUM('site','panel') NOT NULL DEFAULT 'site',
  user_id    INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  read_at    DATETIME NULL,
  KEY (read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
