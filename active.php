<?php
require_once __DIR__ . '/db.php';

$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, ['all', 'shopee', 'lazada', 'tiktok'])) $filter = 'all';

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? 'active';

function buildSyncCondition($status) {
    if ($status === 'active') return "is_sync_active = true";
    if ($status === 'inactive') return "(is_sync_active = false OR is_sync_active IS NULL)";
    return "1=1";
}
$statusCond = buildSyncCondition($status);

$allProducts = [];

// Shopee
if ($filter === 'all' || $filter === 'shopee') {
    $sql = "SELECT id, shop_name, item_id AS extra1, model_id AS extra2, seller_sku, item_name, last_sync, is_sync_active 
            FROM shopee_product_mapping WHERE $statusCond";
    if ($search !== '') {
        $sql .= " AND (seller_sku ILIKE :search OR item_name ILIKE :search OR shop_name ILIKE :search)";
    }
    $sql .= " ORDER BY shop_name ASC";
    $stmt = $pdo->prepare($sql);
    if ($search !== '') $stmt->execute(['search' => "%$search%"]);
    else $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['platform'] = 'shopee';
        $r['update_url'] = 'update_sync.php';
    }
    $allProducts = array_merge($allProducts, $rows);
}

// Lazada
if ($filter === 'all' || $filter === 'lazada') {
    $sql = "SELECT id, shop_name, item_id AS extra1, sku_id AS extra2, seller_sku, item_name, last_sync, is_sync_active 
            FROM lazada_product_mapping WHERE $statusCond";
    if ($search !== '') {
        $sql .= " AND (seller_sku ILIKE :search OR item_name ILIKE :search OR shop_name ILIKE :search)";
    }
    $sql .= " ORDER BY shop_name ASC";
    $stmt = $pdo->prepare($sql);
    if ($search !== '') $stmt->execute(['search' => "%$search%"]);
    else $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['platform'] = 'lazada';
        $r['update_url'] = 'update_lazada_sync.php';
    }
    $allProducts = array_merge($allProducts, $rows);
}

// TikTok
if ($filter === 'all' || $filter === 'tiktok') {
    $sql = "SELECT sku_id AS id, shop_name, product_id AS extra1, sku_id AS extra2, seller_sku, title AS item_name, last_sync, is_sync_active 
            FROM tiktok_product_items WHERE $statusCond";
    if ($search !== '') {
        $sql .= " AND (seller_sku ILIKE :search OR title ILIKE :search OR shop_name ILIKE :search)";
    }
    $sql .= " ORDER BY shop_name ASC";
    $stmt = $pdo->prepare($sql);
    if ($search !== '') $stmt->execute(['search' => "%$search%"]);
    else $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['platform'] = 'tiktok';
        $r['update_url'] = 'update_tiktok_sync.php';
    }
    $allProducts = array_merge($allProducts, $rows);
}

$countShopee = 0;
$countLazada = 0;
$countTiktok = 0;
foreach ($allProducts as $p) {
    if ($p['platform'] === 'shopee') $countShopee++;
    elseif ($p['platform'] === 'lazada') $countLazada++;
    elseif ($p['platform'] === 'tiktok') $countTiktok++;
}
$countAll = count($allProducts);

$perPage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$totalPages = max(1, ceil($countAll / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;
$pagedProducts = array_slice($allProducts, $offset, $perPage);

$platformMeta = [
    'shopee' => ['name' => 'Shopee', 'icon' => '🧡', 'color' => '#ee4d2d'],
    'lazada' => ['name' => 'Lazada', 'icon' => '💙', 'color' => '#0f136d'],
    'tiktok' => ['name' => 'TikTok', 'icon' => '🎵', 'color' => '#010101'],
];
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Sync | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
            --sidebar-width: 260px;
            --bg-light: #f4f7fe;
            --shopee-color: #ee4d2d;
            --lazada-color: #0f136d;
            --tiktok-color: #010101;
        }

        body {
            font-family: 'Inter', -apple-system, sans-serif;
            background-color: var(--bg-light);
            color: #2d3748;
            overflow-x: hidden;
        }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            background: #fff;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid #e2e8f0;
            z-index: 1000;
            transition: all 0.3s;
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .nav-link {
            padding: 0.8rem 1.5rem;
            margin: 0.2rem 1rem;
            border-radius: 12px;
            color: #718096;
            font-weight: 500;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .nav-link:hover {
            background: #f7fafc;
            color: var(--primary-color);
        }

        .nav-link.active {
            background: #ebf4ff;
            color: var(--primary-color);
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
            transition: all 0.3s;
        }

        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.03);
            margin-bottom: 2rem;
        }

        /* Summary Cards */
        .stat-card {
            background: #fff;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            text-align: left;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .stat-value {
            font-size: 1.75rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .stat-label {
            color: #718096;
            font-size: 0.875rem;
            font-weight: 500;
        }

        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 10px;
            background: #fff;
            padding: 8px;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            width: fit-content;
            margin-bottom: 2rem;
        }

        .f-tab {
            padding: 10px 24px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            color: #718096;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .f-tab:hover {
            background: #f8fafc;
        }

        .f-tab.active-all {
            background: #198754;
            color: #fff;
        }

        .f-tab.active-shopee {
            background: var(--shopee-color);
            color: #fff;
        }

        .f-tab.active-lazada {
            background: var(--lazada-color);
            color: #fff;
        }

        .f-tab.active-tiktok {
            background: var(--tiktok-color);
            color: #fff;
        }

        /* Table */
        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.025em;
            padding: 1rem 1.5rem;
            border: none;
        }

        .table tbody td {
            padding: 1.25rem 1.5rem;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
        }

        .badge-platform {
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 50px;
            font-weight: 600;
        }

        @media (max-width: 991px) {
            .sidebar {
                left: -var(--sidebar-width);
            }

            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php $sidebar_active = 'active'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">📦 จัดการสถานะ Sync</h2>
            <p class="text-muted">รายการสินค้าที่มีในระบบเพื่อจัดการการอัปเดตสต็อกอัตโนมัติ</p>
        </header>

        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(25, 135, 84, 0.1); color: #198754;">📊</div>
                    <div class="stat-value"><?= $countAll ?></div>
                    <div class="stat-label">สินค้าทั้งหมด</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(238, 77, 45, 0.1); color: #ee4d2d;">🧡</div>
                    <div class="stat-value"><?= $countShopee ?></div>
                    <div class="stat-label">Shopee Active</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(15, 19, 109, 0.1); color: #0f136d;">💙</div>
                    <div class="stat-value"><?= $countLazada ?></div>
                    <div class="stat-label">Lazada Active</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(1, 1, 1, 0.1); color: #010101;">🎵</div>
                    <div class="stat-value"><?= $countTiktok ?></div>
                    <div class="stat-label">TikTok Active</div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div class="filter-tabs mb-0">
                <a href="active.php?filter=all&status=<?= $status ?>&search=<?= urlencode($search) ?>" class="f-tab <?= $filter === 'all' ? 'active-all' : '' ?>">ทั้งหมด</a>
                <a href="active.php?filter=shopee&status=<?= $status ?>&search=<?= urlencode($search) ?>" class="f-tab <?= $filter === 'shopee' ? 'active-shopee' : '' ?>"><span>🧡</span> Shopee</a>
                <a href="active.php?filter=lazada&status=<?= $status ?>&search=<?= urlencode($search) ?>" class="f-tab <?= $filter === 'lazada' ? 'active-lazada' : '' ?>"><span>💙</span> Lazada</a>
                <a href="active.php?filter=tiktok&status=<?= $status ?>&search=<?= urlencode($search) ?>" class="f-tab <?= $filter === 'tiktok' ? 'active-tiktok' : '' ?>"><span>🎵</span> TikTok</a>
            </div>
            
            <form method="GET" action="active.php" class="d-flex gap-2">
                <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                <select name="status" class="form-select" style="min-width: 150px; border-radius: 12px;">
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>✅ กำลังซิงค์</option>
                    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>❌ ยังไม่ได้ซิงค์</option>
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>📂 สินค้าทั้งหมด</option>
                </select>
                <input type="text" name="search" class="form-control" placeholder="ค้นหา SKU, ชื่อ, ร้านค้า..." value="<?= htmlspecialchars($search) ?>" style="width: 280px; border-radius: 12px;">
                <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px; font-weight: 500;">ค้นหา</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-muted">
                    แสดงข้อมูลสินค้า (พบ <?= $countAll ?> รายการ)
                    <?php if ($search !== ''): ?>
                        <span class="text-primary ms-2"><small>ค้นหา: "<?= htmlspecialchars($search) ?>"</small></span>
                    <?php endif; ?>
                </h6>
                <div class="text-muted small">หน้า <?= $page ?> / <?= $totalPages ?></div>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Platform</th>
                            <th>Shop Name</th>
                            <th>Seller SKU</th>
                            <th>Item Name</th>
                            <th>Extra Info</th>
                            <th>Last Sync</th>
                            <th class="text-center">Sync</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pagedProducts) > 0): ?>
                            <?php foreach ($pagedProducts as $row): ?>
                                <?php $meta = $platformMeta[$row['platform']]; ?>
                                <tr id="row-<?= htmlspecialchars($row['platform'] . '-' . $row['id']) ?>">
                                    <td><span class="badge-platform" style="background: <?= $meta['color'] ?>; color: #fff;"><?= $meta['icon'] ?> <?= $meta['name'] ?></span></td>
                                    <td class="fw-bold"><?= htmlspecialchars($row['shop_name']) ?></td>
                                    <td class="text-primary fw-medium"><?= htmlspecialchars($row['seller_sku']) ?></td>
                                    <td class="text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($row['item_name']) ?>"><?= htmlspecialchars($row['item_name']) ?></td>
                                    <td class="small text-muted"><?= htmlspecialchars($row['extra1']) ?><br><?= htmlspecialchars($row['extra2']) ?></td>
                                    <td class="text-muted small"><?= $row['last_sync'] ? date('d/m H:i', strtotime($row['last_sync'])) : '-' ?></td>
                                    <td class="text-center">
                                        <div class="form-check form-switch d-flex justify-content-center">
                                            <input class="form-check-input sync-toggle" type="checkbox" data-id="<?= htmlspecialchars($row['id']) ?>" data-url="<?= $row['update_url'] ?>" data-rowkey="<?= htmlspecialchars($row['platform'] . '-' . $row['id']) ?>" <?= empty($row['is_sync_active']) ? '' : 'checked' ?>>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">ไม่พบข้อมูลสินค้า</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                    <small class="text-muted">แสดง <?= $offset + 1 ?>–<?= min($offset + $perPage, $countAll) ?> จาก <?= $countAll ?></small>
                    <ul class="pagination pagination-sm mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item"><a class="page-link" href="active.php?filter=<?= $filter ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">‹</a></li>
                        <?php endif; ?>
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="active.php?filter=<?= $filter ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>&page=<?= $i ?>"><?= $i ?></a></li>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item"><a class="page-link" href="active.php?filter=<?= $filter ?>&status=<?= $status ?>&search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>">›</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.sync-toggle').forEach(toggle => {
                toggle.addEventListener('change', function() {
                    const id = this.dataset.id;
                    const url = this.dataset.url;
                    const rowKey = this.dataset.rowkey;
                    const active = this.checked;
                    const row = document.getElementById('row-' + rowKey);

                    this.disabled = true;
                    fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                id: id,
                                is_sync_active: active
                            })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                const currentStatus = new URLSearchParams(window.location.search).get('status') || 'active';
                                if ((currentStatus === 'active' && !active) || (currentStatus === 'inactive' && active)) {
                                    row.style.opacity = '0.3';
                                    setTimeout(() => location.reload(), 500);
                                }
                            } else if (!data.success) {
                                alert('ผิดพลาด: ' + data.error);
                                this.checked = !active;
                            }
                        })
                        .catch(() => {
                            alert('เชื่อมต่อไม่สำเร็จ');
                            this.checked = !active;
                        })
                        .finally(() => this.disabled = false);
                });
            });
        });
    </script>
</body>

</html>