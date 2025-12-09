<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle expense actions
if ($_POST) {
    if (isset($_POST['add_expense'])) {
        $category = $_POST['category'];
        $description = $_POST['description'];
        $amount = $_POST['amount'];
        $date = $_POST['date'];
        
        $stmt = $db->prepare("INSERT INTO expenses (category, description, amount, date, user_id) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$category, $description, $amount, $date, $_SESSION['user_id']])) {
            $success = "Expense added successfully!";
        } else {
            $error = "Failed to add expense.";
        }
    }
    
    if (isset($_POST['update_expense'])) {
        $id = $_POST['id'];
        $category = $_POST['category'];
        $description = $_POST['description'];
        $amount = $_POST['amount'];
        $date = $_POST['date'];
        
        $stmt = $db->prepare("UPDATE expenses SET category=?, description=?, amount=?, date=? WHERE id=?");
        if ($stmt->execute([$category, $description, $amount, $date, $id])) {
            $success = "Expense updated successfully!";
        } else {
            $error = "Failed to update expense.";
        }
    }
    
    if (isset($_POST['delete_expense'])) {
        $id = $_POST['id'];
        $stmt = $db->prepare("DELETE FROM expenses WHERE id=?");
        if ($stmt->execute([$id])) {
            $success = "Expense deleted successfully!";
        } else {
            $error = "Failed to delete expense.";
        }
    }
}

// Date filtering
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-t'); // Last day of current month

// Get expenses
$expenses = $db->prepare("
    SELECT e.*, u.username 
    FROM expenses e 
    LEFT JOIN users u ON e.user_id = u.id 
    WHERE e.date BETWEEN ? AND ?
    ORDER BY e.date DESC, e.created_at DESC
");
$expenses->execute([$date_from, $date_to]);
$expenses_data = $expenses->fetchAll();

// Get expense statistics
$expense_stats = $db->prepare("
    SELECT 
        COUNT(*) as total_expenses,
        SUM(amount) as total_amount,
        AVG(amount) as avg_amount,
        category,
        SUM(amount) as category_total
    FROM expenses 
    WHERE date BETWEEN ? AND ?
    GROUP BY category
    ORDER BY category_total DESC
");
$expense_stats->execute([$date_from, $date_to]);
$stats_data = $expense_stats->fetchAll();

$total_amount = array_sum(array_column($stats_data, 'category_total'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Expense Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Expense Management</h1>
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
                <li><a href="expenses.php" class="active">Expenses</a></li>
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
            
            <!-- Expense Stats -->
            <div class="dashboard-stats">
                <div class="stat-card">
                    <h3>Total Expenses</h3>
                    <div class="stat-value"><?php echo count($expenses_data); ?></div>
                    <div class="stat-info">This period</div>
                </div>
                <div class="stat-card">
                    <h3>Total Amount</h3>
                    <div class="stat-value">$<?php echo number_format($total_amount, 2); ?></div>
                    <div class="stat-info">This period</div>
                </div>
                <div class="stat-card">
                    <h3>Average Expense</h3>
                    <div class="stat-value">$<?php echo count($expenses_data) > 0 ? number_format($total_amount / count($expenses_data), 2) : '0.00'; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Top Category</h3>
                    <div class="stat-value"><?php echo $stats_data[0]['category'] ?? 'N/A'; ?></div>
                    <div class="stat-info">$<?php echo number_format($stats_data[0]['category_total'] ?? 0, 2); ?></div>
                </div>
            </div>
            
            <!-- Expense Filters -->
            <div class="report-filters">
                <h2>Expense Filters</h2>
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
                            <button type="submit" class="btn-primary">Filter Expenses</button>
                            <button type="button" class="btn-secondary" onclick="showModal('add-expense-modal')">Add Expense</button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Expense by Category -->
            <div class="report-section">
                <h3>Expenses by Category</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Amount</th>
                            <th>Percentage</th>
                            <th>Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats_data as $stat): ?>
                        <tr>
                            <td><?php echo $stat['category']; ?></td>
                            <td>$<?php echo number_format($stat['category_total'], 2); ?></td>
                            <td><?php echo $total_amount > 0 ? number_format(($stat['category_total'] / $total_amount) * 100, 1) : 0; ?>%</td>
                            <td><?php echo $stat['total_expenses']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Expenses List -->
            <div class="report-section">
                <h3>Expense Details</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Added By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expenses_data as $expense): ?>
                        <tr>
                            <td><?php echo $expense['date']; ?></td>
                            <td><?php echo $expense['category']; ?></td>
                            <td><?php echo $expense['description']; ?></td>
                            <td>$<?php echo number_format($expense['amount'], 2); ?></td>
                            <td><?php echo $expense['username']; ?></td>
                            <td>
                                <button class="btn-sm btn-edit" onclick="editExpense(<?php echo htmlspecialchars(json_encode($expense)); ?>)">Edit</button>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="id" value="<?php echo $expense['id']; ?>">
                                    <button type="submit" name="delete_expense" class="btn-sm btn-delete" onclick="return confirm('Are you sure?')">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Expense Modal -->
    <div id="add-expense-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-expense-modal')">&times;</span>
            <h2>Add New Expense</h2>
            <form method="post">
                <div class="form-group">
                    <label>Category *</label>
                    <select name="category" required>
                        <option value="">Select Category</option>
                        <option value="Rent">Rent</option>
                        <option value="Utilities">Utilities</option>
                        <option value="Salaries">Salaries</option>
                        <option value="Marketing">Marketing</option>
                        <option value="Supplies">Supplies</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Transportation">Transportation</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" rows="3" required placeholder="Describe the expense..."></textarea>
                </div>
                <div class="form-group">
                    <label>Amount *</label>
                    <input type="number" name="amount" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label>Date *</label>
                    <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <button type="submit" name="add_expense" class="btn-primary">Add Expense</button>
            </form>
        </div>
    </div>
    
    <!-- Edit Expense Modal -->
    <div id="edit-expense-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('edit-expense-modal')">&times;</span>
            <h2>Edit Expense</h2>
            <form method="post">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-group">
                    <label>Category *</label>
                    <select name="category" id="edit_category" required>
                        <option value="">Select Category</option>
                        <option value="Rent">Rent</option>
                        <option value="Utilities">Utilities</option>
                        <option value="Salaries">Salaries</option>
                        <option value="Marketing">Marketing</option>
                        <option value="Supplies">Supplies</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Transportation">Transportation</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" id="edit_description" rows="3" required></textarea>
                </div>
                <div class="form-group">
                    <label>Amount *</label>
                    <input type="number" name="amount" id="edit_amount" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label>Date *</label>
                    <input type="date" name="date" id="edit_date" required>
                </div>
                <button type="submit" name="update_expense" class="btn-primary">Update Expense</button>
            </form>
        </div>
    </div>
    
    <script>
        function editExpense(expense) {
            document.getElementById('edit_id').value = expense.id;
            document.getElementById('edit_category').value = expense.category;
            document.getElementById('edit_description').value = expense.description;
            document.getElementById('edit_amount').value = expense.amount;
            document.getElementById('edit_date').value = expense.date;
            showModal('edit-expense-modal');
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