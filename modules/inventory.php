<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/database.php";
$database = new Database();
$db = $database->getConnection();

// Handle product actions
if ($_POST) {
    if (isset($_POST['add_product'])) {
        $name = $_POST['name'];
        $description = $_POST['description'];
        $barcode = $_POST['barcode'];
        $category_id = $_POST['category_id'];
        $cost_price = $_POST['cost_price'];
        $price = $_POST['price'];
        $wholesale_price = $_POST['wholesale_price'];
        $quantity = $_POST['quantity'];
        $reorder_level = $_POST['reorder_level'];
        
        // Handle image upload
        $image_url = '';
        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === 0) {
            $upload_dir = '../assets/products/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION);
            $file_name = 'product_' . time() . '_' . uniqid() . '.' . $file_extension;
            $file_path = $upload_dir . $file_name;
            
            // Check if file is an image
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            if (in_array(strtolower($file_extension), $allowed_types)) {
                if (move_uploaded_file($_FILES['product_image']['tmp_name'], $file_path)) {
                    $image_url = 'assets/products/' . $file_name;
                }
            }
        }
        
        // Check if barcode already exists
        $check_stmt = $db->prepare("SELECT id FROM products WHERE barcode = ?");
        $check_stmt->execute([$barcode]);
        
        if ($check_stmt->rowCount() > 0) {
            $error = "Barcode already exists. Please use a different barcode.";
        } else {
            $stmt = $db->prepare("INSERT INTO products (name, description, barcode, category_id, cost_price, price, wholesale_price, quantity, reorder_level, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt->execute([$name, $description, $barcode, $category_id, $cost_price, $price, $wholesale_price, $quantity, $reorder_level, $image_url])) {
                $success = "Product added successfully!";
            } else {
                $error = "Failed to add product.";
            }
        }
    }
    
   if (isset($_POST['update_product'])) {
    $id = $_POST['id'];
    $name = $_POST['name'];
    $description = $_POST['description'];
    $barcode = $_POST['barcode'];
    $category_id = $_POST['category_id'];
    $cost_price = $_POST['cost_price'];
    $price = $_POST['price'];
    $wholesale_price = $_POST['wholesale_price'];
    $quantity = $_POST['quantity'];
    $reorder_level = $_POST['reorder_level'];
    
    // Handle image upload
    $image_url = $_POST['current_image'];
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === 0) {
        $upload_dir = '../assets/products/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION);
        $file_name = 'product_' . time() . '_' . uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        // Check if file is an image
        $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (in_array(strtolower($file_extension), $allowed_types)) {
            if (move_uploaded_file($_FILES['product_image']['tmp_name'], $file_path)) {
                // Delete old image if exists
                if (!empty($_POST['current_image']) && file_exists('../' . $_POST['current_image'])) {
                    unlink('../' . $_POST['current_image']);
                }
                $image_url = 'assets/products/' . $file_name;
            }
        }
    }
    
    // Check if barcode already exists (excluding current product)
    if (!empty($barcode)) {
        $check_stmt = $db->prepare("SELECT id FROM products WHERE barcode = ? AND id != ? AND status = 'active'");
        $check_stmt->execute([$barcode, $id]);
        
        if ($check_stmt->rowCount() > 0) {
            $error = "Barcode '$barcode' already exists. Please use a different barcode.";
        } else {
            // Proceed with update
            $stmt = $db->prepare("UPDATE products SET name=?, description=?, barcode=?, category_id=?, cost_price=?, price=?, wholesale_price=?, quantity=?, reorder_level=?, image_url=? WHERE id=?");
            if ($stmt->execute([$name, $description, $barcode, $category_id, $cost_price, $price, $wholesale_price, $quantity, $reorder_level, $image_url, $id])) {
                $success = "Product updated successfully!";
            } else {
                $error = "Failed to update product. " . implode(", ", $stmt->errorInfo());
            }
        }
    } else {
        $error = "Barcode is required.";
    }
}
    
    if (isset($_POST['delete_product'])) {
    $id = $_POST['id'];
    
    // Verify product exists and get details
    $product_stmt = $db->prepare("SELECT image_url FROM products WHERE id = ? AND status = 'active'");
    $product_stmt->execute([$id]);
    
    if ($product_stmt->rowCount() > 0) {
        $product = $product_stmt->fetch();
        
        $stmt = $db->prepare("UPDATE products SET status='inactive' WHERE id=?");
        if ($stmt->execute([$id])) {
            // Delete product image file (optional - you might want to keep it)
            // if (!empty($product['image_url']) && file_exists('../' . $product['image_url'])) {
            //     unlink('../' . $product['image_url']);
            // }
            $success = "Product deleted successfully!";
            
            // Refresh the page to show updated list
            echo "<script>setTimeout(function(){ window.location.href = 'inventory.php'; }, 1000);</script>";
        } else {
            $error = "Failed to delete product. " . implode(", ", $stmt->errorInfo());
        }
    } else {
        $error = "Product not found or already deleted.";
    }
}
}

// Get categories for dropdown
$categories = $db->query("SELECT * FROM categories WHERE status='active'")->fetchAll();

// Get products
$products = $db->query("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.status='active'")->fetchAll();

// Get low stock items
$low_stock = $db->query("SELECT * FROM products WHERE quantity <= reorder_level AND status='active'")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - Inventory Management</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .image-preview {
            width: 100px;
            height: 100px;
            border: 2px dashed #ddd;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 10px;
            overflow: hidden;
        }

        .image-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }

        .product-image-small {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 5px;
        }

        .upload-area {
            border: 2px dashed #3498db;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .upload-area:hover {
            border-color: #2980b9;
            background: #e3f2fd;
        }

        .upload-area.dragover {
            border-color: #27ae60;
            background: #d4edda;
        }

        .barcode-generator {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .barcode-preview {
            text-align: center;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            font-family: monospace;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>Inventory Management</h1>
            <div class="user-info">
                <a href="../dashboard.php" class="btn-back">Dashboard</a>
            </div>
        </header>
        
        <nav class="sidebar">
            <ul>
                <li><a href="../dashboard.php">Dashboard</a></li>
                <li><a href="pos.php">POS</a></li>
                <li><a href="inventory.php" class="active">Inventory</a></li>
                <li><a href="reports.php">Reports</a></li>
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
            <?php if (isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="inventory-actions">
                <button class="btn-primary" onclick="showModal('add-product-modal')">Add New Product</button>
                <button class="btn-secondary" onclick="exportToExcel('products-table', 'products')">Export to Excel</button>
            </div>
            
            <!-- Low Stock Alert -->
            <?php if (count($low_stock) > 0): ?>
            <div class="alert alert-warning">
                <h3>Low Stock Alert</h3>
                <p>The following products are below reorder level:</p>
                <ul>
                    <?php foreach ($low_stock as $product): ?>
                    <li><?php echo $product['name']; ?> (Stock: <?php echo $product['quantity']; ?>)</li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            
            <div class="table-container">
                <table id="products-table" class="data-table">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Barcode</th>
                            <th>Category</th>
                            <th>Cost Price</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                        <tr>
                            <td>
                                <?php if ($product['image_url']): ?>
                                    <img src="../<?php echo $product['image_url']; ?>" alt="<?php echo $product['name']; ?>" class="product-image-small">
                                <?php else: ?>
                                    <div style="width:50px;height:50px;background:#f8f9fa;display:flex;align-items:center;justify-content:center;border-radius:5px;color:#6c757d;">📦</div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $product['id']; ?></td>
                            <td><?php echo $product['name']; ?></td>
                            <td><?php echo $product['barcode']; ?></td>
                            <td><?php echo $product['category_name']; ?></td>
                            <td>KSh <?php echo number_format($product['cost_price'], 2); ?></td>
                            <td>KSh <?php echo number_format($product['price'], 2); ?></td>
                            <td>
                                <span class="<?php echo $product['quantity'] <= $product['reorder_level'] ? 'low-stock' : 'in-stock'; ?>">
                                    <?php echo $product['quantity']; ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $product['status']; ?>">
                                    <?php echo ucfirst($product['status']); ?>
                                </span>
                            </td>
                        <td>
    <button class="btn-sm btn-edit" onclick="editProduct(<?php echo htmlspecialchars(json_encode($product), ENT_QUOTES, 'UTF-8'); ?>)">Edit</button>
    <form method="post" style="display:inline;" onsubmit="return confirmDelete(this)">
        <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
        <button type="submit" name="delete_product" class="btn-sm btn-delete">Delete</button>
    </form>
</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Add Product Modal -->
    <div id="add-product-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('add-product-modal')">&times;</span>
            <h2>Add New Product</h2>
            <form method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Product Image</label>
                    <div class="upload-area" onclick="document.getElementById('product-image').click()">
                        <div class="image-preview" id="image-preview">
                            <span>Click to upload image</span>
                        </div>
                        <input type="file" id="product-image" name="product_image" accept="image/*" style="display: none;" onchange="previewImage(this)">
                    </div>
                </div>

                <div class="form-group">
                    <label>Product Name *</label>
                    <input type="text" name="name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description"></textarea>
                </div>
                
                <div class="barcode-generator">
                    <div class="form-group" style="flex: 1;">
                        <label>Barcode *</label>
                        <input type="text" name="barcode" id="barcode-input" required>
                    </div>
                    <button type="button" class="btn-secondary" onclick="generateBarcode()" style="margin-top: 25px;">Generate</button>
                </div>
                <div class="barcode-preview" id="barcode-preview"></div>

                <div class="form-group">
                    <label>Category</label>
                    <select name="category_id">
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['id']; ?>"><?php echo $category['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Cost Price *</label>
                        <input type="number" name="cost_price" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Retail Price *</label>
                        <input type="number" name="price" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Wholesale Price</label>
                        <input type="number" name="wholesale_price" step="0.01" min="0">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Quantity *</label>
                        <input type="number" name="quantity" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Reorder Level</label>
                        <input type="number" name="reorder_level" value="5" min="0" required>
                    </div>
                </div>
                <button type="submit" name="add_product" class="btn-primary">Add Product</button>
            </form>
        </div>
    </div>
    
    <!-- Edit Product Modal -->
    <div id="edit-product-modal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('edit-product-modal')">&times;</span>
            <h2>Edit Product</h2>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="current_image" id="edit_current_image">
                
                <div class="form-group">
                    <label>Product Image</label>
                    <div class="upload-area" onclick="document.getElementById('edit-product-image').click()">
                        <div class="image-preview" id="edit-image-preview">
                            <span>Click to upload image</span>
                        </div>
                        <input type="file" id="edit-product-image" name="product_image" accept="image/*" style="display: none;" onchange="previewEditImage(this)">
                    </div>
                </div>

                <div class="form-group">
                    <label>Product Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description"></textarea>
                </div>
                <div class="form-group">
                    <label>Barcode *</label>
                    <input type="text" name="barcode" id="edit_barcode" required>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category_id" id="edit_category_id">
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['id']; ?>"><?php echo $category['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Cost Price *</label>
                        <input type="number" name="cost_price" id="edit_cost_price" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Retail Price *</label>
                        <input type="number" name="price" id="edit_price" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Wholesale Price</label>
                        <input type="number" name="wholesale_price" id="edit_wholesale_price" step="0.01" min="0">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Quantity *</label>
                        <input type="number" name="quantity" id="edit_quantity" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Reorder Level</label>
                        <input type="number" name="reorder_level" id="edit_reorder_level" min="0" required>
                    </div>
                </div>
                <button type="submit" name="update_product" class="btn-primary">Update Product</button>
            </form>
        </div>
    </div>
    
    <script src="../js/script.js"></script>
    <script>
        function editProduct(product) {
            document.getElementById('edit_id').value = product.id;
            document.getElementById('edit_name').value = product.name;
            document.getElementById('edit_description').value = product.description || '';
            document.getElementById('edit_barcode').value = product.barcode || '';
            document.getElementById('edit_category_id').value = product.category_id || '';
            document.getElementById('edit_cost_price').value = product.cost_price;
            document.getElementById('edit_price').value = product.price;
            document.getElementById('edit_wholesale_price').value = product.wholesale_price || '';
            document.getElementById('edit_quantity').value = product.quantity;
            document.getElementById('edit_reorder_level').value = product.reorder_level;
            document.getElementById('edit_current_image').value = product.image_url || '';
            
            // Update image preview
            const preview = document.getElementById('edit-image-preview');
            if (product.image_url) {
                preview.innerHTML = `<img src="../${product.image_url}" alt="${product.name}">`;
            } else {
                preview.innerHTML = '<span>Click to upload image</span>';
            }
            
            showModal('edit-product-modal');
        }

        function previewImage(input) {
            const preview = document.getElementById('image-preview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        function previewEditImage(input) {
            const preview = document.getElementById('edit-image-preview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        function generateBarcode() {
            // Generate a random 13-digit barcode
            const barcode = '20' + Math.floor(1000000000 + Math.random() * 9000000000).toString().substring(0, 11);
            document.getElementById('barcode-input').value = barcode;
            document.getElementById('barcode-preview').textContent = 'Barcode: ' + barcode;
        }

        // Drag and drop functionality
        document.addEventListener('DOMContentLoaded', function() {
            const uploadAreas = document.querySelectorAll('.upload-area');
            
            uploadAreas.forEach(area => {
                area.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    this.classList.add('dragover');
                });
                
                area.addEventListener('dragleave', function() {
                    this.classList.remove('dragover');
                });
                
                area.addEventListener('drop', function(e) {
                    e.preventDefault();
                    this.classList.remove('dragover');
                    
                    const files = e.dataTransfer.files;
                    if (files.length > 0) {
                        const input = this.querySelector('input[type="file"]');
                        input.files = files;
                        
                        // Trigger change event
                        const event = new Event('change', { bubbles: true });
                        input.dispatchEvent(event);
                    }
                });
            });
        });
        
        function showModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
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