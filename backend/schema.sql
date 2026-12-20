-- Database: e_order (use the same schema for e_order_test)
CREATE DATABASE IF NOT EXISTS `e_order` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `e_order`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL COMMENT 'Stores hashed passwords only',
  `name` varchar(100) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `username` (`username`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE IF NOT EXISTS `commands` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `command_number` varchar(100) NOT NULL,
  `title` varchar(1000) NOT NULL,
  `date_received` date NOT NULL,
  `document_type` varchar(50) NOT NULL DEFAULT 'คำสั่ง',
  `type` enum('TOR','Evaluation','Inspection') NOT NULL,
  `agency` varchar(255) DEFAULT NULL,
  `budget` decimal(15,2) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `status` enum('In Progress','Completed','Cancelled') DEFAULT 'In Progress',
  `fiscal_year` varchar(10) NOT NULL,
  `fiscal_half` enum('first_half','second_half') NOT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_type` (`type`) USING BTREE,
  KEY `idx_status` (`status`) USING BTREE,
  KEY `idx_fiscal_year` (`fiscal_year`) USING BTREE,
  KEY `fk_commands_users` (`user_id`) USING BTREE,
  CONSTRAINT `fk_commands_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;
