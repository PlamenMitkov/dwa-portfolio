-- Database: `supplier` (Доставчик на храна - Glovo / Takeaway / Plamexpress)
-- Версия за разпределени уеб приложения (DWA)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- --------------------------------------------------------
-- Структура на таблица `restaurant`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `restaurant` (
  `Id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `restaurant_name` varchar(255) NOT NULL,
  `restaurant_code` varchar(50) NOT NULL,
  `address` varchar(255) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `contact_person` varchar(255) NOT NULL,
  `service_API` varchar(255) NOT NULL,
  PRIMARY KEY (`Id`),
  UNIQUE KEY `restaurant_code_idx` (`restaurant_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `restaurant` (`Id`, `restaurant_name`, `restaurant_code`, `address`, `phone`, `contact_person`, `service_API`) VALUES
(1, 'Bellissimo Demo', 'BEL', 'Demo address 1', '0000000001', 'Demo Manager', 'http://127.0.0.1:8081/api'),
(2, 'Vidov Demo', 'VID', 'Demo address 2', '0000000002', 'Demo Manager', 'http://127.0.0.1:8082/api'),
(3, 'Positano Demo', 'POS', 'Demo address 3', '0000000003', 'Demo Manager', 'http://127.0.0.1:8083/api')
ON DUPLICATE KEY UPDATE `restaurant_name` = VALUES(`restaurant_name`);

-- --------------------------------------------------------
-- Структура на таблица `orders`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `orders` (
  `Id_order_SPL` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `Id_order_RSNT` varchar(50) NOT NULL,
  `main_restaurant` varchar(255) NOT NULL,
  `order_date` datetime NOT NULL DEFAULT current_timestamp(),
  `delivery_time` varchar(50) NOT NULL,
  `customer_firstname` varchar(255) NOT NULL,
  `customer_lastname` varchar(255) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `address` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `order_status` tinyint(4) NOT NULL DEFAULT 1,
  PRIMARY KEY (`Id_order_SPL`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Структура на таблица `order_products`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `order_products` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `Id_order_SPL` int(10) UNSIGNED NOT NULL,
  `product_Id` varchar(255) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `Id_restaurant` int(10) UNSIGNED DEFAULT NULL,
  `restaurant_code` varchar(50) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `notes` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `Id_order_SPL` (`Id_order_SPL`),
  KEY `Id_restaurant` (`Id_restaurant`),
  CONSTRAINT `fk_order_products_order` FOREIGN KEY (`Id_order_SPL`) REFERENCES `orders` (`Id_order_SPL`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Съвместимост с по-ранно име на таблицата `order`
CREATE OR REPLACE VIEW `order` AS SELECT * FROM `orders`;

-- Примерни данни за поръчки
INSERT INTO `orders` (`Id_order_SPL`, `Id_order_RSNT`, `main_restaurant`, `order_date`, `delivery_time`, `customer_firstname`, `customer_lastname`, `phone`, `address`, `email`, `price`, `order_status`) VALUES
(1, 'DEMO001', 'Bellissimo Demo', '2026-01-01 11:20:00', '2026-01-01 12:30:00', 'Portfolio', 'Client', '0000000000', 'Demo address', 'demo@example.invalid', 24.50, 1),
(2, 'DEMO002', 'Positano Demo', '2026-01-02 11:45:00', '2026-01-02 13:00:00', 'Sample', 'Customer', '0000000000', 'Demo address', 'sample@example.invalid', 46.00, 2);

INSERT INTO `order_products` (`id`, `Id_order_SPL`, `product_Id`, `product_name`, `Id_restaurant`, `restaurant_code`, `quantity`, `notes`) VALUES
(1, 1, '1002', 'Demo chicken dish', 1, 'BEL', 2, 'extra vegetables'),
(2, 1, '1001', 'Demo pasta dish', 1, 'BEL', 1, ''),
(3, 2, '101', 'Demo grilled dish', 3, 'POS', 2, 'no onions');

COMMIT;
