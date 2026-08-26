<?php
require_once __DIR__ . '/db.php';

$search = trim($_GET['search'] ?? '');
$stockFilter = $_GET['stock'] ?? 'all';
if (!in_array($stockFilter, ['all', 'zero', 'low'])) $stockFilter = 'all';

$perPage = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$filterSql = " WHERE 1=1";
$params = [];
if ($search !== '') {
    $filterSql .= " AND pid ILIKE :search";
    $params[':search'] = '%' . $search . '%';
}
if ($stockFilter === 'zero') {
    $filterSql .= " AND qty = 0";
} elseif ($stockFilter === 'low') {
    $filterSql .= " AND qty > 0 AND qty <= 10";
}

$statSql = "SELECT COUNT(*) AS total_sku,
                   COALESCE(SUM(qty), 0) AS total_qty,
                   SUM(CASE WHEN qty = 0 THEN 1 ELSE 0 END) AS zero_count,
                   MAX(last_sync) AS latest_sync
            FROM local_ab_store_stock" . $filterSql;
$statStmt = $pdo->prepare($statSql);
$statStmt->execute($params);
$stats = $statStmt->fetch(PDO::FETCH_ASSOC);

$totalSku = (int)$stats['total_sku'];
$totalQty = (int)$stats['total_qty'];
$zeroCount = (int)$stats['zero_count'];
$latestSync = $stats['latest_sync'];

$totalPages = max(1, (int)ceil($totalSku / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT pid, qty, last_sync FROM local_ab_store_stock" . $filterSql . " ORDER BY pid ASC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

function buildIscodeQuery($overrides = []) {
    global $search, $stockFilter, $page;
    $params = array_merge([
        'search' => $search,
        'stock' => $stockFilter,
        'page' => $page,
    ], $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null && $v !== 'all');
    return 'iscode_stock.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตรวจสอบสต็อคจาก ISCODE | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
            --sidebar-width: 260px;
            --bg-light: #f4f7fe;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-light);
            color: #2d3748;
            overflow-x: hidden;
        }

        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            background: #fff;
            position: fixed;
            left: 0;
            top: 0;
            border-right: 1px solid #e2e8f0;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--primary-color);
        }

        .nav-link {
            padding: 0.8rem 1.5rem;
            margin: 0.2rem 1rem;
            border-radius: 12px;
            color: #718096;
            font-weight: 500;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 12px;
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
        }

        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.03);
        }

        .stat-card {
            background: #fff;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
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

        .stock-tabs {
            display: flex;
            gap: 8px;
            background: #fff;
            padding: 6px;
            border-radius: 14px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            width: fit-content;
        }

        .s-tab {
            padding: 8px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            color: #718096;
            font-size: 0.9rem;
        }

        .s-tab.active {
            background: var(--primary-color);
            color: #fff;
        }

        .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 0.7rem;
            text-transform: uppercase;
            padding: 1rem 1.25rem;
            border: none;
        }

        .table tbody td {
            padding: 1rem 1.25rem;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.9rem;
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
    <?php $sidebar_active = 'iscode_stock'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">🔍 ตรวจสอบสต็อคจาก ISCODE</h2>
            <p class="text-muted">ข้อมูลสต็อกล่าสุดที่ซิงค์เข้ามาจากระบบ ISCODE (local_ab_store_stock)</p>
        </header>

        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(13, 110, 253, 0.1); color: #0d6efd;">📦</div>
                    <div class="stat-value"><?= number_format($totalSku) ?></div>
                    <div class="stat-label">รหัสสินค้าทั้งหมด</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(25, 135, 84, 0.1); color: #198754;">📊</div>
                    <div class="stat-value"><?= number_format($totalQty) ?></div>
                    <div class="stat-label">จำนวนสต็อกรวม</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(220, 53, 69, 0.1); color: #dc3545;">⚠️</div>
                    <div class="stat-value text-danger"><?= number_format($zeroCount) ?></div>
                    <div class="stat-label">สินค้าหมดสต็อก</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(108, 117, 125, 0.1); color: #6c757d;">🕒</div>
                    <div class="stat-value" style="font-size: 1.1rem;"><?= $latestSync ? date('d/m/Y H:i', strtotime($latestSync)) : '-' ?></div>
                    <div class="stat-label">ซิงค์ล่าสุด</div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div class="stock-tabs">
                <a href="<?= buildIscodeQuery(['stock' => 'all', 'page' => 1]) ?>" class="s-tab <?= $stockFilter === 'all' ? 'active' : '' ?>">ทั้งหมด</a>
                <a href="<?= buildIscodeQuery(['stock' => 'low', 'page' => 1]) ?>" class="s-tab <?= $stockFilter === 'low' ? 'active' : '' ?>">สต็อกต่ำ (≤10)</a>
                <a href="<?= buildIscodeQuery(['stock' => 'zero', 'page' => 1]) ?>" class="s-tab <?= $stockFilter === 'zero' ? 'active' : '' ?>">หมดสต็อก</a>
            </div>

            <form method="GET" action="iscode_stock.php" class="d-flex gap-2">
                <input type="hidden" name="stock" value="<?= htmlspecialchars($stockFilter) ?>">
                <input type="text" name="search" class="form-control" placeholder="ค้นหารหัสสินค้า (PID)..." value="<?= htmlspecialchars($search) ?>" style="width: 260px; border-radius: 12px;">
                <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px; font-weight: 500;">ค้นหา</button>
                <?php if ($search !== ''): ?>
                    <a href="<?= buildIscodeQuery(['search' => '', 'page' => 1]) ?>" class="btn btn-outline-secondary" style="border-radius: 12px;">ล้าง</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">รายการสต็อกสินค้า</h6>
                <span class="text-muted small">พบ <?= number_format($totalSku) ?> รายการ</span>
            </div>
            <div class="table-responsive" style="max-height: 600px;">
                <table class="table mb-0">
                    <thead class="sticky-top">
                        <tr>
                            <th>รหัสสินค้า (PID)</th>
                            <th class="text-center">จำนวนคงเหลือ</th>
                            <th>ซิงค์ล่าสุด</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($rows) > 0): ?>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td class="text-primary fw-medium"><?= htmlspecialchars($row['pid']) ?></td>
                                    <td class="text-center fw-bold <?= (int)$row['qty'] === 0 ? 'text-danger' : 'text-dark' ?>"><?= number_format((int)$row['qty']) ?></td>
                                    <td class="text-muted small"><?= $row['last_sync'] ? date('d/m/Y H:i:s', strtotime($row['last_sync'])) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="text-center py-5 text-muted">ไม่พบข้อมูลสต็อก</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="card-footer d-flex justify-content-between align-items-center bg-white">
                    <span class="text-muted small">หน้า <?= $page ?> จาก <?= $totalPages ?></span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= buildIscodeQuery(['page' => $page - 1]) ?>">ก่อนหน้า</a>
                            </li>
                            <?php
                            $windowStart = max(1, $page - 2);
                            $windowEnd = min($totalPages, $page + 2);
                            for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= buildIscodeQuery(['page' => $p]) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= buildIscodeQuery(['page' => $page + 1]) ?>">ถัดไป</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>
