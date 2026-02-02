-- Simple Load Sheet Schema for Manager Approval System
-- Run this after schema.sql

USE dms_db;

-- Load Sheets Table
CREATE TABLE IF NOT EXISTS load_sheets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loadsheet_no VARCHAR(50) UNIQUE NOT NULL,
    delivery_date DATE NOT NULL,
    route VARCHAR(200),
    vehicle_id INT COMMENT 'Optional reference to vehicle/transport',
    vehicle_number VARCHAR(50),
    distributor_id INT COMMENT 'Delivery person / distributor',
    created_by INT NOT NULL COMMENT 'Manager who created it',
    type ENUM('Auto', 'Manual') DEFAULT 'Auto' COMMENT 'Auto = from orders, Manual = custom',
    status ENUM('Generated', 'Finalized', 'Dispatched', 'Delivered', 'Cancelled') DEFAULT 'Generated',
    notes TEXT,
    approved_at TIMESTAMP NULL COMMENT 'When manager approved/finalized',
    finalized_at TIMESTAMP NULL COMMENT 'When stock was deducted',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (distributor_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_loadsheet_no (loadsheet_no),
    INDEX idx_delivery_date (delivery_date),
    INDEX idx_status (status),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Load Sheet Orders Table (links orders to load sheet)
CREATE TABLE IF NOT EXISTS loadsheet_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loadsheet_id INT NOT NULL,
    order_id INT NULL COMMENT 'NULL for custom items',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loadsheet_id) REFERENCES load_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_order_loadsheet (order_id, loadsheet_id) COMMENT 'One order in one load sheet (when order_id is NOT NULL)',
    INDEX idx_loadsheet_id (loadsheet_id),
    INDEX idx_order_id (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Load Sheet Items Table (all items in load sheet - from orders or custom)
CREATE TABLE IF NOT EXISTS loadsheet_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loadsheet_id INT NOT NULL,
    product_id INT NULL COMMENT 'NULL for custom items',
    custom_item_name VARCHAR(200) COMMENT 'For manual custom items',
    quantity DECIMAL(10, 2) NOT NULL,
    unit VARCHAR(20) DEFAULT 'pcs',
    reason TEXT COMMENT 'Reason for custom item (if manual)',
    is_custom BOOLEAN DEFAULT FALSE COMMENT 'True for custom items, False for from orders',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loadsheet_id) REFERENCES load_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_loadsheet_id (loadsheet_id),
    INDEX idx_product_id (product_id),
    INDEX idx_is_custom (is_custom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Note: The unique constraint on loadsheet_orders ensures one order can only be in one load sheet
-- But we need application logic to check for active load sheets only

