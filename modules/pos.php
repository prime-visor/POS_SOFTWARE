<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle barcode scan or product search
if (isset($_POST['barcode'])) {
    $barcode = $_POST['barcode'];
    $stmt = $db->prepare("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.barcode = ? OR p.name LIKE ?");
    $stmt->execute([$barcode, "%$barcode%"]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product) {
        echo json_encode($product);
        exit();
    } else {
        echo json_encode(['error' => 'Product not found']);
        exit();
    }
}

// Handle sale completion
if (isset($_POST['complete_sale'])) {
    $customer_id = !empty($_POST['customer_id']) ? $_POST['customer_id'] : null;
    $payment_method = $_POST['payment_method'];
    $cash_received = $_POST['cash_received'] ?? 0;
    $items = json_decode($_POST['items'], true);
    $total = $_POST['total'];
    $tax = $_POST['tax'];
    $discount = $_POST['discount'];
    
    try {
        $db->beginTransaction();
        
        // Insert sale - handle NULL customer_id properly
        $stmt = $db->prepare("INSERT INTO sales (customer_id, user_id, total, tax, discount, payment_method, cash_received) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$customer_id, $_SESSION['user_id'], $total, $tax, $discount, $payment_method, $cash_received]);
        $sale_id = $db->lastInsertId();
        
        // Insert sale items and update stock
        foreach ($items as $item) {
            $stmt = $db->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
            $stmt->execute([$sale_id, $item['id'], $item['quantity'], $item['price']]);
            
            // Update stock
            $stmt = $db->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['id']]);
        }
        
        $db->commit();
        echo json_encode(['success' => true, 'sale_id' => $sale_id]);
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// Get recent products for quick access - MAKE SURE image_url is included
$recent_products = $db->query("SELECT id, name, price, quantity, image_url, reorder_level FROM products WHERE status='active' ORDER BY created_at DESC LIMIT 12")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Point of Sale</title>
    <link rel="stylesheet" href="../css/style.css">
    <!-- Include QuaggaJS for barcode scanning -->
    <script src="https://cdn.jsdelivr.net/npm/quagga@0.12.1/dist/quagga.min.js"></script>
    <style>
        .pos-container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 20px;
            height: calc(100vh - 120px);
        }

        .pos-left {
            display: grid;
            grid-template-rows: auto auto 1fr;
            gap: 20px;
        }

        .pos-right {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            display: flex;
            flex-direction: column;
        }

        .scanner-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .barcode-input-group {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .barcode-input {
            flex: 1;
            padding: 15px;
            font-size: 18px;
            border: 2px solid #ddd;
            border-radius: 8px;
            text-align: center;
        }

        .barcode-input:focus {
            border-color: #3498db;
            outline: none;
        }

        .scanner-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-scan {
            flex: 1;
            padding: 12px;
            background: #3498db;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
        }

        .btn-scan:hover {
            background: #2980b9;
        }

        /* Camera Scanner Styles */
        .camera-scanner {
            display: none;
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #ddd;
        }

        .camera-scanner.active {
            display: block;
        }

        #camera-preview {
            width: 100%;
            height: 200px;
            background: #000;
            border-radius: 5px;
            margin-bottom: 10px;
        }

        .scanner-status {
            text-align: center;
            padding: 10px;
            font-weight: bold;
        }

        .scanner-status.scanning {
            color: #27ae60;
        }

        .scanner-status.error {
            color: #e74c3c;
        }

        .product-display {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: none;
        }

        .product-display.active {
            display: block;
        }

        .product-info {
            display: grid;
            grid-template-columns: 120px 1fr;
            gap: 20px;
            align-items: start;
        }

        .product-image {
            width: 120px;
            height: 120px;
            background: #f8f9fa;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #6c757d;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 8px;
        }

        .product-details h3 {
            margin: 0 0 10px 0;
            color: #2c3e50;
        }

        .product-price {
            font-size: 1.5rem;
            font-weight: bold;
            color: #27ae60;
            margin-bottom: 10px;
        }

        .product-stock {
            color: #6c757d;
            margin-bottom: 15px;
        }

        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .quantity-btn {
            width: 40px;
            height: 40px;
            border: 1px solid #ddd;
            background: white;
            border-radius: 5px;
            cursor: pointer;
            font-size: 18px;
        }

        .quantity-input {
            width: 60px;
            height: 40px;
            text-align: center;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }

        .btn-add-cart {
            padding: 12px 20px;
            background: #27ae60;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }

        .btn-add-cart:hover {
            background: #219a52;
        }

        .quick-products {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow-y: auto;
        }

        .quick-products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
        }

        .quick-product {
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .quick-product:hover {
            border-color: #3498db;
            transform: translateY(-2px);
        }

        .quick-product-image {
            width: 60px;
            height: 60px;
            background: #f8f9fa;
            border-radius: 5px;
            margin: 0 auto 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: #6c757d;
            overflow: hidden;
        }

        .quick-product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .quick-product-name {
            font-weight: 600;
            margin-bottom: 5px;
            font-size: 14px;
        }

        .quick-product-price {
            color: #27ae60;
            font-weight: bold;
        }

        .cart-container {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .cart-header {
            border-bottom: 2px solid #dee2e6;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }

        .cart-items {
            flex: 1;
            overflow-y: auto;
            max-height: 400px;
        }

        .cart-item {
            display: flex;
            align-items: center;
            padding: 10px;
            border-bottom: 1px solid #e9ecef;
            gap: 10px;
        }

        .cart-item-image {
            width: 50px;
            height: 50px;
            background: #f8f9fa;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #6c757d;
            overflow: hidden;
        }

        .cart-item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .cart-item-details {
            flex: 1;
        }

        .cart-item-name {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .cart-item-price {
            color: #27ae60;
            font-weight: bold;
        }

        .cart-item-quantity {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .cart-item-total {
            font-weight: bold;
            min-width: 80px;
            text-align: right;
        }

        .cart-totals {
            border-top: 2px solid #dee2e6;
            padding-top: 15px;
            margin-top: 15px;
        }

        .total-line {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 5px 0;
        }

        .grand-total {
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
            font-size: 1.2rem;
            font-weight: bold;
            color: #2c3e50;
        }

        .payment-section {
            margin-top: 20px;
        }

        .payment-methods {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 15px;
        }

        .payment-method {
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .payment-method.active {
            border-color: #3498db;
            background: #e3f2fd;
        }

        .cash-input {
            display: none;
            margin-top: 10px;
        }

        .cash-input.active {
            display: block;
        }

        .change-display {
            display: none;
            margin-top: 10px;
            padding: 10px;
            background: #d4edda;
            border-radius: 5px;
            text-align: center;
            font-weight: bold;
        }

        .change-display.active {
            display: block;
        }

        .btn-complete {
            width: 100%;
            padding: 15px;
            background: #27ae60;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 15px;
        }

        .btn-complete:hover:not(:disabled) {
            background: #219a52;
        }

        .btn-complete:disabled {
            background: #6c757d;
            cursor: not-allowed;
        }

        .receipt-section {
            display: none;
            margin-top: 20px;
            padding: 20px;
            background: white;
            border-radius: 8px;
            border: 1px solid #ddd;
        }

        .receipt-section.active {
            display: block;
        }

        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 10px;
            margin-bottom: 10px;
        }

        .receipt-items {
            margin: 15px 0;
        }

        .receipt-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }

        .receipt-totals {
            border-top: 1px dashed #000;
            padding-top: 10px;
            margin-top: 10px;
        }

        .receipt-footer {
            text-align: center;
            margin-top: 15px;
            font-size: 12px;
            color: #6c757d;
        }

        /* Stock Indicators */
        .low-stock {
            color: #e74c3c;
            font-weight: bold;
        }

        .in-stock {
            color: #27ae60;
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Ancent Supermarket - Point of Sale</h1>
            <div class="user-info">
                <a href="../dashboard.php" class="btn-back">Dashboard</a>
                <span>Cashier: <?php echo $_SESSION['username']; ?></span>
            </div>
        </header>
        
        <div class="pos-container">
            <!-- Left Column: Scanner and Products -->
            <div class="pos-left">
                <!-- Scanner Section -->
                <div class="scanner-section">
                    <h3>Barcode Scanner</h3>
                    <div class="barcode-input-group">
                        <input type="text" id="barcode-input" class="barcode-input" placeholder="Scan barcode or enter product code..." autofocus>
                        <button id="scan-btn" class="btn-scan">🔍 Search</button>
                    </div>
                    <div class="scanner-buttons">
                        <button id="camera-scan" class="btn-scan">📷 Use Camera Scanner</button>
                        <button id="manual-entry" class="btn-scan">⌨ Manual Entry</button>
                    </div>

                    <!-- Camera Scanner -->
                    <div id="camera-scanner" class="camera-scanner">
                        <div id="camera-preview"></div>
                        <div id="scanner-status" class="scanner-status">Point camera at barcode...</div>
                        <div style="text-align: center; margin-top: 10px;">
                            <button id="stop-camera" class="btn-scan" style="background: #e74c3c;">Stop Camera</button>
                        </div>
                    </div>
                </div>

                <!-- Product Display -->
                <div id="product-display" class="product-display">
                    <div class="product-info">
                        <div class="product-image" id="product-image">
                            📦
                        </div>
                        <div class="product-details">
                            <h3 id="product-name">Product Name</h3>
                            <div class="product-price" id="product-price">KSh 0.00</div>
                            <div class="product-stock" id="product-stock">Stock: 0</div>
                            <div class="quantity-controls">
                                <button class="quantity-btn" onclick="changeQuantity(-1)">-</button>
                                <input type="number" class="quantity-input" id="product-quantity" value="1" min="1">
                                <button class="quantity-btn" onclick="changeQuantity(1)">+</button>
                                <button class="btn-add-cart" onclick="addToCart()">Add to Cart</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Products -->
                <div class="quick-products">
                    <h3>Quick Products</h3>
                    <div class="quick-products-grid">
                        <?php foreach ($recent_products as $product): ?>
                        <div class="quick-product" onclick="addQuickProduct(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                            <div class="quick-product-image">
                                <?php if (!empty($product['image_url'])): ?>
                                    <img src="../<?php echo $product['image_url']; ?>" alt="<?php echo $product['name']; ?>">
                                <?php else: ?>
                                    📦
                                <?php endif; ?>
                            </div>
                            <div class="quick-product-name"><?php echo $product['name']; ?></div>
                            <div class="quick-product-price">KSh <?php echo number_format($product['price'], 2); ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Cart and Payment -->
            <div class="pos-right">
                <div class="cart-container">
                    <div class="cart-header">
                        <h3>Shopping Cart</h3>
                    </div>
                    
                    <div class="cart-items" id="cart-items">
                        <div style="text-align: center; padding: 40px; color: #6c757d;">
                            Cart is empty<br>
                            <small>Scan products to add them to cart</small>
                        </div>
                    </div>
                    
                    <div class="cart-totals">
                        <div class="total-line">
                            <span>Subtotal:</span>
                            <span id="subtotal">KSh 0.00</span>
                        </div>
                        <div class="total-line">
                            <span>Tax (16%):</span>
                            <span id="tax">KSh 0.00</span>
                        </div>
                        <div class="total-line">
                            <span>Discount:</span>
                            <span>
                                <input type="number" id="discount" value="0" min="0" step="0.01" style="width: 80px; padding: 5px;" onchange="updateTotals()">
                            </span>
                        </div>
                        <div class="total-line grand-total">
                            <span>Total:</span>
                            <span id="total">KSh 0.00</span>
                        </div>
                    </div>

                    <div class="payment-section">
                        <h4>Payment Method</h4>
                        <div class="payment-methods">
                            <div class="payment-method active" data-method="cash" onclick="selectPaymentMethod('cash')">
                                💵 Cash
                            </div>
                            <div class="payment-method" data-method="card" onclick="selectPaymentMethod('card')">
                                💳 Card
                            </div>
                            <div class="payment-method" data-method="mobile_money" onclick="selectPaymentMethod('mobile_money')">
                                📱 M-Pesa
                            </div>
                            <div class="payment-method" data-method="split" onclick="selectPaymentMethod('split')">
                                🔀 Split
                            </div>
                        </div>

                        <div id="cash-input" class="cash-input active">
                            <label>Cash Received:</label>
                            <input type="number" id="cash-received" step="0.01" min="0" oninput="calculateChange()" style="width: 100%; padding: 8px; margin-top: 5px;">
                        </div>

                        <div id="change-display" class="change-display active">
                            Change: KSh <span id="change-amount">0.00</span>
                        </div>

                        <button id="complete-sale" class="btn-complete" disabled onclick="completeSale()">
                            COMPLETE SALE
                        </button>
                    </div>

                    <!-- Receipt Section -->
                    <div id="receipt-section" class="receipt-section">
                        <div class="receipt-header">
                            <h3>ANCENT SUPERMARKET</h3>
                            <p>RECEIPT</p>
                            <p id="receipt-date"><?php echo date('Y-m-d H:i:s'); ?></p>
                            <p>Sale #: <span id="receipt-number">000001</span></p>
                        </div>
                        <div class="receipt-items" id="receipt-items">
                            <!-- Receipt items will be populated here -->
                        </div>
                        <div class="receipt-totals">
                            <div class="receipt-item">
                                <span>Subtotal:</span>
                                <span id="receipt-subtotal">KSh 0.00</span>
                            </div>
                            <div class="receipt-item">
                                <span>Tax:</span>
                                <span id="receipt-tax">KSh 0.00</span>
                            </div>
                            <div class="receipt-item">
                                <span>Discount:</span>
                                <span id="receipt-discount">KSh 0.00</span>
                            </div>
                            <div class="receipt-item" style="font-weight: bold;">
                                <span>Total:</span>
                                <span id="receipt-total">KSh 0.00</span>
                            </div>
                            <div class="receipt-item">
                                <span>Payment:</span>
                                <span id="receipt-payment">Cash</span>
                            </div>
                            <div class="receipt-item" id="receipt-change-line">
                                <span>Change:</span>
                                <span id="receipt-change">KSh 0.00</span>
                            </div>
                        </div>
                        <div class="receipt-footer">
                            <p>Thank you for shopping with us!</p>
                            <p>Customer Care: 0700 000 000</p>
                        </div>
                        <div style="text-align: center; margin-top: 15px;">
                            <button onclick="printReceipt()" class="btn-primary">🖨️ Print Receipt</button>
                            <button onclick="emailReceipt()" class="btn-secondary">📧 Email Receipt</button>
                            <button onclick="closeReceipt()" class="btn-scan" style="background: #6c757d;">Close</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Global variables
        let cart = [];
        let currentProduct = null;
        let selectedPaymentMethod = 'cash';
        let isCameraActive = false;

        // Initialize POS
        document.addEventListener('DOMContentLoaded', function() {
            // Focus on barcode input
            document.getElementById('barcode-input').focus();
            
            // Enter key to scan
            document.getElementById('barcode-input').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    scanProduct();
                }
            });
            
            // Scan button click
            document.getElementById('scan-btn').addEventListener('click', scanProduct);
            
            // Manual entry button
            document.getElementById('manual-entry').addEventListener('click', function() {
                const productCode = prompt('Enter product code or name:');
                if (productCode) {
                    document.getElementById('barcode-input').value = productCode;
                    scanProduct();
                }
            });
            
            // Camera scanner button
            document.getElementById('camera-scan').addEventListener('click', startCameraScanner);
            
            // Stop camera button
            document.getElementById('stop-camera').addEventListener('click', stopCameraScanner);
            
            // Initialize payment method
            selectPaymentMethod('cash');
        });

        // Start camera scanner
        function startCameraScanner() {
            const cameraScanner = document.getElementById('camera-scanner');
            const status = document.getElementById('scanner-status');
            
            cameraScanner.classList.add('active');
            status.textContent = 'Initializing camera...';
            status.className = 'scanner-status';
            
            Quagga.init({
                inputStream: {
                    name: "Live",
                    type: "LiveStream",
                    target: document.querySelector('#camera-preview'),
                    constraints: {
                        facingMode: "environment" // Use back camera
                    }
                },
                decoder: {
                    readers: [
                        "code_128_reader",
                        "ean_reader",
                        "ean_8_reader",
                        "code_39_reader",
                        "upc_reader",
                        "upc_e_reader"
                    ]
                }
            }, function(err) {
                if (err) {
                    console.error(err);
                    status.textContent = 'Error starting camera: ' + err;
                    status.className = 'scanner-status error';
                    return;
                }
                
                status.textContent = 'Camera started. Point at barcode...';
                status.className = 'scanner-status';
                Quagga.start();
                isCameraActive = true;
            });

            Quagga.onDetected(function(result) {
                if (result && result.codeResult) {
                    const code = result.codeResult.code;
                    status.textContent = 'Barcode detected: ' + code;
                    status.className = 'scanner-status scanning';
                    
                    // Auto-fill barcode input and search
                    document.getElementById('barcode-input').value = code;
                    setTimeout(() => {
                        scanProduct();
                        stopCameraScanner();
                    }, 1000);
                }
            });
        }

        // Stop camera scanner
        function stopCameraScanner() {
            if (isCameraActive) {
                Quagga.stop();
                isCameraActive = false;
            }
            document.getElementById('camera-scanner').classList.remove('active');
        }

        // Scan product function
        function scanProduct() {
            const barcode = document.getElementById('barcode-input').value.trim();
            if (!barcode) {
                alert('Please enter a barcode or product name');
                return;
            }

            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'barcode=' + encodeURIComponent(barcode)
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    alert(data.error);
                    document.getElementById('barcode-input').value = '';
                    document.getElementById('barcode-input').focus();
                } else {
                    displayProduct(data);
                    document.getElementById('barcode-input').value = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error scanning product');
            });
        }

        // Display product information - FIXED IMAGE PATHS
        function displayProduct(product) {
            currentProduct = product;
            const display = document.getElementById('product-display');
            const image = document.getElementById('product-image');
            const name = document.getElementById('product-name');
            const price = document.getElementById('product-price');
            const stock = document.getElementById('product-stock');
            
            // Update product info
            name.textContent = product.name;
            price.textContent = 'KSh ' + parseFloat(product.price).toFixed(2);
            stock.textContent = 'Stock: ' + product.quantity;
            stock.className = 'product-stock ' + (product.quantity <= product.reorder_level ? 'low-stock' : 'in-stock');
            
            // Update product image - FIXED: Add ../ to image path
            if (product.image_url) {
                image.innerHTML = '<img src="../' + product.image_url + '" alt="' + product.name + '">';
            } else {
                image.innerHTML = '📦';
            }
            
            // Reset quantity
            document.getElementById('product-quantity').value = 1;
            
            // Show display
            display.classList.add('active');
            
            // Auto-focus on quantity input
            document.getElementById('product-quantity').focus();
        }

        // Change quantity
        function changeQuantity(change) {
            const input = document.getElementById('product-quantity');
            let quantity = parseInt(input.value) + change;
            if (quantity < 1) quantity = 1;
            if (currentProduct && quantity > currentProduct.quantity) {
                quantity = currentProduct.quantity;
                alert('Cannot exceed available stock');
            }
            input.value = quantity;
        }

        // Add to cart
        function addToCart() {
            if (!currentProduct) return;
            
            const quantity = parseInt(document.getElementById('product-quantity').value);
            if (quantity < 1) {
                alert('Please enter a valid quantity');
                return;
            }
            
            if (quantity > currentProduct.quantity) {
                alert('Insufficient stock available');
                return;
            }
            
            // Check if product already in cart
            const existingItem = cart.find(item => item.id === currentProduct.id);
            if (existingItem) {
                existingItem.quantity += quantity;
            } else {
                cart.push({
                    id: currentProduct.id,
                    name: currentProduct.name,
                    price: parseFloat(currentProduct.price),
                    quantity: quantity,
                    image: currentProduct.image_url
                });
            }
            
            updateCartDisplay();
            document.getElementById('product-display').classList.remove('active');
            document.getElementById('barcode-input').focus();
        }

        // Add quick product
        function addQuickProduct(product) {
            currentProduct = product;
            document.getElementById('product-quantity').value = 1;
            addToCart();
        }

        // Update cart display - FIXED IMAGE PATHS
        function updateCartDisplay() {
            const cartItems = document.getElementById('cart-items');
            const subtotalEl = document.getElementById('subtotal');
            const taxEl = document.getElementById('tax');
            const totalEl = document.getElementById('total');
            
            let subtotal = 0;
            
            if (cart.length === 0) {
                cartItems.innerHTML = '<div style="text-align: center; padding: 40px; color: #6c757d;">Cart is empty<br><small>Scan products to add them to cart</small></div>';
            } else {
                cartItems.innerHTML = '';
                cart.forEach((item, index) => {
                    const itemTotal = item.price * item.quantity;
                    subtotal += itemTotal;
                    
                    const cartItem = document.createElement('div');
                    cartItem.className = 'cart-item';
                    cartItem.innerHTML = `
                        <div class="cart-item-image">
                            ${item.image ? '<img src="../' + item.image + '" alt="' + item.name + '">' : '📦'}
                        </div>
                        <div class="cart-item-details">
                            <div class="cart-item-name">${item.name}</div>
                            <div class="cart-item-price">KSh ${item.price.toFixed(2)}</div>
                            <div class="cart-item-quantity">
                                <button onclick="updateCartQuantity(${index}, -1)">-</button>
                                <span>${item.quantity}</span>
                                <button onclick="updateCartQuantity(${index}, 1)">+</button>
                                <button onclick="removeFromCart(${index})" style="margin-left: 10px; color: red; background: none; border: none; cursor: pointer;">×</button>
                            </div>
                        </div>
                        <div class="cart-item-total">KSh ${itemTotal.toFixed(2)}</div>
                    `;
                    cartItems.appendChild(cartItem);
                });
            }
            
            const tax = subtotal * 0.16; // 16% VAT
            const discount = parseFloat(document.getElementById('discount').value) || 0;
            const total = subtotal + tax - discount;
            
            subtotalEl.textContent = 'KSh ' + subtotal.toFixed(2);
            taxEl.textContent = 'KSh ' + tax.toFixed(2);
            totalEl.textContent = 'KSh ' + total.toFixed(2);
            
            // Update complete sale button state
            document.getElementById('complete-sale').disabled = cart.length === 0;
        }

        // Update cart quantity
        function updateCartQuantity(index, change) {
            const item = cart[index];
            const newQuantity = item.quantity + change;
            
            if (newQuantity < 1) {
                removeFromCart(index);
                return;
            }
            
            item.quantity = newQuantity;
            updateCartDisplay();
        }

        // Remove from cart
        function removeFromCart(index) {
            cart.splice(index, 1);
            updateCartDisplay();
        }

        // Update totals when discount changes
        function updateTotals() {
            updateCartDisplay();
            calculateChange();
        }

        // Select payment method
        function selectPaymentMethod(method) {
            selectedPaymentMethod = method;
            
            // Update UI
            document.querySelectorAll('.payment-method').forEach(el => {
                el.classList.remove('active');
            });
            document.querySelector(`[data-method="${method}"]`).classList.add('active');
            
            // Show/hide cash input
            const cashInput = document.getElementById('cash-input');
            const changeDisplay = document.getElementById('change-display');
            
            if (method === 'cash') {
                cashInput.classList.add('active');
                changeDisplay.classList.add('active');
                calculateChange();
            } else {
                cashInput.classList.remove('active');
                changeDisplay.classList.remove('active');
            }
        }

        // Calculate change
        function calculateChange() {
            if (selectedPaymentMethod !== 'cash') return;
            
            const total = parseFloat(document.getElementById('total').textContent.replace('KSh ', '')) || 0;
            const cashReceived = parseFloat(document.getElementById('cash-received').value) || 0;
            const change = cashReceived - total;
            
            document.getElementById('change-amount').textContent = change >= 0 ? change.toFixed(2) : '0.00';
        }

        // Complete sale
        function completeSale() {
            if (cart.length === 0) {
                alert('Please add products to the cart');
                return;
            }
            
            const total = parseFloat(document.getElementById('total').textContent.replace('KSh ', ''));
            const tax = parseFloat(document.getElementById('tax').textContent.replace('KSh ', ''));
            const discount = parseFloat(document.getElementById('discount').value) || 0;
            const cashReceived = selectedPaymentMethod === 'cash' ? parseFloat(document.getElementById('cash-received').value) || 0 : 0;
            
            if (selectedPaymentMethod === 'cash' && cashReceived < total) {
                alert('Cash received is less than total amount');
                return;
            }
            
            // Prepare data for submission
            const saleData = {
                customer_id: null,
                payment_method: selectedPaymentMethod,
                cash_received: cashReceived,
                items: cart,
                total: total,
                tax: tax,
                discount: discount
            };
            
            // Convert data to URL-encoded format
            const formData = new URLSearchParams();
            formData.append('complete_sale', '1');
            formData.append('customer_id', '');
            formData.append('payment_method', selectedPaymentMethod);
            formData.append('cash_received', cashReceived);
            formData.append('items', JSON.stringify(cart));
            formData.append('total', total);
            formData.append('tax', tax);
            formData.append('discount', discount);
            
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showReceipt(data.sale_id, total, tax, discount, cashReceived);
                    cart = [];
                    updateCartDisplay();
                    document.getElementById('discount').value = '0';
                    document.getElementById('cash-received').value = '0';
                    document.getElementById('barcode-input').focus();
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error completing sale');
            });
        }

        // Show receipt
        function showReceipt(saleId, total, tax, discount, cashReceived) {
            const receiptSection = document.getElementById('receipt-section');
            const receiptItems = document.getElementById('receipt-items');
            const change = cashReceived - total;
            
            // Update receipt content
            document.getElementById('receipt-number').textContent = saleId.toString().padStart(6, '0');
            document.getElementById('receipt-date').textContent = new Date().toLocaleString();
            document.getElementById('receipt-subtotal').textContent = 'KSh ' + (total - tax + discount).toFixed(2);
            document.getElementById('receipt-tax').textContent = 'KSh ' + tax.toFixed(2);
            document.getElementById('receipt-discount').textContent = 'KSh ' + discount.toFixed(2);
            document.getElementById('receipt-total').textContent = 'KSh ' + total.toFixed(2);
            document.getElementById('receipt-payment').textContent = selectedPaymentMethod.charAt(0).toUpperCase() + selectedPaymentMethod.slice(1);
            document.getElementById('receipt-change').textContent = 'KSh ' + (change >= 0 ? change.toFixed(2) : '0.00');
            
            // Populate receipt items
            receiptItems.innerHTML = '';
            cart.forEach(item => {
                const itemTotal = item.price * item.quantity;
                const receiptItem = document.createElement('div');
                receiptItem.className = 'receipt-item';
                receiptItem.innerHTML = `
                    <span>${item.name} x${item.quantity}</span>
                    <span>KSh ${itemTotal.toFixed(2)}</span>
                `;
                receiptItems.appendChild(receiptItem);
            });
            
            // Show receipt section
            receiptSection.classList.add('active');
        }

        // Close receipt
        function closeReceipt() {
            document.getElementById('receipt-section').classList.remove('active');
        }

        // Print receipt
        function printReceipt() {
            const receiptContent = document.getElementById('receipt-section').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = receiptContent;
            window.print();
            document.body.innerHTML = originalContent;
        }

        // Email receipt (placeholder)
        function emailReceipt() {
            alert('Email receipt functionality would be implemented here');
        }
    </script>
</body>
</html>