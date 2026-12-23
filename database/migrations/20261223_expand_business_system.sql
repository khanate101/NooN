-- NooN additive migration: 2026-12-23
-- MySQL 8+. Apply AFTER the existing database/schema.sql.
-- Safe-by-design: creates new tables, adds a nullable/defaulted column, and copies
-- current product variant stock into the single warehouse without deleting old data.
-- Keep users.role during the compatibility period; migrate application authorization
-- to user_roles/permissions before considering removal of the legacy ENUM.

USE noon_store;

CREATE TABLE IF NOT EXISTS roles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(60) NOT NULL UNIQUE,
 name VARCHAR(120) NOT NULL,
 description VARCHAR(255) NULL,
 is_system TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(100) NOT NULL UNIQUE,
 name VARCHAR(140) NOT NULL,
 module VARCHAR(60) NOT NULL,
 description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
 role_id BIGINT UNSIGNED NOT NULL,
 permission_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(role_id, permission_id),
 FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
 FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_roles (
 user_id BIGINT UNSIGNED NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 assigned_by BIGINT UNSIGNED NULL,
 assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id, role_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
 FOREIGN KEY(assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_permissions (
 user_id BIGINT UNSIGNED NOT NULL,
 permission_id BIGINT UNSIGNED NOT NULL,
 granted TINYINT(1) NOT NULL DEFAULT 1,
 assigned_by BIGINT UNSIGNED NULL,
 assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id, permission_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
 FOREIGN KEY(assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO roles(code,name,is_system) VALUES
 ('customer','عميل',1),('admin','مدير عام',1),('employee','موظف',1),
 ('driver','موصل',1),('supplier','مجهز',1),('cashier','كاشير',1),
 ('warehouse','مسؤول مستودع',1);

INSERT IGNORE INTO permissions(code,name,module) VALUES
 ('dashboard.view','عرض لوحة التحكم','dashboard'),
 ('products.view','عرض المنتجات','products'),('products.manage','إدارة المنتجات','products'),
 ('inventory.view','عرض المخزون','inventory'),('inventory.manage','إدارة المخزون','inventory'),
 ('orders.view','عرض الطلبات','orders'),('orders.manage','إدارة الطلبات','orders'),
 ('pos.create','إنشاء بيع مباشر','pos'),('pos.refund','إرجاع مبيعات','pos'),
 ('purchases.view','عرض المشتريات','purchases'),('purchases.create','إنشاء طلب شراء','purchases'),
 ('purchases.approve','اعتماد طلب شراء','purchases'),('purchases.receive','استلام مشتريات','purchases'),
 ('suppliers.view','عرض المجهزين','suppliers'),('suppliers.manage','إدارة المجهزين','suppliers'),
 ('suppliers.portal','دخول بوابة المجهز','suppliers'),
 ('employees.view','عرض الموظفين','employees'),('employees.manage','إدارة الموظفين','employees'),
 ('employees.permissions','إدارة صلاحيات الموظفين','employees'),
 ('finance.view','عرض الحسابات','finance'),('finance.manage','إدارة المصروفات والصندوق','finance'),
 ('reports.view','عرض التقارير','reports'),('settings.manage','إدارة الإعدادات','settings');

INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p
 WHERE r.code='admin';

-- Keep legacy role values intact and map current accounts into the new RBAC layer.
INSERT IGNORE INTO user_roles(user_id,role_id)
 SELECT u.id,r.id FROM users u JOIN roles r ON r.code =
 CASE u.role WHEN 'staff' THEN 'employee' ELSE u.role END;

CREATE TABLE IF NOT EXISTS employees (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL UNIQUE,
 employee_no VARCHAR(40) NULL UNIQUE,
 job_title VARCHAR(120) NULL,
 department VARCHAR(100) NULL,
 hire_date DATE NULL,
 base_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
 employment_status ENUM('active','suspended','ended') NOT NULL DEFAULT 'active',
 notes TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO employees(user_id,job_title)
 SELECT id,CASE role WHEN 'driver' THEN 'موصل' WHEN 'staff' THEN 'موظف' ELSE 'مدير' END
 FROM users WHERE role IN ('admin','staff','driver');

CREATE TABLE IF NOT EXISTS employee_attendance (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 employee_id BIGINT UNSIGNED NOT NULL,
 work_date DATE NOT NULL,
 check_in DATETIME NULL, check_out DATETIME NULL,
 status ENUM('present','late','absent','leave') NOT NULL DEFAULT 'present',
 notes VARCHAR(500) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_employee_attendance_day(employee_id,work_date),
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employee_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 employee_id BIGINT UNSIGNED NOT NULL,
 payment_type ENUM('salary','advance','bonus','deduction') NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 payment_date DATE NOT NULL,
 period_month CHAR(7) NULL,
 method ENUM('cash','bank','other') NOT NULL DEFAULT 'cash',
 reference_no VARCHAR(100) NULL,
 notes TEXT NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(employee_id) REFERENCES employees(id),
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suppliers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL UNIQUE,
 supplier_code VARCHAR(40) NULL UNIQUE,
 business_name VARCHAR(180) NOT NULL,
 contact_name VARCHAR(140) NULL,
 phone VARCHAR(30) NOT NULL,
 email VARCHAR(190) NULL,
 tax_number VARCHAR(80) NULL,
 address_text VARCHAR(500) NULL,
 status ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
 payment_terms VARCHAR(120) NULL,
 notes TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS supplier_products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 supplier_sku VARCHAR(100) NULL,
 purchase_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 minimum_qty DECIMAL(12,3) NOT NULL DEFAULT 1,
 lead_days INT NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uq_supplier_variant(supplier_id,variant_id),
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY(variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS warehouses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(40) NOT NULL UNIQUE,
 name VARCHAR(140) NOT NULL,
 address_text VARCHAR(500) NULL,
 is_default TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO warehouses(code,name,is_default) VALUES('MAIN','المستودع الرئيسي',1);

CREATE TABLE IF NOT EXISTS inventory (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
 reserved_quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_inventory_warehouse_variant(warehouse_id,variant_id),
 FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO inventory(warehouse_id,variant_id,quantity)
 SELECT w.id,v.id,v.stock_qty FROM warehouses w CROSS JOIN product_variants v
 WHERE w.code='MAIN';

CREATE TABLE IF NOT EXISTS stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 movement_type ENUM('opening','purchase_receive','sale','sale_return','purchase_return','adjustment','transfer_in','transfer_out') NOT NULL,
 quantity_change DECIMAL(12,3) NOT NULL,
 quantity_after DECIMAL(12,3) NOT NULL,
 reference_type VARCHAR(50) NULL,
 reference_id BIGINT UNSIGNED NULL,
 notes VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(variant_id) REFERENCES product_variants(id),
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_stock_movement_ref(reference_type,reference_id),
 INDEX idx_stock_movement_variant(variant_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 purchase_no VARCHAR(40) NOT NULL UNIQUE,
 supplier_id BIGINT UNSIGNED NOT NULL,
 status ENUM('draft','submitted','under_review','approved','rejected','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
 approval_stage VARCHAR(60) NULL,
 subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
 discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
 tax_total DECIMAL(12,2) NOT NULL DEFAULT 0,
 total DECIMAL(12,2) NOT NULL DEFAULT 0,
 expected_date DATE NULL,
 notes TEXT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 approved_by BIGINT UNSIGNED NULL,
 approved_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_purchase_status(status,created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_order_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 description VARCHAR(255) NULL,
 quantity DECIMAL(12,3) NOT NULL,
 received_quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
 unit_cost DECIMAL(12,2) NOT NULL,
 line_total DECIMAL(12,2) NOT NULL,
 FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
 FOREIGN KEY(variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_approvals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 stage_no SMALLINT UNSIGNED NOT NULL,
 stage_name VARCHAR(100) NOT NULL,
 approver_user_id BIGINT UNSIGNED NULL,
 decision ENUM('pending','approved','rejected','returned') NOT NULL DEFAULT 'pending',
 decision_note TEXT NULL,
 decided_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_purchase_stage(purchase_order_id,stage_no),
 FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
 FOREIGN KEY(approver_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 receipt_no VARCHAR(40) NOT NULL UNIQUE,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 received_by BIGINT UNSIGNED NOT NULL,
 received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 notes TEXT NULL,
 FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id),
 FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(received_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_receipt_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 receipt_id BIGINT UNSIGNED NOT NULL,
 purchase_order_item_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(12,3) NOT NULL,
 unit_cost DECIMAL(12,2) NOT NULL,
 FOREIGN KEY(receipt_id) REFERENCES purchase_receipts(id) ON DELETE CASCADE,
 FOREIGN KEY(purchase_order_item_id) REFERENCES purchase_order_items(id),
 FOREIGN KEY(variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS supplier_invoices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id BIGINT UNSIGNED NOT NULL,
 purchase_order_id BIGINT UNSIGNED NULL,
 invoice_no VARCHAR(100) NOT NULL,
 invoice_date DATE NOT NULL,
 due_date DATE NULL,
 total DECIMAL(12,2) NOT NULL,
 paid_total DECIMAL(12,2) NOT NULL DEFAULT 0,
 status ENUM('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
 attachment_url VARCHAR(500) NULL,
 notes TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_supplier_invoice(supplier_id,invoice_no),
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY(purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS supplier_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id BIGINT UNSIGNED NOT NULL,
 invoice_id BIGINT UNSIGNED NULL,
 amount DECIMAL(12,2) NOT NULL,
 payment_date DATE NOT NULL,
 method ENUM('cash','bank','other') NOT NULL DEFAULT 'cash',
 reference_no VARCHAR(100) NULL,
 notes TEXT NULL,
 created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY(invoice_id) REFERENCES supplier_invoices(id) ON DELETE SET NULL,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_registers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 location_label VARCHAR(160) NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 expense_no VARCHAR(40) NOT NULL UNIQUE,
 category VARCHAR(120) NOT NULL,
 description VARCHAR(500) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 expense_date DATE NOT NULL,
 payment_method ENUM('cash','bank','other') NOT NULL DEFAULT 'cash',
 attachment_url VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 register_id BIGINT UNSIGNED NOT NULL,
 movement_type ENUM('opening','sale','expense','supplier_payment','customer_refund','deposit','withdrawal','adjustment') NOT NULL,
 direction ENUM('in','out') NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 reference_type VARCHAR(50) NULL,
 reference_id BIGINT UNSIGNED NULL,
 description VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(register_id) REFERENCES cash_registers(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 INDEX idx_cash_reference(reference_type,reference_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 action VARCHAR(100) NOT NULL,
 entity_type VARCHAR(80) NOT NULL,
 entity_id BIGINT UNSIGNED NULL,
 old_values JSON NULL,
 new_values JSON NULL,
 ip_address VARCHAR(45) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_audit_entity(entity_type,entity_id),
 INDEX idx_audit_created(created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS supplier_portal_invites (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id BIGINT UNSIGNED NOT NULL,
 invited_by BIGINT UNSIGNED NOT NULL,
 invite_token_hash CHAR(64) NOT NULL UNIQUE,
 expires_at DATETIME NOT NULL,
 accepted_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
 FOREIGN KEY(invited_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- Add a sales channel to existing orders without replacing or rewriting old records.
SET @has_sales_channel := (
 SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='sales_channel'
);
SET @ddl := IF(@has_sales_channel=0,
 'ALTER TABLE orders ADD COLUMN sales_channel ENUM(''online'',''pos'') NOT NULL DEFAULT ''online'' AFTER customer_id',
 'SELECT 1');
PREPARE noon_stmt FROM @ddl;
EXECUTE noon_stmt;
DEALLOCATE PREPARE noon_stmt;

-- Add stock sync metadata. Legacy stock_qty remains during application migration.
SET @has_stock_sync := (
 SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_variants' AND COLUMN_NAME='inventory_managed'
);
SET @ddl := IF(@has_stock_sync=0,
 'ALTER TABLE product_variants ADD COLUMN inventory_managed TINYINT(1) NOT NULL DEFAULT 1',
 'SELECT 1');
PREPARE noon_stmt FROM @ddl;
EXECUTE noon_stmt;
DEALLOCATE PREPARE noon_stmt;

