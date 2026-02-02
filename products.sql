-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jan 18, 2026 at 08:56 PM
-- Server version: 10.4.27-MariaDB
-- PHP Version: 8.2.0

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `dms_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(200) NOT NULL,
  `sku` varchar(50) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `purchase_price` decimal(10,2) NOT NULL,
  `sale_price` decimal(10,2) NOT NULL,
  `stock_quantity` int(11) DEFAULT 0,
  `low_stock_threshold` int(11) DEFAULT 10,
  `description` text DEFAULT NULL,
  `packing_details` varchar(100) DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `sku`, `category_id`, `purchase_price`, `sale_price`, `stock_quantity`, `low_stock_threshold`, `description`, `packing_details`, `status`, `created_at`, `updated_at`) VALUES
(23, 'Chicken Corn Soup 50g', 'RS-CCS-50', 15, '40.00', '50.00', 52, 20, 'Chicken Corn Soup', '50g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-10 18:50:20'),
(24, 'Hot And Sour Soup 56g', 'RS-HSS-56', 15, '0.00', '0.00', 0, 20, 'Hot And Sour Soup', '56g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(25, 'Vegetable Soup 53g', 'RS-VS-53', 15, '0.00', '0.00', 0, 20, 'Vegetable Soup', '53g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(26, 'Chicken Powder 18g', 'RS-CP-18', 15, '0.00', '0.00', 0, 20, 'Chicken Powder', '18g * 288/Carton', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(27, 'Chicken Powder 18g Box', 'RS-CP-18B', 15, '0.00', '0.00', 0, 20, 'Chicken Powder Box', '18g * 36/Displaybox * 15/Carton, 540 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(28, 'Chicken Powder 100g', 'RS-CP-100', 15, '0.00', '0.00', 0, 20, 'Chicken Powder', '100g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(29, 'Chicken Powder Pouch 1Kg', 'RS-CP-1KG', 15, '0.00', '0.00', 0, 20, 'Chicken Powder Pouch', '1Kg * 1/Bag * 12/Carton', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(30, 'Chicken Stock Restaurant Pouch 1Kg', 'RS-CS-1KG', 15, '0.00', '0.00', 0, 20, 'Chicken Stock', '1Kg * 1/Bag * 12/Carton', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(31, 'Lime Zaiqa Pouch 400g', 'RS-LZ-400', 15, '0.00', '0.00', 0, 20, 'Lime Zaiqa', '400g * 10/Bag * 2/Carton, 24 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(32, 'Zeera Raita 7g Strip', 'RS-ZR-7S', 15, '0.00', '0.00', 0, 20, 'Zeera Raita', '7g * 480/Carton', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(33, 'Green Raita 7g Strip', 'RS-GR-7S', 15, '0.00', '0.00', 0, 20, 'Green Raita', '7g * 480/Carton', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(34, 'Dashi Kheer Mix 165g', 'RSW-DKM-165', 16, '0.00', '0.00', 0, 20, 'Kheer Mix', '165g * 8/Displaybox * 12/Carton, 96 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(35, 'Mug Cake 55g Sachet', 'RSW-MC-55', 16, '0.00', '0.00', 0, 20, 'Mug Cake', '55g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57'),
(36, 'Crispy Chicken Fry 75g', 'BC-CCF-75', 17, '0.00', '0.00', 0, 20, 'Crispy Chicken Fry', '75g * 12/Displaybox * 12/Carton, 144 pcs', 'active', '2026-01-07 08:46:57', '2026-01-07 08:46:57');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `idx_products_status` (`status`),
  ADD KEY `idx_products_category` (`category_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
