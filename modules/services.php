<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle service actions
if ($_POST) {
    if (isset($_POST['add_service'])) {
        $customer_id = $_POST['customer_id'];
        $description = $_POST['description'];
        $technician = $_POST['technician'];
        $cost = $_POST['cost'];
        
        $stmt = $db->prepare("INSERT INTO services (customer_id, description, technician, cost) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$customer_id, $description, $technician, $cost])) {
            $success = "Service job created successfully!";
        } else {
            $error = "Failed to create service job.";
        }
    }
    
    if (isset($_POST['update_status'])) {
        $id = $_POST['id'];
        $status = $_POST['status'];
        
        $stmt = $db->prepare("UPDATE services SET status = ? WHERE id = ?");
        if ($stmt->execute([$status, $id])) {
            $success = "Service status updated successfully!";
        } else {
            $error = "Failed to update service status.";
        }
    }
    
    if (isset($_POST['add_spare_part'])) {
        $service_id = $_POST['service_id'];
        $product_id = $_POST['product_id'];
        $quantity = $_POST['quantity'];
        
        // Get product price
        $product = $db->prepare("SELECT price FROM products WHERE id = ?");
        $product->execute([$product_id]);
        $product_data = $product->fetch();
        
        $stmt = $db->prepare("INSERT INTO service_items (service_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$service_id, $product_id, $quantity, $product_data['price']])) {
            // Update service cost
            $db->prepare("UPDATE services SET cost = cost + ? WHERE id = ?")
               ->execute([$product_data['price'] * $quantity, $service_id]);
            
            // Update stock
            $db->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?")
               ->execute([$quantity, $product_id]);
               
            $success = "Spare part added successfully!";
        } else {
            $error = "Failed to add spare part.";
        }
    }
}

// Get customers for dropdown
$customers = $db->query("SELECT * FROM customers ORDER BY name")->fetchAll();

// Get products for dropdown
$products = $db->query("SELECT * FROM products WHERE status='active' AND quantity > 0 ORDER BY name")->fetchAll();

// Get services
$services = $db->query("
    SELECT s.*, c.name as customer_name 
    FROM services s 
    LEFT JOIN customers c ON s.customer_id = c.id 
    ORDER BY s.created_at DESC
")->fetchAll();

// Get service statistics
$service_stats = $db->query("
    SELECT 
        COUNT(*) as total_services,
        SUM(cost) as total_revenue,
        AVG(cost) as avg_revenue
    FROM services 
    WHERE status = 'completed'
")->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Service Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Service Management</h1>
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
                <li><a href="services.php" class="active">Services</a></li>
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
            
            <!-- Service Stats -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Services</h3>
                    <div class="stat-value"><?php echo $service_stats['total_services']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Revenue</h3>
                    <div class="stat-value">$<?php echo number_format($service_stats['total_revenue'], 2); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Average Revenue</h3>
                    <div class="stat-value">$<?php echo number_format($service_stats['avg_revenue'], 2); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Pending Jobs</h3>
                    <div class="stat-value">
                        <?php 
                        $pending = $db->query("SELECT COUNT(*) as count FROM services WHERE status IN ('pending', 'in_progress')")->fetch();
                        echo $pending['count'];
                        ?>
                    </div>
                </div>
            </div>
            
            <div class="inventory-actions">
                <button class="btn-primary" onclick="showModal('add-service-modal')">Create Service Job</button>
            </div>
            
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Description</th>
                            <th>Technician</th>
                            <th>Cost</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $service): ?>
                        <tr>
                            <td><?php echo $service['id']; ?></td>
                            <td><?php echo $service['customer_name']; ?></td>
                            <td><?php echo substr($service['description'], 0, 50) . '...'; ?></td>
                            <td><?php echo $service['technician']; ?></td>
                            <td>$<?php echo number_format($service['cost'], 2); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $service['status']; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $service['status'])); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($service['created_at'])); ?></td>
                            <td>
                                <button class="btn-sm btn-primary" onclick="viewService(<?php echo $service['id']; ?>)">View</button>
                                <button class="btn-sm btn-edit" onclick="updateServiceStatus(<?php echo $service['id']; ?>, '<?php echo $service['status']; ?>')">Update</button>
                                <button class="btn-sm btn-secondary" onclick="addSparePart(<?php echo $service['id']; ?>)">Add Part</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Service Modal -->
    <div id="add-service-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-service-modal')">&times;</span>
            <h2>Create Service Job</h2>
            <form method="post">
                <div class="form-group">
                    <label>Customer *</label>
                    <select name="customer_id" required>
                        <option value="">Select Customer</option>
                        <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo $customer['id']; ?>"><?php echo $customer['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Service Description *</label>
                    <textarea name="description" rows="4" required placeholder="Describe the service or repair needed..."></textarea>
                </div>
                <div class="form-group">
                    <label>Technician</label>
                    <input type="text" name="technician" placeholder="Assign a technician">
                </div>
                <div class="form-group">
                    <label>Service Cost</label>
                    <input type="number" name="cost" step="0.01" min="0" value="0">
                </div>
                <button type="submit" name="add_service" class="btn-primary">Create Service Job</button>
            </form>
        </div>
    </div>
    
    <!-- Update Status Modal -->
    <div id="update-status-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('update-status-modal')">&times;</span>
            <h2>Update Service Status</h2>
            <form method="post">
                <input type="hidden" name="id" id="status_service_id">
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" required>
                        <option value="pending">Pending</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <button type="submit" name="update_status" class="btn-primary">Update Status</button>
            </form>
        </div>
    </div>
    
    <!-- Add Spare Part Modal -->
    <div id="add-part-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-part-modal')">&times;</span>
            <h2>Add Spare Part</h2>
            <form method="post">
                <input type="hidden" name="service_id" id="part_service_id">
                <div class="form-group">
                    <label>Product *</label>
                    <select name="product_id" required>
                        <option value="">Select Product</option>
                        <?php foreach ($products as $product): ?>
                        <option value="<?php echo $product['id']; ?>">
                            <?php echo $product['name']; ?> (Stock: <?php echo $product['quantity']; ?>) - $<?php echo $product['price']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Quantity *</label>
                    <input type="number" name="quantity" min="1" value="1" required>
                </div>
                <button type="submit" name="add_spare_part" class="btn-primary">Add Part</button>
            </form>
        </div>
    </div>
    
    <script>
        function updateServiceStatus(serviceId, currentStatus) {
            document.getElementById('status_service_id').value = serviceId;
            document.getElementById('update-status-modal').querySelector('select').value = currentStatus;
            showModal('update-status-modal');
        }
        
        function addSparePart(serviceId) {
            document.getElementById('part_service_id').value = serviceId;
            showModal('add-part-modal');
        }
        
        function viewService(serviceId) {
            alert('View service details for ID: ' + serviceId + '\n\nIn a complete implementation, this would show:\n- Service description and notes\n- Customer information\n- Technician assignments\n- Spare parts used\n- Service history\n- Cost breakdown');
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