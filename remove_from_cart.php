<?php
session_start();

if ($_POST && isset($_POST['item_index'])) {
    $index = $_POST['item_index'];
    if (isset($_SESSION['cart'][$index])) {
        unset($_SESSION['cart'][$index]);
        $_SESSION['cart'] = array_values($_SESSION['cart']); // Reindex array
    }
}

header('Location: store.php');
exit();
?>