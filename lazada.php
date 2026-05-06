<?php
require_once __DIR__ . '/db.php';

$search_sku = trim($_GET['sku'] ?? '');
$products = [];

if ($search_sku !== '') {
    // ดึงข้อมูลจากตาราง lazada_product_mapping
    $sql = "SELECT id, shop_name, item_id, sku_id, seller_sku, item_name, is_sync_active, last_sync 
            FROM lazada_product_mapping 
            WHERE seller_sku ILIKE :sku 
            ORDER BY shop_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':sku' => '%' . $search_sku . '%']);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lazada Sync Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }

        .sync-active {
            background-color: #cfe2ff !important;
        }

        /* เปลี่ยนสีไฮไลต์ของ Lazada เป็นโทนฟ้าให้แยกง่าย */
        .search-container {
            max-width: 600px;
            margin: 0 auto;
        }

        .lazada-color {
            color: #0f136d;
        }
    </style>
</head>

<body>
    <div class="container py-5">

        <div class="search-container mb-5">
            <h3 class="text-center mb-4 lazada-color">ค้นหาสินค้า Lazada เพื่อเปิด/ปิด Sync</h3>
            <form method="GET" action="lazada.php">
                <div class="input-group input-group-lg shadow-sm">
                    <input type="text" name="sku" class="form-control" value="<?= htmlspecialchars($search_sku) ?>" placeholder="กรอก Seller SKU ที่ต้องการจัดการ..." required autofocus>
                    <button class="btn btn-primary px-4" type="submit" style="background-color: #0f136d; border-color: #0f136d;">ค้นหา</button>
                </div>
                <?php if ($search_sku !== ''): ?>
                    <div class="text-end mt-2">
                        <a href="lazada.php" class="text-decoration-none text-muted small">ล้างการค้นหา</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($search_sku !== ''): ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 text-muted">ผลการค้นหาสำหรับ SKU: <strong class="text-dark">"<?= htmlspecialchars($search_sku) ?>"</strong> (พบ <?= count($products) ?> รายการ)</h6>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="100">Sync</th>
                                <th>Shop Name</th>
                                <th>Seller SKU</th>
                                <th>Item Name</th>
                                <th>Item ID</th>
                                <th>SKU ID</th>
                                <th>Last Sync</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($products) > 0): ?>
                                <?php foreach ($products as $row): ?>
                                    <tr id="row-<?= $row['id'] ?>" class="<?= $row['is_sync_active'] ? 'sync-active' : '' ?>">
                                        <td class="text-center align-middle">
                                            <div class="form-check form-switch d-flex justify-content-center">
                                                <input class="form-check-input sync-toggle" type="checkbox" role="switch"
                                                    data-id="<?= $row['id'] ?>"
                                                    <?= $row['is_sync_active'] ? 'checked' : '' ?>
                                                    style="transform: scale(1.3); cursor: pointer;">
                                            </div>
                                        </td>
                                        <td class="align-middle fw-bold"><?= htmlspecialchars($row['shop_name']) ?></td>
                                        <td class="align-middle text-primary"><?= htmlspecialchars($row['seller_sku']) ?></td>
                                        <td class="align-middle text-truncate" style="max-width: 250px;" title="<?= htmlspecialchars($row['item_name']) ?>">
                                            <?= htmlspecialchars($row['item_name']) ?>
                                        </td>
                                        <td class="align-middle"><?= htmlspecialchars($row['item_id']) ?></td>
                                        <td class="align-middle"><?= htmlspecialchars($row['sku_id']) ?></td>
                                        <td class="align-middle text-muted small"><?= htmlspecialchars($row['last_sync']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">ไม่พบสินค้ารหัสนี้ในระบบ</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toggles = document.querySelectorAll('.sync-toggle');

            toggles.forEach(toggle => {
                toggle.addEventListener('change', function() {
                    const rowId = this.getAttribute('data-id');
                    const isActive = this.checked;
                    const rowElement = document.getElementById('row-' + rowId);

                    this.disabled = true;

                    // ยิงไปที่ไฟล์ API ของ Lazada
                    fetch('update_lazada_sync.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                id: rowId,
                                is_sync_active: isActive
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                if (isActive) {
                                    rowElement.classList.add('sync-active');
                                } else {
                                    rowElement.classList.remove('sync-active');
                                }
                            } else {
                                alert('เกิดข้อผิดพลาด: ' + (data.error || 'Unknown error'));
                                this.checked = !isActive;
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้');
                            this.checked = !isActive;
                        })
                        .finally(() => {
                            this.disabled = false;
                        });
                });
            });
        });
    </script>
</body>

</html>