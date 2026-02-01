<?php
require_once '../config/koneksi.php';
checkRole(['kasir']); 

$active_tab = $_GET['tab'] ?? 'unpaid';
$today = date('Y-m-d');

// Helper Format Order ID
function formatOrderID($date, $id) {
    return date('dm', strtotime($date)) . '-' . str_pad($id, 3, '0', STR_PAD_LEFT);
}

// Hitung Count untuk Navbar
$count_unpaid = $koneksi->query("SELECT COUNT(*) FROM orders WHERE DATE(order_date)='$today' AND status_pembayaran='Unpaid'")->fetchColumn();
$count_kitchen = $koneksi->query("SELECT COUNT(*) FROM orders WHERE DATE(order_date)='$today' AND status_pembayaran='Paid' AND status_pemesanan != 'Selesai'")->fetchColumn();

// Cek Low Stock (< 10)
$low_stock_count = $koneksi->query("SELECT COUNT(*) FROM menu WHERE stok < 10")->fetchColumn();
$alert_icon = ($low_stock_count > 0) ? '<span class="badge-alert">!</span>' : '';

// ==========================================================
// 1. AJAX HANDLER (JSON RESPONSE)
// ==========================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    
    // 1. Unpaid
    $unpaid = $koneksi->query("
        SELECT o.*, u.nama as nama_pelanggan, 
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR '<br>') as items_detail
        FROM orders o 
        JOIN users u ON o.user_id=u.user_id 
        JOIN order_items oi ON o.order_id=oi.order_id 
        JOIN menu m ON oi.menu_id=m.menu_id 
        WHERE DATE(o.order_date)='$today' AND o.status_pembayaran='Unpaid'
        GROUP BY o.order_id ORDER BY o.order_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // 2. Kitchen
    $kitchen = $koneksi->query("
        SELECT o.*, u.nama as nama_pelanggan, 
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR '<br>') as items_detail
        FROM orders o 
        JOIN users u ON o.user_id=u.user_id 
        JOIN order_items oi ON o.order_id=oi.order_id 
        JOIN menu m ON oi.menu_id=m.menu_id 
        WHERE DATE(o.order_date)='$today' AND o.status_pembayaran='Paid' AND o.status_pemesanan != 'Selesai'
        GROUP BY o.order_id ORDER BY FIELD(o.status_pemesanan, 'Menunggu', 'Diproses', 'Ready'), o.order_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // 3. Riwayat
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $offset = ($page - 1) * $limit;

    $riwayat = $koneksi->query("
        SELECT o.*, u.nama as nama_pelanggan,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ', ') as items_detail
        FROM orders o 
        JOIN users u ON o.user_id=u.user_id 
        JOIN order_items oi ON o.order_id=oi.order_id 
        JOIN menu m ON oi.menu_id=m.menu_id 
        WHERE DATE(o.order_date)='$today' AND (o.status_pembayaran='Paid' OR o.status_pembayaran='Canceled')
        GROUP BY o.order_id 
        ORDER BY o.order_date DESC 
        LIMIT $limit OFFSET $offset
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Format Data
    foreach($unpaid as &$r) { $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); $r['total_fmt'] = number_format($r['total_harga'],0,',','.'); }
    foreach($kitchen as &$r) { $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); }
    foreach($riwayat as &$r) { 
        $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); 
        $r['total_fmt'] = number_format($r['total_harga'],0,',','.'); 
        $r['reason'] = $r['alasan_batal'] ?? '-';
    }

    // Refresh Counts
    $count_unpaid = count($unpaid);
    $count_kitchen = count($kitchen);

    header('Content-Type: application/json');
    echo json_encode([
        'unpaid' => $unpaid, 
        'kitchen' => $kitchen,
        'riwayat' => $riwayat,
        'counts' => ['unpaid' => $count_unpaid, 'kitchen' => $count_kitchen]
    ]);
    exit;
}

// ==========================================================
// 2. ACTION HANDLER (STATUS & MENU)
// ==========================================================
$upload_dir = '../assets/image/menu/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
$msg_menu = '';

// Tambah Menu Baru
if (isset($_POST['add_menu'])) {
    $nama = sanitize($_POST['nama_menu']);
    $harga = (int)str_replace('.', '', $_POST['harga']); // Hapus titik ribuan
    $stok = (int)$_POST['stok'];
    $kategori = sanitize($_POST['kategori']);
    $gambar_db = 'assets/image/kopi.png'; 
    $upload_ok = true;

    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] == 0) {
        $ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowed_ext)) {
            $msg_menu = "<div class='alert danger-alert'>Gagal! Hanya JPG, PNG, WEBP.</div>";
            $upload_ok = false;
        } else {
            $new_filename = uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['gambar']['tmp_name'], $upload_dir . $new_filename)) {
                $gambar_db = 'assets/image/menu/' . $new_filename;
            } else {
                $msg_menu = "<div class='alert danger-alert'>Gagal upload gambar.</div>";
                $upload_ok = false;
            }
        }
    }
    if ($upload_ok) {
        $stmt = $koneksi->prepare("INSERT INTO menu (nama_menu, harga, kategori, stok, gambar) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$nama, $harga, $kategori, $stok, $gambar_db])) {
            $msg_menu = "<div class='alert success-alert'>Menu berhasil ditambahkan!</div>";
        }
    }
}

// Update Stok & Harga
if(isset($_POST['update_stock'])) { 
    $harga_clean = (int)str_replace('.', '', $_POST['harga']);
    $koneksi->prepare("UPDATE menu SET stok=?, harga=? WHERE menu_id=?")->execute([$_POST['stok'], $harga_clean, $_POST['menu_id']]); 
    redirect('kasir.php?tab=menu');
}

// Hapus Menu
if (isset($_GET['delete_menu'])) {
    $koneksi->prepare("DELETE FROM menu WHERE menu_id = ?")->execute([(int)$_GET['delete_menu']]);
    redirect('kasir.php?tab=menu');
}

// Status Actions
if (isset($_GET['action'], $_GET['order_id'])) {
    $oid = (int)$_GET['order_id'];
    $act = sanitize($_GET['action']);
    
    if ($act == 'pay') $koneksi->prepare("UPDATE orders SET status_pembayaran='Paid', status_pemesanan='Menunggu' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'cancel') $koneksi->prepare("UPDATE orders SET status_pembayaran='Canceled', status_pemesanan='Selesai', alasan_batal='Dibatalkan oleh Kasir' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'proses') $koneksi->prepare("UPDATE orders SET status_pemesanan='Diproses' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'ready') $koneksi->prepare("UPDATE orders SET status_pemesanan='Ready' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'selesai') $koneksi->prepare("UPDATE orders SET status_pemesanan='Selesai' WHERE order_id=?")->execute([$oid]);
    
    // Redirect balik ke tab asal
    $target = ($act=='pay'||$act=='cancel') ? 'unpaid' : 'kitchen';
    redirect("kasir.php?tab=$target");
}

// Initial Data Load
// Load Menu (Sorted: Low Stock First)
$data_menu = $koneksi->query("
    SELECT * FROM menu 
    ORDER BY (stok < 10) DESC, menu_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Kasir | Trive Coffee</title>
    <link rel="stylesheet" href="../style1.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <style>
        .badge { padding: 6px 12px; border-radius: 20px; color: #fff; font-size: 0.75rem; font-weight: 600; display: inline-block; }
        .bg-waiting { background: #6c757d; }
        .bg-process { background: #007bff; }
        .bg-ready { background: #ffc107; color: #333; }
        .bg-done { background: #28a745; }
        .bg-cancel { background: #dc3545; }
        
        /* Tombol Aksi Seragam */
        .btn-action { width: 100%; margin-bottom: 5px; padding: 10px; border: none; border-radius: 8px; color: white; font-weight: 600; cursor: pointer; transition: 0.2s; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; gap: 5px; }
        .btn-action:hover { opacity: 0.9; }
        .btn-pay { background: #28a745; }
        .btn-cancel { background: #dc3545; }
        .btn-process { background: #007bff; }
        .btn-ready { background: #ffc107; color: #333; }
        .btn-done { background: #17a2b8; }

        .items-cell { font-size: 0.9rem; line-height: 1.5; }
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 20px; margin-top:20px; }
        .menu-card { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 15px; text-align: center; position: relative; }
        .low-stock-alert { border: 2px solid #dc3545; }
        .stock-label { position: absolute; top:10px; right:10px; background:#dc3545; color:#fff; padding:2px 8px; font-size:0.7rem; border-radius:4px; font-weight:bold; }

        .pagination-container { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; background: #f8f9fa; padding: 10px; border-radius: 8px; }
        .pagination-controls a { padding: 8px 12px; border: 1px solid #ddd; background: white; border-radius: 4px; color: #333; text-decoration: none; margin: 0 2px; }
        .pagination-controls a.active { background: var(--primary-color); color: white; border-color: var(--primary-color); }
        .limit-select { padding: 5px; border-radius: 4px; }

        /* Navbar Badge */
        .badge-count { background: #dc3545; color: white; border-radius: 50%; padding: 2px 6px; font-size: 0.7rem; vertical-align: top; margin-left: 2px; }
        .badge-alert { background: #ffc107; color: #333; border-radius: 50%; padding: 2px 8px; font-weight:bold; font-size: 0.8rem; margin-left:5px; animation: blink 1s infinite; }
        @keyframes blink { 50% { opacity: 0.5; } }
        
        .add-menu-box { background: #fff; padding: 20px; border-radius: 8px; margin-bottom: 30px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; } .form-col { flex: 1; }
        .form-col input, .form-col select { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 5px; }
    </style>
</head>
<body>
    <header>
        <nav class="navbar section-content">
            <a href="#" class="nav-logo"><h2 class="logo-text">☕ Dashboard Kasir</h2></a>
            <ul class="nav-menu">
                <li>
                    <a href="kasir.php?tab=unpaid" class="nav-link <?= $active_tab=='unpaid'?'active':'' ?>">
                        Kasir <span id="count-unpaid" class="badge-count"><?= $count_unpaid ?></span>
                    </a>
                </li>
                <li>
                    <a href="kasir.php?tab=kitchen" class="nav-link <?= $active_tab=='kitchen'?'active':'' ?>">
                        Dapur <span id="count-kitchen" class="badge-count"><?= $count_kitchen ?></span>
                    </a>
                </li>
                <li>
                    <a href="kasir.php?tab=menu" class="nav-link <?= $active_tab=='menu'?'active':'' ?>">
                        Kelola Menu <?= $alert_icon ?>
                    </a>
                </li>
                <li><a href="auth.php?logout=true" class="nav-link">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main class="section-content dashboard-main">
        
        <!-- TAB 1: KASIR (SPLIT VIEW) -->
        <?php if($active_tab == 'unpaid'): ?>
        
        <section class="dashboard-section" style="border-left: 5px solid #007bff;">
            <h2 class="section-title-sm">1. Antrian Pembayaran Masuk</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>No. Antrian</th><th>Pelanggan</th><th>Metode</th><th>Item</th><th>Total</th><th width="150">Aksi</th></tr></thead>
                    <tbody id="tbody-unpaid">
                        <tr><td colspan="6" style="text-align:center;">Memuat data...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="dashboard-section" style="margin-top:40px; border-left: 5px solid #28a745;">
            <h2 class="section-title-sm">2. Riwayat Pembayaran Hari Ini</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr style="background:#e9ecef;"><th>No. Antrian</th><th>Pelanggan</th><th>Item</th><th>Total</th><th>Status</th></tr></thead>
                    <tbody id="tbody-riwayat">
                        <tr><td colspan="5" style="text-align:center;">Memuat data...</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <div class="pagination-container">
                <div>
                    Tampilkan: 
                    <select class="limit-select" onchange="window.location.href='kasir.php?tab=unpaid&limit='+this.value">
                        <option value="10" <?= $limit==10?'selected':'' ?>>10</option>
                        <option value="50" <?= $limit==50?'selected':'' ?>>50</option>
                        <option value="100" <?= $limit==100?'selected':'' ?>>100</option>
                        <option value="All" <?= $limit==999999?'selected':'' ?>>All</option>
                    </select>
                </div>
                <div class="pagination-controls">
                    <?php if($page > 1): ?><a href="kasir.php?tab=unpaid&limit=<?= $limit ?>&page=<?= $page-1 ?>"><</a><?php endif; ?>
                    <span>Hal <?= $page ?></span>
                    <a href="kasir.php?tab=unpaid&limit=<?= $limit ?>&page=<?= $page+1 ?>">></a>
                </div>
            </div>
        </section>

        <!-- TAB 2: DAPUR -->
        <?php elseif($active_tab == 'kitchen'): ?>
        <section class="dashboard-section">
            <h2 class="section-title-sm">Antrian Dapur & Pickup</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>No. Antrian</th><th>Status Saat Ini</th><th>Item</th><th width="180">Update Status</th></tr></thead>
                    <tbody id="tbody-kitchen">
                        <tr><td colspan="4" style="text-align:center;">Memuat data...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB 3: KELOLA MENU -->
        <?php elseif($active_tab == 'menu'): ?>
            <section class="dashboard-section">
                <h2 class="section-title-sm">Kelola Stok & Tambah Menu</h2>
                <?= $msg_menu ?>
                
                <!-- FORM TAMBAH MENU -->
                <div class="add-menu-box">
                    <h3 style="margin-bottom:15px; color:var(--primary-color);">Tambah Produk Baru</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <div class="form-row">
                            <div class="form-col"><label>Nama Menu</label><input type="text" name="nama_menu" required placeholder="Cth: Espresso"></div>
                            <div class="form-col"><label>Kategori</label>
                                <select name="kategori">
                                    <option value="Coffee">Coffee</option>
                                    <option value="Non-Coffee">Non-Coffee</option>
                                    <option value="Snack">Snack</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-col"><label>Harga (Rp)</label><input type="text" name="harga" required placeholder="Cth: 15.000" onkeyup="formatRupiahInput(this)"></div>
                            <div class="form-col"><label>Stok Awal</label><input type="number" name="stok" value="20" required></div>
                            <div class="form-col"><label>Gambar</label><input type="file" name="gambar" accept=".jpg,.png,.webp" required></div>
                        </div>
                        <button type="submit" name="add_menu" class="btn-action btn-process" style="width:200px;">Simpan Menu</button>
                    </form>
                </div>

                <!-- GRID MENU -->
                <div class="menu-grid">
                    <?php foreach($data_menu as $m): 
                        $is_low = $m['stok'] < 10;
                    ?>
                    <div class="menu-card <?= $is_low ? 'low-stock-alert' : '' ?>">
                        <?php if($is_low): ?><div class="stock-label">Low Stock!</div><?php endif; ?>
                        
                        <img src="../<?= $m['gambar'] ?>" width="100" style="object-fit:contain; height:100px;">
                        <form method="POST">
                            <input type="hidden" name="menu_id" value="<?= $m['menu_id'] ?>">
                            <div style="font-weight:bold; margin-bottom:5px;"><?= $m['nama_menu'] ?></div>
                            
                            <label style="font-size:0.8rem;">Harga (Rp):</label>
                            <input type="text" name="harga" value="<?= number_format($m['harga'],0,',','.') ?>" 
                                   onkeyup="formatRupiahInput(this)"
                                   style="width:100%; margin-bottom:5px; padding:5px; border:1px solid #ccc; border-radius:4px;">
                            
                            <label style="font-size:0.8rem;">Stok:</label>
                            <input type="number" name="stok" value="<?= $m['stok'] ?>" 
                                   style="width:100%; margin-bottom:10px; padding:5px; border:1px solid #ccc; border-radius:4px; <?= $is_low?'color:red; font-weight:bold;':'' ?>">
                            
                            <button type="submit" name="update_stock" class="btn-action btn-process">Update Stok</button>
                            <a href="kasir.php?delete_menu=<?= $m['menu_id'] ?>&tab=menu" onclick="return confirm('Hapus?')" class="btn-action btn-cancel" style="margin-top:5px;">Hapus</a>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

    </main>

    <script>
    // Format Rupiah Input (20000 -> 20.000)
    function formatRupiahInput(e){ 
        e.value = e.value.replace(/[^,\d]/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, "."); 
    }

    // AJAX Load Data
    const activeTab = "<?= $active_tab ?>";
    const limit = "<?= $limit ?>";
    const page = "<?= $page ?>";

    function loadData() {
        if (activeTab === 'menu') return; 

        fetch(`kasir.php?ajax=1&limit=${limit}&page=${page}`)
            .then(res => res.json())
            .then(data => {
                
                // Update Badge Counts
                if(document.getElementById('count-unpaid')) document.getElementById('count-unpaid').innerText = data.counts.unpaid;
                if(document.getElementById('count-kitchen')) document.getElementById('count-kitchen').innerText = data.counts.kitchen;

                if (activeTab === 'unpaid') {
                    let htmlUnpaid = data.unpaid.length ? '' : '<tr><td colspan="6" style="text-align:center">Tidak ada antrian bayar.</td></tr>';
                    data.unpaid.forEach(r => {
                        const colorMetode = r.metode_bayar === 'QRIS' ? '#6f42c1' : '#28a745';
                        htmlUnpaid += `<tr><td>${r.display_id}</td><td>${r.nama_pelanggan}</td><td style="font-weight:bold; color:${colorMetode}">${r.metode_bayar}</td><td class="items-cell">${r.items_detail}</td><td>Rp ${r.total_fmt}</td><td><button onclick="if(confirm('Terima Pembayaran?')) location.href='kasir.php?action=pay&order_id=${r.order_id}'" class="btn-action btn-pay"><i class="fas fa-check"></i> Terima</button><button onclick="if(confirm('Tolak Pesanan?')) location.href='kasir.php?action=cancel&order_id=${r.order_id}'" class="btn-action btn-cancel"><i class="fas fa-times"></i> Tolak</button></td></tr>`;
                    });
                    document.getElementById('tbody-unpaid').innerHTML = htmlUnpaid;

                    let htmlRiwayat = data.riwayat.length ? '' : '<tr><td colspan="5" style="text-align:center">Belum ada data riwayat.</td></tr>';
                    data.riwayat.forEach(r => {
                        let badge = (r.status_pembayaran === 'Paid') ? '<span class="badge bg-done">Lunas</span>' : '<span class="badge bg-cancel">Batal</span>';
                        let reason = (r.status_pembayaran === 'Canceled') ? `<div style="color:red; font-size:0.8rem; font-style:italic;">Ket: ${r.reason}</div>` : '';
                        htmlRiwayat += `<tr><td>${r.display_id}</td><td>${r.nama_pelanggan}</td><td style="font-size:0.85rem; color:#555;">${r.items_detail} ${reason}</td><td>Rp ${r.total_fmt}</td><td>${badge}</td></tr>`;
                    });
                    document.getElementById('tbody-riwayat').innerHTML = htmlRiwayat;
                }
                else if (activeTab === 'kitchen') {
                    let htmlKitchen = data.kitchen.length ? '' : '<tr><td colspan="4" style="text-align:center">Dapur bersih.</td></tr>';
                    data.kitchen.forEach(r => {
                        let badgeStatus = '', btnAction = '', rowBg = '';
                        if (r.status_pemesanan === 'Menunggu') { badgeStatus='<span class="badge bg-waiting">Belum Diproses</span>'; btnAction=`<button onclick="location.href='kasir.php?action=proses&order_id=${r.order_id}'" class="btn-action btn-process"><i class="fas fa-fire"></i> Proses</button>`; }
                        else if (r.status_pemesanan === 'Diproses') { badgeStatus='<span class="badge bg-process">Sedang Meracik</span>'; btnAction=`<button onclick="location.href='kasir.php?action=ready&order_id=${r.order_id}'" class="btn-action btn-ready"><i class="fas fa-bell"></i> Ready</button>`; }
                        else if (r.status_pemesanan === 'Ready') { badgeStatus='<span class="badge bg-ready">Siap Diambil</span>'; btnAction=`<button onclick="if(confirm('Pesanan sudah diambil?')) location.href='kasir.php?action=selesai&order_id=${r.order_id}'" class="btn-action btn-done"><i class="fas fa-check-double"></i> Selesai</button>`; rowBg='background: #fff3cd;'; }
                        htmlKitchen += `<tr style="${rowBg}"><td>${r.display_id}</td><td>${badgeStatus}</td><td class="items-cell">${r.items_detail}</td><td>${btnAction}</td></tr>`;
                    });
                    document.getElementById('tbody-kitchen').innerHTML = htmlKitchen;
                }
            })
            .catch(err => console.error(err));
    }

    loadData();
    setInterval(loadData, 3000); 
    </script>
</body>
</html>