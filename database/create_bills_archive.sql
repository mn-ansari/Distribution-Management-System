-- Bills Archive Table
-- Immutable backup and audit record for all confirmed bills
-- Stores complete bill snapshot (order data + items as JSON)

CREATE TABLE IF NOT EXISTS bills_archive (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    order_number VARCHAR(50) NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    customer_phone VARCHAR(20),
    customer_address TEXT,
    bill_description TEXT,
    shop_address TEXT,
    employee_name VARCHAR(100),
    payment_mode VARCHAR(50),
    subtotal_amount DECIMAL(10, 2) NOT NULL,
    gst_percentage DECIMAL(5, 2) DEFAULT 0,
    gst_amount DECIMAL(10, 2) DEFAULT 0,
    tax_amount DECIMAL(10, 2) DEFAULT 0,
    total_amount DECIMAL(10, 2) NOT NULL,
    bill_items JSON,
    delivery_date DATE,
    route VARCHAR(200),
    created_by INT,
    created_by_name VARCHAR(100),
    confirmed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_order_id (order_id),
    INDEX idx_order_number (order_number),
    INDEX idx_confirmed_at (confirmed_at),
    INDEX idx_customer_name (customer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Optional: Archive old bills periodically to another table for long-term storage
-- You can add a scheduled job to move bills older than 2 years to bills_archive_old
