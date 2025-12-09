<?php
// Database setup script - run this once to create the database and tables

require_once "config/database.php";

try {
    $database = new Database();
    
    // Create database if it doesn't exist
    $pdo = new PDO("mysql:host=localhost", $database->username, $database->password);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `pos_system`");
    $pdo->exec("USE `pos_system`");
    
    // Read and execute the SQL schema
    $sql = file_get_contents('database_schema.sql');
    $pdo->exec($sql);
    
    echo "Database setup completed successfully!";
    echo "<br>You can now <a href='login.php'>login</a> with username: 'admin' and password: 'password'";
    
} catch (PDOException $e) {
    die("Database setup failed: " . $e->getMessage());
}
?>