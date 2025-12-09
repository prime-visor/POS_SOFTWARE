<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle purchase actions
if ($_POST) {
    if (isset($_POST['add_purchase'])) {
        $supplier_id = $_POST['supplier_id'];
        $reference = $_POST['reference'];
        $items = json_decode($_POST['items'], true);
        
        try {
            $db->beginTransaction();
            
            $total = 0;
            foreach ($items as $item) {
                $total += $item['cost_price'] * $item['quantity'];
            }
            
            // Insert purchase
            $stmt = $db->prepare("INSERT INTO purchases (supplier_id, reference, total) VALUES (?, ?, ?)");
            $stmt->execute([$supplier_id, $reference, $total]);
            $purchase_id = $db->lastInsertId();
            
            // Insert purchase items and update stock
            foreach ($items as $item) {
                $stmt = $db->prepare("INSERT INTO purchase_items (purchase_id, product_id, quantity, cost_price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$purchase_id, $item['product_id'], $item['quantity'], $item['cost_price']]);
                
                // Update stock
                $stmt = $db->prepare("UPDATE products SET quantity = quantity + ?, cost_price = ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['cost_price'], $item['product_id']]);
            }
            
            $db->commit();
            $success = "Purchase order created successfully!";
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Failed to create purchase order: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['receive_purchase'])) {
        $purchase_id = $_POST['purchase_id'];
        
        $stmt = $db->prepare("UPDATE purchases SET status = 'received' WHERE id = ?");
        if ($stmt->execute([$purchase_id])) {
            $success = "Purchase marked as received!";
        } else {
            $error = "Failed to update purchase status.";
        }
    }
}

// Get suppliers for dropdown
$suppliers = $db->query("SELECT * FROM suppliers ORDER BY name")->fetchAll();

// Get products for dropdown
$products = $db->query("SELECT * FROM products WHERE status='active' ORDER BY name")->fetchAll();

// Get purchases
$purchases = $db->query("
    SELECT p.*, s.name as supplier_name 
    FROM purchases p 
    LEFT JOIN suppliers s ON p.supplier_id = s.id 
    ORDER BY p.created_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Purchase Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Purchase Management</h1>
            <div class="user-info">
                <a href="../dashboard.php" class="btn-back">Dashboard</a>
            </div>
        </header>
        
        <nav class="sidebar">
            <ul>
                <li><a href="../dashboard.php">Dashboard</a></li>
                <li><a href="pos.php">POS</a></li>
                <li><a href="inventory.php">Inventory</a></li>
                <li><a href="reports.php">Reports</a></li>
                <li><a href="purchases.php" class="active">Purchases</a></li>
                <li><a href="customers.php">Customers</a></li>
                <li><a href="suppliers.php">Suppliers</a></li>
                <li><a href="services.php">Services</a></li>
                <li><a href="expenses.php">Expenses</a></li>
                <li><a href="users.php">Users</a></li>
                <li><a href="ecommerce.php">E-Commerce</a></li>
            </ul>
        </nav>
        
        <main class="main-content">
            <?php if (isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="inventory-actions">
                <button class="btn-primary" onclick="showModal('add-purchase-modal')">Create Purchase Order</button>
                <a href="suppliers.php" class="btn-secondary">Manage Suppliers</a>
            </div>
            
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Supplier</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($purchases as $purchase): ?>
                        <tr>
                            <td>#<?php echo $purchase['reference']; ?></td>
                            <td><?php echo $purchase['supplier_name']; ?></td>
                            <td>$<?php echo number_format($purchase['total'], 2); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $purchase['status']; ?>">
                                    <?php echo ucfirst($purchase['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($purchase['created_at'])); ?></td>
                            <td>
                                <button class="btn-sm btn-primary" onclick="viewPurchase(<?php echo $purchase['id']; ?>)">View</button>
                                <?php if ($purchase['status'] == 'pending'): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="purchase_id" value="<?php echo $purchase['id']; ?>">
                                    <button type="submit" name="receive_purchase" class="btn-sm btn-success">Receive</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Purchase Modal -->
    <div id="add-purchase-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-purchase-modal')">&times;</span>
            <h2>Create Purchase Order</h2>
            <form method="post" id="purchase-form">
                <div class="form-group">
                    <label>Supplier *</label>
                    <select name="supplier_id" required>
                        <option value="">Select Supplier</option>
                        <?php foreach ($suppliers as $supplier): ?>
                        <option value="<?php echo $supplier['id']; ?>"><?php echo $supplier['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Reference Number</label>
                    <input type="text" name="reference" value="PO-<?php echo date('Ymd-His'); ?>" readonly>
                </div>
                
                <h3>Purchase Items</h3>
                <div class="purchase-items">
                    <div class="purchase-item">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Product</label>
                                <select class="product-select" onchange="updateProductPrice(this)">
                                    <option value="">Select Product</option>
                                    <?php foreach ($products as $product): ?>
                                    <option value="<?php echo $product['id']; ?>" data-price="<?php echo $product['cost_price']; ?>">
                                        <?php echo $product['name']; ?> (Stock: <?php echo $product['quantity']; ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Quantity</label>
                                <input type="number" class="quantity" value="1" min="1" onchange="updateItemTotal(this)">
                            </div>
                            <div class="form-group">
                                <label>Cost Price</label>
                                <input type="number" class="cost-price" step="0.01" min="0" onchange="updateItemTotal(this)">
                            </div>
                            <div class="form-group">
                                <label>Total</label>
                                <input type="text" class="item-total" readonly>
                            </div>
                            <div class="form-group">
                                <button type="button" class="btn-danger" onclick="removeItem(this)">Remove</button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <button type="button" class="btn-secondary" onclick="addItem()">Add Another Item</button>
                
                <div class="purchase-total">
                    <h3>Total: $<span id="purchase-total">0.00</span></h3>
                </div>
                
                <input type="hidden" name="items" id="purchase-items">
                <button type="submit" name="add_purchase" class="btn-primary">Create Purchase Order</button>
            </form>
        </div>
    </div>
    
    <script>
        let purchaseItems = [];
        
        function updateProductPrice(select) {
            const item = select.closest('.purchase-item');
            const costPrice = item.querySelector('.cost-price');
            const price = select.options[select.selectedIndex].getAttribute('data-price');
            costPrice.value = price || '0';
            updateItemTotal(select);
        }
        
        function updateItemTotal(input) {
            const item = input.closest('.purchase-item');
            const quantity = item.querySelector('.quantity').value;
            const costPrice = item.querySelector('.cost-price').value;
            const total = quantity * costPrice;
            item.querySelector('.item-total').value = '$' + total.toFixed(2);
            updatePurchaseTotal();
        }
        
        function updatePurchaseTotal() {
            let total = 0;
            document.querySelectorAll('.purchase-item').forEach(item => {
                const quantity = item.querySelector('.quantity').value;
                const costPrice = item.querySelector('.cost-price').value;
                total += quantity * costPrice;
            });
            document.getElementById('purchase-total').textContent = total.toFixed(2);
        }
        
        function addItem() {
            const itemsContainer = document.querySelector('.purchase-items');
            const newItem = itemsContainer.firstElementChild.cloneNode(true);
            newItem.querySelector('.product-select').value = '';
            newItem.querySelector('.quantity').value = 1;
            newItem.querySelector('.cost-price').value = '0';
            newItem.querySelector('.item-total').value = '$0.00';
            itemsContainer.appendChild(newItem);
        }
        
        function removeItem(button) {
            if (document.querySelectorAll('.purchase-item').length > 1) {
                button.closest('.purchase-item').remove();
                updatePurchaseTotal();
            }
        }
        
        function viewPurchase(purchaseId) {
            alert('View purchase details for ID: ' + purchaseId + '\n\nIn a complete implementation, this would show:\n- Purchase items with quantities and prices\n- Supplier information\n- Delivery details\n- Payment status');
        }
        
        // Handle form submission
        document.getElementById('purchase-form').addEventListener('submit', function(e) {
            const items = [];
            document.querySelectorAll('.purchase-item').forEach(item => {
                const productId = item.querySelector('.product-select').value;
                const quantity = item.querySelector('.quantity').value;
                const costPrice = item.querySelector('.cost-price').value;
                
                if (productId && quantity > 0 && costPrice > 0) {
                    items.push({
                        product_id: productId,
                        quantity: parseInt(quantity),
                        cost_price: parseFloat(costPrice)
                    });
                }
            });
            
            if (items.length === 0) {
                alert('Please add at least one item to the purchase order.');
                e.preventDefault();
                return;
            }
            
            document.getElementById('purchase-items').value = JSON.stringify(items);
        });
        
        function showModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            }
        }
    </script>
</body>
</html>