<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Date range filtering
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Sales Report
$sales_stmt = $db->prepare("
    SELECT DATE(created_at) as date, COUNT(*) as transactions, SUM(total) as revenue, SUM(tax) as tax, SUM(discount) as discount
    FROM sales 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date DESC
");
$sales_stmt->execute([$date_from, $date_to]);
$sales_data = $sales_stmt->fetchAll();

// Top Products
$products_stmt = $db->prepare("
    SELECT p.name, SUM(si.quantity) as quantity_sold, SUM(si.quantity * si.price) as revenue
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(s.created_at) BETWEEN ? AND ?
    GROUP BY p.id, p.name
    ORDER BY quantity_sold DESC
    LIMIT 10
");
$products_stmt->execute([$date_from, $date_to]);
$top_products = $products_stmt->fetchAll();

// Profit Calculation
$profit_stmt = $db->prepare("
    SELECT 
        SUM(si.quantity * si.price) as revenue,
        SUM(si.quantity * p.cost_price) as cost,
        SUM(si.quantity * si.price) - SUM(si.quantity * p.cost_price) as gross_profit
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(s.created_at) BETWEEN ? AND ?
");
$profit_stmt->execute([$date_from, $date_to]);
$profit_data = $profit_stmt->fetch();

// Expenses
$expenses_stmt = $db->prepare("
    SELECT SUM(amount) as total_expenses
    FROM expenses
    WHERE date BETWEEN ? AND ?
");
$expenses_stmt->execute([$date_from, $date_to]);
$expenses_data = $expenses_stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Reports & Analytics</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Reports & Analytics</h1>
            <div class="user-info">
                <a href="../dashboard.php" class="btn-back">Dashboard</a>
            </div>
        </header>
        
        <nav class="sidebar">
            <ul>
                <li><a href="../dashboard.php">Dashboard</a></li>
                <li><a href="pos.php">POS</a></li>
                <li><a href="inventory.php">Inventory</a></li>
                <li><a href="reports.php" class="active">Reports</a></li>
                <li><a href="purchases.php">Purchases</a></li>
                <li><a href="customers.php">Customers</a></li>
                <li><a href="suppliers.php">Suppliers</a></li>
                <li><a href="services.php">Services</a></li>
                <li><a href="expenses.php">Expenses</a></li>
                <li><a href="users.php">Users</a></li>
                <li><a href="ecommerce.php">E-Commerce</a></li>
            </ul>
        </nav>
        
        <main class="main-content">
            <div class="report-filters">
                <h2>Report Filters</h2>
                <form method="get" class="filter-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label>From Date</label>
                            <input type="date" name="date_from" value="<?php echo $date_from; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>To Date</label>
                            <input type="date" name="date_to" value="<?php echo $date_to; ?>" required>
                        </div>
                        <div class="form-group">
                            <button type="submit" class="btn-primary">Generate Report</button>
                            <button type="button" class="btn-secondary" onclick="printReport()">Print Report</button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Summary Cards -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Revenue</h3>
                    <div class="stat-value">$<?php echo number_format(array_sum(array_column($sales_data, 'revenue')), 2); ?></div>
                    <div class="stat-info"><?php echo count($sales_data); ?> days</div>
                </div>
                <div class="stat-card">
                    <h3>Gross Profit</h3>
                    <div class="stat-value">$<?php echo number_format($profit_data['gross_profit'] ?? 0, 2); ?></div>
                    <div class="stat-info">
                        Margin: <?php echo $profit_data['revenue'] > 0 ? number_format(($profit_data['gross_profit'] / $profit_data['revenue']) * 100, 1) : 0; ?>%
                    </div>
                </div>
                <div class="stat-card">
                    <h3>Total Expenses</h3>
                    <div class="stat-value">$<?php echo number_format($expenses_data['total_expenses'] ?? 0, 2); ?></div>
                    <div class="stat-info">Operating costs</div>
                </div>
                <div class="stat-card">
                    <h3>Net Profit</h3>
                    <div class="stat-value">
                        $<?php echo number_format(($profit_data['gross_profit'] ?? 0) - ($expenses_data['total_expenses'] ?? 0), 2); ?>
                    </div>
                </div>
            </div>
            
            <!-- Charts -->
            <div class="charts-container">
                <div class="chart-card">
                    <h3>Daily Sales Revenue</h3>
                    <canvas id="salesChart"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Top Selling Products</h3>
                    <canvas id="productsChart"></canvas>
                </div>
            </div>
            
            <!-- Detailed Reports -->
            <div class="report-section">
                <h3>Daily Sales Breakdown</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Transactions</th>
                            <th>Revenue</th>
                            <th>Tax</th>
                            <th>Discount</th>
                            <th>Net Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sales_data as $day): ?>
                        <tr>
                            <td><?php echo $day['date']; ?></td>
                            <td><?php echo $day['transactions']; ?></td>
                            <td>$<?php echo number_format($day['revenue'], 2); ?></td>
                            <td>$<?php echo number_format($day['tax'], 2); ?></td>
                            <td>$<?php echo number_format($day['discount'], 2); ?></td>
                            <td>$<?php echo number_format($day['revenue'] - $day['discount'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="report-section">
                <h3>Top Products</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Quantity Sold</th>
                            <th>Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_products as $product): ?>
                        <tr>
                            <td><?php echo $product['name']; ?></td>
                            <td><?php echo $product['quantity_sold']; ?></td>
                            <td>$<?php echo number_format($product['revenue'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <script>
        // Sales Chart
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: [<?php echo '"' . implode('","', array_column($sales_data, 'date')) . '"'; ?>],
                datasets: [{
                    label: 'Daily Revenue',
                    data: [<?php echo implode(',', array_column($sales_data, 'revenue')); ?>],
                    borderColor: '#3498db',
                    backgroundColor: 'rgba(52, 152, 219, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                }
            }
        });
        
        // Products Chart
        const productsCtx = document.getElementById('productsChart').getContext('2d');
        const productsChart = new Chart(productsCtx, {
            type: 'bar',
            data: {
                labels: [<?php echo '"' . implode('","', array_column($top_products, 'name')) . '"'; ?>],
                datasets: [{
                    label: 'Quantity Sold',
                    data: [<?php echo implode(',', array_column($top_products, 'quantity_sold')); ?>],
                    backgroundColor: 'rgba(46, 204, 113, 0.8)',
                    borderColor: 'rgba(46, 204, 113, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                }
            }
        });
        
        function printReport() {
            window.print();
        }
    </script>
</body>
</html>