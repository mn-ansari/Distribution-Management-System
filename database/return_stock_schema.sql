-- Return Stock Table
-- Stores all stock return transactions (returns to company and returns by shops)

CREATE TABLE IF NOT EXISTS `return_transactions` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_type` ENUM('company', 'shop') NOT NULL COMMENT 'company = return to company, shop = returned by shops',
    `product_id` INT NOT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `quantity_returned` FLOAT NOT NULL,
    `reason` VARCHAR(500),
    `shop_name` VARCHAR(255) COMMENT 'For shop returns only',
    `order_id` INT COMMENT 'Associated order/bill if any',
    `bill_id` INT COMMENT 'Associated bill if any',
    `returned_by` INT COMMENT 'User ID who processed the return',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_product` (`product_id`),
    INDEX `idx_return_type` (`return_type`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_bill_id` (`bill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alias for backward compatibility
CREATE TABLE IF NOT EXISTS `return_with_reason` LIKE `return_transactions`;
