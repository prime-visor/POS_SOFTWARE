<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle supplier actions
if ($_POST) {
    if (isset($_POST['add_supplier'])) {
        $name = $_POST['name'];
        $contact_person = $_POST['contact_person'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        
        $stmt = $db->prepare("INSERT INTO suppliers (name, contact_person, email, phone, address) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$name, $contact_person, $email, $phone, $address])) {
            $success = "Supplier added successfully!";
        } else {
            $error = "Failed to add supplier.";
        }
    }
    
    if (isset($_POST['update_supplier'])) {
        $id = $_POST['id'];
        $name = $_POST['name'];
        $contact_person = $_POST['contact_person'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        
        $stmt = $db->prepare("UPDATE suppliers SET name=?, contact_person=?, email=?, phone=?, address=? WHERE id=?");
        if ($stmt->execute([$name, $contact_person, $email, $phone, $address, $id])) {
            $success = "Supplier updated successfully!";
        } else {
            $error = "Failed to update supplier.";
        }
    }
}

// Get suppliers
$suppliers = $db->query("SELECT * FROM suppliers ORDER BY created_at DESC")->fetchAll();

// Get supplier statistics
$supplier_stats = $db->query("
    SELECT 
        COUNT(*) as total_suppliers,
        SUM(balance) as total_balance
    FROM suppliers
")->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Supplier Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Supplier Management</h1>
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
                <li><a href="suppliers.php" class="active">Suppliers</a></li>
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
            
            <!-- Supplier Stats -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Suppliers</h3>
                    <div class="stat-value"><?php echo $supplier_stats['total_suppliers']; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Total Balance</h3>
                    <div class="stat-value">$<?php echo number_format($supplier_stats['total_balance'], 2); ?></div>
                    <div class="stat-info">Amount owed</div>
                </div>
            </div>
            
            <div class="inventory-actions">
                <button class="btn-primary" onclick="showModal('add-supplier-modal')">Add New Supplier</button>
                <a href="purchases.php" class="btn-secondary">View Purchases</a>
            </div>
            
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Contact Person</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Balance</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td><?php echo $supplier['id']; ?></td>
                            <td><?php echo $supplier['name']; ?></td>
                            <td><?php echo $supplier['contact_person']; ?></td>
                            <td><?php echo $supplier['email']; ?></td>
                            <td><?php echo $supplier['phone']; ?></td>
                            <td class="<?php echo $supplier['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                $<?php echo number_format($supplier['balance'], 2); ?>
                            </td>
                            <td>
                                <button class="btn-sm btn-edit" onclick="editSupplier(<?php echo htmlspecialchars(json_encode($supplier)); ?>)">Edit</button>
                                <button class="btn-sm btn-primary" onclick="viewSupplier(<?php echo $supplier['id']; ?>)">View</button>
                                <a href="purchases.php?supplier_id=<?php echo $supplier['id']; ?>" class="btn-sm btn-secondary">Purchases</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Supplier Modal -->
    <div id="add-supplier-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-supplier-modal')">&times;</span>
            <h2>Add New Supplier</h2>
            <form method="post">
                <div class="form-group">
                    <label>Company Name *</label>
                    <input type="text" name="name" required>
                </div>
                <div class="form-group">
                    <label>Contact Person</label>
                    <input type="text" name="contact_person">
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
                <button type="submit" name="add_supplier" class="btn-primary">Add Supplier</button>
            </form>
        </div>
    </div>
    
    <!-- Edit Supplier Modal -->
    <div id="edit-supplier-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('edit-supplier-modal')">&times;</span>
            <h2>Edit Supplier</h2>
            <form method="post">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-group">
                    <label>Company Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Contact Person</label>
                    <input type="text" name="contact_person" id="edit_contact_person">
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
                <button type="submit" name="update_supplier" class="btn-primary">Update Supplier</button>
            </form>
        </div>
    </div>
    
    <script>
        function editSupplier(supplier) {
            document.getElementById('edit_id').value = supplier.id;
            document.getElementById('edit_name').value = supplier.name;
            document.getElementById('edit_contact_person').value = supplier.contact_person || '';
            document.getElementById('edit_email').value = supplier.email || '';
            document.getElementById('edit_phone').value = supplier.phone || '';
            document.getElementById('edit_address').value = supplier.address || '';
            showModal('edit-supplier-modal');
        }
        
        function viewSupplier(supplierId) {
            alert('View supplier details for ID: ' + supplierId + '\n\nIn a complete implementation, this would show:\n- Purchase history\n- Payment history\n- Contact information\n- Performance metrics');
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