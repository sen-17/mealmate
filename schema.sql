CREATE DATABASE IF NOT EXISTS mealmate_flask
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'mealmate'@'127.0.0.1' IDENTIFIED BY 'admin';
CREATE USER IF NOT EXISTS 'mealmate'@'localhost' IDENTIFIED BY 'admin';
GRANT ALL PRIVILEGES ON mealmate_flask.* TO 'mealmate'@'127.0.0.1';
GRANT ALL PRIVILEGES ON mealmate_flask.* TO 'mealmate'@'localhost';
FLUSH PRIVILEGES;

USE mealmate_flask;

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    phone_number VARCHAR(15) NULL,
    address TEXT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menus (
    menu_id INT AUTO_INCREMENT PRIMARY KEY,
    menu_name VARCHAR(120) NOT NULL,
    description TEXT,
    image VARCHAR(160) DEFAULT 'nasi-lemak.webp'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS packages (
    package_id INT AUTO_INCREMENT PRIMARY KEY,
    package_name VARCHAR(120) NOT NULL,
    price INT NOT NULL,
    duration_days INT NOT NULL,
    applicable_days ENUM('Senin-Jumat', 'Setiap Hari') NOT NULL DEFAULT 'Senin-Jumat',
    description TEXT,
    image VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_menus (
    daily_menu_id INT AUTO_INCREMENT PRIMARY KEY,
    menu_date DATE NOT NULL,
    slot ENUM('Pagi', 'Siang', 'Malam') NOT NULL,
    menu_id INT NOT NULL,
    UNIQUE KEY uq_daily_menu (menu_date, slot),
    CONSTRAINT fk_daily_menu_item FOREIGN KEY (menu_id) REFERENCES menus(menu_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS slot_quotas (
    slot ENUM('Pagi', 'Siang', 'Malam') PRIMARY KEY,
    max_portions INT NOT NULL DEFAULT 50,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    package_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    applicable_days ENUM('Senin-Jumat', 'Setiap Hari') NOT NULL DEFAULT 'Senin-Jumat',
    slot ENUM('Pagi', 'Siang', 'Malam') NOT NULL,
    delivery_address TEXT NOT NULL,
    notes VARCHAR(255) DEFAULT '',
    total_price INT NOT NULL,
    status ENUM(
        'Belum Dibayar',
        'Menunggu Verifikasi',
        'Aktif',
        'Selesai',
        'Dibatalkan',
        'Ditolak'
    ) NOT NULL DEFAULT 'Belum Dibayar',
    payment_proof VARCHAR(200) DEFAULT NULL,
    rejection_reason VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_orders_quota (slot, status, end_date),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_orders_package FOREIGN KEY (package_id) REFERENCES packages(package_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO slot_quotas (slot, max_portions) VALUES
    ('Pagi', 50),
    ('Siang', 50),
    ('Malam', 50)
ON DUPLICATE KEY UPDATE slot = VALUES(slot);
