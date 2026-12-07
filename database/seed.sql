-- Sample Seed Data for Institute Management System
-- Contains realistic demonstration courses, student records, and fee receipts.

USE institute_management;

INSERT INTO courses (id, course_code, course_name, duration_months, fee_amount, description, status) VALUES
  (1, 'FSWD-101', 'Full Stack Web Development', 6, 32000.00, 'HTML5, CSS3, JavaScript, React, PHP/Node.js, and MySQL database engineering.', 'active'),
  (2, 'DSAI-201', 'Data Science & Python AI', 8, 45000.00, 'Python, Pandas, Statistics, Machine Learning, and SQL analytics.', 'active'),
  (3, 'PYPR-102', 'Core & Advanced Python', 3, 14000.00, 'Object-oriented Python, scripting, automation, and REST API integration.', 'active'),
  (4, 'TALLY-105', 'Tally Prime & GST Accounting', 4, 12000.00, 'Practical accounting, GST filing, TDS, payroll, and financial reporting.', 'active'),
  (5, 'UIUX-108', 'UI/UX Product Design', 4, 22000.00, 'Design thinking, wireframing, Figma prototyping, and usability testing.', 'active'),
  (6, 'CYBER-301', 'Cyber Security Fundamentals', 6, 36000.00, 'Networking basics, Linux security, OWASP Top 10, and ethical hacking labs.', 'active')
ON DUPLICATE KEY UPDATE
  course_name = VALUES(course_name),
  duration_months = VALUES(duration_months),
  fee_amount = VALUES(fee_amount),
  description = VALUES(description),
  status = VALUES(status);

INSERT INTO students (
  id, enrollment_no, full_name, guardian_name, email, phone, gender, dob, address,
  course_id, admission_date, course_fee, discount_amount, net_fee, status
) VALUES
  (1, 'IMS-2026-0001', 'Aarav Sharma', 'Rajesh Sharma', 'aarav.sharma@example.com', '9876543210', 'Male', '2004-05-14', 'MP Nagar Zone II, Bhopal', 1, '2026-08-05', 32000.00, 2000.00, 30000.00, 'active'),
  (2, 'IMS-2026-0002', 'Priya Verma', 'Suresh Verma', 'priya.verma@example.com', '9826112233', 'Female', '2003-11-22', 'Arera Colony, Bhopal', 2, '2026-08-12', 45000.00, 5000.00, 40000.00, 'active'),
  (3, 'IMS-2026-0003', 'Rohan Patel', 'Mahesh Patel', 'rohan.patel@example.com', '9755443322', 'Male', '2005-02-09', 'Kolar Road, Bhopal', 3, '2026-09-01', 14000.00, 0.00, 14000.00, 'active'),
  (4, 'IMS-2026-0004', 'Ananya Singh', 'Vikram Singh', 'ananya.singh@example.com', '9893221144', 'Female', '2004-07-19', 'Indrapuri Sector C, Bhopal', 1, '2026-09-10', 32000.00, 0.00, 32000.00, 'active'),
  (5, 'IMS-2026-0005', 'Kabir Khan', 'Imran Khan', 'kabir.khan@example.com', '9981776655', 'Male', '2003-04-30', 'Shahpura, Bhopal', 4, '2026-10-02', 12000.00, 1000.00, 11000.00, 'completed'),
  (6, 'IMS-2026-0006', 'Sneha Joshi', 'Dinesh Joshi', 'sneha.joshi@example.com', '9425009988', 'Female', '2004-09-12', 'Awadhpuri, Bhopal', 5, '2026-10-18', 22000.00, 2000.00, 20000.00, 'active'),
  (7, 'IMS-2026-0007', 'Devansh Tiwari', 'Prakash Tiwari', 'devansh.tiwari@example.com', '9111223344', 'Male', '2005-01-25', 'Bairagarh, Bhopal', 6, '2026-11-04', 36000.00, 0.00, 36000.00, 'active'),
  (8, 'IMS-2026-0008', 'Neha Dubey', 'Anil Dubey', 'neha.dubey@example.com', '9300556677', 'Female', '2004-12-03', 'Habibganj, Bhopal', 2, '2026-11-15', 45000.00, 0.00, 45000.00, 'active')
ON DUPLICATE KEY UPDATE
  full_name = VALUES(full_name),
  course_id = VALUES(course_id),
  status = VALUES(status);

INSERT INTO fee_payments (
  id, receipt_no, student_id, amount_paid, payment_date, payment_mode, transaction_ref, remarks
) VALUES
  (1, 'RCP-2026-00001', 1, 15000.00, '2026-08-05', 'UPI', 'UPI-48291038', 'Admission installment'),
  (2, 'RCP-2026-00002', 1, 10000.00, '2026-10-05', 'Bank Transfer', 'NEFT-992011', 'Second installment'),
  (3, 'RCP-2026-00003', 2, 20000.00, '2026-08-12', 'Card', 'POS-771204', 'Admission fee'),
  (4, 'RCP-2026-00004', 3, 14000.00, '2026-09-01', 'Cash', NULL, 'Full course fee paid at registration'),
  (5, 'RCP-2026-00005', 4, 12000.00, '2026-09-10', 'UPI', 'UPI-66120984', 'First installment'),
  (6, 'RCP-2026-00006', 5, 11000.00, '2026-10-02', 'Cash', NULL, 'Full discounted fee'),
  (7, 'RCP-2026-00007', 6, 8000.00, '2026-10-18', 'UPI', 'UPI-55201922', 'Admission deposit'),
  (8, 'RCP-2026-00008', 7, 10000.00, '2026-11-04', 'Bank Transfer', 'IMPS-330192', 'Initial registration fee')
ON DUPLICATE KEY UPDATE
  amount_paid = VALUES(amount_paid),
  payment_date = VALUES(payment_date),
  payment_mode = VALUES(payment_mode);
