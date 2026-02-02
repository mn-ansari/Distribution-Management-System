-- Stock Return Schema Extension
-- Run this after main schema and loadsheet schema

USE dms_db;

-- Update stock_movements table to include 'return' type (if not exists)
ALTER TABLE stock_movements 
MODIFY COLUMN movement_type ENUM('purchase', 'sale', 'adjustment', 'return') NOT NULL;

-- Stock Returns Table
CREATE TABLE IF NOT EXISTS stock_returns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loadsheet_id INT NOT NULL,
    product_id INT NOT NULL,
    return_quantity DECIMAL(10, 2) NOT NULL,
    reason TEXT,
    returned_by INT,
    returned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loadsheet_id) REFERENCES load_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    FOREIGN KEY (returned_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_loadsheet_id (loadsheet_id),
    INDEX idx_product_id (product_id),
    INDEX idx_returned_at (returned_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

