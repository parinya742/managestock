<?php
require 'db.php';
echo json_encode($pdo->query('SELECT DISTINCT shop_name FROM shopee_product_mapping')->fetchAll(PDO::FETCH_COLUMN));
