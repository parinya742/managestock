<?php
$is_api = true;
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['platform']) || !isset($input['is_sync_active'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$platform = $input['platform'];
$is_sync_active = (bool)$input['is_sync_active'];

$tables = [
    'shopee'       => 'shopee_product_mapping',
    'lazada'       => 'lazada_product_mapping',
    'tiktok'       => 'tiktok_product_items',
    'woocommerce'  => 'woocommerce_product_mapping',
];

if (!isset($tables[$platform])) {
    echo json_encode(['success' => false, 'error' => 'Invalid platform']);
    exit;
}

$table     = $tables[$platform];
$shop_name = isset($input['shop_name']) && $input['shop_name'] !== '' ? $input['shop_name'] : null;

try {
    if ($shop_name !== null) {
        $stmt = $pdo->prepare("UPDATE $table SET is_sync_active = :status WHERE TRIM(BOTH CHR(13) || CHR(10) || ' ' FROM shop_name) = :shop");
        $stmt->bindValue(':status', $is_sync_active, PDO::PARAM_BOOL);
        $stmt->bindValue(':shop', $shop_name, PDO::PARAM_STR);
    } else {
        $stmt = $pdo->prepare("UPDATE $table SET is_sync_active = :status");
        $stmt->bindValue(':status', $is_sync_active, PDO::PARAM_BOOL);
    }
    $stmt->execute();

    echo json_encode(['success' => true, 'affected' => $stmt->rowCount()]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
