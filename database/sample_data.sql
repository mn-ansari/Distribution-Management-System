-- Sample Data for Distribution Management System
-- Insert after running schema.sql

USE dms_db;

-- Insert Admin User (password: admin123)
INSERT INTO users (username, password, full_name, email, phone, role, status) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin@dms.com', '1234567890', 'admin', 'active');

-- Insert Employee Users (password: employee123)
INSERT INTO users (username, password, full_name, email, phone, role, status) VALUES
('emp1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'John Doe', 'john@dms.com', '9876543210', 'employee', 'active'),
('emp2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Jane Smith', 'jane@dms.com', '9876543211', 'employee', 'active'),
('emp3', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Mike Johnson', 'mike@dms.com', '9876543212', 'employee', 'active');

-- Insert Categories
INSERT INTO categories (name, description) VALUES
('Beverages', 'Soft drinks, juices, and other beverages'),
('Snacks', 'Chips, biscuits, and other snack items'),
('Dairy', 'Milk, cheese, and dairy products'),
('Frozen Foods', 'Frozen vegetables, ice cream, etc.'),
('Personal Care', 'Soap, shampoo, and personal care items'),
('Household', 'Cleaning supplies and household items');

-- Insert Products
INSERT INTO products (name, sku, category_id, purchase_price, sale_price, stock_quantity, low_stock_threshold, description, status) VALUES
('Coca Cola 500ml', 'BEV001', 1, 15.00, 20.00, 150, 20, 'Coca Cola soft drink 500ml bottle', 'active'),
('Pepsi 500ml', 'BEV002', 1, 15.00, 20.00, 120, 20, 'Pepsi soft drink 500ml bottle', 'active'),
('Orange Juice 1L', 'BEV003', 1, 40.00, 55.00, 80, 15, 'Fresh orange juice 1 liter', 'active'),
('Potato Chips 100g', 'SNK001', 2, 25.00, 35.00, 200, 30, 'Crispy potato chips 100g pack', 'active'),
('Biscuits 200g', 'SNK002', 2, 30.00, 45.00, 180, 25, 'Sweet biscuits 200g pack', 'active'),
('Full Cream Milk 1L', 'DAI001', 3, 50.00, 65.00, 100, 20, 'Fresh full cream milk 1 liter', 'active'),
('Cheese 250g', 'DAI002', 3, 80.00, 110.00, 60, 10, 'Processed cheese 250g block', 'active'),
('Frozen Peas 500g', 'FRO001', 4, 60.00, 80.00, 90, 15, 'Frozen green peas 500g', 'active'),
('Ice Cream 500ml', 'FRO002', 4, 120.00, 160.00, 50, 10, 'Vanilla ice cream 500ml', 'active'),
('Shampoo 200ml', 'PER001', 5, 80.00, 120.00, 70, 15, 'Anti-dandruff shampoo 200ml', 'active'),
('Soap 100g', 'PER002', 5, 25.00, 40.00, 150, 30, 'Bathing soap 100g', 'active'),
('Detergent 1kg', 'HOU001', 6, 100.00, 140.00, 110, 20, 'Washing detergent 1kg', 'active'),
('Dish Soap 500ml', 'HOU002', 6, 45.00, 65.00, 95, 15, 'Liquid dish soap 500ml', 'active'),
('Toilet Cleaner 500ml', 'HOU003', 6, 55.00, 80.00, 75, 12, 'Bathroom cleaner 500ml', 'active'),
('Tea 250g', 'BEV004', 1, 120.00, 160.00, 65, 10, 'Premium tea leaves 250g', 'active');

-- Insert Sample Orders
INSERT INTO orders (order_number, customer_name, customer_phone, customer_address, total_amount, status, created_by) VALUES
('ORD001', 'Rajesh Kumar', '9876543201', '123 Main Street, City', 180.00, 'pending', 2),
('ORD002', 'Priya Sharma', '9876543202', '456 Park Avenue, City', 240.00, 'pending', 2),
('ORD003', 'Amit Patel', '9876543203', '789 Market Road, City', 155.00, 'delivered', 2),
('ORD004', 'Sneha Reddy', '9876543204', '321 Garden Lane, City', 320.00, 'pending', 3),
('ORD005', 'Vikram Singh', '9876543205', '654 Business Park, City', 195.00, 'delivered', 3);

-- Insert Order Items
INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES
(1, 1, 5, 20.00, 100.00),
(1, 4, 2, 35.00, 70.00),
(1, 11, 1, 40.00, 40.00),
(2, 2, 6, 20.00, 120.00),
(2, 5, 2, 45.00, 90.00),
(2, 12, 1, 140.00, 140.00),
(3, 3, 2, 55.00, 110.00),
(3, 6, 1, 65.00, 65.00),
(4, 7, 2, 110.00, 220.00),
(4, 9, 1, 160.00, 160.00),
(5, 8, 2, 80.00, 160.00),
(5, 10, 1, 120.00, 120.00);

-- Insert Sample Deliveries
INSERT INTO deliveries (order_id, delivery_person_id, delivery_date, route, status, delivered_at) VALUES
(3, 2, CURDATE(), 'Route A - Downtown', 'delivered', NOW() - INTERVAL 2 DAY),
(5, 3, CURDATE(), 'Route B - Suburbs', 'delivered', NOW() - INTERVAL 1 DAY),
(1, 2, CURDATE() + INTERVAL 1 DAY, 'Route A - Downtown', 'assigned', NULL),
(2, 3, CURDATE() + INTERVAL 1 DAY, 'Route B - Suburbs', 'assigned', NULL),
(4, 2, CURDATE() + INTERVAL 1 DAY, 'Route A - Downtown', 'assigned', NULL);

-- Insert Sample Sales (from delivered orders)
INSERT INTO sales (order_id, delivery_id, product_id, quantity, unit_price, total_amount, sold_by, sale_date) VALUES
(3, 1, 3, 2, 55.00, 110.00, 2, DATE(NOW() - INTERVAL 2 DAY)),
(3, 1, 6, 1, 65.00, 65.00, 2, DATE(NOW() - INTERVAL 2 DAY)),
(5, 2, 8, 2, 80.00, 160.00, 3, DATE(NOW() - INTERVAL 1 DAY)),
(5, 2, 10, 1, 120.00, 120.00, 3, DATE(NOW() - INTERVAL 1 DAY));

-- Insert Stock Movements for delivered orders
INSERT INTO stock_movements (product_id, movement_type, quantity, reference_id, reference_type, created_by) VALUES
(3, 'sale', -2, 3, 'order', 2),
(6, 'sale', -1, 3, 'order', 2),
(8, 'sale', -2, 5, 'order', 3),
(10, 'sale', -1, 5, 'order', 3);

