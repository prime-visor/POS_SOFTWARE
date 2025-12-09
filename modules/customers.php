<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle customer actions
if ($_POST) {
    if (isset($_POST['add_customer'])) {
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        
        $stmt = $db->prepare("INSERT INTO customers (name, email, phone, address) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$name, $email, $phone, $address])) {
            $success = "Customer added successfully!";
        } else {
            $error = "Failed to add customer.";
        }
    }
    
    if (isset($_POST['update_customer'])) {
        $id = $_POST['id'];
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        
        $stmt = $db->prepare("UPDATE customers SET name=?, email=?, phone=?, address=? WHERE id=?");
        if ($stmt->execute([$name, $email, $phone, $address, $id])) {
            $success = "Customer updated successfully!";
        } else {
            $error = "Failed to update customer.";
        }
    }
    
    if (isset($_POST['add_loyalty_points'])) {
        $id = $_POST['id'];
        $points = $_POST['points'];
        
        $stmt = $db->prepare("UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id=?");
        if ($stmt->execute([$points, $id])) {
            $success = "Loyalty points added successfully!";
        } else {
            $error = "Failed to add loyalty points.";
        }
    }
}

// Get customers
$customers = $db->query("SELECT * FROM customers ORDER BY created_at DESC")->fetchAll();

// Get customer statistics
$customer_stats = $db->query("
    SELECT 
        COUNT(*) as total_customers,
        SUM(loyalty_points) as total_points,
        AVG(loyalty_points) as avg_points
    FROM customers
")->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Customer Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Customer Management</h1>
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
                <li><a href="customers.php" class="active">Customers</a></li>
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
            
            <!-- Customer Stats -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Customers</h3>
                    <div class="stat-value"><?php echo $customer_stats['total_customers']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Loyalty Points</h3>
                    <div class="stat-value"><?php echo number_format($customer_stats['total_points']); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Average Points</h3>
                    <div class="stat-value"><?php echo number_format($customer_stats['avg_points'], 1); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Top Customer</h3>
                    <div class="stat-value">
                        <?php 
                        $top_customer = $db->query("SELECT name, loyalty_points FROM customers ORDER BY loyalty_points DESC LIMIT 1")->fetch();
                        echo $top_customer['name'] ?? 'N/A';
                        ?>
                    </div>
                    <div class="stat-info"><?php echo $top_customer['loyalty_points'] ?? 0; ?> points</div>
                </div>
            </div>
            
            <div class="inventory-actions">
                <button class="btn-primary" onclick="showModal('add-customer-modal')">Add New Customer</button>
            </div>
            
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Loyalty Points</th>
                            <th>Join Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $customer): ?>
                        <tr>
                            <td><?php echo $customer['id']; ?></td>
                            <td><?php echo $customer['name']; ?></td>
                            <td><?php echo $customer['email']; ?></td>
                            <td><?php echo $customer['phone']; ?></td>
                            <td>
                                <span class="loyalty-points"><?php echo $customer['loyalty_points']; ?></span>
                                <button class="btn-sm btn-primary" onclick="addPoints(<?php echo $customer['id']; ?>)">Add Points</button>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($customer['created_at'])); ?></td>
                            <td>
                                <button class="btn-sm btn-edit" onclick="editCustomer(<?php echo htmlspecialchars(json_encode($customer)); ?>)">Edit</button>
                                <button class="btn-sm btn-primary" onclick="viewCustomer(<?php echo $customer['id']; ?>)">View</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Customer Modal -->
    <div id="add-customer-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-customer-modal')">&times;</span>
            <h2>Add New Customer</h2>
            <form method="post">
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="name" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email">
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone">
                </div>
                <div class="form-group">
                    <label>Address</label>
                    <textarea name="address" rows="3"></textarea>
                </div>
                <button type="submit" name="add_customer" class="btn-primary">Add Customer</button>
            </form>
        </div>
    </div>
    
    <!-- Edit Customer Modal -->
    <div id="edit-customer-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('edit-customer-modal')">&times;</span>
            <h2>Edit Customer</h2>
            <form method="post">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" id="edit_email">
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" id="edit_phone">
                </div>
                <div class="form-group">
                    <label>Address</label>
                    <textarea name="address" id="edit_address" rows="3"></textarea>
                </div>
                <button type="submit" name="update_customer" class="btn-primary">Update Customer</button>
            </form>
        </div>
    </div>
    
    <!-- Add Points Modal -->
    <div id="add-points-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-points-modal')">&times;</span>
            <h2>Add Loyalty Points</h2>
            <form method="post">
                <input type="hidden" name="id" id="points_id">
                <div class="form-group">
                    <label>Points to Add</label>
                    <input type="number" name="points" min="1" max="1000" value="10" required>
                </div>
                <button type="submit" name="add_loyalty_points" class="btn-primary">Add Points</button>
            </form>
        </div>
    </div>
    
    <script>
        function editCustomer(customer) {
            document.getElementById('edit_id').value = customer.id;
            document.getElementById('edit_name').value = customer.name;
            document.getElementById('edit_email').value = customer.email || '';
            document.getElementById('edit_phone').value = customer.phone || '';
            document.getElementById('edit_address').value = customer.address || '';
            showModal('edit-customer-modal');
        }
        
        function addPoints(customerId) {
            document.getElementById('points_id').value = customerId;
            showModal('add-points-modal');
        }
        
        function viewCustomer(customerId) {
            alert('View customer details for ID: ' + customerId + '\n\nIn a complete implementation, this would show:\n- Customer purchase history\n- Loyalty point history\n- Contact information\n- Sales statistics');
        }
        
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