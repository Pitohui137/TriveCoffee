-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 19, 2025 at 09:54 PM
-- Server version: 10.6.23-MariaDB-cll-lve-log
-- PHP Version: 8.1.33

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ferrenz1_kopi`
--

-- --------------------------------------------------------

--
-- Table structure for table `menu`
--

CREATE TABLE `menu` (
  `menu_id` int(11) NOT NULL,
  `nama_menu` varchar(100) NOT NULL,
  `harga` int(11) NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `gambar` varchar(255) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 20
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `menu`
--

INSERT INTO `menu` (`menu_id`, `nama_menu`, `harga`, `kategori`, `gambar`, `stok`) VALUES
(1, 'Americano', 15000, 'Coffee', 'assets/image/menu/americano/images.png', 276),
(2, 'Espresso', 15000, 'Coffee', 'assets/image/menu/espresso/images.png', 292),
(3, 'Kopi Susu Gula Aren', 17000, 'Coffee', 'assets/image/menu/gula aren/images.png', 293),
(4, 'Cappuccino', 17000, 'Coffee', 'assets/image/menu/capuccino/images.png', 297),
(5, 'Caffe Latte', 17000, 'Coffee', 'assets/image/menu/caffe latte/images.png', 299),
(6, 'Butterscotch Latte', 20000, 'Coffee', 'assets/image/menu/butterscoth/images.png', 295),
(7, 'Vanilla Latte', 17000, 'Coffee', 'assets/image/menu/vanilla latte/images.png', 13),
(8, 'Caramel Macchiato', 20000, 'Coffee', 'assets/image/menu/caramel macchiato/images.png', 15),
(9, 'Hazelnut Latte', 20000, 'Coffee', 'assets/image/menu/hazelnut latte/images.png', 19),
(10, 'Cold Brew Trive', 25000, 'Coffee', 'assets/image/menu/cold brew trive/images.png', 16);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `total_harga` int(11) NOT NULL,
  `metode_bayar` enum('Tunai','QRIS') NOT NULL,
  `status_pembayaran` enum('Unpaid','Paid','Canceled') NOT NULL DEFAULT 'Unpaid',
  `status_pemesanan` enum('Menunggu','Diproses','Ready','Selesai') NOT NULL DEFAULT 'Menunggu',
  `alasan_batal` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`order_id`, `user_id`, `order_date`, `total_harga`, `metode_bayar`, `status_pembayaran`, `status_pemesanan`, `alasan_batal`) VALUES
(52, 3, '2025-12-09 13:33:25', 90000, 'QRIS', 'Canceled', 'Selesai', 'Tes'),
(53, 3, '2025-12-09 14:08:07', 15000, 'QRIS', 'Canceled', 'Selesai', 'Gajadi'),
(54, 3, '2025-12-09 14:14:06', 30000, 'QRIS', 'Paid', 'Selesai', NULL),
(55, 3, '2025-12-09 14:20:57', 15000, 'QRIS', 'Paid', 'Selesai', NULL),
(56, 3, '2025-12-09 14:32:07', 55000, 'Tunai', 'Canceled', 'Selesai', 'Dibatalkan oleh Kasir'),
(57, 3, '2025-12-09 14:50:58', 30000, 'Tunai', 'Paid', 'Selesai', NULL),
(58, 3, '2025-12-09 15:46:48', 342000, 'Tunai', 'Paid', 'Selesai', NULL),
(59, 3, '2025-12-10 01:47:29', 15000, 'Tunai', 'Paid', 'Selesai', NULL),
(60, 3, '2025-12-10 02:08:50', 74000, 'QRIS', 'Canceled', 'Selesai', 'ganti menu'),
(61, 3, '2025-12-10 02:10:01', 132000, 'QRIS', 'Paid', 'Selesai', NULL),
(62, 3, '2025-12-11 12:38:33', 174000, 'QRIS', 'Paid', 'Selesai', NULL),
(63, 8, '2025-12-16 04:42:25', 106000, 'Tunai', 'Paid', 'Selesai', NULL),
(64, 9, '2025-12-16 05:21:21', 30000, 'QRIS', 'Paid', 'Selesai', NULL),
(65, 3, '2025-12-16 06:55:26', 57000, 'QRIS', 'Canceled', 'Selesai', 'Dibatalkan oleh Kasir'),
(66, 3, '2025-12-16 06:57:59', 17000, 'QRIS', 'Paid', 'Selesai', NULL),
(67, 10, '2025-12-16 07:32:43', 50000, 'QRIS', 'Paid', 'Selesai', NULL),
(68, 3, '2025-12-17 11:33:47', 20000, 'Tunai', 'Canceled', 'Selesai', 'mau ganti pesanan'),
(69, 3, '2025-12-18 06:51:12', 183000, 'QRIS', 'Paid', 'Selesai', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `item_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `menu_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `subtotal` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`item_id`, `order_id`, `menu_id`, `quantity`, `subtotal`) VALUES
(74, 52, 1, 6, 90000),
(77, 53, 1, 1, 15000),
(78, 54, 1, 2, 30000),
(79, 55, 1, 1, 15000),
(82, 56, 1, 1, 15000),
(83, 56, 6, 2, 40000),
(84, 57, 1, 2, 30000),
(85, 58, 1, 13, 195000),
(86, 58, 2, 3, 45000),
(87, 58, 3, 3, 51000),
(88, 58, 7, 3, 51000),
(89, 59, 1, 1, 15000),
(90, 60, 3, 1, 17000),
(91, 60, 5, 1, 17000),
(92, 60, 6, 1, 20000),
(93, 60, 9, 1, 20000),
(96, 61, 3, 1, 17000),
(97, 61, 6, 1, 20000),
(98, 61, 8, 1, 20000),
(99, 61, 10, 3, 75000),
(101, 62, 1, 7, 105000),
(102, 62, 2, 1, 15000),
(103, 62, 3, 1, 17000),
(104, 62, 7, 1, 17000),
(105, 62, 8, 1, 20000),
(111, 63, 2, 1, 15000),
(112, 63, 3, 1, 17000),
(113, 63, 4, 1, 17000),
(114, 63, 6, 1, 20000),
(115, 63, 7, 1, 17000),
(116, 63, 8, 1, 20000),
(117, 64, 1, 1, 15000),
(118, 64, 2, 1, 15000),
(121, 65, 6, 1, 20000),
(122, 65, 7, 1, 17000),
(123, 65, 8, 1, 20000),
(124, 66, 4, 1, 17000),
(125, 67, 1, 1, 15000),
(126, 67, 2, 1, 15000),
(127, 67, 6, 1, 20000),
(128, 68, 8, 1, 20000),
(129, 69, 1, 1, 15000),
(130, 69, 2, 1, 15000),
(131, 69, 3, 1, 17000),
(132, 69, 4, 1, 17000),
(133, 69, 5, 1, 17000),
(134, 69, 6, 1, 20000),
(135, 69, 7, 1, 17000),
(136, 69, 8, 1, 20000),
(137, 69, 9, 1, 20000),
(138, 69, 10, 1, 25000);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('pelanggan','kasir','manager') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `nama`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'Manajer Trive', 'manager@trive.com', '$2y$10$excjxFF3w79fCS3tK8E7.Oy0rMqZQdElXX7qiBycMYJ7A9mH/kM1O', 'manager', '2025-11-10 07:42:27'),
(2, 'Kasir Salsa', 'salsa@trive.com', '$2y$10$excjxFF3w79fCS3tK8E7.Oy0rMqZQdElXX7qiBycMYJ7A9mH/kM1O', 'kasir', '2025-11-10 07:42:27'),
(3, 'Ren', 'Ren@gmail.com', '$2y$10$5w2F5eVlfcTtJ2zLpVX4ue4uxwst2LCjMt.FuE0IqkoLFxU04GX0e', 'pelanggan', '2025-11-10 08:06:25'),
(5, 'nasywa', 'nasywazhafirah5@gmail.com', '$2y$10$vlPawMl7sAO0s9Q7NZO4v.Ed.acgdlhgSVBHpLxF1tohCSdZSxvVS', 'pelanggan', '2025-11-10 10:54:01'),
(6, 'lala', 'bill@gmail.com', '$2y$10$b0ml5fyqEpmrfb060hgt3eD6bPAo49niJF3ysfmQ2ObWwludi807G', 'pelanggan', '2025-12-09 05:58:14'),
(7, 'rae', 'Rae123@gmail.com', '$2y$10$0ppkRwTlj3Ajq6tHohJXJOQ62BDxigp8QmhjrIxnjgfN2vVGw2JHK', 'pelanggan', '2025-12-10 02:29:41'),
(8, 'rae', 'rae@gmail.com', '$2y$10$CXISpufmgfy39IUIiXnpO.fRh6cXsycnNpBl9Kik34nEZgkkgniCu', 'pelanggan', '2025-12-16 04:41:44'),
(9, 'Reyza Matufani', 'reyz@gmail.com', '$2y$10$IYuY5pQntfKBV.IcdlMlBuVe1rrw2S27X4/WxHPZZVONBWK0XY7G.', 'pelanggan', '2025-12-16 05:20:51'),
(10, 'Yono', 'mharyono470@gmail.com', '$2y$10$gs2N53s8pautUqdwJyMyf.PZaERD8CEB7YTiE8rzsRvPXKlLYRXrK', 'pelanggan', '2025-12-16 07:32:04');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `menu`
--
ALTER TABLE `menu`
  ADD PRIMARY KEY (`menu_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `menu_id` (`menu_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `menu`
--
ALTER TABLE `menu`
  MODIFY `menu_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=70;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=139;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`menu_id`) REFERENCES `menu` (`menu_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
