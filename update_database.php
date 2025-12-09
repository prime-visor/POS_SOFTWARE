<?php
require_once "config/database.php";

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "Updating database schema...<br>";
    
    // Add image_url column if it doesn't exist
    $check_column = $db->query("SHOW COLUMNS FROM products LIKE 'image_url'");
    if ($check_column->rowCount() == 0) {
        $db->exec("ALTER TABLE products ADD COLUMN image_url VARCHAR(255) NULL AFTER reorder_level");
        echo "✓ Added image_url column to products table<br>";
    } else {
        echo "✓ image_url column already exists<br>";
    }
    
    // Update sample products with unique barcodes
    $db->exec("UPDATE products SET barcode = CONCAT('20', FLOOR(1000000000 + RAND() * 9000000000)) WHERE barcode IN ('1234567890123', '1234567890124', '1234567890125')");
    echo "✓ Updated barcodes to be unique<br>";
    
    // Add unique constraint to barcode (if not exists)
    try {
        $db->exec("ALTER TABLE products ADD UNIQUE INDEX unique_barcode (barcode)");
        echo "✓ Added unique constraint to barcode<br>";
    } catch (PDOException $e) {
        echo "✓ Unique constraint already exists on barcode<br>";
    }
    
    // Create assets directory if it doesn't exist
    if (!is_dir('assets/products')) {
        mkdir('assets/products', 0777, true);
        echo "✓ Created assets/products directory<br>";
    }
    
    echo "<br>Database update completed successfully!<br>";
    echo "<a href='../dashboard.php'>Go to Dashboard</a>";
    
} catch (PDOException $e) {
    echo "Error updating database: " . $e->getMessage();
}
?>