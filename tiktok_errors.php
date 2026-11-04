<?php
require_once __DIR__ . '/db.php';

$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-6 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$shop_name = trim($_GET['shop_name'] ?? '');
$status = trim($_GET['status'] ?? 'error');
$keyword = trim($_GET['keyword'] ?? '');

$perPage = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$filterSql = " WHERE l.created_at >= :date_from AND l.created_at < (:date_to::date + INTERVAL '1 day')";
$filterParams = [':date_from' => $date_from, ':date_to' => $date_to];

if ($shop_name !== '') {
    $filterSql .= " AND l.shop_name ILIKE :shop_name";
    $filterParams[':shop_name'] = '%' . $shop_name . '%';
}
if ($status !== '' && $status !== 'all') {
    $filterSql .= " AND LOWER(l.api_status) = :status";
    $filterParams[':status'] = $status;
}
if ($keyword !== '') {
    $filterSql .= " AND (l.seller_sku ILIKE :keyword OR l.product_id ILIKE :keyword OR l.sku_id ILIKE :keyword OR l.api_message ILIKE :keyword)";
    $filterParams[':keyword'] = '%' . $keyword . '%';
}

$tableExists = true;
$stats = ['total' => 0, 'shops' => 0, 'messages' => 0];
$topMessages = [];
$topShops = [];
$rows = [];
$listTotal = 0;
$totalPages = 1;

try {
    $statSql = "SELECT COUNT(*) AS total,
                       COUNT(DISTINCT l.shop_name) AS shops,
                       COUNT(DISTINCT l.api_message) AS messages
                FROM tiktok_stock_update_log l" . $filterSql;
    $statStmt = $pdo->prepare($statSql);
    $statStmt->execute($filterParams);
    $stats = $statStmt->fetch(PDO::FETCH_ASSOC);

    $topMessagesStmt = $pdo->prepare("SELECT l.api_message, COUNT(*) AS cnt
                                    FROM tiktok_stock_update_log l" . $filterSql . "
                                    GROUP BY l.api_message ORDER BY cnt DESC LIMIT 8");
    $topMessagesStmt->execute($filterParams);
    $topMessages = $topMessagesStmt->fetchAll(PDO::FETCH_ASSOC);

    $topShopsStmt = $pdo->prepare("SELECT l.shop_name, COUNT(*) AS cnt
                                    FROM tiktok_stock_update_log l" . $filterSql . "
                                    GROUP BY l.shop_name ORDER BY cnt DESC LIMIT 8");
    $topShopsStmt->execute($filterParams);
    $topShops = $topShopsStmt->fetchAll(PDO::FETCH_ASSOC);

    $listCountStmt = $pdo->prepare("SELECT COUNT(*) FROM tiktok_stock_update_log l" . $filterSql);
    $listCountStmt->execute($filterParams);
    $listTotal = (int)$listCountStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($listTotal / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT l.created_at, l.shop_name, l.product_id, l.sku_id, l.seller_sku, p.title AS item_name, l.ab_store_qty, l.target_stock, l.api_status, l.api_message
            FROM tiktok_stock_update_log l
            LEFT JOIN tiktok_product_items p ON p.sku_id = l.sku_id" . $filterSql . " ORDER BY l.created_at DESC LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($filterParams as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $tableExists = false;
}

$countTotal = (int)($stats['total'] ?? 0);
$countShops = (int)($stats['shops'] ?? 0);
$countMessages = (int)($stats['messages'] ?? 0);
$topMessageMax = 0;
foreach ($topMessages as $tm) {
    $topMessageMax = max($topMessageMax, (int)$tm['cnt']);
}
$topShopMax = 0;
foreach ($topShops as $ts) {
    $topShopMax = max($topShopMax, (int)$ts['cnt']);
}

function buildTtErrQuery($overrides = []) {
    global $date_from, $date_to, $shop_name, $status, $keyword, $page;
    $params = array_merge([
        'date_from' => $date_from,
        'date_to' => $date_to,
        'shop_name' => $shop_name,
        'status' => $status,
        'keyword' => $keyword,
        'page' => $page,
    ], $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return 'tiktok_errors.php?' . http_build_query($params);
}

function ttErrBadgeClass($status) {
    return strtolower((string)$status) === 'error' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success';
}

function ttMsgBadgeClass($msg) {
    $m = strtoupper((string)$msg);
    if (strpos($m, 'SUCCESS') !== false) return 'bg-success-subtle text-success';
    if (strpos($m, 'NOT EXIST') !== false || strpos($m, 'NOT FOUND') !== false || strpos($m, 'INVALID') !== false) return 'bg-danger-subtle text-danger';
    if (strpos($m, 'TOKEN') !== false || strpos($m, 'AUTH') !== false || strpos($m, 'EXPIRED') !== false || strpos($m, 'PERMISSION') !== false) return 'bg-warning-subtle text-warning-emphasis';
    if (strpos($m, 'RATE') !== false || strpos($m, 'LIMIT') !== false || strpos($m, 'TOO MANY') !== false || strpos($m, 'TIMEOUT') !== false) return 'bg-info-subtle text-info-emphasis';
    if (strpos($m, 'INTERNAL') !== false || strpos($m, 'SYSTEM') !== false || strpos($m, '5000') !== false) return 'bg-secondary-subtle text-secondary';
    return 'bg-light text-dark';
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TikTok Error Monitor | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
            --sidebar-width: 260px;
            --bg-light: #f4f7fe;
            --tiktok-color: #fe2c55;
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
            transition: all 0.3s;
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
            padding: 1.25rem;
            border-radius: 16px;
            text-align: left;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        .stat-val {
            font-size: 1.5rem;
            font-weight: 700;
            display: block;
        }

        .stat-lab {
            color: #718096;
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 600;
        }

        .filter-wrapper {
            background: #fff;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.03);
            margin-bottom: 2rem;
        }

        .breakdown-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .breakdown-label {
            width: 40%;
            font-size: 0.8rem;
            font-weight: 600;
            color: #4a5568;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .breakdown-bar-wrap {
            flex: 1;
            background: #edf2f7;
            border-radius: 50px;
            height: 10px;
            overflow: hidden;
        }

        .breakdown-bar {
            height: 100%;
            background: var(--tiktok-color);
            border-radius: 50px;
        }

        .breakdown-count {
            width: 40px;
            text-align: right;
            font-size: 0.8rem;
            font-weight: 700;
            color: #2d3748;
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
    <?php $sidebar_active = 'tiktok_errors'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">🚨 TikTok Error Monitor</h2>
            <p class="text-muted">ตรวจสอบ Error ที่เกิดขึ้นตอนอัปเดตสต็อกไปยัง TikTok Shop</p>
        </header>

        <?php if (!$tableExists): ?>
            <div class="alert alert-danger">
                ไม่พบตาราง <code>tiktok_stock_update_log</code> หรือเชื่อมต่อฐานข้อมูลไม่สำเร็จ กรุณาตรวจสอบว่าสร้างตารางเรียบร้อยแล้ว
            </div>
        <?php else: ?>

            <div class="filter-wrapper">
                <form method="GET" action="tiktok_errors.php" class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">จากวันที่</label>
                        <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($date_from) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">ถึงวันที่</label>
                        <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($date_to) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">ร้านค้า</label>
                        <input type="text" name="shop_name" class="form-control" placeholder="ค้นหาร้านค้า" value="<?= htmlspecialchars($shop_name) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">สถานะ</label>
                        <select name="status" class="form-select">
                            <option value="error" <?= $status === 'error' ? 'selected' : '' ?>>เฉพาะ Error</option>
                            <option value="success" <?= $status === 'success' ? 'selected' : '' ?>>เฉพาะ Success</option>
                            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">ค้นหา (SKU / Item / ข้อความ)</label>
                        <input type="text" name="keyword" class="form-control" placeholder="ค้นหา" value="<?= htmlspecialchars($keyword) ?>">
                    </div>
                    <div class="col-md-2 d-flex align-items-end gap-2">
                        <button class="btn btn-dark w-100" type="submit" style="padding: 0.6rem; border-radius: 10px;">ดึงข้อมูล</button>
                        <?php if ($shop_name !== '' || $keyword !== '' || $status !== 'error'): ?>
                            <a href="<?= buildTtErrQuery(['shop_name' => '', 'status' => 'error', 'keyword' => '', 'page' => 1]) ?>" class="btn btn-outline-secondary" style="padding: 0.6rem; border-radius: 10px;">ล้าง</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <span class="stat-lab">Total Records</span>
                        <span class="stat-val text-danger"><?= number_format($countTotal) ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <span class="stat-lab">ร้านที่ได้รับผลกระทบ</span>
                        <span class="stat-val"><?= number_format($countShops) ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <span class="stat-lab">ข้อความที่พบ</span>
                        <span class="stat-val"><?= number_format($countMessages) ?></span>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card p-4">
                        <h6 class="fw-bold mb-3">🔎 สรุปตามข้อความ Error</h6>
                        <?php if (count($topMessages) > 0): ?>
                            <?php foreach ($topMessages as $tm): ?>
                                <div class="breakdown-row">
                                    <div class="breakdown-label" title="<?= htmlspecialchars($tm['api_message'] ?? '-') ?>">
                                        <?= htmlspecialchars($tm['api_message'] ?: '(ไม่ระบุ)') ?>
                                    </div>
                                    <div class="breakdown-bar-wrap">
                                        <div class="breakdown-bar" style="width: <?= $topMessageMax > 0 ? round(((int)$tm['cnt'] / $topMessageMax) * 100) : 0 ?>%"></div>
                                    </div>
                                    <div class="breakdown-count"><?= number_format($tm['cnt']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small mb-0">ไม่พบข้อมูลในช่วงที่เลือก</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card p-4">
                        <h6 class="fw-bold mb-3">🏪 สรุปตามร้านค้า</h6>
                        <?php if (count($topShops) > 0): ?>
                            <?php foreach ($topShops as $ts): ?>
                                <div class="breakdown-row">
                                    <div class="breakdown-label" title="<?= htmlspecialchars($ts['shop_name'] ?? '-') ?>">
                                        <?= htmlspecialchars($ts['shop_name'] ?: '(ไม่ระบุ)') ?>
                                    </div>
                                    <div class="breakdown-bar-wrap">
                                        <div class="breakdown-bar" style="width: <?= $topShopMax > 0 ? round(((int)$ts['cnt'] / $topShopMax) * 100) : 0 ?>%"></div>
                                    </div>
                                    <div class="breakdown-count"><?= number_format($ts['cnt']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small mb-0">ไม่พบข้อมูลในช่วงที่เลือก</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold">รายการ Log (<?= date('d/m/Y', strtotime($date_from)) ?> - <?= date('d/m/Y', strtotime($date_to)) ?>)</h6>
                    <span class="text-muted small">พบ <?= number_format($listTotal) ?> รายการ</span>
                </div>
                <div class="table-responsive" style="max-height: 600px;">
                    <table class="table mb-0">
                        <thead class="sticky-top">
                            <tr>
                                <th width="140">เวลา</th>
                                <th>ร้านค้า</th>
                                <th>สินค้า</th>
                                <th>Seller SKU</th>
                                <th>สต็อก (คลัง → เป้าหมาย)</th>
                                <th>สถานะ</th>
                                <th>ข้อความ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <td class="text-muted fw-medium"><?= date('d/m H:i:s', strtotime($row['created_at'])) ?></td>
                                        <td class="fw-bold"><?= htmlspecialchars($row['shop_name']) ?></td>
                                        <td class="text-muted small" style="max-width: 240px;" title="<?= htmlspecialchars($row['item_name'] ?? '') ?>">
                                            <?= htmlspecialchars(mb_strimwidth($row['item_name'] ?? '', 0, 40, '...')) ?>
                                            <br>
                                            <span class="text-muted">Product: <?= htmlspecialchars($row['product_id']) ?> / SKU ID: <?= htmlspecialchars($row['sku_id']) ?></span>
                                        </td>
                                        <td class="text-primary fw-medium"><?= htmlspecialchars($row['seller_sku']) ?></td>
                                        <td class="small"><?= number_format((int)$row['ab_store_qty']) ?> → <?= number_format((int)$row['target_stock']) ?></td>
                                        <td><span class="badge <?= ttErrBadgeClass($row['api_status']) ?> px-2"><?= htmlspecialchars(strtoupper($row['api_status'] ?: '-')) ?></span></td>
                                        <td class="small text-truncate" style="max-width: 300px;" title="<?= htmlspecialchars($row['api_message'] ?? '') ?>">
                                            <span class="badge <?= ttMsgBadgeClass($row['api_message']) ?> px-2 mb-1"><?= htmlspecialchars($row['api_message'] ?: '-') ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">ไม่พบข้อมูลในช่วงเวลาที่เลือก</td>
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
                                    <a class="page-link" href="<?= buildTtErrQuery(['page' => $page - 1]) ?>">ก่อนหน้า</a>
                                </li>
                                <?php
                                $windowStart = max(1, $page - 2);
                                $windowEnd = min($totalPages, $page + 2);
                                for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= buildTtErrQuery(['page' => $p]) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= buildTtErrQuery(['page' => $page + 1]) ?>">ถัดไป</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>
    </div>
</body>

</html>
