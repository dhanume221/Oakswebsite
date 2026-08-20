-- Create database if not exists
CREATE DATABASE IF NOT EXISTS `oaks_residency` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `oaks_residency`;

-- Table structure for table `users`
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `mobile` VARCHAR(20) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `bio` TEXT DEFAULT NULL,
  `profile_picture` VARCHAR(500) DEFAULT NULL,
  `reset_token` VARCHAR(255) DEFAULT NULL,
  `reset_expires_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default Admin User (Email: admin@oaksresidency.com / Password: Admin@1234)
INSERT INTO `users` (`name`, `email`, `mobile`, `password`, `role`) VALUES
('Administrator', 'admin@oaksresidency.com', '9876543210', '$2y$10$w09ZkM4mR5J3p5/gS0XvU.hYx5n8Z2jG/4vF2e5z8yX2w3v4u5t6S', 'admin')
ON DUPLICATE KEY UPDATE `role` = 'admin';

-- Table structure for table `rooms`
DROP TABLE IF EXISTS `rooms`;
CREATE TABLE IF NOT EXISTS `rooms` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `room_name` VARCHAR(100) NOT NULL UNIQUE,
  `price_single` DECIMAL(10,2) NULL,
  `price_double` DECIMAL(10,2) NULL,
  `price_triple` DECIMAL(10,2) NULL,
  `max_adults` INT NOT NULL DEFAULT 2,
  `max_children` INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default room prices
INSERT INTO `rooms` (`room_name`, `price_single`, `price_double`, `price_triple`, `max_adults`, `max_children`) VALUES
('Standard', 2500.00, NULL, NULL, 2, 1),
('Junior Suite', 2800.00, NULL, NULL, 2, 1),
('Premium Triple', 3000.00, NULL, NULL, 3, 0),
('Executive Suite', 3500.00, NULL, NULL, 2, 1)
ON DUPLICATE KEY UPDATE 
  `price_single` = VALUES(`price_single`),
  `price_double` = VALUES(`price_double`),
  `price_triple` = VALUES(`price_triple`),
  `max_adults` = VALUES(`max_adults`),
  `max_children` = VALUES(`max_children`);

-- Table structure for table `bookings`
CREATE TABLE IF NOT EXISTS `bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_reference` VARCHAR(50) NULL,
  `group_reference` VARCHAR(50) NULL,
  `user_id` INT NULL,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `check_in` DATE NOT NULL,
  `check_out` DATE NOT NULL,
  `room_type` VARCHAR(100) NOT NULL,
  `guests` INT NOT NULL,
  `total_price` DECIMAL(10,2) NOT NULL,
  `payment_status` VARCHAR(50) NOT NULL DEFAULT 'pending',
  `razorpay_order_id` VARCHAR(255) NULL,
  `razorpay_payment_id` VARCHAR(255) NULL,
  `razorpay_signature` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1;

-- Table structure for table `room_inventory`
-- status: 1=available, 2=processing/locked (15 min), 0=occupied (paid)
CREATE TABLE IF NOT EXISTS `room_inventory` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `room_type` VARCHAR(100) NOT NULL,
  `room_number` VARCHAR(20) NOT NULL,
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1=available, 2=processing, 0=occupied',
  `lock_expires_at` DATETIME NULL,
  `lock_session_id` VARCHAR(128) NULL,
  `current_booking_id` INT NULL,
  UNIQUE KEY `uq_room_number` (`room_type`, `room_number`),
  FOREIGN KEY (`current_booking_id`) REFERENCES `bookings`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed room inventory (Standard×4, Junior Suite×3, Premium Triple×1, Executive Suite×1)
INSERT INTO `room_inventory` (`room_type`, `room_number`, `status`) VALUES
('Standard', '101', 1),
('Standard', '102', 1),
('Standard', '103', 1),
('Standard', '104', 1),
('Junior Suite', 'JS-1', 1),
('Junior Suite', 'JS-2', 1),
('Junior Suite', 'JS-3', 1),
('Premium Triple', 'PT-1', 1),
('Executive Suite', 'ES-1', 1)
ON DUPLICATE KEY UPDATE `status` = IF(`status` = 1, 1, `status`);
