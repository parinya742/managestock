<?php
require_once __DIR__ . '/db.php';

$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-6 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$shop_name = trim($_GET['shop_name'] ?? '');
$error_code = trim($_GET['error_code'] ?? '');
$keyword = trim($_GET['keyword'] ?? '');

$perPage = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$filterSql = " WHERE occurred_at >= :date_from AND occurred_at < (:date_to::date + INTERVAL '1 day')";
$filterParams = [':date_from' => $date_from, ':date_to' => $date_to];

if ($shop_name !== '') {
    $filterSql .= " AND shop_name ILIKE :shop_name";
    $filterParams[':shop_name'] = '%' . $shop_name . '%';
}
if ($error_code !== '') {
    $filterSql .= " AND error_code = :error_code";
    $filterParams[':error_code'] = $error_code;
}
if ($keyword !== '') {
    $filterSql .= " AND (seller_sku ILIKE :keyword OR item_id ILIKE :keyword OR model_id ILIKE :keyword OR raw_message ILIKE :keyword OR translated_message ILIKE :keyword)";
    $filterParams[':keyword'] = '%' . $keyword . '%';
}

$tableExists = true;
$stats = ['total' => 0, 'shops' => 0, 'codes' => 0];
$topCodes = [];
$topShops = [];
$rows = [];
$listTotal = 0;
$totalPages = 1;
$errorCodeOptions = [];

try {
    $statSql = "SELECT COUNT(*) AS total,
                       COUNT(DISTINCT shop_name) AS shops,
                       COUNT(DISTINCT error_code) AS codes
                FROM shopee_error_codes_log" . $filterSql;
    $statStmt = $pdo->prepare($statSql);
    $statStmt->execute($filterParams);
    $stats = $statStmt->fetch(PDO::FETCH_ASSOC);

    $topCodesStmt = $pdo->prepare("SELECT error_code, COUNT(*) AS cnt
                                    FROM shopee_error_codes_log" . $filterSql . "
                                    GROUP BY error_code ORDER BY cnt DESC LIMIT 8");
    $topCodesStmt->execute($filterParams);
    $topCodes = $topCodesStmt->fetchAll(PDO::FETCH_ASSOC);

    $topShopsStmt = $pdo->prepare("SELECT shop_name, COUNT(*) AS cnt
                                    FROM shopee_error_codes_log" . $filterSql . "
                                    GROUP BY shop_name ORDER BY cnt DESC LIMIT 8");
    $topShopsStmt->execute($filterParams);
    $topShops = $topShopsStmt->fetchAll(PDO::FETCH_ASSOC);

    $optStmt = $pdo->query("SELECT DISTINCT error_code FROM shopee_error_codes_log WHERE error_code IS NOT NULL AND error_code <> '' ORDER BY error_code ASC");
    $errorCodeOptions = $optStmt->fetchAll(PDO::FETCH_COLUMN);

    $listCountStmt = $pdo->prepare("SELECT COUNT(*) FROM shopee_error_codes_log" . $filterSql);
    $listCountStmt->execute($filterParams);
    $listTotal = (int)$listCountStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($listTotal / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT occurred_at, shop_name, shop_id, item_id, model_id, seller_sku, error_code, raw_message, translated_message
            FROM shopee_error_codes_log" . $filterSql . " ORDER BY occurred_at DESC LIMIT :limit OFFSET :offset";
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
$countCodes = (int)($stats['codes'] ?? 0);
$topCodeMax = 0;
foreach ($topCodes as $tc) {
    $topCodeMax = max($topCodeMax, (int)$tc['cnt']);
}

function buildErrQuery($overrides = []) {
    global $date_from, $date_to, $shop_name, $error_code, $keyword, $page;
    $params = array_merge([
        'date_from' => $date_from,
        'date_to' => $date_to,
        'shop_name' => $shop_name,
        'error_code' => $error_code,
        'keyword' => $keyword,
        'page' => $page,
    ], $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return 'shopee_errors.php?' . http_build_query($params);
}

function errBadgeClass($code) {
    $c = strtoupper((string)$code);
    if (strpos($c, 'STOCK') !== false) return 'bg-danger-subtle text-danger';
    if (strpos($c, 'AUTH') !== false || strpos($c, 'TOKEN') !== false) return 'bg-dark-subtle text-dark';
    if (strpos($c, 'PROMO') !== false) return 'bg-warning-subtle text-warning-emphasis';
    if (strpos($c, 'PENALTY') !== false || strpos($c, 'HOLIDAY') !== false) return 'bg-warning-subtle text-warning-emphasis';
    if (strpos($c, 'PARAM') !== false) return 'bg-info-subtle text-info-emphasis';
    if (strpos($c, 'SYSTEM') !== false || strpos($c, 'SERVER') !== false) return 'bg-secondary-subtle text-secondary';
    return 'bg-light text-dark';
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopee Error Monitor | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
            --sidebar-width: 260px;
            --bg-light: #f4f7fe;
            --shopee-color: #ee4d2d;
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
            background: var(--shopee-color);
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
    <?php $sidebar_active = 'shopee_errors'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">🚨 Shopee Error Monitor</h2>
            <p class="text-muted">ตรวจสอบ Business Error ที่ Shopee ส่งกลับมาตอนอัปเดตสต็อก</p>
        </header>

        <?php if (!$tableExists): ?>
            <div class="alert alert-danger">
                ไม่พบตาราง <code>shopee_error_codes_log</code> หรือเชื่อมต่อฐานข้อมูลไม่สำเร็จ กรุณาตรวจสอบว่าสร้างตารางเรียบร้อยแล้ว
            </div>
        <?php else: ?>

            <div class="filter-wrapper">
                <form method="GET" action="shopee_errors.php" class="row g-3">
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
                        <label class="form-label small fw-bold text-muted">Error Code</label>
                        <select name="error_code" class="form-select">
                            <option value="">ทั้งหมด</option>
                            <?php foreach ($errorCodeOptions as $opt): ?>
                                <option value="<?= htmlspecialchars($opt) ?>" <?= $error_code === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-muted">ค้นหา (SKU / Item / ข้อความ)</label>
                        <input type="text" name="keyword" class="form-control" placeholder="ค้นหา" value="<?= htmlspecialchars($keyword) ?>">
                    </div>
                    <div class="col-md-2 d-flex align-items-end gap-2">
                        <button class="btn btn-dark w-100" type="submit" style="padding: 0.6rem; border-radius: 10px;">ดึงข้อมูล</button>
                        <?php if ($shop_name !== '' || $error_code !== '' || $keyword !== ''): ?>
                            <a href="<?= buildErrQuery(['shop_name' => '', 'error_code' => '', 'keyword' => '', 'page' => 1]) ?>" class="btn btn-outline-secondary" style="padding: 0.6rem; border-radius: 10px;">ล้าง</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <span class="stat-lab">Total Errors</span>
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
                        <span class="stat-lab">Error Code ที่พบ</span>
                        <span class="stat-val"><?= number_format($countCodes) ?></span>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card p-4">
                        <h6 class="fw-bold mb-3">🔎 สรุปตาม Error Code</h6>
                        <?php if (count($topCodes) > 0): ?>
                            <?php foreach ($topCodes as $tc): ?>
                                <div class="breakdown-row">
                                    <div class="breakdown-label" title="<?= htmlspecialchars($tc['error_code'] ?? '-') ?>">
                                        <?= htmlspecialchars($tc['error_code'] ?: '(ไม่ระบุ)') ?>
                                    </div>
                                    <div class="breakdown-bar-wrap">
                                        <div class="breakdown-bar" style="width: <?= $topCodeMax > 0 ? round(((int)$tc['cnt'] / $topCodeMax) * 100) : 0 ?>%"></div>
                                    </div>
                                    <div class="breakdown-count"><?= number_format($tc['cnt']) ?></div>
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
                            <?php
                            $topShopMax = 0;
                            foreach ($topShops as $ts) $topShopMax = max($topShopMax, (int)$ts['cnt']);
                            ?>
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
                    <h6 class="mb-0 fw-bold">รายการ Error (<?= date('d/m/Y', strtotime($date_from)) ?> - <?= date('d/m/Y', strtotime($date_to)) ?>)</h6>
                    <span class="text-muted small">พบ <?= number_format($listTotal) ?> รายการ</span>
                </div>
                <div class="table-responsive" style="max-height: 600px;">
                    <table class="table mb-0">
                        <thead class="sticky-top">
                            <tr>
                                <th width="140">เวลา</th>
                                <th>ร้านค้า</th>
                                <th>Item / Model</th>
                                <th>Seller SKU</th>
                                <th>Error Code</th>
                                <th>ข้อความ (แปลไทย)</th>
                                <th>Raw Message</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <td class="text-muted fw-medium"><?= date('d/m H:i:s', strtotime($row['occurred_at'])) ?></td>
                                        <td class="fw-bold"><?= htmlspecialchars($row['shop_name']) ?></td>
                                        <td class="text-muted small">
                                            <?= htmlspecialchars($row['item_id']) ?>
                                            <?php if (!empty($row['model_id'])): ?> / <?= htmlspecialchars($row['model_id']) ?><?php endif; ?>
                                        </td>
                                        <td class="text-primary fw-medium"><?= htmlspecialchars($row['seller_sku']) ?></td>
                                        <td><span class="badge <?= errBadgeClass($row['error_code']) ?> px-2"><?= htmlspecialchars($row['error_code'] ?: '-') ?></span></td>
                                        <td class="small text-truncate" style="max-width: 260px;" title="<?= htmlspecialchars($row['translated_message'] ?? '') ?>">
                                            <?= htmlspecialchars($row['translated_message'] ?? '') ?>
                                        </td>
                                        <td class="text-muted small text-truncate" style="max-width: 220px;" title="<?= htmlspecialchars($row['raw_message'] ?? '') ?>">
                                            <?= htmlspecialchars($row['raw_message'] ?? '') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">ไม่พบ error ในช่วงเวลาที่เลือก</td>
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
                                    <a class="page-link" href="<?= buildErrQuery(['page' => $page - 1]) ?>">ก่อนหน้า</a>
                                </li>
                                <?php
                                $windowStart = max(1, $page - 2);
                                $windowEnd = min($totalPages, $page + 2);
                                for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= buildErrQuery(['page' => $p]) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= buildErrQuery(['page' => $page + 1]) ?>">ถัดไป</a>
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
