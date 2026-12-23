CREATE DATABASE IF NOT EXISTS noon_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE noon_store;
CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(140) NOT NULL,
 phone VARCHAR(30) NOT NULL UNIQUE, email VARCHAR(190) NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('customer','admin','staff','driver') NOT NULL DEFAULT 'customer',
 is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE auth_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, INDEX idx_session_expiry(expires_at)
) ENGINE=InnoDB;
CREATE TABLE addresses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 label VARCHAR(80) DEFAULT 'المنزل', address_text VARCHAR(500) NOT NULL,
 lat DECIMAL(10,7) NOT NULL, lng DECIMAL(10,7) NOT NULL, is_default TINYINT(1) DEFAULT 0,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE categories (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL,
 image_url VARCHAR(500) NULL, sort_order INT DEFAULT 0, is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_id BIGINT UNSIGNED NULL,
 name VARCHAR(190) NOT NULL, description TEXT NULL, sku VARCHAR(80) NULL UNIQUE,
 image_url VARCHAR(500) NULL, is_active TINYINT(1) DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL, INDEX idx_products_name(name)
) ENGINE=InnoDB;
CREATE TABLE product_variants (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NOT NULL,
 variant_name VARCHAR(120) NOT NULL DEFAULT 'الافتراضي', unit VARCHAR(40) DEFAULT 'حبة',
 price DECIMAL(10,2) NOT NULL, compare_price DECIMAL(10,2) NULL,
 stock_qty DECIMAL(10,3) NOT NULL DEFAULT 0, low_stock_at DECIMAL(10,3) DEFAULT 5,
 barcode VARCHAR(100) NULL, is_active TINYINT(1) DEFAULT 1,
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE, INDEX idx_variant_barcode(barcode)
) ENGINE=InnoDB;
CREATE TABLE orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_no VARCHAR(32) NOT NULL UNIQUE,
 customer_id BIGINT UNSIGNED NOT NULL, driver_id BIGINT UNSIGNED NULL,
 status ENUM('new','confirmed','preparing','ready','assigned','on_way','delivered','cancelled') DEFAULT 'new',
 payment_method ENUM('cod','online') NOT NULL DEFAULT 'cod',
 payment_status ENUM('pending','paid','failed','refunded') DEFAULT 'pending',
 subtotal DECIMAL(10,2) NOT NULL, discount_total DECIMAL(10,2) DEFAULT 0,
 delivery_fee DECIMAL(10,2) DEFAULT 0, total DECIMAL(10,2) NOT NULL,
 address_text VARCHAR(500) NOT NULL, lat DECIMAL(10,7) NOT NULL, lng DECIMAL(10,7) NOT NULL,
 customer_note TEXT NULL, eta_minutes INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES users(id), FOREIGN KEY(driver_id) REFERENCES users(id),
 INDEX idx_order_status(status,created_at), INDEX idx_driver_active(driver_id,status)
) ENGINE=InnoDB;
CREATE TABLE order_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL, product_name VARCHAR(190) NOT NULL,
 variant_name VARCHAR(120) NOT NULL, qty DECIMAL(10,3) NOT NULL,
 unit_price DECIMAL(10,2) NOT NULL, line_total DECIMAL(10,2) NOT NULL,
 FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
 FOREIGN KEY(variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;
CREATE TABLE delivery_settings (
 id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
 free_delivery TINYINT(1) DEFAULT 1, default_fee DECIMAL(10,2) DEFAULT 0,
 prep_minutes INT DEFAULT 8, minutes_per_queued_order INT DEFAULT 1,
 dispatch_mode ENUM('automatic','manual','both') DEFAULT 'both',
 order_receiving_mode ENUM('whatsapp','drivers') NOT NULL DEFAULT 'drivers',
 whatsapp_number VARCHAR(30) NULL, store_name VARCHAR(140) NOT NULL DEFAULT 'نُون',
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO delivery_settings(id) VALUES(1);
CREATE TABLE driver_locations (
 driver_id BIGINT UNSIGNED PRIMARY KEY, lat DECIMAL(10,7) NOT NULL,
 lng DECIMAL(10,7) NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(driver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE import_batches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 file_name VARCHAR(255) NOT NULL, rows_total INT DEFAULT 0, rows_created INT DEFAULT 0,
 rows_updated INT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(180) NOT NULL, body TEXT NOT NULL, is_read TINYINT(1) DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
