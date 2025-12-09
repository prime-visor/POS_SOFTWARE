-- Online orders table (if not exists)
CREATE TABLE IF NOT EXISTS online_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_number VARCHAR(20) UNIQUE,
    customer_id INT,
    customer_name VARCHAR(100),
    customer_email VARCHAR(100),
    customer_phone VARCHAR(20),
    shipping_address TEXT,
    total DECIMAL(10,2),
    shipping_fee DECIMAL(10,2),
    payment_method ENUM('cash_on_delivery', 'card', 'mobile_money'),
    status ENUM('pending', 'confirmed', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Order items table
CREATE TABLE IF NOT EXISTS order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT,
    product_id INT,
    product_name VARCHAR(255),
    quantity INT,
    price DECIMAL(10,2),
    FOREIGN KEY (order_id) REFERENCES online_orders(id) ON DELETE CASCADE
);

-- E-commerce settings table
CREATE TABLE IF NOT EXISTS ecommerce_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    shipping_fee DECIMAL(10,2) DEFAULT 200.00,
    free_shipping_threshold DECIMAL(10,2) DEFAULT 2000.00,
    store_name VARCHAR(255),
    store_description TEXT,
    contact_email VARCHAR(100),
    contact_phone VARCHAR(20),
    is_active BOOLEAN DEFAULT true
);
-- Add currency field to ecommerce_settings table
ALTER TABLE ecommerce_settings 
ADD COLUMN currency VARCHAR(10) DEFAULT 'KSh';

-- Add tax_rate field if not exists
ALTER TABLE ecommerce_settings 
ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT '16.00';

-- Update existing record with default values
UPDATE ecommerce_settings 
SET currency = 'KSh', tax_rate = 16.00 
WHERE id = 1;

-- Check if customer_name column exists
SHOW COLUMNS FROM online_orders LIKE 'customer_name';

-- If it doesn't exist, add it
ALTER TABLE online_orders 
ADD COLUMN customer_name VARCHAR(100) AFTER customer_id;

-- Also check and add other missing columns
ALTER TABLE online_orders 
ADD COLUMN customer_email VARCHAR(100) AFTER customer_name;

ALTER TABLE online_orders 
ADD COLUMN customer_phone VARCHAR(20) AFTER customer_email;

ALTER TABLE online_orders 
ADD COLUMN total DECIMAL(10,2) AFTER shipping_address;

ALTER TABLE online_orders 
ADD COLUMN shipping_fee DECIMAL(10,2) DEFAULT 0.00 AFTER total;

ALTER TABLE online_orders 
ADD COLUMN payment_method VARCHAR(50) AFTER shipping_fee;

ALTER TABLE online_orders 
ADD COLUMN status VARCHAR(50) DEFAULT 'pending' AFTER payment_method;
-- Add shipping_fee column to track it separately
ALTER TABLE online_orders 
ADD COLUMN shipping_fee DECIMAL(10,2) DEFAULT 0.00 AFTER total;

-- Also add tax_amount if you want to track tax separately
ALTER TABLE online_orders 
ADD COLUMN tax_amount DECIMAL(10,2) DEFAULT 0.00 AFTER shipping_fee;
ALTER TABLE online_orders ADD COLUMN subtotal DECIMAL(10,2) AFTER total;
