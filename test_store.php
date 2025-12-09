<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre>SESSION: ";
print_r($_SESSION);
echo "</pre>";

echo "<pre>POST: ";
print_r($_POST);
echo "</pre>";

require_once "config/database.php";

$database = new Database();
$db = $database->getConnection();

// Simple add to cart logic
if ($_POST && isset($_POST['add_to_cart'])) {
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'];
    
    echo "ADDING TO CART - Product ID: $product_id, Quantity: $quantity<br>";
    
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    
    // Simple cart addition
    $_SESSION['cart'][] = [
        'id' => $product_id,
        'name' => 'Test Product ' . $product_id,
        'price' => 100,
        'quantity' => $quantity,
        'image' => ''
    ];
    
    echo "Cart after add: ";
    print_r($_SESSION['cart']);
    
    // Redirect to avoid resubmission
    header("Location: test_store.php?added=1");
    exit;
}

// Get products
$products = $db->query("SELECT * FROM products WHERE status='active' AND quantity > 0 LIMIT 3")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Store</title>
    <style>
        .product { border: 1px solid #ccc; padding: 10px; margin: 10px; }
        .cart { background: #f0f0f0; padding: 10px; margin: 10px; }
    </style>
</head>
<body>
    <h1>Test Store</h1>
    
    <?php if (isset($_GET['added'])): ?>
        <div style="background: green; color: white; padding: 10px;">
            Product added to cart!
        </div>
    <?php endif; ?>
    
    <div class="cart">
        <h2>Cart (<?php echo isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0 ?> items)</h2>
        <?php if (isset($_SESSION['cart'])): ?>
            <?php foreach ($_SESSION['cart'] as $item): ?>
                <div><?php echo $item['name']; ?> - Qty: <?php echo $item['quantity']; ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <h2>Products</h2>
    <?php foreach ($products as $product): ?>
    <div class="product">
        <h3><?php echo $product['name']; ?></h3>
        <p>Price: KSh <?php echo $product['price']; ?></p>
        <form method="post">
            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
            <input type="number" name="quantity" value="1" min="1">
            <button type="submit" name="add_to_cart">Add to Cart</button>
        </form>
    </div>
    <?php endforeach; ?>
    
    <!-- Test with simple product -->
    <div class="product">
        <h3>Test Product 999</h3>
        <p>Price: KSh 500</p>
        <form method="post">
            <input type="hidden" name="product_id" value="999">
            <input type="number" name="quantity" value="1" min="1">
            <button type="submit" name="add_to_cart">Add to Cart</button>
        </form>
    </div>
</body>
</html>