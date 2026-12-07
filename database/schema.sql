-- Institute Management System - MySQL Schema
-- Compatible with MySQL 5.7+ / 8.0+ and MariaDB 10.4+ (XAMPP)

CREATE DATABASE IF NOT EXISTS institute_management
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE institute_management;

-- 1. Courses
CREATE TABLE IF NOT EXISTS courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_code VARCHAR(32) NOT NULL,
  course_name VARCHAR(150) NOT NULL,
  duration_months INT UNSIGNED NOT NULL,
  fee_amount DECIMAL(10, 2) NOT NULL,
  description TEXT NULL,
  status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courses_code (course_code),
  INDEX idx_courses_status (status),
  INDEX idx_courses_name (course_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Students
CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_no VARCHAR(40) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  guardian_name VARCHAR(150) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(25) NOT NULL,
  gender ENUM('Male', 'Female', 'Other') NOT NULL DEFAULT 'Male',
  dob DATE NULL,
  address TEXT NULL,
  course_id INT UNSIGNED NOT NULL,
  admission_date DATE NOT NULL,
  course_fee DECIMAL(10, 2) NOT NULL,
  discount_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  net_fee DECIMAL(10, 2) NOT NULL,
  status ENUM('active', 'completed', 'dropped') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_students_enrollment (enrollment_no),
  UNIQUE KEY uq_students_email (email),
  INDEX idx_students_course_status (course_id, status),
  INDEX idx_students_admission_date (admission_date),
  INDEX idx_students_name (full_name),
  INDEX idx_students_phone (phone),
  CONSTRAINT fk_students_course
    FOREIGN KEY (course_id) REFERENCES courses(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Fee Payments
CREATE TABLE IF NOT EXISTS fee_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(40) NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  amount_paid DECIMAL(10, 2) NOT NULL,
  payment_date DATE NOT NULL,
  payment_mode ENUM('Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque') NOT NULL DEFAULT 'Cash',
  transaction_ref VARCHAR(100) NULL,
  remarks VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fee_receipt_no (receipt_no),
  INDEX idx_fee_student_date (student_id, payment_date),
  INDEX idx_fee_payment_date (payment_date),
  CONSTRAINT fk_fee_payments_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
