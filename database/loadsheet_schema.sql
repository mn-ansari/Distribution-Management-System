-- Load Sheet System Database Schema Extension
-- Run this after schema.sql to add beneficiary-based load sheet functionality

USE dms_db;

-- Distribution Areas/Centers Table
CREATE TABLE IF NOT EXISTS distribution_areas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    area_code VARCHAR(50) UNIQUE NOT NULL,
    area_name VARCHAR(200) NOT NULL,
    address TEXT,
    contact_person VARCHAR(100),
    contact_phone VARCHAR(20),
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Beneficiaries Table
CREATE TABLE IF NOT EXISTS beneficiaries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    beneficiary_code VARCHAR(50) UNIQUE NOT NULL,
    full_name VARCHAR(200) NOT NULL,
    phone VARCHAR(20),
    address TEXT NOT NULL,
    area_id INT NOT NULL,
    family_size INT DEFAULT 1,
    qr_code VARCHAR(255) UNIQUE,
    token VARCHAR(100) UNIQUE,
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (area_id) REFERENCES distribution_areas(id) ON DELETE RESTRICT,
    INDEX idx_area_id (area_id),
    INDEX idx_beneficiary_code (beneficiary_code),
    INDEX idx_qr_code (qr_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Product Allocations Table (per beneficiary per product)
CREATE TABLE IF NOT EXISTS product_allocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    beneficiary_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity_per_cycle DECIMAL(10, 2) NOT NULL COMMENT 'Quantity allocated per beneficiary per distribution cycle',
    unit VARCHAR(20) DEFAULT 'kg',
    effective_from DATE,
    effective_to DATE,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_beneficiary_id (beneficiary_id),
    INDEX idx_product_id (product_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Load Sheets Table
CREATE TABLE IF NOT EXISTS load_sheets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    load_sheet_number VARCHAR(50) UNIQUE NOT NULL,
    distribution_date DATE NOT NULL,
    area_id INT NOT NULL,
    vehicle_number VARCHAR(50),
    driver_name VARCHAR(100),
    distributor_id INT COMMENT 'Delivery person/user responsible',
    batch_id VARCHAR(100),
    qr_code VARCHAR(255) UNIQUE,
    status ENUM('draft', 'issued', 'in_transit', 'distributed', 'cancelled') DEFAULT 'draft',
    total_beneficiaries INT DEFAULT 0,
    notes TEXT,
    issued_by INT,
    issued_at TIMESTAMP NULL,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (area_id) REFERENCES distribution_areas(id) ON DELETE RESTRICT,
    FOREIGN KEY (distributor_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_load_sheet_number (load_sheet_number),
    INDEX idx_distribution_date (distribution_date),
    INDEX idx_area_id (area_id),
    INDEX idx_status (status),
    INDEX idx_batch_id (batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Load Sheet Items Table (products in load sheet)
CREATE TABLE IF NOT EXISTS load_sheet_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    load_sheet_id INT NOT NULL,
    product_id INT NOT NULL,
    required_quantity DECIMAL(10, 2) NOT NULL COMMENT 'Total quantity needed for all beneficiaries',
    issued_quantity DECIMAL(10, 2) DEFAULT 0 COMMENT 'Actual quantity issued from warehouse',
    unit VARCHAR(20) DEFAULT 'kg',
    stock_checked BOOLEAN DEFAULT FALSE,
    stock_available BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (load_sheet_id) REFERENCES load_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_load_sheet_id (load_sheet_id),
    INDEX idx_product_id (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Load Sheet Beneficiaries Table (which beneficiaries are in this load sheet)
CREATE TABLE IF NOT EXISTS load_sheet_beneficiaries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    load_sheet_id INT NOT NULL,
    beneficiary_id INT NOT NULL,
    distribution_status ENUM('pending', 'distributed', 'missed') DEFAULT 'pending',
    distributed_at TIMESTAMP NULL,
    distributed_by INT,
    notes TEXT,
    FOREIGN KEY (load_sheet_id) REFERENCES load_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(id) ON DELETE RESTRICT,
    FOREIGN KEY (distributed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_load_sheet_id (load_sheet_id),
    INDEX idx_beneficiary_id (beneficiary_id),
    INDEX idx_distribution_status (distribution_status),
    UNIQUE KEY unique_load_beneficiary (load_sheet_id, beneficiary_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Distribution Log Table (for audit trail)
CREATE TABLE IF NOT EXISTS distribution_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    load_sheet_id INT NOT NULL,
    beneficiary_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity_distributed DECIMAL(10, 2) NOT NULL,
    distribution_date DATE NOT NULL,
    distributed_by INT,
    scanned_qr_code VARCHAR(255),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (load_sheet_id) REFERENCES load_sheets(id) ON DELETE RESTRICT,
    FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(id) ON DELETE RESTRICT,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    FOREIGN KEY (distributed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_load_sheet_id (load_sheet_id),
    INDEX idx_beneficiary_id (beneficiary_id),
    INDEX idx_distribution_date (distribution_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


