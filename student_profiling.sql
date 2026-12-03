-- Import in phpMyAdmin (Import tab) or paste into the SQL tab.
CREATE DATABASE IF NOT EXISTS student_profiling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_profiling;

CREATE TABLE IF NOT EXISTS users (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  username    VARCHAR(50)  NOT NULL UNIQUE,
  email       VARCHAR(100) NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS students (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  user_id          INT NOT NULL UNIQUE,
  student_no       VARCHAR(20) NOT NULL UNIQUE,
  first_name       VARCHAR(50) NOT NULL,
  middle_name      VARCHAR(50) NULL,
  last_name        VARCHAR(50) NOT NULL,
  sex              ENUM('Male','Female') NOT NULL,
  birthdate        DATE NOT NULL,
  contact_no       VARCHAR(20)  NULL,
  address          VARCHAR(255) NULL,
  course           VARCHAR(100) NOT NULL,
  year_level       TINYINT NOT NULL,
  section          VARCHAR(20) NULL,
  guardian_name    VARCHAR(150) NULL,
  guardian_contact VARCHAR(20)  NULL,
  photo_url        VARCHAR(255) NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_tokens (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  TIMESTAMP NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Sample students. All passwords are: password123
-- (the long value is password_hash('password123'), not the password itself)
-- INSERT IGNORE skips rows that already exist, so importing twice is safe.
INSERT IGNORE INTO users (username, email, password) VALUES
('juan',     'juan@example.com',     '$2y$10$CbPu3PnbDZu20J3wvmsvve843bTQLEwQocrstCg8qPd3FGUPLsGq2'),
('maria',    'maria@example.com',    '$2y$10$CbPu3PnbDZu20J3wvmsvve843bTQLEwQocrstCg8qPd3FGUPLsGq2'),
('angela',   'angela@example.com',   '$2y$10$CbPu3PnbDZu20J3wvmsvve843bTQLEwQocrstCg8qPd3FGUPLsGq2'),
('mark',     'mark@example.com',     '$2y$10$CbPu3PnbDZu20J3wvmsvve843bTQLEwQocrstCg8qPd3FGUPLsGq2'),
('kristine', 'kristine@example.com', '$2y$10$CbPu3PnbDZu20J3wvmsvve843bTQLEwQocrstCg8qPd3FGUPLsGq2');

INSERT IGNORE INTO students (user_id, student_no, first_name, middle_name, last_name, sex, birthdate,
                             contact_no, address, course, year_level, section, guardian_name, guardian_contact)
VALUES
((SELECT id FROM users WHERE username = 'juan'),     '2025-00123', 'Juan',     'Reyes',   'Dela Cruz',  'Male',   '2006-05-14', '09171234567', 'Lahug, Cebu City',        'BS Information Technology', 2, 'A', 'Ana Dela Cruz',    '09170000002'),
((SELECT id FROM users WHERE username = 'maria'),    '2024-00456', 'Maria',    'Lopez',   'Santos',     'Female', '2005-09-02', '09181234567', 'Banilad, Mandaue City',   'BS Computer Science',       3, 'B', 'Rosa Santos',      '09180000001'),
((SELECT id FROM users WHERE username = 'angela'),   '2026-00078', 'Angela',   'Cruz',    'Reyes',      'Female', '2007-02-21', '09191234567', 'Talamban, Cebu City',     'BS Information Technology', 1, 'C', 'Roberto Reyes',    '09190000003'),
((SELECT id FROM users WHERE username = 'mark'),     '2023-00310', 'Mark',     'Garcia',  'Villanueva', 'Male',   '2004-11-08', '09201234567', 'Poblacion, Talisay City', 'BS Computer Science',       4, 'A', 'Lorna Villanueva', '09200000004'),
((SELECT id FROM users WHERE username = 'kristine'), '2025-00215', 'Kristine', 'Mendoza', 'Bautista',   'Female', '2006-07-30', '09211234567', 'Basak, Lapu-Lapu City',   'BS Information Systems',    2, 'B', 'Elena Bautista',   '09210000005');
