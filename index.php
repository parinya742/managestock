<?php
require_once __DIR__ . '/db.php';

$platform = $_GET['platform'] ?? 'shopee';
if (!in_array($platform, ['shopee', 'lazada', 'tiktok'])) {
    $platform = 'shopee';
}

$search_sku = trim($_GET['sku'] ?? '');
$selected_shop = trim($_GET['shop'] ?? '');
$products = [];

// Fetch unique shops
$shops = [];
try {
    if ($platform === 'shopee') {
        $shop_sql = "SELECT DISTINCT shop_name FROM shopee_product_mapping WHERE shop_name IS NOT NULL ORDER BY shop_name ASC";
    } elseif ($platform === 'lazada') {
        $shop_sql = "SELECT DISTINCT shop_name FROM lazada_product_mapping WHERE shop_name IS NOT NULL ORDER BY shop_name ASC";
    } elseif ($platform === 'tiktok') {
        $shop_sql = "SELECT DISTINCT shop_name FROM tiktok_product_items WHERE shop_name IS NOT NULL ORDER BY shop_name ASC";
    }
    $shops = $pdo->query($shop_sql)->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
}

if ($search_sku !== '' || $selected_shop !== '') {
    $where_clauses = [];
    $params = [];
    if ($search_sku !== '') {
        $where_clauses[] = "seller_sku ILIKE :sku";
        $params[':sku'] = '%' . $search_sku . '%';
    }
    if ($selected_shop !== '') {
        $where_clauses[] = "shop_name = :shop";
        $params[':shop'] = $selected_shop;
    }
    $where_sql = implode(" AND ", $where_clauses);

    if ($platform === 'shopee') {
        $sql = "SELECT id, shop_name, item_id, model_id, seller_sku, item_name, is_sync_active, last_sync, current_stock 
                FROM shopee_product_mapping WHERE $where_sql ORDER BY shop_name ASC, seller_sku ASC";
    } elseif ($platform === 'lazada') {
        $sql = "SELECT id, shop_name, item_id, sku_id, seller_sku, item_name, is_sync_active, last_sync, current_stock 
                FROM lazada_product_mapping WHERE $where_sql ORDER BY shop_name ASC, seller_sku ASC";
    } elseif ($platform === 'tiktok') {
        $sql = "SELECT sku_id AS id, shop_name, product_id, sku_id, seller_sku, title AS item_name, is_sync_active, last_sync, quantity AS current_stock 
                FROM tiktok_product_items WHERE $where_sql ORDER BY shop_name ASC, seller_sku ASC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch bulk sync stats for current platform
$platformTables = [
    'shopee' => 'shopee_product_mapping',
    'lazada' => 'lazada_product_mapping',
    'tiktok' => 'tiktok_product_items',
];
$platformTable = $platformTables[$platform];
$sync_total  = (int)$pdo->query("SELECT COUNT(*) FROM $platformTable")->fetchColumn();
$sync_active = (int)$pdo->query("SELECT COUNT(*) FROM $platformTable WHERE is_sync_active = true")->fetchColumn();

$platformConfig = [
    'shopee' => ['name' => 'Shopee', 'icon' => '🧡', 'color' => '#ee4d2d', 'syncClass' => 'sync-shopee', 'updateUrl' => 'update_sync.php', 'k1' => 'item_id', 'k2' => 'model_id', 'l1' => 'Item ID', 'l2' => 'Model ID'],
    'lazada' => ['name' => 'Lazada', 'icon' => '💙', 'color' => '#0f136d', 'syncClass' => 'sync-lazada', 'updateUrl' => 'update_lazada_sync.php', 'k1' => 'item_id', 'k2' => 'sku_id', 'l1' => 'Item ID', 'l2' => 'SKU ID'],
    'tiktok' => ['name' => 'TikTok', 'icon' => '🎵', 'color' => '#010101', 'syncClass' => 'sync-tiktok', 'updateUrl' => 'update_tiktok_sync.php', 'k1' => 'product_id', 'k2' => 'sku_id', 'l1' => 'Product ID', 'l2' => 'SKU ID']
];
$cfg = $platformConfig[$platform];
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $cfg['name'] ?> Management | Stock Sync</title>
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

        /* Sidebar Styles */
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

        /* Main Content */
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

        .card-header {
            background: #fff;
            border-bottom: 1px solid #f1f5f9;
            padding: 1.25rem 1.5rem;
            border-radius: 16px 16px 0 0 !important;
        }

        /* Platform Tabs */
        .platform-tabs {
            display: flex;
            gap: 10px;
            background: #fff;
            padding: 8px;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            width: fit-content;
            margin-bottom: 2rem;
        }

        .p-tab {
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

        .p-tab:hover {
            background: #f8fafc;
            color: #334155;
        }

        .p-tab.active-shopee {
            background: var(--shopee-color);
            color: #fff;
        }

        .p-tab.active-lazada {
            background: var(--lazada-color);
            color: #fff;
        }

        .p-tab.active-tiktok {
            background: var(--tiktok-color);
            color: #fff;
        }

        /* Search Bar */
        .search-wrapper {
            background: #fff;
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
        }

        .form-control,
        .form-select {
            border: 1px solid #e2e8f0;
            padding: 0.75rem 1rem;
            border-radius: 10px;
        }

        .form-control:focus,
        .form-select:focus {
            box-shadow: 0 0 0 3px rgba(66, 153, 225, 0.15);
            border-color: #a3bffa;
        }

        .btn-primary {
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 600;
        }

        /* Table Styles */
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

        .sync-active-shopee {
            background-color: rgba(238, 77, 45, 0.05) !important;
        }

        .sync-active-lazada {
            background-color: rgba(15, 19, 109, 0.05) !important;
        }

        .sync-active-tiktok {
            background-color: rgba(1, 1, 1, 0.05) !important;
        }

        /* Sync Switch */
        .form-switch .form-check-input {
            width: 2.5em;
            height: 1.25em;
            cursor: pointer;
        }

        @media (max-width: 991px) {
            .sidebar {
                left: -var(--sidebar-width);
            }

            .sidebar.show {
                left: 0;
            }

            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php $sidebar_active = 'dashboard'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4 d-flex justify-content-between align-items-center">
            <div>
                <h2 class="fw-bold mb-1">จัดการ Sync สต็อก</h2>
                <p class="text-muted">เลือกแพลตฟอร์มและค้นหาสินค้าเพื่อเปิด/ปิดระบบ</p>
            </div>
        </header>

        <div class="platform-tabs mb-3">
            <a href="index.php?platform=shopee<?= $search_sku ? '&sku=' . urlencode($search_sku) : '' ?><?= $selected_shop ? '&shop=' . urlencode($selected_shop) : '' ?>"
                class="p-tab <?= $platform === 'shopee' ? 'active-shopee' : '' ?>"><span>🧡</span> Shopee</a>
            <a href="index.php?platform=lazada<?= $search_sku ? '&sku=' . urlencode($search_sku) : '' ?><?= $selected_shop ? '&shop=' . urlencode($selected_shop) : '' ?>"
                class="p-tab <?= $platform === 'lazada' ? 'active-lazada' : '' ?>"><span>💙</span> Lazada</a>
            <a href="index.php?platform=tiktok<?= $search_sku ? '&sku=' . urlencode($search_sku) : '' ?><?= $selected_shop ? '&shop=' . urlencode($selected_shop) : '' ?>"
                class="p-tab <?= $platform === 'tiktok' ? 'active-tiktok' : '' ?>"><span>🎵</span> TikTok</a>
        </div>

        <!-- <div class="card mb-4">
            <div class="card-body p-0">
                <div class="d-flex align-items-center gap-3 px-4 py-3 border-bottom flex-wrap">
                    <span class="text-uppercase fw-bold small text-muted" style="min-width:100px;">By Platform</span>
                    <div class="me-auto">
                        <span class="fw-bold" style="color:<?= $cfg['color'] ?>"><?= $cfg['icon'] ?> <?= $cfg['name'] ?></span>
                        <span class="text-muted small ms-2">
                            Sync: <strong id="bulk-active-count"><?= $sync_active ?></strong> / <?= $sync_total ?> รายการ
                        </span>
                    </div>
                    <button class="btn btn-sm btn-success fw-medium" id="btn-enable-all" style="border-radius:8px; min-width:120px;">✅ เปิดทั้งหมด</button>
                    <button class="btn btn-sm btn-danger fw-medium"  id="btn-disable-all" style="border-radius:8px; min-width:120px;">❌ ปิดทั้งหมด</button>
                </div>
                <div class="d-flex align-items-center gap-3 px-4 py-3 flex-wrap">
                    <span class="text-uppercase fw-bold small text-muted" style="min-width:100px;">By ร้านค้า</span>
                    <select id="bulk-shop-select" class="form-select form-select-sm" style="max-width:280px; border-radius:8px;">
                        <option value="">-- เลือกร้านค้า --</option>
                        <?php foreach ($shops as $shop): ?>
                            <option value="<?= htmlspecialchars($shop) ?>"><?= htmlspecialchars($shop) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-success fw-medium" id="btn-shop-enable"  style="border-radius:8px; min-width:80px;">✅ เปิด</button>
                    <button class="btn btn-sm btn-danger fw-medium"  id="btn-shop-disable" style="border-radius:8px; min-width:80px;">❌ ปิด</button>
                </div>
            </div>
        </div> -->

        <div class="search-wrapper mb-5">
            <form method="GET" action="index.php">
                <input type="hidden" name="platform" value="<?= $platform ?>">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-muted">เลือกชื่อร้านค้า</label>
                        <select name="shop" class="form-select">
                            <option value="">ทุกร้านค้า</option>
                            <?php foreach ($shops as $shop): ?>
                                <option value="<?= htmlspecialchars($shop) ?>" <?= $selected_shop === $shop ? 'selected' : '' ?>><?= htmlspecialchars($shop) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">ค้นหารหัส SKU</label>
                        <input type="text" name="sku" class="form-control" value="<?= htmlspecialchars($search_sku) ?>" placeholder="กรอก Seller SKU...">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button class="btn btn-primary w-100" type="submit">ค้นหา</button>
                    </div>
                </div>
                <?php if ($search_sku !== '' || $selected_shop !== ''): ?>
                    <div class="mt-3">
                        <a href="index.php?platform=<?= $platform ?>" class="text-decoration-none text-muted small">✕ ล้างการค้นหา</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($search_sku !== '' || $selected_shop !== ''): ?>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">ผลการค้นหา (<?= count($products) ?> รายการ)</h5>
                    <span class="badge bg-light text-dark"><?= $cfg['name'] ?> Platform</span>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th width="80">Sync</th>
                                <th>Shop Name</th>
                                <th><?= $cfg['l1'] ?></th>
                                <th><?= $cfg['l2'] ?></th>
                                <th>Seller SKU</th>
                                <th>Item Name</th>
                                <th class="text-center">Stock</th>
                                <th>Last Sync</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($products) > 0): ?>
                                <?php foreach ($products as $row): ?>
                                    <tr id="row-<?= htmlspecialchars($row['id']) ?>" data-shop="<?= htmlspecialchars($row['shop_name']) ?>" class="<?= $row['is_sync_active'] ? 'sync-active-' . $platform : '' ?>">
                                        <td>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input sync-toggle" type="checkbox" data-id="<?= htmlspecialchars($row['id']) ?>" <?= $row['is_sync_active'] ? 'checked' : '' ?>>
                                            </div>
                                        </td>
                                        <td class="fw-bold"><?= htmlspecialchars($row['shop_name']) ?></td>
                                        <td class="small"><?= htmlspecialchars($row[$cfg['k1']]) ?></td>
                                        <td class="small"><?= htmlspecialchars($row[$cfg['k2']]) ?></td>
                                        <td class="text-primary fw-medium"><?= htmlspecialchars($row['seller_sku']) ?></td>
                                        <td class="text-truncate" style="max-width: 250px;" title="<?= htmlspecialchars($row['item_name']) ?>"><?= htmlspecialchars($row['item_name']) ?></td>
                                        <td class="fw-bold text-center"><?= htmlspecialchars($row['current_stock'] ?? '0') ?></td>
                                        <td class="text-muted small"><?= $row['last_sync'] ? date('d/m H:i', strtotime($row['last_sync'])) : '-' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">ไม่พบสินค้าที่คุณกำลังมองหา</td>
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
            const updateUrl     = '<?= $cfg['updateUrl'] ?>';
            const platformClass = 'sync-active-<?= $platform ?>';
            const platform      = '<?= $platform ?>';
            const platformName  = '<?= $cfg['name'] ?>';
            const syncTotal     = <?= $sync_total ?>;
            const activeCount   = document.getElementById('bulk-active-count');

            // ── Per-row toggle ──────────────────────────────────────
            document.querySelectorAll('.sync-toggle').forEach(toggle => {
                toggle.addEventListener('change', function() {
                    const id     = this.dataset.id;
                    const active = this.checked;
                    const row    = document.getElementById('row-' + id);
                    this.disabled = true;

                    fetch(updateUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id: id, is_sync_active: active })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            row.classList.toggle(platformClass, active);
                            const cur = parseInt(activeCount.textContent) || 0;
                            activeCount.textContent = active ? cur + 1 : Math.max(0, cur - 1);
                        } else {
                            alert('ผิดพลาด: ' + (data.error || 'Unknown'));
                            this.checked = !active;
                        }
                    })
                    .catch(() => { alert('เชื่อมต่อไม่สำเร็จ'); this.checked = !active; })
                    .finally(() => this.disabled = false);
                });
            });

            // ── Helper: call bulk API then update visible rows ───────
            function callBulk(isActive, shopName, btn1, btn2, onSuccess) {
                btn1.disabled = btn2.disabled = true;
                const origText1 = btn1.textContent;
                const origText2 = btn2.textContent;
                btn1.textContent = btn2.textContent = 'กำลังดำเนินการ...';

                const body = { platform, is_sync_active: isActive };
                if (shopName) body.shop_name = shopName;

                fetch('update_bulk_sync.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(body)
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        onSuccess(data.affected);
                    } else {
                        alert('ผิดพลาด: ' + (data.error || 'Unknown'));
                    }
                })
                .catch(() => alert('เชื่อมต่อไม่สำเร็จ'))
                .finally(() => {
                    btn1.disabled = btn2.disabled = false;
                    btn1.textContent = origText1;
                    btn2.textContent = origText2;
                });
            }

            // ── By Platform ─────────────────────────────────────────
            const btnEnable  = document.getElementById('btn-enable-all');
            const btnDisable = document.getElementById('btn-disable-all');

            function bulkByPlatform(isActive) {
                const label = isActive ? 'เปิด' : 'ปิด';
                if (!confirm(`${label} Sync ทั้งหมด ${syncTotal} รายการของ ${platformName}?`)) return;
                callBulk(isActive, null, btnEnable, btnDisable, () => {
                    activeCount.textContent = isActive ? syncTotal : 0;
                    document.querySelectorAll('.sync-toggle').forEach(t => {
                        t.checked = isActive;
                        const row = document.getElementById('row-' + t.dataset.id);
                        if (row) row.classList.toggle(platformClass, isActive);
                    });
                });
            }

            btnEnable.addEventListener('click',  () => bulkByPlatform(true));
            btnDisable.addEventListener('click', () => bulkByPlatform(false));

            // ── By Shop ─────────────────────────────────────────────
            const shopSelect   = document.getElementById('bulk-shop-select');
            const btnShopOn    = document.getElementById('btn-shop-enable');
            const btnShopOff   = document.getElementById('btn-shop-disable');

            function bulkByShop(isActive) {
                const shop = shopSelect.value;
                if (!shop) { alert('กรุณาเลือกร้านค้าก่อน'); return; }
                const label = isActive ? 'เปิด' : 'ปิด';
                if (!confirm(`${label} Sync ทั้งหมดของร้าน "${shop}"?`)) return;
                callBulk(isActive, shop, btnShopOn, btnShopOff, (affected) => {
                    let delta = 0;
                    document.querySelectorAll(`tr[data-shop="${CSS.escape(shop)}"] .sync-toggle`).forEach(t => {
                        if (t.checked !== isActive) delta += isActive ? 1 : -1;
                        t.checked = isActive;
                        const row = document.getElementById('row-' + t.dataset.id);
                        if (row) row.classList.toggle(platformClass, isActive);
                    });
                    const cur = parseInt(activeCount.textContent) || 0;
                    activeCount.textContent = Math.max(0, cur + delta);
                });
            }

            btnShopOn.addEventListener('click',  () => bulkByShop(true));
            btnShopOff.addEventListener('click', () => bulkByShop(false));
        });
    </script>
</body>

</html>