<?php
require 'db.php';

$tables = ['shopee_product_mapping', 'lazada_product_mapping', 'tiktok_product_items'];

foreach ($tables as $table) {
    // Check if table exists (ignore errors if it doesn't)
    try {
        $sql = "UPDATE $table SET shop_name = TRIM(BOTH '\r\n ' FROM shop_name) WHERE shop_name LIKE '%\r%' OR shop_name LIKE '%\n%' OR shop_name LIKE '% '";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        echo "Updated $table: " . $stmt->rowCount() . " rows.\n";
    } catch (PDOException $e) {
        echo "Error on $table: " . $e->getMessage() . "\n";
    }
}
