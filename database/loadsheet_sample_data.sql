-- Sample Data for Load Sheet System
-- Run this after loadsheet_schema.sql

USE dms_db;

-- Insert Distribution Areas
INSERT INTO distribution_areas (area_code, area_name, address, contact_person, contact_phone, status) VALUES
('AREA001', 'Downtown Distribution Center', '123 Main Street, City', 'Rajesh Kumar', '9876543201', 'active'),
('AREA002', 'Suburban Distribution Center', '456 Park Avenue, City', 'Priya Sharma', '9876543202', 'active'),
('AREA003', 'Rural Distribution Center', '789 Market Road, City', 'Amit Patel', '9876543203', 'active');

-- Insert Beneficiaries
INSERT INTO beneficiaries (beneficiary_code, full_name, phone, address, area_id, family_size, qr_code, token, status) VALUES
('BEN001', 'Ramesh Kumar', '9123456780', '101 First Street, Downtown', 1, 4, 'QR_BEN001_2024', 'TOK001', 'active'),
('BEN002', 'Sita Devi', '9123456781', '102 Second Street, Downtown', 1, 3, 'QR_BEN002_2024', 'TOK002', 'active'),
('BEN003', 'Mohan Singh', '9123456782', '103 Third Street, Downtown', 1, 5, 'QR_BEN003_2024', 'TOK003', 'active'),
('BEN004', 'Lakshmi Reddy', '9123456783', '201 Park Lane, Suburbs', 2, 4, 'QR_BEN004_2024', 'TOK004', 'active'),
('BEN005', 'Krishna Iyer', '9123456784', '202 Garden Road, Suburbs', 2, 2, 'QR_BEN005_2024', 'TOK005', 'active'),
('BEN006', 'Anjali Nair', '9123456785', '301 Village Street, Rural', 3, 6, 'QR_BEN006_2024', 'TOK006', 'active'),
('BEN007', 'Vikram Joshi', '9123456786', '302 Farm Road, Rural', 3, 3, 'QR_BEN007_2024', 'TOK007', 'active');

-- Insert Product Allocations (assuming products from sample_data.sql exist)
-- Rice allocation: 5 kg per person
INSERT INTO product_allocations (beneficiary_id, product_id, quantity_per_cycle, unit, effective_from, status) VALUES
(1, 15, 20.00, 'kg', CURDATE(), 'active'),  -- Rice for 4 people * 5 kg
(2, 15, 15.00, 'kg', CURDATE(), 'active'),  -- Rice for 3 people * 5 kg
(3, 15, 25.00, 'kg', CURDATE(), 'active'),  -- Rice for 5 people * 5 kg
(4, 15, 20.00, 'kg', CURDATE(), 'active'),  -- Rice for 4 people * 5 kg
(5, 15, 10.00, 'kg', CURDATE(), 'active'),  -- Rice for 2 people * 5 kg
(6, 15, 30.00, 'kg', CURDATE(), 'active'),  -- Rice for 6 people * 5 kg
(7, 15, 15.00, 'kg', CURDATE(), 'active');  -- Rice for 3 people * 5 kg

-- If you want to add allocations for other products (like tea), you can add them similarly
-- For example, tea allocation: 250g per family
-- INSERT INTO product_allocations (beneficiary_id, product_id, quantity_per_cycle, unit, effective_from, status) VALUES
-- (1, 15, 0.25, 'kg', CURDATE(), 'active'),  -- Tea for family

-- Note: Make sure product ID 15 (or whichever product ID you want to use) exists in your products table
-- Adjust the product_id values based on your actual product IDs from sample_data.sql


