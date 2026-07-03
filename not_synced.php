<?php
require_once __DIR__ . '/db.php';

$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, ['all', 'shopee', 'lazada', 'tiktok', 'woocommerce'])) $filter = 'all';

$search  = trim($_GET['search'] ?? '');
$perPage = 50;
$page    = max(1, (int)($_GET['page'] ?? 1));

$inactiveCond = "(is_sync_active = false OR is_sync_active IS NULL)";

// ── Counts per platform ──────────────────────────────────────────
$cntShopee = (int)$pdo->query("SELECT COUNT(*) FROM shopee_product_mapping WHERE $inactiveCond")->fetchColumn();
$cntLazada = (int)$pdo->query("SELECT COUNT(*) FROM lazada_product_mapping WHERE $inactiveCond")->fetchColumn();
$cntTiktok = (int)$pdo->query("SELECT COUNT(*) FROM tiktok_product_items   WHERE $inactiveCond")->fetchColumn();
$cntWoo    = (int)$pdo->query("SELECT COUNT(*) FROM woocommerce_product_mapping WHERE $inactiveCond")->fetchColumn();
$cntAll    = $cntShopee + $cntLazada + $cntTiktok + $cntWoo;

// ── Shops per platform (for bulk by-shop dropdowns) ──────────────
$allShops = [
    'shopee' => $pdo->query("SELECT DISTINCT TRIM(BOTH CHR(13) || CHR(10) || ' ' FROM shop_name) FROM shopee_product_mapping WHERE shop_name IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
    'lazada' => $pdo->query("SELECT DISTINCT TRIM(BOTH CHR(13) || CHR(10) || ' ' FROM shop_name) FROM lazada_product_mapping WHERE shop_name IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
    'tiktok' => $pdo->query("SELECT DISTINCT TRIM(BOTH CHR(13) || CHR(10) || ' ' FROM shop_name) FROM tiktok_product_items   WHERE shop_name IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN),
    'woocommerce' => [],
];

// ── Fetch products ───────────────────────────────────────────────
$allProducts = [];
$searchParam = $search !== '' ? ['search' => "%$search%"] : [];

if ($filter === 'all' || $filter === 'shopee') {
    $sql = "SELECT id, shop_name, seller_sku, item_name AS pname, last_sync, is_sync_active
            FROM shopee_product_mapping WHERE $inactiveCond";
    if ($search !== '') $sql .= " AND (seller_sku ILIKE :search OR item_name ILIKE :search OR shop_name ILIKE :search)";
    $sql .= " ORDER BY shop_name ASC, seller_sku ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($searchParam);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['platform'] = 'shopee'; $r['update_url'] = 'update_sync.php';
        $allProducts[] = $r;
    }
}

if ($filter === 'all' || $filter === 'lazada') {
    $sql = "SELECT id, shop_name, seller_sku, item_name AS pname, last_sync, is_sync_active
            FROM lazada_product_mapping WHERE $inactiveCond";
    if ($search !== '') $sql .= " AND (seller_sku ILIKE :search OR item_name ILIKE :search OR shop_name ILIKE :search)";
    $sql .= " ORDER BY shop_name ASC, seller_sku ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($searchParam);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['platform'] = 'lazada'; $r['update_url'] = 'update_lazada_sync.php';
        $allProducts[] = $r;
    }
}

if ($filter === 'all' || $filter === 'tiktok') {
    $sql = "SELECT sku_id AS id, shop_name, seller_sku, title AS pname, last_sync, is_sync_active
            FROM tiktok_product_items WHERE $inactiveCond";
    if ($search !== '') $sql .= " AND (seller_sku ILIKE :search OR title ILIKE :search OR shop_name ILIKE :search)";
    $sql .= " ORDER BY shop_name ASC, seller_sku ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($searchParam);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['platform'] = 'tiktok'; $r['update_url'] = 'update_tiktok_sync.php';
        $r['shop_name'] = $r['shop_name'] ?? '-';
        $allProducts[] = $r;
    }
}

if ($filter === 'all' || $filter === 'woocommerce') {
    $sql = "SELECT id, NULL AS shop_name, sku AS seller_sku, pname, updated_at AS last_sync, is_sync_active
            FROM woocommerce_product_mapping WHERE $inactiveCond";
    if ($search !== '') $sql .= " AND (sku ILIKE :search OR pname ILIKE :search)";
    $sql .= " ORDER BY id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($searchParam);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['platform'] = 'woocommerce'; $r['update_url'] = 'update_woocommerce_sync.php';
        $r['shop_name'] = 'WooCommerce';
        $allProducts[] = $r;
    }
}

$totalRows     = count($allProducts);
$totalPages    = max(1, ceil($totalRows / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset        = ($page - 1) * $perPage;
$pagedProducts = array_slice($allProducts, $offset, $perPage);

$platformMeta = [
    'shopee'      => ['name' => 'Shopee',      'icon' => '🧡', 'color' => '#ee4d2d'],
    'lazada'      => ['name' => 'Lazada',      'icon' => '💙', 'color' => '#0f136d'],
    'tiktok'      => ['name' => 'TikTok',      'icon' => '🎵', 'color' => '#010101'],
    'woocommerce' => ['name' => 'WooCommerce', 'icon' => '🛒', 'color' => '#7f54b3'],
];

$cntByFilter = [
    'all' => $cntAll, 'shopee' => $cntShopee,
    'lazada' => $cntLazada, 'tiktok' => $cntTiktok, 'woocommerce' => $cntWoo,
];
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ยังไม่ได้ Sync | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #0d6efd; --sidebar-width: 260px; --bg-light: #f4f7fe; }

        body { font-family: 'Inter', -apple-system, sans-serif; background-color: var(--bg-light); color: #2d3748; overflow-x: hidden; }

        .sidebar { width: var(--sidebar-width); height: 100vh; background: #fff; position: fixed; left: 0; top: 0; border-right: 1px solid #e2e8f0; z-index: 1000; }
        .sidebar-header { padding: 2rem 1.5rem; font-weight: 700; font-size: 1.25rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; }
        .nav-link { padding: 0.8rem 1.5rem; margin: 0.2rem 1rem; border-radius: 12px; color: #718096; font-weight: 500; transition: all 0.2s; display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .nav-link:hover { background: #f7fafc; color: var(--primary-color); }
        .nav-link.active { background: #ebf4ff; color: var(--primary-color); }

        .main-content { margin-left: var(--sidebar-width); padding: 2rem; }

        .card { border: none; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); margin-bottom: 1.5rem; }

        .stat-card { background: #fff; padding: 1.25rem 1.5rem; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); display: flex; align-items: center; gap: 1rem; }
        .stat-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
        .stat-value { font-size: 1.5rem; font-weight: 700; line-height: 1.1; }
        .stat-label { color: #718096; font-size: 0.8rem; font-weight: 500; }

        .filter-tabs { display: flex; gap: 8px; background: #fff; padding: 7px; border-radius: 14px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); width: fit-content; flex-wrap: wrap; }
        .f-tab { padding: 8px 18px; border-radius: 10px; text-decoration: none; font-weight: 600; font-size: 0.875rem; color: #718096; transition: all 0.2s; display: flex; align-items: center; gap: 6px; }
        .f-tab:hover { background: #f8fafc; color: #334155; }
        .f-tab.active-all         { background: #64748b; color: #fff; }
        .f-tab.active-shopee      { background: #ee4d2d; color: #fff; }
        .f-tab.active-lazada      { background: #0f136d; color: #fff; }
        .f-tab.active-tiktok      { background: #010101; color: #fff; }
        .f-tab.active-woocommerce { background: #7f54b3; color: #fff; }

        .bulk-card { background: #fff; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 1.5rem; overflow: hidden; }
        .bulk-row { display: flex; align-items: center; gap: 12px; padding: 14px 24px; flex-wrap: wrap; }
        .bulk-row + .bulk-row { border-top: 1px solid #f1f5f9; }
        .bulk-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; letter-spacing: 0.05em; min-width: 90px; }
        .bulk-row .form-select { border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.875rem; padding: 6px 12px; }
        .bulk-row .form-select:focus { box-shadow: 0 0 0 3px rgba(13,110,253,0.1); border-color: #a3bffa; }
        .bulk-row .btn { border-radius: 8px; font-size: 0.825rem; font-weight: 600; padding: 6px 16px; white-space: nowrap; }

        .table thead th { background: #f8fafc; color: #64748b; font-weight: 600; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.03em; padding: 0.9rem 1.25rem; border: none; }
        .table tbody td { padding: 1rem 1.25rem; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }

        .badge-platform { font-size: 0.72rem; padding: 5px 10px; border-radius: 50px; font-weight: 600; }
        .badge-never    { background: #fee2e2; color: #991b1b; font-size: 0.7rem; padding: 2px 8px; border-radius: 50px; }
        .badge-disabled { background: #fef3c7; color: #92400e; font-size: 0.7rem; padding: 2px 8px; border-radius: 50px; }

        .form-switch .form-check-input { width: 2.4em; height: 1.2em; cursor: pointer; }

        @media (max-width: 991px) { .main-content { margin-left: 0; } }
    </style>
</head>

<body>
    <?php $sidebar_active = 'not_synced'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">⏸ สินค้าที่ยังไม่ได้ Sync</h2>
            <p class="text-muted">รายการสินค้าที่ปิด Sync หรือยังไม่เคย Sync ในทุกแพลตฟอร์ม</p>
        </header>

        <!-- Stat cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-2">
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(100,116,139,0.1);color:#64748b;">📦</div>
                    <div><div class="stat-value"><?= number_format($cntAll) ?></div><div class="stat-label">ทั้งหมด</div></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(238,77,45,0.1);color:#ee4d2d;">🧡</div>
                    <div><div class="stat-value"><?= number_format($cntShopee) ?></div><div class="stat-label">Shopee</div></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(15,19,109,0.1);color:#0f136d;">💙</div>
                    <div><div class="stat-value"><?= number_format($cntLazada) ?></div><div class="stat-label">Lazada</div></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(1,1,1,0.07);color:#333;">🎵</div>
                    <div><div class="stat-value"><?= number_format($cntTiktok) ?></div><div class="stat-label">TikTok</div></div>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(127,84,179,0.1);color:#7f54b3;">🛒</div>
                    <div><div class="stat-value"><?= number_format($cntWoo) ?></div><div class="stat-label">WooCommerce</div></div>
                </div>
            </div>
        </div>

        <!-- Filter tabs + Search -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div class="filter-tabs">
                <a href="not_synced.php?filter=all&search=<?= urlencode($search) ?>"
                   class="f-tab <?= $filter === 'all' ? 'active-all' : '' ?>">ทั้งหมด <span class="ms-1 opacity-75"><?= $cntAll ?></span></a>
                <a href="not_synced.php?filter=shopee&search=<?= urlencode($search) ?>"
                   class="f-tab <?= $filter === 'shopee' ? 'active-shopee' : '' ?>">🧡 Shopee <span class="ms-1 opacity-75"><?= $cntShopee ?></span></a>
                <a href="not_synced.php?filter=lazada&search=<?= urlencode($search) ?>"
                   class="f-tab <?= $filter === 'lazada' ? 'active-lazada' : '' ?>">💙 Lazada <span class="ms-1 opacity-75"><?= $cntLazada ?></span></a>
                <a href="not_synced.php?filter=tiktok&search=<?= urlencode($search) ?>"
                   class="f-tab <?= $filter === 'tiktok' ? 'active-tiktok' : '' ?>">🎵 TikTok <span class="ms-1 opacity-75"><?= $cntTiktok ?></span></a>
                <a href="not_synced.php?filter=woocommerce&search=<?= urlencode($search) ?>"
                   class="f-tab <?= $filter === 'woocommerce' ? 'active-woocommerce' : '' ?>">🛒 Woo <span class="ms-1 opacity-75"><?= $cntWoo ?></span></a>
            </div>
            <form method="GET" action="not_synced.php" class="d-flex gap-2">
                <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                <input type="text" name="search" class="form-control" placeholder="ค้นหา SKU, ชื่อ, ร้านค้า..."
                    value="<?= htmlspecialchars($search) ?>" style="width:260px;border-radius:10px;">
                <button type="submit" class="btn btn-primary px-4" style="border-radius:10px;">ค้นหา</button>
                <?php if ($search !== ''): ?>
                    <a href="not_synced.php?filter=<?= $filter ?>" class="btn btn-outline-secondary" style="border-radius:10px;">ล้าง</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ── Bulk Control Card ──────────────────────────────────── -->
        <div class="bulk-card">

            <!-- Row 1: By Platform -->
            <div class="bulk-row">
                <span class="bulk-label">By Platform</span>

                <?php if ($filter === 'all'): ?>
                    <select id="bulk-platform-select" class="form-select form-select-sm" style="max-width:210px;">
                        <option value="">-- เลือก Platform --</option>
                        <option value="shopee">🧡 Shopee (<?= $cntShopee ?> รายการ)</option>
                        <option value="lazada">💙 Lazada (<?= $cntLazada ?> รายการ)</option>
                        <option value="tiktok">🎵 TikTok (<?= $cntTiktok ?> รายการ)</option>
                        <option value="woocommerce">🛒 WooCommerce (<?= $cntWoo ?> รายการ)</option>
                    </select>
                <?php else: ?>
                    <?php $curMeta = $platformMeta[$filter]; ?>
                    <span class="fw-bold" style="color:<?= $curMeta['color'] ?>"><?= $curMeta['icon'] ?> <?= $curMeta['name'] ?></span>
                    <span class="text-muted small">พบ <strong id="platform-count"><?= number_format($cntByFilter[$filter]) ?></strong> รายการที่ยังไม่ Sync</span>
                <?php endif; ?>

                <div class="ms-auto d-flex gap-2">
                    <button class="btn btn-success" id="btn-platform-enable">✅ เปิดทั้งหมด</button>
                    <button class="btn btn-danger"  id="btn-platform-disable">❌ ปิดทั้งหมด</button>
                </div>
            </div>

            <!-- Row 2: By ร้านค้า -->
            <div class="bulk-row">
                <span class="bulk-label">By ร้านค้า</span>

                <?php if ($filter === 'all'): ?>
                    <select id="shop-platform-select" class="form-select form-select-sm" style="max-width:180px;">
                        <option value="">-- Platform --</option>
                        <option value="shopee">🧡 Shopee</option>
                        <option value="lazada">💙 Lazada</option>
                        <option value="tiktok">🎵 TikTok</option>
                    </select>
                    <select id="bulk-shop-select" class="form-select form-select-sm" style="max-width:240px;" disabled>
                        <option value="">-- เลือกร้านค้า --</option>
                    </select>

                <?php elseif ($filter === 'woocommerce'): ?>
                    <span class="text-muted small fst-italic">WooCommerce ไม่มีข้อมูลร้านค้า</span>

                <?php else: ?>
                    <select id="bulk-shop-select" class="form-select form-select-sm" style="max-width:280px;">
                        <option value="">-- เลือกร้านค้า --</option>
                        <?php foreach ($allShops[$filter] as $shop): ?>
                            <option value="<?= htmlspecialchars($shop) ?>"><?= htmlspecialchars($shop) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($filter !== 'woocommerce'): ?>
                    <div class="ms-auto d-flex gap-2">
                        <button class="btn btn-success" id="btn-shop-enable"  <?= $filter === 'all' ? 'disabled' : '' ?>>✅ เปิด</button>
                        <button class="btn btn-danger"  id="btn-shop-disable" <?= $filter === 'all' ? 'disabled' : '' ?>>❌ ปิด</button>
                    </div>
                <?php endif; ?>
            </div>

        </div>
        <!-- ── / Bulk Control Card ────────────────────────────────── -->

        <!-- Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center"
                 style="background:#fff;border-bottom:1px solid #f1f5f9;border-radius:16px 16px 0 0;padding:1rem 1.5rem;">
                <h6 class="mb-0 fw-bold text-muted">
                    แสดง <?= number_format($totalRows) ?> รายการ
                    <?php if ($search !== ''): ?>
                        <span class="text-primary ms-2"><small>ค้นหา: "<?= htmlspecialchars($search) ?>"</small></span>
                    <?php endif; ?>
                </h6>
                <small class="text-muted">หน้า <?= $page ?> / <?= $totalPages ?></small>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th width="60">Sync</th>
                            <th>Platform</th>
                            <th>ร้านค้า</th>
                            <th>SKU</th>
                            <th>ชื่อสินค้า</th>
                            <th>สถานะ</th>
                            <th>Sync ล่าสุด</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pagedProducts) > 0): ?>
                            <?php foreach ($pagedProducts as $row): ?>
                                <?php $meta = $platformMeta[$row['platform']]; ?>
                                <tr id="row-<?= htmlspecialchars($row['platform'] . '-' . $row['id']) ?>">
                                    <td>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input sync-toggle" type="checkbox"
                                                data-id="<?= htmlspecialchars($row['id']) ?>"
                                                data-url="<?= $row['update_url'] ?>"
                                                data-rowkey="<?= htmlspecialchars($row['platform'] . '-' . $row['id']) ?>"
                                                <?= $row['is_sync_active'] ? 'checked' : '' ?>>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge-platform" style="background:<?= $meta['color'] ?>;color:#fff;">
                                            <?= $meta['icon'] ?> <?= $meta['name'] ?>
                                        </span>
                                    </td>
                                    <td class="fw-medium small"><?= htmlspecialchars($row['shop_name'] ?? '-') ?></td>
                                    <td class="text-primary fw-medium"><?= htmlspecialchars($row['seller_sku'] ?? '-') ?></td>
                                    <td class="text-truncate" style="max-width:220px;" title="<?= htmlspecialchars($row['pname'] ?? '') ?>">
                                        <?= htmlspecialchars($row['pname'] ?? '-') ?>
                                    </td>
                                    <td>
                                        <?php if (empty($row['last_sync'])): ?>
                                            <span class="badge-never">ยังไม่เคย Sync</span>
                                        <?php else: ?>
                                            <span class="badge-disabled">Sync ถูกปิด</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted small">
                                        <?= $row['last_sync'] ? date('d/m/y H:i', strtotime($row['last_sync'])) : '-' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    ไม่พบสินค้าที่ยังไม่ได้ Sync 🎉
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center" style="border-radius:0 0 16px 16px;">
                    <small class="text-muted">
                        แสดง <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalRows) ?> จาก <?= number_format($totalRows) ?>
                    </small>
                    <ul class="pagination pagination-sm mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">‹</a></li>
                        <?php endif; ?>
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">›</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const currentFilter = '<?= $filter ?>';
        const allShops      = <?= json_encode($allShops) ?>;
        const platformNames = {
            shopee: 'Shopee', lazada: 'Lazada',
            tiktok: 'TikTok', woocommerce: 'WooCommerce'
        };
        const platformCounts = {
            shopee: <?= $cntShopee ?>, lazada: <?= $cntLazada ?>,
            tiktok: <?= $cntTiktok ?>, woocommerce: <?= $cntWoo ?>
        };

        // ── Per-row toggle ───────────────────────────────────────────
        document.querySelectorAll('.sync-toggle').forEach(toggle => {
            toggle.addEventListener('change', function() {
                const id     = this.dataset.id;
                const url    = this.dataset.url;
                const rowKey = this.dataset.rowkey;
                const active = this.checked;
                const row    = document.getElementById('row-' + rowKey);
                this.disabled = true;

                fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id, is_sync_active: active })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (active) {
                            row.style.transition = 'opacity 0.4s';
                            row.style.opacity    = '0.3';
                            setTimeout(() => row.remove(), 450);
                            const el = document.getElementById('platform-count');
                            if (el) el.textContent = Math.max(0, parseInt(el.textContent) - 1);
                        }
                    } else {
                        alert('ผิดพลาด: ' + (data.error || 'Unknown'));
                        this.checked = !active;
                    }
                })
                .catch(() => { alert('เชื่อมต่อไม่สำเร็จ'); this.checked = !active; })
                .finally(() => this.disabled = false);
            });
        });

        // ── Helper: call bulk API ────────────────────────────────────
        function callBulk(platform, shopName, isActive, btns, onDone) {
            btns.forEach(b => { b.disabled = true; b.dataset.orig = b.textContent; b.textContent = 'กำลังดำเนินการ...'; });
            const body = { platform, is_sync_active: isActive };
            if (shopName) body.shop_name = shopName;

            fetch('update_bulk_sync.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) onDone(data.affected);
                else alert('ผิดพลาด: ' + (data.error || 'Unknown'));
            })
            .catch(() => alert('เชื่อมต่อไม่สำเร็จ'))
            .finally(() => btns.forEach(b => { b.disabled = false; b.textContent = b.dataset.orig; }));
        }

        // ── By Platform ──────────────────────────────────────────────
        const btnPlatformEnable  = document.getElementById('btn-platform-enable');
        const btnPlatformDisable = document.getElementById('btn-platform-disable');
        const bulkPlatformSelect = document.getElementById('bulk-platform-select');

        function getPlatform() {
            return currentFilter !== 'all' ? currentFilter : (bulkPlatformSelect?.value || '');
        }

        function bulkByPlatform(isActive) {
            const p = getPlatform();
            if (!p) { alert('กรุณาเลือก Platform ก่อน'); return; }
            const count = platformCounts[p] ?? '?';
            const name  = platformNames[p];
            const label = isActive ? 'เปิด' : 'ปิด';
            if (!confirm(`${label} Sync ทั้งหมด ${count} รายการของ ${name}?`)) return;
            callBulk(p, null, isActive, [btnPlatformEnable, btnPlatformDisable], () => location.reload());
        }

        btnPlatformEnable.addEventListener('click',  () => bulkByPlatform(true));
        btnPlatformDisable.addEventListener('click', () => bulkByPlatform(false));

        // ── By Shop ──────────────────────────────────────────────────
        const shopPlatformSelect = document.getElementById('shop-platform-select');
        const bulkShopSelect     = document.getElementById('bulk-shop-select');
        const btnShopEnable      = document.getElementById('btn-shop-enable');
        const btnShopDisable     = document.getElementById('btn-shop-disable');

        // เมื่อ filter=all: อัปเดต shop dropdown เมื่อเลือก platform
        if (shopPlatformSelect && bulkShopSelect) {
            shopPlatformSelect.addEventListener('change', function() {
                const p = this.value;
                const shops = allShops[p] || [];
                bulkShopSelect.innerHTML = '<option value="">-- เลือกร้านค้า --</option>';
                shops.forEach(s => {
                    const opt = document.createElement('option');
                    opt.value = opt.textContent = s;
                    bulkShopSelect.appendChild(opt);
                });
                bulkShopSelect.disabled = !p;
                if (btnShopEnable)  btnShopEnable.disabled  = !p;
                if (btnShopDisable) btnShopDisable.disabled = !p;
            });
        }

        function getShopPlatform() {
            return currentFilter !== 'all' ? currentFilter : (shopPlatformSelect?.value || '');
        }

        function bulkByShop(isActive) {
            if (!btnShopEnable) return;
            const p    = getShopPlatform();
            const shop = bulkShopSelect?.value || '';
            if (!p)    { alert('กรุณาเลือก Platform ก่อน'); return; }
            if (!shop) { alert('กรุณาเลือกร้านค้าก่อน'); return; }
            const label = isActive ? 'เปิด' : 'ปิด';
            if (!confirm(`${label} Sync ทั้งหมดของร้าน "${shop}"?`)) return;
            callBulk(p, shop, isActive, [btnShopEnable, btnShopDisable], () => location.reload());
        }

        btnShopEnable?.addEventListener('click',  () => bulkByShop(true));
        btnShopDisable?.addEventListener('click', () => bulkByShop(false));
    });
    </script>
</body>

</html>
