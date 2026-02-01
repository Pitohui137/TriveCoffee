<?php
require_once '../config/koneksi.php';
checkRole(['manager']); 

// --- 1. SETUP PARAMETER & CHART MODE ---
// Default mode = '24h'
$mode = $_GET['mode'] ?? '24h';
$limit_opt = $_GET['limit'] ?? 'all'; 

// Tentukan Rentang Tanggal Berdasarkan Mode Grafik
if (isset($_GET['tgl_awal']) && isset($_GET['tgl_akhir']) && !isset($_GET['mode'])) {
    // Jika user filter manual lewat date picker
    $mode = 'custom';
    $tgl_awal = $_GET['tgl_awal'];
    $tgl_akhir = $_GET['tgl_akhir'];
} else {
    // Jika via tombol preset (24h, 1w, 1m)
    $tgl_akhir = date('Y-m-d'); // Sampai hari ini
    
    if ($mode == '24h') {
        $tgl_awal = date('Y-m-d'); // Hari ini saja
    } elseif ($mode == '1w') {
        $tgl_awal = date('Y-m-d', strtotime('-6 days'));
    } elseif ($mode == '1m') {
        $tgl_awal = date('Y-m-d', strtotime('-29 days'));
    } else {
        // Fallback
        $tgl_awal = date('Y-m-d');
    }
}

// Logic Limit SQL untuk Tabel
$sql_limit = "";
if ($limit_opt !== 'all') {
    $sql_limit = "LIMIT " . (int)$limit_opt;
}

// --- 2. LOGIKA DATA CHART (PROPER ZERO-FILLING) ---
$labels_chart = [];
$values_chart = [];
$total_omset_periode = 0;

if ($mode == '24h') {
    // --- MODE 24 JAM (Per Jam) ---
    $data_template = [];
    for ($i = 0; $i < 24; $i++) {
        $key = str_pad($i, 2, '0', STR_PAD_LEFT) . ":00";
        $data_template[$key] = 0;
    }

    $stmt_chart = $koneksi->prepare("
        SELECT DATE_FORMAT(order_date, '%H:00') as jam, SUM(total_harga) as total 
        FROM orders 
        WHERE status_pembayaran = 'Paid' 
        AND DATE(order_date) = ?
        GROUP BY jam
    ");
    $stmt_chart->execute([$tgl_awal]);
    $raw_data = $stmt_chart->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach ($data_template as $jam => $val) {
        $labels_chart[] = $jam;
        $amount = $raw_data[$jam] ?? 0;
        $values_chart[] = $amount;
        $total_omset_periode += $amount;
    }

} else {
    // --- MODE HARIAN (1W, 1M, Custom) ---
    $data_template = [];
    $period = new DatePeriod(
        new DateTime($tgl_awal),
        new DateInterval('P1D'),
        (new DateTime($tgl_akhir))->modify('+1 day')
    );
    foreach ($period as $dt) {
        $data_template[$dt->format('Y-m-d')] = 0;
    }

    $stmt_chart = $koneksi->prepare("
        SELECT DATE(order_date) as tgl, SUM(total_harga) as total 
        FROM orders 
        WHERE status_pembayaran = 'Paid' 
        AND DATE(order_date) BETWEEN ? AND ?
        GROUP BY tgl
    ");
    $stmt_chart->execute([$tgl_awal, $tgl_akhir]);
    $raw_data = $stmt_chart->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach ($data_template as $tgl => $val) {
        $labels_chart[] = date('d M', strtotime($tgl));
        $amount = $raw_data[$tgl] ?? 0;
        $values_chart[] = $amount;
        $total_omset_periode += $amount;
    }
}

// --- 3. STATISTIK OVERVIEW ---
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$month_start = date('Y-m-01');

$pdpt_today = $koneksi->query("SELECT SUM(total_harga) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date)='$today'")->fetchColumn() ?: 0;
$pdpt_yesterday = $koneksi->query("SELECT SUM(total_harga) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date)='$yesterday'")->fetchColumn() ?: 0;

$persen = 0; $tanda = '';
if($pdpt_yesterday > 0) {
    $persen = (($pdpt_today - $pdpt_yesterday) / $pdpt_yesterday) * 100;
} elseif($pdpt_today > 0) { $persen = 100; }
$tanda = ($persen >= 0) ? '+' : '';

$pdpt_month = $koneksi->query("SELECT SUM(total_harga) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date) BETWEEN '$month_start' AND '$today'")->fetchColumn() ?: 0;
$pdpt_all = $koneksi->query("SELECT SUM(total_harga) FROM orders WHERE status_pembayaran='Paid'")->fetchColumn() ?: 0;
$transaksi_today = $koneksi->query("SELECT COUNT(*) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date)='$today'")->fetchColumn();

$stmt_terlaris = $koneksi->prepare("SELECT m.nama_menu, SUM(oi.quantity) as total_qty FROM order_items oi JOIN orders o ON oi.order_id = o.order_id JOIN menu m ON oi.menu_id = m.menu_id WHERE o.status_pembayaran = 'Paid' AND DATE(o.order_date) = ? GROUP BY m.nama_menu ORDER BY total_qty DESC LIMIT 1");
$stmt_terlaris->execute([$today]);
$terlaris = $stmt_terlaris->fetch(PDO::FETCH_ASSOC);
$nama_terlaris = $terlaris ? $terlaris['nama_menu'] : '-';
$qty_terlaris = $terlaris ? $terlaris['total_qty'] . " item" : "";

// --- 4. QUERY UTAMA TABEL ---
$stmt_list = $koneksi->prepare("
    SELECT o.order_id, o.order_date, o.total_harga, o.status_pembayaran, o.alasan_batal,
           u.nama as nama_pelanggan,
           GROUP_CONCAT(CONCAT('[ID:', m.menu_id, '] ', oi.quantity, 'x ', m.nama_menu) SEPARATOR ' <br> ') AS items_detail
    FROM orders o
    JOIN users u ON o.user_id = u.user_id
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN menu m ON oi.menu_id = m.menu_id
    WHERE DATE(o.order_date) BETWEEN ? AND ?
    GROUP BY o.order_id 
    ORDER BY o.order_date DESC
    $sql_limit
");
$stmt_list->execute([$tgl_awal, $tgl_akhir]);
$laporan = $stmt_list->fetchAll(PDO::FETCH_ASSOC);

// --- 5. EKSPOR EXCEL ---
if (isset($_GET['export']) && $_GET['export'] == 'xls') {
    $stmt_ex = $koneksi->prepare("SELECT o.order_id, o.order_date, o.total_harga, o.status_pembayaran, u.nama as nama_pelanggan, GROUP_CONCAT(CONCAT('[ID:', m.menu_id, '] ', oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') AS items_detail FROM orders o JOIN users u ON o.user_id = u.user_id JOIN order_items oi ON o.order_id = oi.order_id JOIN menu m ON oi.menu_id = m.menu_id WHERE DATE(o.order_date) BETWEEN ? AND ? GROUP BY o.order_id ORDER BY o.order_date DESC");
    $stmt_ex->execute([$tgl_awal, $tgl_akhir]);
    $data_ex = $stmt_ex->fetchAll(PDO::FETCH_ASSOC);

    header("Content-type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=Laporan_$tgl_awal.xls");
    
    echo "<h3>Laporan Penjualan ($tgl_awal s/d $tgl_akhir)</h3>";
    echo "<table border='1'><thead><tr><th>No</th><th>Tanggal</th><th>ID</th><th>Pelanggan</th><th>Detail</th><th>Status</th><th>Total</th></tr></thead><tbody>";
    $no=1; $grand_total_ex=0;
    foreach($data_ex as $r){
        $total_row = ($r['status_pembayaran'] == 'Paid') ? $r['total_harga'] : 0;
        $grand_total_ex += $total_row;
        echo "<tr><td>".$no++."</td><td>".$r['order_date']."</td><td>ORD-".$r['order_id']."</td><td>".$r['nama_pelanggan']."</td><td>".$r['items_detail']."</td><td>".$r['status_pembayaran']."</td><td>".$r['total_harga']."</td></tr>";
    }
    echo "<tr><td colspan='6' align='right'><b>TOTAL OMSET (PAID):</b></td><td><b>$grand_total_ex</b></td></tr></tbody></table>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Manajer | Trive Coffee</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../style1.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Styles Dashboard */
        .chart-section { background: #fff; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 30px; border: 1px solid #eee; position: relative; }
        .chart-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .chart-btn-group { display: flex; gap: 5px; background: #f0f0f0; padding: 4px; border-radius: 8px; }
        .chart-btn { border: none; background: transparent; padding: 6px 15px; border-radius: 6px; cursor: pointer; font-size: 0.85rem; font-weight: 600; color: #666; transition: 0.3s; }
        .chart-btn.active { background: #fff; color: var(--primary-color); box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .chart-btn:hover:not(.active) { background: #e0e0e0; }

        .filter-bar { display: flex; gap: 15px; background: #fff; padding: 20px; border-radius: 12px; align-items: flex-end; margin-bottom: 20px; flex-wrap: wrap; box-shadow: 0 2px 10px rgba(0,0,0,0.03); }
        .form-group-filter { display: flex; flex-direction: column; gap: 5px; }
        .form-group-filter label { font-size: 0.85rem; font-weight: bold; color: #555; }
        .form-control-sm { padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 0.9rem; }
        
        .badge-status { padding: 5px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: bold; color: #fff; display: inline-block; min-width: 80px; text-align: center; }
        .badge-success { background: #28a745; } .badge-danger { background: #dc3545; } .badge-secondary { background: #6c757d; }
        .row-canceled td { color: #999; } .row-canceled td.amount { text-decoration: line-through; }
        
        @media print {
            body { background: #fff; color: #000; }
            header, .filter-bar, .chart-btn-group, .nav-menu, .no-print { display: none !important; }
            .dashboard-main { width: 100%; max-width: 100%; padding: 0; margin: 0; }
            .chart-section, .stat-card { border: 1px solid #ccc; box-shadow: none; page-break-inside: avoid; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #000 !important; padding: 5px; }
            .badge-status { border: 1px solid #000; color: #000 !important; background: none !important; }
        }
    </style>
</head>
<body>
    <header>
        <nav class="navbar section-content">
            <a href="manager.php" class="nav-logo"><h2 class="logo-text">☕ Trive Coffee</h2></a>
            <ul class="nav-menu">
                <li class="nav-item"><a href="manager.php" class="nav-link active">Laporan</a></li>
                <li class="nav-item"><a href="../admin/auth.php?logout=true" class="nav-link">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main class="section-content dashboard-main">
        <section class="dashboard-header">
            <div>
                <h1 class="section-title">Dashboard Manajer</h1>
                <p class="section-subtitle">Ringkasan performa bisnis & laporan keuangan.</p>
            </div>
        </section>

        <!-- 1. STATS OVERVIEW -->
        <section class="dashboard-stats">
            <div class="stat-card">
                <h3>Pendapatan Hari Ini</h3>
                <p class="stat-value">Rp <?= number_format($pdpt_today,0,',','.') ?></p>
                <span class="stat-desc" style="color: <?= $persen>=0?'green':'red' ?>;"><?= $tanda . number_format($persen, 1) ?>% dari kemarin</span>
            </div>
            <div class="stat-card">
                <h3>Total Bulan Ini</h3>
                <p class="stat-value">Rp <?= number_format($pdpt_month,0,',','.') ?></p>
                <span class="stat-desc">Sejak 1 <?= date('M Y') ?></span>
            </div>
            <div class="stat-card">
                <h3>Total Keseluruhan</h3>
                <p class="stat-value">Rp <?= number_format($pdpt_all,0,',','.') ?></p>
                <span class="stat-desc">Semua waktu</span>
            </div>
            <div class="stat-card">
                <h3>Transaksi Hari Ini</h3>
                <p class="stat-value"><?= $transaksi_today ?></p>
                <span class="stat-desc">Pesanan lunas</span>
            </div>
            <div class="stat-card">
                <h3>Menu Terlaris (Hari Ini)</h3>
                <p class="stat-value" style="font-size:1.3rem;"><?= htmlspecialchars($nama_terlaris) ?></p>
                <span class="stat-desc"><?= $qty_terlaris ?></span>
            </div>
        </section>

        <!-- 2. GRAFIK CHART.JS -->
        <div class="chart-section">
            <div class="chart-header">
                <h3 style="margin:0; color:#333;">Grafik Pendapatan</h3>
                <div class="chart-btn-group no-print">
                    <button onclick="window.location.href='manager.php?mode=24h'" class="chart-btn <?= $mode=='24h'?'active':'' ?>">24H</button>
                    <button onclick="window.location.href='manager.php?mode=1w'" class="chart-btn <?= $mode=='1w'?'active':'' ?>">1W</button>
                    <button onclick="window.location.href='manager.php?mode=1m'" class="chart-btn <?= $mode=='1m'?'active':'' ?>">1M</button>
                </div>
            </div>
            <div style="height: 300px; width: 100%;">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <!-- 3. FILTER BAR TABEL -->
        <form method="GET" class="filter-bar no-print">
            <div class="form-group-filter">
                <label>Dari Tanggal</label>
                <input type="date" name="tgl_awal" value="<?= $tgl_awal ?>" class="form-control-sm">
            </div>
            <div class="form-group-filter">
                <label>Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" value="<?= $tgl_akhir ?>" class="form-control-sm">
            </div>
            <div class="form-group-filter">
                <label>Limit</label>
                <select name="limit" class="form-control-sm">
                    <option value="10" <?= $limit_opt=='10'?'selected':'' ?>>10</option>
                    <option value="25" <?= $limit_opt=='25'?'selected':'' ?>>25</option>
                    <option value="50" <?= $limit_opt=='50'?'selected':'' ?>>50</option>
                    <option value="all" <?= $limit_opt=='all'?'selected':'' ?>>Semua</option>
                </select>
            </div>
            <div class="form-group-filter">
                <label>&nbsp;</label>
                <button type="submit" class="primary-button btn-sm"><i class="fas fa-filter"></i> Terapkan</button>
            </div>
            <div class="form-group-filter" style="margin-left: auto; flex-direction:row; gap:10px;">
                <label>&nbsp;</label>
                <a href="manager.php?export=xls&tgl_awal=<?= $tgl_awal ?>&tgl_akhir=<?= $tgl_akhir ?>" class="success-button btn-sm"><i class="fas fa-file-excel"></i> Export Excel</a>
                <button type="button" onclick="window.print()" class="primary-button btn-sm" style="background:#333;"><i class="fas fa-print"></i> Cetak Laporan</button>
            </div>
        </form>

        <!-- 4. TABEL DATA -->
        <section class="dashboard-section" style="padding-top:0;">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>ID Pesanan</th>
                            <th>Pelanggan</th>
                            <th width="35%">Rincian Item</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($laporan) > 0): ?>
                            <?php 
                            $no=1; 
                            foreach($laporan as $row): 
                                $badge = ''; $statusText = ''; $rowClass = ''; $reason_html = '';
                                $display_total = number_format($row['total_harga'],0,',','.');

                                if ($row['status_pembayaran'] == 'Paid') {
                                    $badge = 'badge-success'; $statusText = 'Selesai';
                                } elseif ($row['status_pembayaran'] == 'Canceled') {
                                    $badge = 'badge-danger'; $statusText = 'Batal';
                                    $rowClass = 'row-canceled';
                                    // LOGIC REASON DISINI
                                    if(!empty($row['alasan_batal'])) {
                                        $reason_html = '<div style="font-size:0.75rem; margin-top:5px; color:#dc3545; font-style:italic;">Ket: '.htmlspecialchars($row['alasan_batal']).'</div>';
                                    }
                                } else {
                                    $badge = 'badge-secondary'; $statusText = 'Unpaid';
                                }
                            ?>
                            <tr class="<?= $rowClass ?>">
                                <td><?= $no++ ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($row['order_date'])) ?></td>
                                <td style="font-weight:bold;">ORD-<?= str_pad($row['order_id'],3,'0',STR_PAD_LEFT) ?></td>
                                <td><?= htmlspecialchars($row['nama_pelanggan']) ?></td>
                                <td class="items-detail-cell" style="font-size:0.85rem;"><?= $row['items_detail'] ?></td>
                                <td class="amount" style="font-weight:bold;">Rp <?= $display_total ?></td>
                                <td>
                                    <span class="badge-status <?= $badge ?>"><?= $statusText ?></span>
                                    <?= $reason_html ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <tr style="background:#f8f9fa; border-top: 2px solid #ddd;">
                                <td colspan="5" style="text-align:right; padding: 15px; font-weight:bold;">TOTAL OMSET (PAID ONLY) PERIODE INI:</td>
                                <td colspan="2" style="padding: 15px; font-weight:bold; font-size:1.1rem; color: #28a745;">Rp <?= number_format($total_omset_periode, 0, ',', '.') ?></td>
                            </tr>
                        <?php else: ?>
                            <tr><td colspan="7" style="text-align:center; padding:20px;">Tidak ada data pada periode ini.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        // CONFIG CHART.JS
        const ctx = document.getElementById('revenueChart').getContext('2d');
        
        // Buat Gradient
        let gradient = ctx.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(40, 167, 69, 0.5)'); // Hijau transparan atas
        gradient.addColorStop(1, 'rgba(40, 167, 69, 0.0)'); // Putih bawah

        const revenueChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($labels_chart) ?>,
                datasets: [{
                    label: 'Pendapatan',
                    data: <?= json_encode($values_chart) ?>,
                    backgroundColor: gradient,
                    borderColor: '#28a745',
                    borderWidth: 2,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#28a745',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    fill: true,
                    tension: 0.4 // Garis melengkung (smooth)
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return ' Rp ' + new Intl.NumberFormat('id-ID').format(context.parsed.y);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f0f0f0', borderDash: [5, 5] },
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + new Intl.NumberFormat('id-ID', { notation: "compact" }).format(value);
                            }
                        }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>
</body>
</html>