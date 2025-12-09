<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle order status update
if ($_POST && isset($_POST['update_status'])) {
    $order_id = $_POST['order_id'];
    $status = $_POST['status'];
    
    $stmt = $db->prepare("UPDATE online_orders SET status = ? WHERE id = ?");
    if ($stmt->execute([$status, $order_id])) {
        $success = "Order status updated successfully!";
    } else {
        $error = "Failed to update order status.";
    }
}

// Handle store settings update
if ($_POST && isset($_POST['save_settings'])) {
    $store_name = $_POST['store_name'];
    $shipping_fee = $_POST['shipping_fee'];
    $free_shipping_threshold = $_POST['free_shipping_threshold'];
    $store_description = $_POST['store_description'];
    $contact_email = $_POST['contact_email'];
    $contact_phone = $_POST['contact_phone'];
    $is_active = $_POST['is_active'];
    $currency = $_POST['currency'] ?? 'KSh';
    $tax_rate = $_POST['tax_rate'] ?? 16.00;
    
    // Check if settings already exist
    $check_stmt = $db->query("SELECT id FROM ecommerce_settings WHERE id = 1");
    
    if ($check_stmt->rowCount() > 0) {
        // Update existing settings
        $stmt = $db->prepare("
            UPDATE ecommerce_settings SET 
            store_name = ?, shipping_fee = ?, free_shipping_threshold = ?, 
            store_description = ?, contact_email = ?, contact_phone = ?, 
            is_active = ?, currency = ?, tax_rate = ?
            WHERE id = 1
        ");
        $result = $stmt->execute([
            $store_name, $shipping_fee, $free_shipping_threshold, 
            $store_description, $contact_email, $contact_phone, 
            $is_active, $currency, $tax_rate
        ]);
    } else {
        // Insert new settings
        $stmt = $db->prepare("
            INSERT INTO ecommerce_settings 
            (id, store_name, shipping_fee, free_shipping_threshold, 
             store_description, contact_email, contact_phone, 
             is_active, currency, tax_rate) 
            VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $result = $stmt->execute([
            $store_name, $shipping_fee, $free_shipping_threshold, 
            $store_description, $contact_email, $contact_phone, 
            $is_active, $currency, $tax_rate
        ]);
    }
    
    if ($result) {
        $success = "Store settings updated successfully!";
        // Refresh settings
        $settings = $db->query("SELECT * FROM ecommerce_settings WHERE id = 1")->fetch();
    } else {
        $error = "Failed to update store settings.";
    }
}

// Get e-commerce settings
$settings = $db->query("SELECT * FROM ecommerce_settings WHERE id = 1")->fetch();

// Set default values if no settings exist
if (!$settings) {
    $settings = [
        'store_name' => 'My Online Store',
        'store_description' => 'Quality products at great prices',
        'shipping_fee' => 200.00,
        'free_shipping_threshold' => 20000.00,
        'contact_email' => '',
        'contact_phone' => '',
        'is_active' => 1,
        'currency' => 'KSh',
        'tax_rate' => 16.00
    ];
}

// Get online orders - UPDATED to match your table structure
$orders = $db->query("
    SELECT * FROM online_orders 
    ORDER BY created_at DESC
")->fetchAll();

// Get order statistics
$order_stats = $db->query("
    SELECT 
        COUNT(*) as total_orders,
        SUM(total) as total_revenue,
        AVG(total) as avg_order_value
    FROM online_orders 
    WHERE status != 'cancelled'
")->fetch();

// Get pending orders count
$pending = $db->query("SELECT COUNT(*) as count FROM online_orders WHERE status = 'pending'")->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - E-Commerce</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .settings-section {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .settings-section h2 {
            margin-bottom: 1.5rem;
            color: #2c3e50;
            border-bottom: 2px solid #3498db;
            padding-bottom: 0.5rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-confirmed {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-shipped {
            background: #cce5ff;
            color: #004085;
            border: 1px solid #b8daff;
        }
        
        .status-delivered {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.85rem;
        }
        
        .alert {
            padding: 1rem;
            margin-bottom: 1rem;
            border-radius: 5px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>E-Commerce Management</h1>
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
                <li><a href="purchases.php">Purchases</a></li>
                <li><a href="customers.php">Customers</a></li>
                <li><a href="suppliers.php">Suppliers</a></li>
                <li><a href="services.php">Services</a></li>
                <li><a href="expenses.php">Expenses</a></li>
                <li><a href="users.php">Users</a></li>
                <li><a href="ecommerce.php" class="active">E-Commerce</a></li>
            </ul>
        </nav>
        
        <main class="main-content">
            <?php if (isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Store Settings Section -->
            <div class="settings-section">
                <h2>Store Settings</h2>
                <form method="post">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Store Name</label>
                            <input type="text" name="store_name" value="<?php echo htmlspecialchars($settings['store_name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Shipping Fee (<?php echo htmlspecialchars($settings['currency']); ?>)</label>
                            <input type="number" name="shipping_fee" step="0.01" value="<?php echo $settings['shipping_fee']; ?>" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Free Shipping Threshold (<?php echo htmlspecialchars($settings['currency']); ?>)</label>
                            <input type="number" name="free_shipping_threshold" step="0.01" value="<?php echo $settings['free_shipping_threshold']; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Store Status</label>
                            <select name="is_active">
                                <option value="1" <?php echo $settings['is_active'] == 1 ? 'selected' : ''; ?>>Active</option>
                                <option value="0" <?php echo $settings['is_active'] == 0 ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Currency</label>
                            <input type="text" name="currency" value="<?php echo htmlspecialchars($settings['currency']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Tax Rate (%)</label>
                            <input type="number" name="tax_rate" step="0.01" value="<?php echo $settings['tax_rate']; ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Store Description</label>
                        <textarea name="store_description" rows="3"><?php echo htmlspecialchars($settings['store_description']); ?></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Contact Email</label>
                            <input type="email" name="contact_email" value="<?php echo htmlspecialchars($settings['contact_email']); ?>">
                        </div>
                        <div class="form-group">
                            <label>Contact Phone</label>
                            <input type="text" name="contact_phone" value="<?php echo htmlspecialchars($settings['contact_phone']); ?>">
                        </div>
                    </div>
                    <button type="submit" name="save_settings" class="btn-primary">Save Settings</button>
                    <a href="../store.php" target="_blank" class="btn" style="margin-left: 10px;">
                        View Store
                    </a>
                </form>
            </div>
            
            <!-- E-commerce Stats -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Orders</h3>
                    <div class="stat-value"><?php echo $order_stats['total_orders'] ?? 0; ?></div>
                    <div class="stat-info">All time</div>
                </div>
                <div class="stat-card">
                    <h3>Total Revenue</h3>
                    <div class="stat-value"><?php echo htmlspecialchars($settings['currency']); ?> <?php echo number_format($order_stats['total_revenue'] ?? 0, 2); ?></div>
                    <div class="stat-info">Online sales</div>
                </div>
                <div class="stat-card">
                    <h3>Avg Order Value</h3>
                    <div class="stat-value"><?php echo htmlspecialchars($settings['currency']); ?> <?php echo number_format($order_stats['avg_order_value'] ?? 0, 2); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Pending Orders</h3>
                    <div class="stat-value"><?php echo $pending['count'] ?? 0; ?></div>
                    <div class="stat-info">Need processing</div>
                </div>
            </div>
            
            <!-- Orders Table -->
            <div class="table-container">
                <h2 style="margin-bottom: 1rem;">Online Orders</h2>
                <?php if (empty($orders)): ?>
                    <div style="text-align: center; padding: 2rem;">
                        <p>No orders found</p>
                    </div>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Email/Phone</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Payment Method</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($order['customer_name']); ?></strong><br>
                                    <small><?php echo substr(htmlspecialchars($order['shipping_address'] ?? ''), 0, 50); ?>...</small>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($order['customer_email']); ?><br>
                                    <small><?php echo htmlspecialchars($order['customer_phone']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($settings['currency']); ?> <?php echo number_format($order['total'], 2); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $order['status']; ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                    $payment_methods = [
                                        'cash_on_delivery' => 'Cash on Delivery',
                                        'mobile_money' => 'Mobile Money',
                                        'card' => 'Card'
                                    ];
                                    echo $payment_methods[$order['payment_method']] ?? ucfirst($order['payment_method']);
                                    ?>
                                </td>
                                <td><?php echo date('M j, Y g:i A', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <button class="btn-sm btn-primary" onclick="viewOrder(<?php echo $order['id']; ?>)">View</button>
                                    <button class="btn-sm btn-secondary" onclick="updateStatus(<?php echo $order['id']; ?>, '<?php echo $order['status']; ?>')">Update Status</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <!-- View Order Modal -->
    <div id="view-order-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('view-order-modal')">&times;</span>
            <h2>Order Details</h2>
            <div id="order-details">
                <!-- Order details will be loaded here -->
            </div>
        </div>
    </div>
    
    <!-- Update Status Modal -->
    <div id="update-status-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('update-status-modal')">&times;</span>
            <h2>Update Order Status</h2>
            <form method="post">
                <input type="hidden" name="order_id" id="status_order_id">
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="status_select" required>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <button type="submit" name="update_status" class="btn-primary">Update Status</button>
            </form>
        </div>
    </div>
    
    <script>
        function viewOrder(orderId) {
            // Fetch order details via AJAX
            fetch('get_order_details.php?order_id=' + orderId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('order-details').innerHTML = data;
                    document.getElementById('view-order-modal').style.display = 'block';
                })
                .catch(error => {
                    document.getElementById('order-details').innerHTML = `
                        <div class="alert alert-error">
                            Error loading order details. Please try again.
                        </div>
                    `;
                    document.getElementById('view-order-modal').style.display = 'block';
                });
        }
        
        function updateStatus(orderId, currentStatus) {
            document.getElementById('status_order_id').value = orderId;
            document.getElementById('status_select').value = currentStatus;
            document.getElementById('update-status-modal').style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Close modal when clicking outside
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