<?php
// $sidebar_active = 'dashboard' | 'active' | 'logs' | 'woocommerce'
$sidebar_active = $sidebar_active ?? 'dashboard';

$nav_items = [
    'dashboard'    => ['href' => 'index.php',        'label' => '🏠 แดชบอร์ด'],
    'active'       => ['href' => 'active.php',        'label' => '✅ เปิดใช้งาน Sync'],
    'not_synced'   => ['href' => 'not_synced.php',   'label' => '⏸ ยังไม่ได้ Sync'],
    'logs'         => ['href' => 'logs.php',          'label' => '📭 ประวัติการ Sync'],
    'shopee_errors' => ['href' => 'shopee_errors.php', 'label' => '🚨 Shopee Error Monitor'],
    'lazada_errors' => ['href' => 'lazada_errors.php', 'label' => '🚨 Lazada Error Monitor'],
    'tiktok_errors' => ['href' => 'tiktok_errors.php', 'label' => '🚨 TikTok Error Monitor'],
    'iscode_stock' => ['href' => 'iscode_stock.php',  'label' => '🔍 ตรวจสอบสต็อค ISCODE'],
    'woocommerce'  => ['href' => 'woocommerce.php',   'label' => '🛒 WooCommerce'],
];
?>
<div class="sidebar">
    <div class="sidebar-header">📦 StockSync Pk</div>
    <nav class="mt-2">
        <?php foreach ($nav_items as $key => $item): ?>
            <a href="<?= $item['href'] ?>" class="nav-link <?= $sidebar_active === $key ? 'active' : '' ?>">
                <?= $item['label'] ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
