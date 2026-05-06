<?php
$is_api = true;
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['id']) || !isset($input['is_sync_active'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$id = (int)$input['id'];
$is_sync_active = (bool)$input['is_sync_active'];
$status_db_value = $is_sync_active ? 'true' : 'false';

try {
    // อัปเดตตาราง lazada_product_mapping
    $sql = "UPDATE lazada_product_mapping SET is_sync_active = :status WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':status', $status_db_value, PDO::PARAM_BOOL);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'ไม่พบข้อมูลที่ต้องการอัปเดต']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
