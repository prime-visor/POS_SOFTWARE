<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once "config/database.php";

// Debug: Check if database file exists
if (!file_exists("config/database.php")) {
    die("Database config file not found!");
}

$database = new Database();
$db = $database->getConnection();

// Debug: Check connection
if (!$db) {
    die("Database connection failed!");
}

// Initialize default settings
$default_settings = [
    'store_name' => 'My Online Store',
    'store_description' => 'Quality Products at Great Prices',
    'shipping_fee' => 200.00,
    'free_shipping_threshold' => 20000.00,
    'contact_phone' => '+254 700 000 000',
    'contact_email' => 'info@mystore.com',
    'is_active' => 1,
    'currency' => 'KSh',
    'tax_rate' => 16.00
];

// Get e-commerce settings
$settings = $default_settings;
try {
    // Check if table exists
    $table_check = $db->query("SHOW TABLES LIKE 'ecommerce_settings'");
    if ($table_check->rowCount() > 0) {
        $settings_stmt = $db->query("SELECT * FROM ecommerce_settings WHERE id = 1");
        $db_settings = $settings_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($db_settings) {
            // Merge with defaults
            $settings = array_merge($default_settings, $db_settings);
        }
    }
} catch (Exception $e) {
    // Use defaults if error
    error_log("Settings error: " . $e->getMessage());
}

// Ensure all required settings are set
foreach ($default_settings as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Convert numeric values
$settings['shipping_fee'] = floatval($settings['shipping_fee']);
$settings['free_shipping_threshold'] = floatval($settings['free_shipping_threshold']);
$settings['tax_rate'] = floatval($settings['tax_rate']);

if (!$settings['is_active']) {
    die("Store is temporarily unavailable. Please check back later.");
}

// Get products
$products = [];
$categories = [];
try {
    $products_stmt = $db->query("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.status = 'active' AND p.quantity > 0
        ORDER BY p.created_at DESC
    ");
    
    if ($products_stmt) {
        $products = $products_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get unique categories
        foreach ($products as $product) {
            $cat = !empty($product['category_name']) ? $product['category_name'] : 'Other';
            if (!in_array($cat, $categories)) {
                $categories[] = $cat;
            }
        }
    }
} catch (Exception $e) {
    error_log("Products error: " . $e->getMessage());
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'message' => 'Invalid action'];
    
    switch ($_POST['action']) {
        case 'add_to_cart':
            if (!isset($_POST['product_id']) || !isset($_POST['quantity'])) {
                $response['message'] = 'Missing parameters';
                break;
            }
            
            $product_id = intval($_POST['product_id']);
            $quantity = intval($_POST['quantity']);
            
            if ($product_id <= 0 || $quantity <= 0) {
                $response['message'] = 'Invalid parameters';
                break;
            }
            
            try {
                // Get product info
                $product_stmt = $db->prepare("SELECT name, price, image_url, quantity as stock FROM products WHERE id = ? AND status='active'");
                $product_stmt->execute([$product_id]);
                $product = $product_stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$product) {
                    $response['message'] = 'Product not found';
                    break;
                }
                
                if ($product['stock'] < $quantity) {
                    $response['message'] = 'Insufficient stock';
                    break;
                }
                
                // Initialize cart if not exists
                if (!isset($_SESSION['cart'])) {
                    $_SESSION['cart'] = [];
                }
                
                // Check if product already in cart
                $item_found = false;
                foreach ($_SESSION['cart'] as &$item) {
                    if ($item['id'] == $product_id) {
                        $new_quantity = $item['quantity'] + $quantity;
                        if ($new_quantity > $product['stock']) {
                            $response['message'] = 'Cannot add more than available stock';
                            break 2;
                        }
                        $item['quantity'] = $new_quantity;
                        $item_found = true;
                        break;
                    }
                }
                
                if (!$item_found) {
                    $_SESSION['cart'][] = [
                        'id' => $product_id,
                        'name' => $product['name'],
                        'price' => floatval($product['price']),
                        'quantity' => $quantity,
                        'image' => $product['image_url']
                    ];
                }
                
                // Calculate cart count
                $cart_count = 0;
                foreach ($_SESSION['cart'] as $item) {
                    $cart_count += $item['quantity'];
                }
                
                $response = [
                    'success' => true, 
                    'cart_count' => $cart_count, 
                    'message' => 'Product added to cart!'
                ];
                
            } catch (Exception $e) {
                $response['message'] = 'Database error: ' . $e->getMessage();
            }
            break;
            
        case 'update_cart':
            if (!isset($_POST['product_id']) || !isset($_POST['quantity'])) {
                $response['message'] = 'Missing parameters';
                break;
            }
            
            $product_id = intval($_POST['product_id']);
            $new_quantity = intval($_POST['quantity']);
            
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            $found = false;
            foreach ($_SESSION['cart'] as &$item) {
                if ($item['id'] == $product_id) {
                    if ($new_quantity <= 0) {
                        // Remove item
                        $_SESSION['cart'] = array_filter($_SESSION['cart'], function($i) use ($product_id) {
                            return $i['id'] != $product_id;
                        });
                        $_SESSION['cart'] = array_values($_SESSION['cart']);
                    } else {
                        // Check stock
                        try {
                            $stock_check = $db->prepare("SELECT quantity FROM products WHERE id = ?");
                            $stock_check->execute([$product_id]);
                            $stock = $stock_check->fetch(PDO::FETCH_ASSOC);
                            
                            if ($stock && $new_quantity > $stock['quantity']) {
                                $response['message'] = 'Cannot add more than available stock';
                                break 2;
                            }
                            
                            $item['quantity'] = $new_quantity;
                        } catch (Exception $e) {
                            $response['message'] = 'Stock check failed';
                            break 2;
                        }
                    }
                    $found = true;
                    break;
                }
            }
            
            if (!$found && $new_quantity > 0) {
                // Add new item if not found
                try {
                    $product_stmt = $db->prepare("SELECT name, price, image_url, quantity as stock FROM products WHERE id = ? AND status='active'");
                    $product_stmt->execute([$product_id]);
                    $product = $product_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($product && $new_quantity <= $product['stock']) {
                        $_SESSION['cart'][] = [
                            'id' => $product_id,
                            'name' => $product['name'],
                            'price' => floatval($product['price']),
                            'quantity' => $new_quantity,
                            'image' => $product['image_url']
                        ];
                    }
                } catch (Exception $e) {
                    $response['message'] = 'Error adding item: ' . $e->getMessage();
                }
            }
            
            $response['success'] = true;
            $response['message'] = 'Cart updated';
            break;
            
        case 'remove_from_cart':
            if (!isset($_POST['product_id'])) {
                $response['message'] = 'Missing product ID';
                break;
            }
            
            $product_id = intval($_POST['product_id']);
            
            if (isset($_SESSION['cart'])) {
                $_SESSION['cart'] = array_filter($_SESSION['cart'], function($item) use ($product_id) {
                    return $item['id'] != $product_id;
                });
                $_SESSION['cart'] = array_values($_SESSION['cart']);
            }
            
            $response['success'] = true;
            $response['message'] = 'Item removed';
            break;
            
        case 'clear_cart':
            unset($_SESSION['cart']);
            $response['success'] = true;
            $response['message'] = 'Cart cleared';
            break;
            
        case 'get_cart_count':
            $cart_count = 0;
            if (isset($_SESSION['cart'])) {
                foreach ($_SESSION['cart'] as $item) {
                    $cart_count += $item['quantity'];
                }
            }
            $response['success'] = true;
            $response['cart_count'] = $cart_count;
            break;
    }
    
    echo json_encode($response);
    exit;
}

// Handle checkout form submission - FIXED VERSION that works with your table structure
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    // Validate required fields
    $required = ['customer_name', 'customer_email', 'customer_phone', 'shipping_address', 'payment_method'];
    $missing = [];
    foreach ($required as $field) {
        if (empty(trim($_POST[$field]))) {
            $missing[] = $field;
        }
    }
    
    if (!empty($missing)) {
        $error = 'Please fill all required fields: ' . implode(', ', $missing);
    } else {
        $customer_name = trim($_POST['customer_name']);
        $customer_email = trim($_POST['customer_email']);
        $customer_phone = trim($_POST['customer_phone']);
        $shipping_address = trim($_POST['shipping_address']);
        $payment_method = $_POST['payment_method'];
        
        $cart_items = $_SESSION['cart'] ?? [];
        
        if (empty($cart_items)) {
            $error = 'Your cart is empty';
        } else {
            // Calculate totals
            $subtotal = 0;
            foreach ($cart_items as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }
            
            $shipping_fee = ($subtotal >= $settings['free_shipping_threshold']) ? 0 : $settings['shipping_fee'];
            $tax_amount = $subtotal * ($settings['tax_rate'] / 100);
            $grand_total = $subtotal + $shipping_fee + $tax_amount;
            
            try {
                $db->beginTransaction();
                
                // Generate order number
                $order_number = 'ORD' . date('Ymd') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
                
                // Check if online_orders table exists, create if not (with correct structure)
                $table_check = $db->query("SHOW TABLES LIKE 'online_orders'");
                if ($table_check->rowCount() == 0) {
                    // Create table matching your actual structure
                    $db->exec("
                        CREATE TABLE IF NOT EXISTS online_orders (
                            id INT PRIMARY KEY AUTO_INCREMENT,
                            customer_id INT,
                            customer_name VARCHAR(100),
                            customer_email VARCHAR(100),
                            customer_phone VARCHAR(20),
                            order_number VARCHAR(50) UNIQUE,
                            total DECIMAL(10,2),
                            shipping_fee DECIMAL(10,2) DEFAULT 0.00,
                            tax_amount DECIMAL(10,2) DEFAULT 0.00,
                            status ENUM('pending', 'confirmed', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
                            payment_method VARCHAR(50),
                            shipping_address TEXT,
                            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                        )
                    ");
                }
                
                // Insert order - using your actual table structure
                $order_stmt = $db->prepare("
                    INSERT INTO online_orders 
                    (order_number, customer_name, customer_email, customer_phone, 
                     shipping_address, total, shipping_fee, tax_amount, payment_method, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                ");
                
                $order_result = $order_stmt->execute([
                    $order_number, 
                    $customer_name, 
                    $customer_email, 
                    $customer_phone, 
                    $shipping_address, 
                    $grand_total,
                    $shipping_fee,
                    $tax_amount,
                    $payment_method
                ]);
                
                if (!$order_result) {
                    throw new Exception("Order creation failed: " . implode(', ', $order_stmt->errorInfo()));
                }
                
                $order_id = $db->lastInsertId();
                
                // Check if order_items table exists
                $table_check = $db->query("SHOW TABLES LIKE 'order_items'");
                if ($table_check->rowCount() == 0) {
                    $db->exec("
                        CREATE TABLE IF NOT EXISTS order_items (
                            id INT PRIMARY KEY AUTO_INCREMENT,
                            order_id INT,
                            product_id INT,
                            product_name VARCHAR(255),
                            quantity INT,
                            price DECIMAL(10,2),
                            FOREIGN KEY (order_id) REFERENCES online_orders(id) ON DELETE CASCADE
                        )
                    ");
                }
                
                // Insert order items and update stock
                foreach ($cart_items as $item) {
                    // Check stock
                    $stock_check = $db->prepare("SELECT quantity, name FROM products WHERE id = ?");
                    $stock_check->execute([$item['id']]);
                    $product = $stock_check->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$product) {
                        throw new Exception("Product not found: ID {$item['id']}");
                    }
                    
                    if ($product['quantity'] < $item['quantity']) {
                        throw new Exception("Insufficient stock for {$product['name']}");
                    }
                    
                    // Insert order item
                    $item_stmt = $db->prepare("
                        INSERT INTO order_items 
                        (order_id, product_id, product_name, quantity, price) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    
                    $item_result = $item_stmt->execute([
                        $order_id,
                        $item['id'],
                        $item['name'],
                        $item['quantity'],
                        $item['price']
                    ]);
                    
                    if (!$item_result) {
                        throw new Exception("Failed to add order item: " . implode(', ', $item_stmt->errorInfo()));
                    }
                    
                    // Update stock
                    $update_stmt = $db->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                    $update_result = $update_stmt->execute([$item['quantity'], $item['id']]);
                    
                    if (!$update_result) {
                        throw new Exception("Failed to update stock for {$item['name']}");
                    }
                }
                
                $db->commit();
                
                // Clear cart and set success message
                unset($_SESSION['cart']);
                $order_success = true;
                $order_number_display = $order_number;
                
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error = "Order failed: " . $e->getMessage();
                error_log("Checkout error: " . $e->getMessage());
            }
        }
    }
}

// Calculate cart totals for display
$cart_count = 0;
$cart_total = 0;
$cart_items = $_SESSION['cart'] ?? [];

foreach ($cart_items as $item) {
    $cart_count += $item['quantity'];
    $cart_total += $item['price'] * $item['quantity'];
}

$shipping_fee = ($cart_total >= $settings['free_shipping_threshold']) ? 0 : $settings['shipping_fee'];
$tax_amount = $cart_total * ($settings['tax_rate'] / 100);
$grand_total = $cart_total + $shipping_fee + $tax_amount;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($settings['store_name']); ?> - Quality Products at Great Prices</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #3498db;
            --secondary: #2c3e50;
            --accent: #27ae60;
            --light: #f8f9fa;
            --dark: #343a40;
            --gray: #6c757d;
            --light-gray: #e9ecef;
            --danger: #e74c3c;
            --warning: #f39c12;
            --shadow: 0 2px 15px rgba(0,0,0,0.1);
            --radius: 8px;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: var(--dark);
            background-color: #f5f7fa;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header & Navigation */
        .header {
            background: white;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--secondary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            color: var(--primary);
        }

        .store-name {
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--secondary);
        }

        .store-tagline {
            font-size: 0.9rem;
            color: var(--gray);
            margin-top: 0.2rem;
        }

        .main-nav ul {
            display: flex;
            list-style: none;
            gap: 2rem;
        }

        .main-nav a {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: color 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .main-nav a:hover,
        .main-nav a.active {
            color: var(--primary);
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .cart-icon {
            position: relative;
            font-size: 1.3rem;
            color: var(--secondary);
            cursor: pointer;
        }

        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--accent);
            color: white;
            font-size: 0.7rem;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-actions a {
            text-decoration: none;
            color: var(--secondary);
            font-weight: 500;
            transition: color 0.3s;
        }

        .user-actions a:hover {
            color: var(--primary);
        }

        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--secondary);
            cursor: pointer;
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(135deg, var(--primary) 0%, #2980b9 100%);
            color: white;
            padding: 4rem 0;
            margin-bottom: 3rem;
            border-radius: 0 0 var(--radius) var(--radius);
        }

        .hero-content {
            max-width: 600px;
        }

        .hero h1 {
            font-size: 2.8rem;
            margin-bottom: 1rem;
            line-height: 1.2;
        }

        .hero p {
            font-size: 1.1rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }

        .btn {
            display: inline-block;
            padding: 0.8rem 1.8rem;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: var(--radius);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 1rem;
        }

        .btn:hover {
            background: #219a52;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(33, 154, 82, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid white;
            margin-left: 1rem;
        }

        .btn-outline:hover {
            background: white;
            color: var(--primary);
        }

        /* Products Section */
        .section-title {
            text-align: center;
            margin-bottom: 3rem;
            color: var(--secondary);
        }

        .section-title h2 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
        }

        .section-title p {
            color: var(--gray);
            font-size: 1.1rem;
        }

        /* Filter Bar */
        .filter-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 1rem;
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .search-box {
            position: relative;
            flex: 1;
            max-width: 400px;
        }

        .search-box input {
            width: 100%;
            padding: 0.8rem 1rem 0.8rem 3rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--radius);
            font-size: 1rem;
        }

        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .category-filter select {
            padding: 0.8rem 1rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--radius);
            font-size: 1rem;
            background: white;
            cursor: pointer;
        }

        /* Products Grid */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 4rem;
        }

        .product-card {
            background: white;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }

        .product-image {
            height: 220px;
            background: var(--light-gray);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
        }

        .product-card:hover .product-image img {
            transform: scale(1.05);
        }

        .product-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: var(--accent);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .product-badge.sale {
            background: var(--danger);
        }

        .product-badge.new {
            background: var(--primary);
        }

        .product-info {
            padding: 1.5rem;
        }

        .product-category {
            color: var(--primary);
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            display: block;
        }

        .product-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.8rem;
            color: var(--secondary);
            line-height: 1.4;
        }

        .product-description {
            color: var(--gray);
            font-size: 0.95rem;
            margin-bottom: 1rem;
            line-height: 1.5;
            height: 4.5em;
            overflow: hidden;
        }

        .product-price {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.2rem;
        }

        .current-price {
            font-size: 1.4rem;
            font-weight: bold;
            color: var(--accent);
        }

        .original-price {
            font-size: 1rem;
            color: var(--gray);
            text-decoration: line-through;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 1.2rem;
        }

        .product-stock {
            font-weight: 600;
        }

        .product-stock.in-stock {
            color: var(--accent);
        }

        .product-stock.low-stock {
            color: var(--warning);
        }

        .product-stock.out-of-stock {
            color: var(--danger);
        }

        .product-actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-add-to-cart {
            flex: 1;
            padding: 0.8rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: var(--radius);
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-add-to-cart:hover {
            background: #2980b9;
        }

        .btn-add-to-cart:disabled {
            background: var(--gray);
            cursor: not-allowed;
        }

        .btn-wishlist {
            width: 45px;
            height: 45px;
            border: 1px solid var(--light-gray);
            border-radius: var(--radius);
            background: white;
            color: var(--gray);
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .btn-wishlist:hover {
            color: var(--danger);
            border-color: var(--danger);
        }

        .btn-wishlist.active {
            color: var(--danger);
            border-color: var(--danger);
        }

        /* Cart Sidebar */
        .cart-sidebar {
            position: fixed;
            top: 0;
            right: -400px;
            width: 380px;
            height: 100vh;
            background: white;
            box-shadow: -5px 0 25px rgba(0,0,0,0.1);
            transition: right 0.3s;
            z-index: 1100;
            display: flex;
            flex-direction: column;
        }

        .cart-sidebar.active {
            right: 0;
        }

        .cart-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cart-header h3 {
            font-size: 1.5rem;
            color: var(--secondary);
        }

        .close-cart {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--gray);
            cursor: pointer;
            transition: color 0.3s;
        }

        .close-cart:hover {
            color: var(--danger);
        }

        .cart-items {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
        }

        .cart-empty {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--gray);
        }

        .cart-empty i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--light-gray);
        }

        .cart-item {
            display: flex;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid var(--light-gray);
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .cart-item-image {
            width: 80px;
            height: 80px;
            background: var(--light-gray);
            border-radius: var(--radius);
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cart-item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .cart-item-details {
            flex: 1;
        }

        .cart-item-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--secondary);
        }

        .cart-item-price {
            color: var(--accent);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .cart-item-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            border: 1px solid var(--light-gray);
            border-radius: var(--radius);
            overflow: hidden;
        }

        .quantity-btn {
            width: 30px;
            height: 30px;
            background: white;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .quantity-input {
            width: 40px;
            height: 30px;
            border: none;
            text-align: center;
            font-size: 1rem;
        }

        .remove-item {
            background: none;
            border: none;
            color: var(--danger);
            cursor: pointer;
            margin-left: 1rem;
            font-size: 0.9rem;
        }

        .cart-footer {
            padding: 1.5rem;
            border-top: 1px solid var(--light-gray);
            background: white;
        }

        .cart-totals {
            margin-bottom: 1.5rem;
        }

        .total-line {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.8rem;
            font-size: 1rem;
        }

        .total-line.grand-total {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--secondary);
            border-top: 1px solid var(--light-gray);
            padding-top: 0.8rem;
            margin-top: 0.8rem;
        }

        .checkout-btn {
            width: 100%;
            padding: 1rem;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: var(--radius);
            font-weight: 600;
            font-size: 1.1rem;
            cursor: pointer;
            transition: background 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .checkout-btn:hover {
            background: #219a52;
        }

        .checkout-btn:disabled {
            background: var(--gray);
            cursor: not-allowed;
        }

        .cart-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1050;
            display: none;
        }

        .cart-overlay.active {
            display: block;
        }

        /* Footer */
        .footer {
            background: var(--secondary);
            color: white;
            padding: 4rem 0 2rem;
            margin-top: 4rem;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .footer-col h4 {
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            position: relative;
            padding-bottom: 0.8rem;
        }

        .footer-col h4::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 50px;
            height: 3px;
            background: var(--primary);
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 0.8rem;
        }

        .footer-links a {
            color: #bdc3c7;
            text-decoration: none;
            transition: color 0.3s;
        }

        .footer-links a:hover {
            color: white;
        }

        .contact-info li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 1rem;
            color: #bdc3c7;
        }

        .social-links {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .social-links a {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
        }

        .social-links a:hover {
            background: var(--primary);
            transform: translateY(-3px);
        }

        .copyright {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: #bdc3c7;
            font-size: 0.9rem;
        }

        /* Toast Notifications */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            background: var(--accent);
            color: white;
            border-radius: var(--radius);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            z-index: 1300;
            display: flex;
            align-items: center;
            gap: 10px;
            transform: translateY(100px);
            opacity: 0;
            transition: all 0.3s;
        }

        .toast.active {
            transform: translateY(0);
            opacity: 1;
        }

        .toast.error {
            background: var(--danger);
        }

        /* Checkout Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 1200;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            width: 90%;
            max-width: 600px;
            border-radius: var(--radius);
            overflow: hidden;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            margin: 0;
            color: var(--secondary);
        }

        .modal-body {
            padding: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--secondary);
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--radius);
            font-size: 1rem;
            font-family: inherit;
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .order-summary {
            background: var(--light-gray);
            padding: 1.5rem;
            border-radius: var(--radius);
            margin: 1.5rem 0;
        }

        .order-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #ddd;
        }

        .order-totals {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid var(--gray);
        }

        .order-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }

        .order-row.total {
            font-weight: bold;
            font-size: 1.1rem;
            color: var(--secondary);
        }

        /* Success Message */
        .success-message {
            background: var(--accent);
            color: white;
            padding: 1.5rem;
            border-radius: var(--radius);
            margin-bottom: 2rem;
            text-align: center;
        }

        .success-message h3 {
            margin-bottom: 0.5rem;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .main-nav {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                width: 100%;
                background: white;
                box-shadow: var(--shadow);
                padding: 1rem;
            }

            .main-nav.active {
                display: block;
            }

            .main-nav ul {
                flex-direction: column;
                gap: 1rem;
            }

            .mobile-menu-btn {
                display: block;
            }

            .header-actions {
                gap: 1rem;
            }

            .hero h1 {
                font-size: 2.2rem;
            }
        }

        @media (max-width: 768px) {
            .cart-sidebar {
                width: 100%;
                right: -100%;
            }

            .filter-bar {
                flex-direction: column;
                gap: 1rem;
                align-items: stretch;
            }

            .search-box {
                max-width: 100%;
            }

            .hero {
                padding: 3rem 0;
            }

            .hero h1 {
                font-size: 1.8rem;
            }

            .modal-content {
                width: 95%;
                margin: 1rem;
            }
        }

        @media (max-width: 576px) {
            .products-grid {
                grid-template-columns: 1fr;
            }

            .product-actions {
                flex-direction: column;
            }

            .btn-wishlist {
                width: 100%;
                height: auto;
                padding: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="container header-container">
            <a href="store.php" class="logo">
                <i class="fas fa-store"></i>
                <div>
                    <div class="store-name"><?php echo htmlspecialchars($settings['store_name']); ?></div>
                    <div class="store-tagline"><?php echo htmlspecialchars($settings['store_description']); ?></div>
                </div>
            </a>

            <button class="mobile-menu-btn" id="mobileMenuBtn">
                <i class="fas fa-bars"></i>
            </button>

            <nav class="main-nav" id="mainNav">
                <ul>
                    <li><a href="store.php" class="active"><i class="fas fa-home"></i> Home</a></li>
                    <li><a href="#products"><i class="fas fa-shopping-bag"></i> Shop</a></li>
                    <?php if(count($categories) > 0): ?>
                    <li><a href="#categories"><i class="fas fa-th-large"></i> Categories</a></li>
                    <?php endif; ?>
                    <li><a href="#about"><i class="fas fa-info-circle"></i> About</a></li>
                    <li><a href="#contact"><i class="fas fa-envelope"></i> Contact</a></li>
                </ul>
            </nav>

            <div class="header-actions">
                <div class="cart-icon" id="cartIcon">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="cart-count" id="cartCount"><?php echo $cart_count; ?></span>
                </div>
            </div>
        </div>
    </header>

    <!-- Cart Overlay -->
    <div class="cart-overlay" id="cartOverlay"></div>

    <!-- Cart Sidebar -->
    <div class="cart-sidebar" id="cartSidebar">
        <div class="cart-header">
            <h3>Your Shopping Cart</h3>
            <button class="close-cart" id="closeCart">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="cart-items" id="cartItems">
            <?php if(empty($cart_items)): ?>
                <div class="cart-empty">
                    <i class="fas fa-shopping-cart"></i>
                    <h4>Your cart is empty</h4>
                    <p>Add some products to get started</p>
                </div>
            <?php else: ?>
                <?php foreach($cart_items as $index => $item): ?>
                    <div class="cart-item" data-id="<?php echo $item['id']; ?>">
                        <div class="cart-item-image">
                            <?php if($item['image']): ?>
                                <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                            <?php else: ?>
                                <i class="fas fa-box" style="font-size: 2rem; color: var(--gray);"></i>
                            <?php endif; ?>
                        </div>
                        <div class="cart-item-details">
                            <div class="cart-item-title"><?php echo htmlspecialchars($item['name']); ?></div>
                            <div class="cart-item-price"><?php echo $settings['currency']; ?> <?php echo number_format($item['price'], 2); ?></div>
                            <div class="cart-item-actions">
                                <div class="quantity-control">
                                    <button class="quantity-btn" onclick="updateCartQuantity(<?php echo $item['id']; ?>, -1)">-</button>
                                    <input type="text" class="quantity-input" value="<?php echo $item['quantity']; ?>" readonly>
                                    <button class="quantity-btn" onclick="updateCartQuantity(<?php echo $item['id']; ?>, 1)">+</button>
                                </div>
                                <button class="remove-item" onclick="removeFromCart(<?php echo $item['id']; ?>)">Remove</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <div class="cart-footer">
            <div class="cart-totals">
                <div class="total-line">
                    <span>Subtotal:</span>
                    <span id="cartSubtotal"><?php echo $settings['currency']; ?> <?php echo number_format($cart_total, 2); ?></span>
                </div>
                <div class="total-line">
                    <span>Shipping:</span>
                    <span id="cartShipping"><?php echo $settings['currency']; ?> <?php echo number_format($shipping_fee, 2); ?></span>
                </div>
                <div class="total-line">
                    <span>Tax (<?php echo $settings['tax_rate']; ?>%):</span>
                    <span id="cartTax"><?php echo $settings['currency']; ?> <?php echo number_format($tax_amount, 2); ?></span>
                </div>
                <div class="total-line grand-total">
                    <span>Total:</span>
                    <span id="cartTotal"><?php echo $settings['currency']; ?> <?php echo number_format($grand_total, 2); ?></span>
                </div>
                <?php if($cart_total > 0 && $cart_total < $settings['free_shipping_threshold']): ?>
                    <div style="text-align: center; color: var(--accent); font-size: 0.9rem; margin-top: 0.5rem;">
                        Add <?php echo $settings['currency']; ?> <?php echo number_format($settings['free_shipping_threshold'] - $cart_total, 2); ?> more for free shipping!
                    </div>
                <?php endif; ?>
            </div>
            <button class="checkout-btn" id="checkoutBtn" <?php echo empty($cart_items) ? 'disabled' : ''; ?> onclick="showCheckoutModal()">
                <i class="fas fa-lock"></i> Proceed to Checkout
            </button>
        </div>
    </div>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h1>Quality Products at Great Prices</h1>
                <p>Discover our amazing collection of products with free shipping on orders over <?php echo $settings['currency']; ?> <?php echo number_format($settings['free_shipping_threshold'], 2); ?>. Shop now and get the best deals!</p>
                <div class="hero-actions">
                    <a href="#products" class="btn">Shop Now</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Main Content -->
    <main class="container">
        <?php if(isset($order_success) && $order_success): ?>
            <div class="success-message">
                <h3>🎉 Order Placed Successfully!</h3>
                <p>Your order number is: <strong><?php echo $order_number_display; ?></strong></p>
                <p>We'll contact you soon for delivery details. Thank you for shopping with us!</p>
            </div>
        <?php endif; ?>

        <?php if(isset($error)): ?>
            <div class="toast error" id="errorToast">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <!-- Featured Products -->
        <section id="products" class="featured-products">
            <div class="section-title">
                <h2>Our Products</h2>
                <p>Browse our collection of quality products</p>
            </div>

            <!-- Filter Bar -->
            <div class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search products...">
                </div>
                <div class="category-filter">
                    <select id="categoryFilter">
                        <option value="all">All Categories</option>
                        <?php foreach($categories as $category): ?>
                            <option value="<?php echo htmlspecialchars($category); ?>"><?php echo htmlspecialchars($category); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Products Grid -->
            <div class="products-grid" id="productsGrid">
                <?php foreach($products as $product): ?>
                <div class="product-card" data-category="<?php echo htmlspecialchars($product['category_name'] ?: 'Other'); ?>">
                    <div class="product-image">
                        <?php if($product['image_url']): ?>
                            <img src="<?php echo htmlspecialchars($product['image_url']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                        <?php else: ?>
                            <i class="fas fa-box" style="font-size: 4rem; color: var(--gray);"></i>
                        <?php endif; ?>
                        <?php if($product['quantity'] <= 5): ?>
                            <span class="product-badge">Low Stock</span>
                        <?php endif; ?>
                    </div>
                    <div class="product-info">
                        <span class="product-category"><?php echo htmlspecialchars($product['category_name'] ?: 'Other'); ?></span>
                        <h3 class="product-title"><?php echo htmlspecialchars($product['name']); ?></h3>
                        <p class="product-description"><?php echo htmlspecialchars(substr($product['description'] ?? 'No description available', 0, 100)); ?>...</p>
                        
                        <div class="product-price">
                            <span class="current-price"><?php echo $settings['currency']; ?> <?php echo number_format($product['price'], 2); ?></span>
                        </div>
                        
                        <div class="product-meta">
                            <div class="product-stock <?php echo $product['quantity'] == 0 ? 'out-of-stock' : ($product['quantity'] <= 5 ? 'low-stock' : 'in-stock'); ?>">
                                <?php if($product['quantity'] == 0): ?>
                                    Out of Stock
                                <?php elseif($product['quantity'] <= 5): ?>
                                    Only <?php echo $product['quantity']; ?> left
                                <?php else: ?>
                                    In Stock: <?php echo $product['quantity']; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="product-actions">
                            <button type="button" class="btn-add-to-cart" onclick="addToCart(<?php echo $product['id']; ?>);" <?php echo $product['quantity'] == 0 ? 'disabled' : ''; ?>>                                <i class="fas fa-cart-plus"></i>
                                <?php echo $product['quantity'] == 0 ? 'Out of Stock' : 'Add to Cart'; ?>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Categories Section -->
        <?php if(count($categories) > 0): ?>
        <section id="categories" class="categories-section">
            <div class="section-title">
                <h2>Shop by Category</h2>
                <p>Browse products by category</p>
            </div>

            <div class="products-grid">
                <?php foreach(array_slice($categories, 0, 4) as $category): ?>
                <div class="product-card">
                    <div class="product-image" style="background: <?php echo $category == 'Electronics' ? '#e3f2fd' : ($category == 'Clothing' ? '#f3e5f5' : ($category == 'Home & Garden' ? '#e8f5e9' : '#fff3e0')); ?>">
                        <i class="fas <?php echo $category == 'Electronics' ? 'fa-laptop' : ($category == 'Clothing' ? 'fa-tshirt' : ($category == 'Home & Garden' ? 'fa-home' : 'fa-basketball-ball')); ?>" 
                           style="font-size: 4rem; color: <?php echo $category == 'Electronics' ? '#3498db' : ($category == 'Clothing' ? '#9b59b6' : ($category == 'Home & Garden' ? '#27ae60' : '#f39c12')); ?>;"></i>
                    </div>
                    <div class="product-info">
                        <h3 class="product-title"><?php echo htmlspecialchars($category); ?></h3>
                        <p class="product-description">Browse our collection of <?php echo htmlspecialchars(strtolower($category)); ?> products</p>
                        <button type="button" class="btn-add-to-cart" onclick="filterByCategory('<?php echo htmlspecialchars($category); ?>');">                            <i class="fas fa-search"></i> Browse <?php echo htmlspecialchars($category); ?>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Store Info -->
        <section id="about" class="store-info">
            <div class="section-title">
                <h2>Why Shop With Us?</h2>
                <p>We provide the best shopping experience</p>
            </div>

            <div class="products-grid">
                <div class="product-card" style="text-align: center; border: none; box-shadow: none;">
                    <div style="font-size: 3rem; color: var(--primary); margin-bottom: 1rem;">
                        <i class="fas fa-shipping-fast"></i>
                    </div>
                    <h3>Fast Shipping</h3>
                    <p>Free shipping on orders over <?php echo $settings['currency']; ?> <?php echo number_format($settings['free_shipping_threshold'], 2); ?>. Delivery within 2-3 business days.</p>
                </div>

                <div class="product-card" style="text-align: center; border: none; box-shadow: none;">
                    <div style="font-size: 3rem; color: var(--accent); margin-bottom: 1rem;">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <h3>Secure Payment</h3>
                    <p>Your payment information is encrypted and secure with multiple payment options.</p>
                </div>

                <div class="product-card" style="text-align: center; border: none; box-shadow: none;">
                    <div style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem;">
                        <i class="fas fa-undo-alt"></i>
                    </div>
                    <h3>Easy Returns</h3>
                    <p>30-day return policy. If you're not satisfied, we'll make it right.</p>
                </div>

                <div class="product-card" style="text-align: center; border: none; box-shadow: none;">
                    <div style="font-size: 3rem; color: var(--danger); margin-bottom: 1rem;">
                        <i class="fas fa-headset"></i>
                    </div>
                    <h3>24/7 Support</h3>
                    <p>Our customer support team is available round the clock to assist you.</p>
                </div>
            </div>
        </section>

        <!-- Contact Section -->
        <section id="contact" class="contact-section">
            <div class="section-title">
                <h2>Contact Us</h2>
                <p>Get in touch with us</p>
            </div>
            <div style="text-align: center; max-width: 600px; margin: 0 auto;">
                <?php if($settings['contact_phone']): ?>
                    <p style="margin-bottom: 1rem;">
                        <i class="fas fa-phone"></i> 
                        <?php echo htmlspecialchars($settings['contact_phone']); ?>
                    </p>
                <?php endif; ?>
                <?php if($settings['contact_email']): ?>
                    <p style="margin-bottom: 2rem;">
                        <i class="fas fa-envelope"></i> 
                        <?php echo htmlspecialchars($settings['contact_email']); ?>
                    </p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-col">
                    <h4><?php echo htmlspecialchars($settings['store_name']); ?></h4>
                    <p><?php echo htmlspecialchars($settings['store_description']); ?></p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>

                <div class="footer-col">
                    <h4>Quick Links</h4>
                    <ul class="footer-links">
                        <li><a href="store.php">Home</a></li>
                        <li><a href="#products">Shop</a></li>
                        <?php if(count($categories) > 0): ?>
                        <li><a href="#categories">Categories</a></li>
                        <?php endif; ?>
                        <li><a href="#about">About Us</a></li>
                        <li><a href="#contact">Contact</a></li>
                    </ul>
                </div>

                <div class="footer-col">
                    <h4>Customer Service</h4>
                    <ul class="footer-links">
                        <li><a href="#contact">Contact Us</a></li>
                        <li><a href="#shipping">Shipping Policy</a></li>
                        <li><a href="#returns">Returns & Refunds</a></li>
                        <li><a href="#privacy">Privacy Policy</a></li>
                    </ul>
                </div>

                <div class="footer-col">
                    <h4>Contact Info</h4>
                    <ul class="contact-info">
                        <?php if($settings['contact_phone']): ?>
                        <li>
                            <i class="fas fa-phone"></i>
                            <span><?php echo htmlspecialchars($settings['contact_phone']); ?></span>
                        </li>
                        <?php endif; ?>
                        <?php if($settings['contact_email']): ?>
                        <li>
                            <i class="fas fa-envelope"></i>
                            <span><?php echo htmlspecialchars($settings['contact_email']); ?></span>
                        </li>
                        <?php endif; ?>
                        <li>
                            <i class="fas fa-map-marker-alt"></i>
                            <span>Nairobi, Kenya</span>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="copyright">
                <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($settings['store_name']); ?>. All rights reserved. | POS Integrated Store</p>
            </div>
        </div>
    </footer>

    <!-- Checkout Modal -->
    <div id="checkoutModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Checkout</h2>
                <button class="close-cart" onclick="closeModal('checkoutModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <form method="post" id="checkoutForm">
                    <div class="form-group">
                        <label>Full Name *</label>
                        <input type="text" name="customer_name" required>
                    </div>
                    <div class="form-group">
                        <label>Email Address *</label>
                        <input type="email" name="customer_email" required>
                    </div>
                    <div class="form-group">
                        <label>Phone Number *</label>
                        <input type="tel" name="customer_phone" required>
                    </div>
                    <div class="form-group">
                        <label>Shipping Address *</label>
                        <textarea name="shipping_address" required placeholder="Full address including street, city, and postal code"></textarea>
                    </div>
                    <div class="form-group">
                        <label>Payment Method *</label>
                        <select name="payment_method" required>
                            <option value="cash_on_delivery">Cash on Delivery</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="card">Credit/Debit Card</option>
                        </select>
                    </div>
                    
                    <div class="order-summary">
                        <h4>Order Summary</h4>
                        <?php foreach($cart_items as $item): ?>
                        <div class="order-item">
                            <span><?php echo htmlspecialchars($item['name']); ?> (x<?php echo $item['quantity']; ?>)</span>
                            <span><?php echo $settings['currency']; ?> <?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                        </div>
                        <?php endforeach; ?>
                        <div class="order-totals">
                            <div class="order-row">
                                <span>Subtotal:</span>
                                <span><?php echo $settings['currency']; ?> <?php echo number_format($cart_total, 2); ?></span>
                            </div>
                            <div class="order-row">
                                <span>Shipping:</span>
                                <span>
                                    <?php if($cart_total >= $settings['free_shipping_threshold']): ?>
                                        FREE
                                    <?php else: ?>
                                        <?php echo $settings['currency']; ?> <?php echo number_format($shipping_fee, 2); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="order-row">
                                <span>Tax (<?php echo $settings['tax_rate']; ?>%):</span>
                                <span><?php echo $settings['currency']; ?> <?php echo number_format($tax_amount, 2); ?></span>
                            </div>
                            <div class="order-row total">
                                <span>Total:</span>
                                <span><?php echo $settings['currency']; ?> <?php echo number_format($grand_total, 2); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" name="checkout" class="btn" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                        <i class="fas fa-shopping-bag"></i> Place Order
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div class="toast" id="toast">
        <i class="fas fa-check-circle"></i>
        <span id="toastMessage">Product added to cart!</span>
    </div>

    <!-- JavaScript -->
       <!-- JavaScript -->
        <!-- JavaScript -->
    <script>
        // DOM Elements
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mainNav = document.getElementById('mainNav');
        const cartIcon = document.getElementById('cartIcon');
        const cartSidebar = document.getElementById('cartSidebar');
        const cartOverlay = document.getElementById('cartOverlay');
        const closeCart = document.getElementById('closeCart');
        const searchInput = document.getElementById('searchInput');
        const categoryFilter = document.getElementById('categoryFilter');
        const toast = document.getElementById('toast');
        const toastMessage = document.getElementById('toastMessage');
        
        <?php if(isset($error)): ?>
        // Show error toast if exists
        setTimeout(() => {
            document.getElementById('errorToast').classList.add('active');
            setTimeout(() => {
                document.getElementById('errorToast').classList.remove('active');
            }, 5000);
        }, 500);
        <?php endif; ?>

        // Cart data
        let cartItems = <?php echo json_encode($cart_items); ?>;
        let cartTotal = <?php echo $cart_total; ?>;
        let cartCount = <?php echo $cart_count; ?>;
        let shippingFee = <?php echo $shipping_fee; ?>;
        let taxAmount = <?php echo $tax_amount; ?>;
        let grandTotal = <?php echo $grand_total; ?>;

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Event Listeners
            mobileMenuBtn.addEventListener('click', toggleMobileMenu);
            cartIcon.addEventListener('click', openCart);
            closeCart.addEventListener('click', closeCartSidebar);
            cartOverlay.addEventListener('click', closeCartSidebar);
            searchInput.addEventListener('input', filterProducts);
            categoryFilter.addEventListener('change', filterProducts);
            
            // Close modal with Escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    if (cartSidebar.classList.contains('active')) {
                        closeCartSidebar();
                    }
                    closeModal('checkoutModal');
                }
            });
            
            // Update cart display initially
            updateCartDisplay();
        });

        // Toggle Mobile Menu
        function toggleMobileMenu() {
            mainNav.classList.toggle('active');
        }

        // Cart Functions
        function openCart() {
            updateCartDisplay();
            cartSidebar.classList.add('active');
            cartOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeCartSidebar() {
            cartSidebar.classList.remove('active');
            cartOverlay.classList.remove('active');
            document.body.style.overflow = 'auto';
        }

        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            modal.style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // Add to cart with AJAX - FIXED VERSION
        function addToCart(productId) {
            // Prevent default behavior
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            
            const button = event ? event.target : window.event.target;
            const originalText = button.innerHTML;
            const quantity = 1;
            
            // Show loading state
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
            button.disabled = true;
            
            fetch('store.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=add_to_cart&product_id=${productId}&quantity=${quantity}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update cart count
                    cartCount = data.cart_count;
                    document.getElementById('cartCount').textContent = cartCount;
                    
                    // Show success message
                    showToast(data.message || 'Product added to cart!');
                    
                    // Update button back to original state
                    button.innerHTML = originalText;
                    button.disabled = false;
                    
                    // Fetch updated cart data
                    fetchCartData();
                    
                } else {
                    showToast(data.message || 'Error adding to cart', 'error');
                    button.innerHTML = originalText;
                    button.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error adding to cart', 'error');
                button.innerHTML = originalText;
                button.disabled = false;
            });
            
            return false;
        }

        // Fetch updated cart data from server
        function fetchCartData() {
            // This would normally make an AJAX call to get updated cart data
            // For now, we'll reload the page to get fresh cart data
            // In a production app, you'd make an AJAX call to get cart items
            location.reload();
        }

        // Update cart display with current data
        function updateCartDisplay() {
            const cartItemsContainer = document.getElementById('cartItems');
            const checkoutBtn = document.getElementById('checkoutBtn');
            
            if (!cartItemsContainer) return;
            
            if (cartItems.length === 0) {
                cartItemsContainer.innerHTML = `
                    <div class="cart-empty">
                        <i class="fas fa-shopping-cart"></i>
                        <h4>Your cart is empty</h4>
                        <p>Add some products to get started</p>
                    </div>
                `;
                if (checkoutBtn) checkoutBtn.disabled = true;
            } else {
                let itemsHTML = '';
                cartItems.forEach(item => {
                    itemsHTML += `
                    <div class="cart-item" data-id="${item.id}">
                        <div class="cart-item-image">
                            ${item.image ? 
                                `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}">` : 
                                `<i class="fas fa-box" style="font-size: 2rem; color: var(--gray);"></i>`
                            }
                        </div>
                        <div class="cart-item-details">
                            <div class="cart-item-title">${escapeHtml(item.name)}</div>
                            <div class="cart-item-price"><?php echo $settings['currency']; ?> ${item.price.toFixed(2)}</div>
                            <div class="cart-item-actions">
                                <div class="quantity-control">
                                    <button class="quantity-btn" onclick="updateCartQuantity(${item.id}, -1)">-</button>
                                    <input type="text" class="quantity-input" value="${item.quantity}" readonly>
                                    <button class="quantity-btn" onclick="updateCartQuantity(${item.id}, 1)">+</button>
                                </div>
                                <button class="remove-item" onclick="removeFromCart(${item.id})">Remove</button>
                            </div>
                        </div>
                    </div>
                    `;
                });
                
                cartItemsContainer.innerHTML = itemsHTML;
                if (checkoutBtn) checkoutBtn.disabled = false;
            }
            
            // Update totals
            updateCartTotals();
        }

        // Update cart totals display
        function updateCartTotals() {
            const currency = '<?php echo $settings['currency']; ?>';
            const freeShippingThreshold = <?php echo $settings['free_shipping_threshold']; ?>;
            const taxRate = <?php echo $settings['tax_rate']; ?>;
            
            // Recalculate totals
            cartTotal = cartItems.reduce((total, item) => total + (item.price * item.quantity), 0);
            shippingFee = (cartTotal >= freeShippingThreshold) ? 0 : <?php echo $settings['shipping_fee']; ?>;
            taxAmount = cartTotal * (taxRate / 100);
            grandTotal = cartTotal + shippingFee + taxAmount;
            
            // Update display
            document.getElementById('cartSubtotal').textContent = `${currency} ${cartTotal.toFixed(2)}`;
            document.getElementById('cartShipping').textContent = `${currency} ${shippingFee.toFixed(2)}`;
            document.getElementById('cartTax').textContent = `${currency} ${taxAmount.toFixed(2)}`;
            document.getElementById('cartTotal').textContent = `${currency} ${grandTotal.toFixed(2)}`;
            
            // Update free shipping message
            const freeShippingMsg = document.querySelector('.cart-footer .total-line.grand-total + div');
            if (cartTotal > 0 && cartTotal < freeShippingThreshold) {
                const needed = freeShippingThreshold - cartTotal;
                if (!freeShippingMsg) {
                    const totalsDiv = document.querySelector('.cart-totals');
                    const msgDiv = document.createElement('div');
                    msgDiv.style.textAlign = 'center';
                    msgDiv.style.color = 'var(--accent)';
                    msgDiv.style.fontSize = '0.9rem';
                    msgDiv.style.marginTop = '0.5rem';
                    msgDiv.innerHTML = `Add ${currency} ${needed.toFixed(2)} more for free shipping!`;
                    totalsDiv.appendChild(msgDiv);
                } else {
                    freeShippingMsg.innerHTML = `Add ${currency} ${needed.toFixed(2)} more for free shipping!`;
                }
            } else if (freeShippingMsg) {
                freeShippingMsg.remove();
            }
        }

        // Update cart quantity
        function updateCartQuantity(productId, change) {
            const cartItem = document.querySelector(`.cart-item[data-id="${productId}"]`);
            const quantityInput = cartItem ? cartItem.querySelector('.quantity-input') : null;
            
            if (!quantityInput) return;
            
            let currentQuantity = parseInt(quantityInput.value);
            let newQuantity = currentQuantity + change;
            
            if (newQuantity < 1) {
                removeFromCart(productId);
                return;
            }
            
            // Update via AJAX
            fetch('store.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=update_cart&product_id=${productId}&quantity=${newQuantity}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Reload to get updated cart data
                    location.reload();
                } else {
                    showToast(data.message || 'Error updating cart', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error updating cart', 'error');
            });
        }

        // Remove from cart
        function removeFromCart(productId) {
            if (!confirm('Remove this item from cart?')) return;
            
            fetch('store.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=remove_from_cart&product_id=${productId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Reload to get updated cart data
                    location.reload();
                } else {
                    showToast(data.message || 'Error removing item', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error removing item', 'error');
            });
        }

        // Helper function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Filter products
        function filterProducts() {
            const searchTerm = searchInput.value.toLowerCase();
            const selectedCategory = categoryFilter.value;
            
            const productCards = document.querySelectorAll('.product-card');
            productCards.forEach(card => {
                const category = card.dataset.category;
                const productName = card.querySelector('.product-title').textContent.toLowerCase();
                const productDesc = card.querySelector('.product-description').textContent.toLowerCase();
                
                const matchesSearch = productName.includes(searchTerm) || productDesc.includes(searchTerm);
                const matchesCategory = selectedCategory === 'all' || category === selectedCategory;
                
                card.style.display = matchesSearch && matchesCategory ? 'block' : 'none';
            });
        }

        // Filter by category
        function filterByCategory(category) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }
            
            categoryFilter.value = category;
            filterProducts();
            
            // Scroll to products section
            document.getElementById('products').scrollIntoView({ behavior: 'smooth' });
            
            return false;
        }

        // Show checkout modal
        function showCheckoutModal() {
            const modal = document.getElementById('checkoutModal');
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }

        // Show toast notification
        function showToast(message, type = 'success') {
            toastMessage.textContent = message;
            toast.className = `toast ${type}`;
            toast.classList.add('active');
            
            setTimeout(() => {
                toast.classList.remove('active');
            }, 3000);
        }

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                const href = this.getAttribute('href');
                if (href === '#') return;
                
                e.preventDefault();
                const target = document.querySelector(href);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth' });
                }
            });
        });
    </script>
</body>
</html>