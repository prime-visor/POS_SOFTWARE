<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once "config/database.php";
$database = new Database();
$db = $database->getConnection();

// Get dashboard stats
$sales_today = $db->query("SELECT COUNT(*) as count, SUM(total) as total FROM sales WHERE DATE(created_at) = CURDATE()")->fetch();
$low_stock = $db->query("SELECT COUNT(*) as count FROM products WHERE quantity <= reorder_level")->fetch();
$pending_orders = $db->query("SELECT COUNT(*) as count FROM online_orders WHERE status = 'pending'")->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>POS System Dashboard</h1>
            <div class="user-info">
                Welcome, <?php echo $_SESSION['username']; ?> (<?php echo $_SESSION['role']; ?>)
                <a href="logout.php" class="btn-logout">Logout</a>
            </div>
        </header>
        
        <nav class="sidebar">
            <ul>
                <li><a href="dashboard.php" class="active">Dashboard</a></li>
                <li><a href="modules/pos.php">POS</a></li>
                <li><a href="modules/inventory.php">Inventory</a></li>
                <li><a href="modules/reports.php">Reports</a></li>
                <li><a href="modules/purchases.php">Purchases</a></li>
                <li><a href="modules/customers.php">Customers</a></li>
                <li><a href="modules/suppliers.php">Suppliers</a></li>
                <li><a href="modules/services.php">Services</a></li>
                <li><a href="modules/expenses.php">Expenses</a></li>
                <li><a href="modules/users.php">Users</a></li>
                <li><a href="modules/ecommerce.php">E-Commerce</a></li>
            </ul>
        </nav>
        
        <main class="main-content">
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Today's Sales</h3>
                    <div class="stat-value"><?php echo $sales_today['count'] ?? 0; ?></div>
                    <div class="stat-amount">$<?php echo number_format($sales_today['total'] ?? 0, 2); ?></div>
                </div>
                <div class="stat-card">
                    <h3>Low Stock Items</h3>
                    <div class="stat-value"><?php echo $low_stock['count'] ?? 0; ?></div>
                    <div class="stat-info">Need attention</div>
                </div>
                <div class="stat-card">
                    <h3>Pending Orders</h3>
                    <div class="stat-value"><?php echo $pending_orders['count'] ?? 0; ?></div>
                    <div class="stat-info">Online orders</div>
                </div>
                <div class="stat-card">
                    <h3>Total Products</h3>
                    <div class="stat-value">
                        <?php 
                        $product_count = $db->query("SELECT COUNT(*) as count FROM products")->fetch();
                        echo $product_count['count'] ?? 0;
                        ?>
                    </div>
                </div>
            </div>
            
            <div class="recent-activities">
                <h2>Recent Sales</h2>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $db->query("SELECT s.id, c.name as customer, s.total, s.created_at 
                                           FROM sales s 
                                           LEFT JOIN customers c ON s.customer_id = c.id 
                                           ORDER BY s.created_at DESC LIMIT 10");
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            echo "<tr>
                                <td>#{$row['id']}</td>
                                <td>{$row['customer']}</td>
                                <td>$" . number_format($row['total'], 2) . "</td>
                                <td>" . date('M j, Y g:i A', strtotime($row['created_at'])) . "</td>
                            </tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <script src="js/script.js"></script>
</body>
</html>