<?php
ob_start();
$is_api = true;
require_once __DIR__ . '/db.php';
ob_clean();
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['id']) || !isset($input['is_sync_active'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$id = (int)$input['id'];
$is_sync_active = (bool)$input['is_sync_active'];

function write_toggle_log(string $platform, string $id, bool $active, string $result): void {
    $log_dir = __DIR__ . '/logs';
    if (!is_dir($log_dir)) mkdir($log_dir, 0755, true);
    $line = sprintf(
        "[%s] platform=%s | id=%s | sync=%s | %s\n",
        date('Y-m-d H:i:s'), $platform, $id, $active ? 'ON' : 'OFF', $result
    );
    file_put_contents($log_dir . '/sync_toggle.log', $line, FILE_APPEND | LOCK_EX);
}

try {
    $sql = "UPDATE shopee_product_mapping SET is_sync_active = :status WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':status', $is_sync_active, PDO::PARAM_BOOL);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    if ($stmt->rowCount() > 0) {
        write_toggle_log('shopee', (string)$id, $is_sync_active, 'success');
        echo json_encode(['success' => true]);
    } else {
        $err = 'ไม่พบข้อมูลที่ต้องการอัปเดต';
        write_toggle_log('shopee', (string)$id, $is_sync_active, 'failed: ' . $err);
        echo json_encode(['success' => false, 'error' => $err]);
    }
} catch (PDOException $e) {
    write_toggle_log('shopee', (string)$id, $is_sync_active, 'error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>