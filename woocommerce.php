<?php
require_once __DIR__ . '/db.php';

$search_sku = trim($_GET['sku'] ?? '');
$filter_status = $_GET['post_status'] ?? '';
$filter_sync = $_GET['sync'] ?? '';

$perPage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));

// Build WHERE
$where_clauses = [];
$params = [];
if ($search_sku !== '') {
    $where_clauses[] = "sku ILIKE :sku";
    $params[':sku'] = '%' . $search_sku . '%';
}
if ($filter_status !== '') {
    $where_clauses[] = "post_status = :post_status";
    $params[':post_status'] = $filter_status;
}
if ($filter_sync === 'active') {
    $where_clauses[] = "is_sync_active = true";
} elseif ($filter_sync === 'inactive') {
    $where_clauses[] = "(is_sync_active = false OR is_sync_active IS NULL)";
}
$where_sql = count($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

// Count total
$count_sql = "SELECT COUNT(*) FROM woocommerce_product_mapping $where_sql";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$totalRows = (int)$count_stmt->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// Fetch data
$sql = "SELECT id, product_id, variation_id, sku, pname, stock_quantity, stock_status, post_status, is_sync_active, updated_at
        FROM woocommerce_product_mapping
        $where_sql
        ORDER BY id ASC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count active/inactive
$count_active = (int)$pdo->query("SELECT COUNT(*) FROM woocommerce_product_mapping WHERE is_sync_active = true")->fetchColumn();
$count_inactive = $totalRows - $count_active;
$count_all_total = (int)$pdo->query("SELECT COUNT(*) FROM woocommerce_product_mapping")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WooCommerce | StockSync Pk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0d6efd;
            --sidebar-width: 260px;
            --bg-light: #f4f7fe;
            --woo-color: #7f54b3;
        }

        body {
            font-family: 'Inter', -apple-system, sans-serif;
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

        .nav-link:hover { background: #f7fafc; color: var(--primary-color); }
        .nav-link.active { background: #ebf4ff; color: var(--primary-color); }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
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

        .stat-value { font-size: 1.75rem; font-weight: 700; line-height: 1.2; }
        .stat-label { color: #718096; font-size: 0.875rem; font-weight: 500; }

        .search-wrapper {
            background: #fff;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
            margin-bottom: 2rem;
        }

        .form-control, .form-select {
            border: 1px solid #e2e8f0;
            padding: 0.75rem 1rem;
            border-radius: 10px;
        }

        .form-control:focus, .form-select:focus {
            box-shadow: 0 0 0 3px rgba(127, 84, 179, 0.15);
            border-color: #b39ddb;
        }

        .btn-woo {
            background: var(--woo-color);
            color: #fff;
            border: none;
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 600;
        }

        .btn-woo:hover { background: #6a3fa0; color: #fff; }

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
            padding: 1rem 1.5rem;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
        }

        .badge-publish { background: #d1fae5; color: #065f46; }
        .badge-draft { background: #fef3c7; color: #92400e; }
        .badge-private { background: #e0e7ff; color: #3730a3; }
        .badge-trash { background: #fee2e2; color: #991b1b; }

        .badge-instock { background: #d1fae5; color: #065f46; }
        .badge-outofstock { background: #fee2e2; color: #991b1b; }
        .badge-onbackorder { background: #fef3c7; color: #92400e; }

        .sync-active-row { background-color: rgba(127, 84, 179, 0.04) !important; }

        .form-switch .form-check-input {
            width: 2.5em;
            height: 1.25em;
            cursor: pointer;
        }

        .form-check-input:checked {
            background-color: var(--woo-color);
            border-color: var(--woo-color);
        }

        @media (max-width: 991px) {
            .main-content { margin-left: 0; }
        }
    </style>
</head>

<body>
    <?php $sidebar_active = 'woocommerce'; include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <header class="mb-4">
            <h2 class="fw-bold mb-1">🛒 WooCommerce Product Mapping</h2>
            <p class="text-muted">จัดการการ Sync สต็อกสินค้า WooCommerce</p>
        </header>

        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(127,84,179,0.1); color: #7f54b3;">🛒</div>
                    <div class="stat-value"><?= number_format($count_all_total) ?></div>
                    <div class="stat-label">สินค้าทั้งหมด</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(16,185,129,0.1); color: #059669;">✅</div>
                    <div class="stat-value"><?= number_format($count_active) ?></div>
                    <div class="stat-label">Sync Active</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(239,68,68,0.1); color: #dc2626;">❌</div>
                    <div class="stat-value"><?= number_format($count_inactive) ?></div>
                    <div class="stat-label">Sync Inactive</div>
                </div>
            </div>
        </div>

        <div class="search-wrapper">
            <form method="GET" action="woocommerce.php">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-muted">ค้นหา SKU</label>
                        <input type="text" name="sku" class="form-control" value="<?= htmlspecialchars($search_sku) ?>" placeholder="กรอก SKU...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-muted">Post Status</label>
                        <select name="post_status" class="form-select">
                            <option value="">ทั้งหมด</option>
                            <option value="publish" <?= $filter_status === 'publish' ? 'selected' : '' ?>>Publish</option>
                            <option value="draft" <?= $filter_status === 'draft' ? 'selected' : '' ?>>Draft</option>
                            <option value="private" <?= $filter_status === 'private' ? 'selected' : '' ?>>Private</option>
                            <option value="trash" <?= $filter_status === 'trash' ? 'selected' : '' ?>>Trash</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-muted">สถานะ Sync</label>
                        <select name="sync" class="form-select">
                            <option value="">ทั้งหมด</option>
                            <option value="active" <?= $filter_sync === 'active' ? 'selected' : '' ?>>✅ Active</option>
                            <option value="inactive" <?= $filter_sync === 'inactive' ? 'selected' : '' ?>>❌ Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button class="btn btn-woo w-100" type="submit">ค้นหา</button>
                        <?php if ($search_sku !== '' || $filter_status !== '' || $filter_sync !== ''): ?>
                            <a href="woocommerce.php" class="btn btn-outline-secondary w-100">ล้าง</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">พบ <?= number_format($totalRows) ?> รายการ</h6>
                <small class="text-muted">หน้า <?= $page ?> / <?= $totalPages ?></small>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th width="60">Sync</th>
                            <th>Product ID</th>
                            <th>Variation ID</th>
                            <th>SKU</th>
                            <th>ชื่อสินค้า</th>
                            <th class="text-center">Stock Qty</th>
                            <th>Stock Status</th>
                            <th>Post Status</th>
                            <th>Updated At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($products) > 0): ?>
                            <?php foreach ($products as $row): ?>
                                <tr id="row-<?= $row['id'] ?>" class="<?= $row['is_sync_active'] ? 'sync-active-row' : '' ?>">
                                    <td>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input sync-toggle" type="checkbox"
                                                data-id="<?= $row['id'] ?>"
                                                <?= $row['is_sync_active'] ? 'checked' : '' ?>>
                                        </div>
                                    </td>
                                    <td class="small text-muted"><?= htmlspecialchars($row['product_id']) ?></td>
                                    <td class="small text-muted"><?= $row['variation_id'] ? htmlspecialchars($row['variation_id']) : '-' ?></td>
                                    <td class="text-primary fw-medium"><?= htmlspecialchars($row['sku'] ?? '-') ?></td>
                                    <td class="text-truncate" style="max-width: 240px;" title="<?= htmlspecialchars($row['pname'] ?? '') ?>"><?= htmlspecialchars($row['pname'] ?? '-') ?></td>
                                    <td class="fw-bold text-center"><?= number_format((float)($row['stock_quantity'] ?? 0)) ?></td>
                                    <td>
                                        <?php
                                        $ss = $row['stock_status'] ?? '';
                                        $ss_class = match($ss) {
                                            'instock' => 'badge-instock',
                                            'outofstock' => 'badge-outofstock',
                                            'onbackorder' => 'badge-onbackorder',
                                            default => 'bg-light text-muted'
                                        };
                                        ?>
                                        <span class="badge <?= $ss_class ?> rounded-pill px-2 py-1"><?= htmlspecialchars($ss ?: '-') ?></span>
                                    </td>
                                    <td>
                                        <?php
                                        $ps = $row['post_status'] ?? '';
                                        $ps_class = match($ps) {
                                            'publish' => 'badge-publish',
                                            'draft' => 'badge-draft',
                                            'private' => 'badge-private',
                                            'trash' => 'badge-trash',
                                            default => 'bg-light text-muted'
                                        };
                                        ?>
                                        <span class="badge <?= $ps_class ?> rounded-pill px-2 py-1"><?= htmlspecialchars($ps ?: '-') ?></span>
                                    </td>
                                    <td class="text-muted small"><?= $row['updated_at'] ? date('d/m/y H:i', strtotime($row['updated_at'])) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">ไม่พบสินค้าที่ตรงกับเงื่อนไข</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                    <small class="text-muted">แสดง <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalRows) ?> จาก <?= number_format($totalRows) ?></small>
                    <ul class="pagination pagination-sm mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">‹</a>
                            </li>
                        <?php endif; ?>
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">›</a>
                            </li>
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
                    const active = this.checked;
                    const row = document.getElementById('row-' + id);
                    this.disabled = true;

                    fetch('update_woocommerce_sync.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ id: id, is_sync_active: active })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                row.classList.toggle('sync-active-row', active);
                            } else {
                                alert('ผิดพลาด: ' + (data.error || 'Unknown'));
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
