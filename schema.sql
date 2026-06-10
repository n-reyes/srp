-- =====================================================================
-- Supplies Requisition Portal (SRP) — MySQL Schema + Seed Data
-- Target: MySQL 5.7+ / MariaDB 10.3+
-- Charset: utf8mb4
-- =====================================================================

CREATE DATABASE IF NOT EXISTS srp_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE srp_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS prf_log;
DROP TABLE IF EXISTS consolidation_items;
DROP TABLE IF EXISTS consolidations;
DROP TABLE IF EXISTS attachments;
DROP TABLE IF EXISTS request_items;
DROP TABLE IF EXISTS requests;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS submission_windows;
DROP TABLE IF EXISTS holidays;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS departments;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------
-- DEPARTMENTS
-- ----------------------------------------------------------
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    code VARCHAR(20) NOT NULL UNIQUE,
    description VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- USERS
-- Roles: super_admin, admin_dept_head, dept_head, requestor
-- ----------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','admin_dept_head','dept_head','requestor') NOT NULL,
    department_id INT DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_dept ON users(department_id);

-- ----------------------------------------------------------
-- ITEM MASTER LIST
-- ----------------------------------------------------------
CREATE TABLE items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(200) NOT NULL,
    description TEXT DEFAULT NULL,
    unit VARCHAR(40) NOT NULL DEFAULT 'pcs',
    category ENUM('office','cleaning','others') NOT NULL DEFAULT 'office',
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- REQUESTS (one per submission per requestor per cycle)
-- ----------------------------------------------------------
CREATE TABLE requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(40) NOT NULL UNIQUE,
    requestor_id INT NOT NULL,
    department_id INT NOT NULL,
    cycle_type ENUM('office_quarterly','cleaning_monthly') NOT NULL DEFAULT 'office_quarterly',
    cycle_period VARCHAR(20) NOT NULL,
    justification TEXT DEFAULT NULL,
    status ENUM(
        'draft','submitted','approved_dept','returned','rejected',
        'consolidated','approved_final','prf_generated','expired'
    ) NOT NULL DEFAULT 'draft',
    approver_id INT DEFAULT NULL,
    approver_remarks TEXT DEFAULT NULL,
    submitted_at DATETIME DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    total_items INT NOT NULL DEFAULT 0,
    total_quantity INT NOT NULL DEFAULT 0,
    total_estimated_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    submission_window_id INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (requestor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    FOREIGN KEY (approver_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_requests_status ON requests(status);
CREATE INDEX idx_requests_dept ON requests(department_id);
CREATE INDEX idx_requests_requestor ON requests(requestor_id);
CREATE INDEX idx_requests_cycle ON requests(cycle_period);

-- ----------------------------------------------------------
-- REQUEST LINE ITEMS
-- ----------------------------------------------------------
CREATE TABLE request_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    specifications TEXT DEFAULT NULL,
    remarks TEXT DEFAULT NULL,
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE INDEX idx_ri_request ON request_items(request_id);
CREATE INDEX idx_ri_item ON request_items(item_id);

-- ----------------------------------------------------------
-- ATTACHMENTS (inventory evidence pictures)
-- ----------------------------------------------------------
CREATE TABLE attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    request_item_id INT DEFAULT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT NOT NULL DEFAULT 0,
    mime_type VARCHAR(80) NOT NULL,
    uploaded_by INT NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
    FOREIGN KEY (request_item_id) REFERENCES request_items(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- CONSOLIDATIONS (Admin Purchasing combines approved dept requests)
-- ----------------------------------------------------------
CREATE TABLE consolidations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(40) NOT NULL UNIQUE,
    cycle_period VARCHAR(20) NOT NULL,
    cycle_type ENUM('office_quarterly','cleaning_monthly') NOT NULL DEFAULT 'office_quarterly',
    prepared_by INT NOT NULL,
    status ENUM('draft','submitted','approved','returned','prf_generated') NOT NULL DEFAULT 'draft',
    admin_head_id INT DEFAULT NULL,
    admin_remarks TEXT DEFAULT NULL,
    total_items INT NOT NULL DEFAULT 0,
    total_quantity INT NOT NULL DEFAULT 0,
    total_estimated_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    submitted_at DATETIME DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    prf_reference VARCHAR(80) DEFAULT NULL,
    prf_generated_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (prepared_by) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (admin_head_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- CONSOLIDATION LINE ITEMS (aggregated by item, with department breakdown JSON)
-- ----------------------------------------------------------
CREATE TABLE consolidation_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    consolidation_id INT NOT NULL,
    item_id INT NOT NULL,
    total_quantity INT NOT NULL DEFAULT 0,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    department_breakdown TEXT DEFAULT NULL,
    source_request_ids TEXT DEFAULT NULL,
    FOREIGN KEY (consolidation_id) REFERENCES consolidations(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- NOTIFICATIONS (in-app + email log)
-- ----------------------------------------------------------
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(40) NOT NULL DEFAULT 'info',
    link VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    email_sent TINYINT(1) NOT NULL DEFAULT 0,
    email_status VARCHAR(40) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_notif_user ON notifications(user_id, is_read);

-- ----------------------------------------------------------
-- AUDIT LOG
-- ----------------------------------------------------------
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id INT DEFAULT NULL,
    previous_value TEXT DEFAULT NULL,
    new_value TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_audit_entity ON audit_log(entity_type, entity_id);
CREATE INDEX idx_audit_user ON audit_log(user_id);

-- ----------------------------------------------------------
-- SUBMISSION WINDOWS
-- ----------------------------------------------------------
CREATE TABLE submission_windows (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cycle_type ENUM('office_quarterly','cleaning_monthly') NOT NULL DEFAULT 'office_quarterly',
    cycle_period VARCHAR(20) NOT NULL,
    opens_at DATETIME NOT NULL,
    closes_at DATETIME NOT NULL,
    status ENUM('scheduled','open','closed') NOT NULL DEFAULT 'scheduled',
    notified TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_window_status ON submission_windows(status);

-- ----------------------------------------------------------
-- HOLIDAYS
-- ----------------------------------------------------------
CREATE TABLE holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    holiday_date DATE NOT NULL UNIQUE,
    description VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- PRF LOG (integration record with PRF Portal)
-- ----------------------------------------------------------
CREATE TABLE prf_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    consolidation_id INT NOT NULL,
    prf_reference VARCHAR(80) NOT NULL,
    payload TEXT DEFAULT NULL,
    response TEXT DEFAULT NULL,
    status ENUM('success','failed','pending') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (consolidation_id) REFERENCES consolidations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- PASSWORD RESETS
-- ----------------------------------------------------------
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(120) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- SETTINGS (key/value)
-- ----------------------------------------------------------
CREATE TABLE settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================================
-- SEED DATA
-- =====================================================================

INSERT INTO settings (setting_key, setting_value) VALUES
('company_name', 'Your Organization'),
('submission_open_day', '8'),
('submission_window_days', '2'),
('submission_close_time', '12:00:00'),
('prf_portal_endpoint', 'https://prf.example.local/api/generate'),
('smtp_host', 'smtp.example.com'),
('smtp_port', '587'),
('smtp_user', 'no-reply@example.com'),
('smtp_pass', 'changeme'),
('smtp_from_name', 'SRP System');

INSERT INTO departments (name, code, description) VALUES
('Administration', 'ADMIN', 'Administrative office'),
('Information Technology', 'IT', 'IT department'),
('Human Resources', 'HR', 'HR department'),
('Finance', 'FIN', 'Finance and Accounting'),
('Operations', 'OPS', 'Operations department'),
('Marketing', 'MKT', 'Marketing and Communications');

-- Default password for all seed users: Password123!
-- bcrypt hash of 'Password123!'
INSERT INTO users (full_name, email, password_hash, role, department_id) VALUES
('Super Admin', 'superadmin@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'super_admin', 1),
('Admin Department Head', 'adminhead@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'admin_dept_head', 1),
('IT Department Head', 'ithead@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'dept_head', 2),
('HR Department Head', 'hrhead@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'dept_head', 3),
('Finance Department Head', 'finhead@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'dept_head', 4),
('IT Requestor', 'itreq@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'requestor', 2),
('HR Requestor', 'hrreq@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'requestor', 3),
('Finance Requestor', 'finreq@srp.local', '$2y$10$3xtUNf7R/ZIh8O4Ap.HJ9.V.INjhT1oD44ACA3tQtME0NEZHxTy8a', 'requestor', 4);

INSERT INTO items (code, name, description, unit, category, unit_price, created_by) VALUES
('OFF-001', 'A4 Bond Paper', 'White bond paper, 80gsm, 500 sheets', 'ream', 'office', 250.00, 1),
('OFF-002', 'Black Ballpen', 'Standard 0.5mm black ink ballpen', 'pcs', 'office', 12.00, 1),
('OFF-003', 'Sticky Notes', 'Yellow 3x3in sticky notes, 100 sheets', 'pad', 'office', 45.00, 1),
('OFF-004', 'Stapler', 'Heavy duty stapler', 'pcs', 'office', 280.00, 1),
('OFF-005', 'Staple Wire', 'Standard No. 35 staple wire', 'box', 'office', 35.00, 1),
('OFF-006', 'Folder Long', 'Brown long folder', 'pcs', 'office', 8.00, 1),
('OFF-007', 'Ink Cartridge Black', 'HP 680 black ink cartridge', 'pcs', 'office', 650.00, 1),
('CLN-001', 'Hand Soap', 'Antibacterial liquid hand soap, 500ml', 'bottle', 'cleaning', 95.00, 1),
('CLN-002', 'Alcohol 70%', 'Isopropyl alcohol 70%, 500ml', 'bottle', 'cleaning', 110.00, 1),
('CLN-003', 'Tissue Roll', 'Bathroom tissue roll, 2-ply', 'roll', 'cleaning', 25.00, 1),
('CLN-004', 'Trash Bag Large', 'Black trash bag, large', 'pack', 'cleaning', 75.00, 1),
('CLN-005', 'Disinfectant Spray', 'Multi-surface disinfectant, 500ml', 'bottle', 'cleaning', 180.00, 1);

-- Sample holiday (e.g., New Year's day)
INSERT INTO holidays (holiday_date, description) VALUES
('2026-01-01', 'New Year''s Day'),
('2026-04-09', 'Araw ng Kagitingan'),
('2026-05-01', 'Labor Day'),
('2026-06-12', 'Independence Day'),
('2026-12-25', 'Christmas Day'),
('2026-12-30', 'Rizal Day');
