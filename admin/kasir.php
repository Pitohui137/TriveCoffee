<?php
require_once '../config/koneksi.php';
checkRole(['kasir']); 

$active_tab = $_GET['tab'] ?? 'unpaid';
$today = date('Y-m-d');

// Helper Format Order ID
function formatOrderID($date, $id) {
    return date('dm', strtotime($date)) . '-' . str_pad($id, 3, '0', STR_PAD_LEFT);
}

// Counts for Navbar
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

    foreach($unpaid as &$r) { $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); $r['total_fmt'] = number_format($r['total_harga'],0,',','.'); }
    foreach($kitchen as &$r) { $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); }
    foreach($riwayat as &$r) { 
        $r['display_id'] = formatOrderID($r['order_date'], $r['order_id']); 
        $r['total_fmt'] = number_format($r['total_harga'],0,',','.'); 
        $r['reason'] = $r['alasan_batal'] ?? '-';
        $r['status_detail'] = ($r['status_pembayaran']=='Canceled') ? 'Batal' : $r['status_pemesanan'];
    }

    $c_unpaid = count($unpaid);
    $c_kitchen = count($kitchen);

    header('Content-Type: application/json');
    echo json_encode([
        'unpaid' => $unpaid, 
        'kitchen' => $kitchen,
        'riwayat' => $riwayat,
        'counts' => ['unpaid' => $c_unpaid, 'kitchen' => $c_kitchen]
    ]);
    exit;
}

// ==========================================================
// 2. ACTION HANDLER
// ==========================================================
$upload_dir = '../assets/image/menu/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
$msg_menu = '';

// --- MENU HANDLERS ---

// A. ADD MENU
if (isset($_POST['add_menu'])) {
    $nama = sanitize($_POST['nama_menu']);
    $harga = (int)str_replace('.', '', $_POST['harga']); 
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

// B. SINGLE UPDATE (Harga & Stok Manual)
if(isset($_POST['update_single'])) { 
    $harga_clean = (int)str_replace('.', '', $_POST['harga']);
    $stok_val = (int)$_POST['stok'];
    $menu_id = (int)$_POST['menu_id'];
    
    $koneksi->prepare("UPDATE menu SET stok=?, harga=? WHERE menu_id=?")->execute([$stok_val, $harga_clean, $menu_id]); 
    $msg_menu = "<div class='alert success-alert'>Item berhasil diupdate.</div>";
}

// C. MASS UPDATE STOCK
if(isset($_POST['mass_update_stock'])) {
    $ids = $_POST['selected_ids'] ?? [];
    $new_stock = (int)$_POST['mass_stock_val'];
    
    if(!empty($ids) && $new_stock >= 0) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // Parameter untuk execute: [stok, id1, id2, ...]
        $params = array_merge([$new_stock], $ids);
        
        $sql = "UPDATE menu SET stok = ? WHERE menu_id IN ($placeholders)";
        $stmt = $koneksi->prepare($sql);
        $stmt->execute($params);
        $msg_menu = "<div class='alert success-alert'>Berhasil update stok untuk " . count($ids) . " item.</div>";
    } else {
        $msg_menu = "<div class='alert danger-alert'>Pilih minimal 1 item dan masukkan stok valid.</div>";
    }
}

// D. DELETE
if (isset($_GET['delete_menu'])) {
    $koneksi->prepare("DELETE FROM menu WHERE menu_id = ?")->execute([(int)$_GET['delete_menu']]);
    redirect('kasir.php?tab=menu');
}

// E. ORDER ACTIONS
if (isset($_GET['action'], $_GET['order_id'])) {
    $oid = (int)$_GET['order_id'];
    $act = sanitize($_GET['action']);
    
    if ($act == 'pay') $koneksi->prepare("UPDATE orders SET status_pembayaran='Paid', status_pemesanan='Menunggu' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'cancel') $koneksi->prepare("UPDATE orders SET status_pembayaran='Canceled', status_pemesanan='Selesai', alasan_batal='Dibatalkan oleh Kasir' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'proses') $koneksi->prepare("UPDATE orders SET status_pemesanan='Diproses' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'ready') $koneksi->prepare("UPDATE orders SET status_pemesanan='Ready' WHERE order_id=?")->execute([$oid]);
    elseif ($act == 'selesai') $koneksi->prepare("UPDATE orders SET status_pemesanan='Selesai' WHERE order_id=?")->execute([$oid]);
    
    $target = ($act=='pay'||$act=='cancel') ? 'unpaid' : 'kitchen';
    redirect("kasir.php?tab=$target");
}

// Initial Data Load
$data_menu = $koneksi->query("SELECT * FROM menu ORDER BY (stok = 0) DESC, (stok < 10) DESC, menu_id DESC")->fetchAll(PDO::FETCH_ASSOC);
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Kasir | Trive Coffee</title>
    <link rel="stylesheet" href="../style1.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Badge Styles */
        .badge { padding: 6px 12px; border-radius: 20px; color: #fff; font-size: 0.75rem; font-weight: 600; display: inline-block; }
        .bg-waiting { background: #17a2b8; } .bg-process { background: #007bff; } .bg-ready { background: #ffc107; color: #333; } .bg-done { background: #28a745; } .bg-cancel { background: #dc3545; }
        
        .btn-action { width: 100%; margin-bottom: 5px; padding: 10px; border: none; border-radius: 8px; color: white; font-weight: 600; cursor: pointer; transition: 0.2s; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; gap: 5px; }
        .btn-action:hover { opacity: 0.9; }
        .btn-pay { background: #28a745; } .btn-cancel { background: #dc3545; } .btn-process { background: #007bff; } .btn-ready { background: #ffc107; color: #333; } .btn-done { background: #17a2b8; }

        .items-cell { font-size: 0.9rem; line-height: 1.5; }
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px; margin-top:20px; }
        
        /* Menu Card Styles */
        .menu-card { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 15px; text-align: center; position: relative; transition:0.3s; }
        .menu-card:hover { box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .low-stock-alert { border: 2px solid #ffc107; }
        .out-stock-alert { border: 2px solid #dc3545; background: #fff5f5; }
        
        .stock-label { position: absolute; top:10px; right:10px; padding:2px 8px; font-size:0.7rem; border-radius:4px; font-weight:bold; color:#fff; z-index: 2; }
        .label-low { background: #ffc107; color: #333; }
        .label-out { background: #dc3545; }
        
        /* Checkbox untuk Mass Update */
        .select-check { position: absolute; top: 10px; left: 10px; transform: scale(1.5); z-index: 3; cursor: pointer; }

        .pagination-container { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; background: #f8f9fa; padding: 10px; border-radius: 8px; }
        .pagination-controls a { padding: 8px 12px; border: 1px solid #ddd; background: white; border-radius: 4px; color: #333; text-decoration: none; margin: 0 2px; }
        .pagination-controls a.active { background: var(--primary-color); color: white; border-color: var(--primary-color); }
        .limit-select { padding: 5px; border-radius: 4px; }

        .badge-count { background: #dc3545; color: white; border-radius: 50%; padding: 2px 6px; font-size: 0.7rem; vertical-align: top; margin-left: 2px; }
        .badge-alert { background: #ffc107; color: #333; border-radius: 50%; padding: 2px 8px; font-weight:bold; font-size: 0.8rem; margin-left:5px; animation: blink 1s infinite; }
        @keyframes blink { 50% { opacity: 0.5; } }
        
        .add-menu-box, .mass-update-box { background: #fff; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; } .form-col { flex: 1; }
        .form-col input, .form-col select { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 5px; }
        
        .mass-actions { display: flex; gap: 10px; align-items: center; margin-bottom: 15px; background: #f1f1f1; padding: 10px; border-radius: 8px; }
        
        .single-update-form input { padding: 5px; border: 1px solid #ccc; border-radius: 4px; width: 100%; margin-bottom: 5px; font-size: 0.9rem; }
        .single-update-form label { display: block; text-align: left; font-size: 0.8rem; color: #666; margin-bottom: 2px; }
    </style>
</head>
<body>
    <header>
        <nav class="navbar section-content">
            <a href="#" class="nav-logo"><h2 class="logo-text">☕ Dashboard Kasir</h2></a>
            <ul class="nav-menu">
                <li><a href="kasir.php?tab=unpaid" class="nav-link <?= $active_tab=='unpaid'?'active':'' ?>">Kasir <span id="count-unpaid" class="badge-count"><?= $count_unpaid ?></span></a></li>
                <li><a href="kasir.php?tab=kitchen" class="nav-link <?= $active_tab=='kitchen'?'active':'' ?>">Dapur <span id="count-kitchen" class="badge-count"><?= $count_kitchen ?></span></a></li>
                <li><a href="kasir.php?tab=menu" class="nav-link <?= $active_tab=='menu'?'active':'' ?>">Kelola Menu <?= $alert_icon ?></a></li>
                <li><a href="auth.php?logout=true" class="nav-link">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main class="section-content dashboard-main">
        
        <?php if($active_tab == 'unpaid'): ?>
        <section class="dashboard-section" style="border-left: 5px solid #007bff;">
            <h2 class="section-title-sm">1. Antrian Pembayaran Masuk</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>No. Antrian</th><th>Pelanggan</th><th>Metode</th><th>Item</th><th>Total</th><th width="150">Aksi</th></tr></thead>
                    <tbody id="tbody-unpaid"><tr><td colspan="6" style="text-align:center;">Memuat data...</td></tr></tbody>
                </table>
            </div>
        </section>

        <section class="dashboard-section" style="margin-top:40px; border-left: 5px solid #28a745;">
            <h2 class="section-title-sm">2. Riwayat Pembayaran Hari Ini</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr style="background:#e9ecef;"><th>No. Antrian</th><th>Pelanggan</th><th>Item</th><th>Total</th><th>Status Saat Ini</th></tr></thead>
                    <tbody id="tbody-riwayat"><tr><td colspan="5" style="text-align:center;">Memuat data...</td></tr></tbody>
                </table>
            </div>
            <div class="pagination-container">
                <div>Show: <select class="limit-select" onchange="window.location.href='kasir.php?tab=unpaid&limit='+this.value"><option value="10" <?= $limit==10?'selected':'' ?>>10</option><option value="50" <?= $limit==50?'selected':'' ?>>50</option><option value="100" <?= $limit==100?'selected':'' ?>>100</option><option value="All" <?= $limit==999999?'selected':'' ?>>All</option></select></div>
                <div class="pagination-controls"><?php if($page > 1): ?><a href="kasir.php?tab=unpaid&limit=<?= $limit ?>&page=<?= $page-1 ?>"><</a><?php endif; ?><span>Hal <?= $page ?></span><a href="kasir.php?tab=unpaid&limit=<?= $limit ?>&page=<?= $page+1 ?>">></a></div>
            </div>
        </section>

        <?php elseif($active_tab == 'kitchen'): ?>
        <section class="dashboard-section">
            <h2 class="section-title-sm">Antrian Dapur & Pickup</h2>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>No. Antrian</th><th>Status Saat Ini</th><th>Item</th><th width="180">Update Status</th></tr></thead>
                    <tbody id="tbody-kitchen"><tr><td colspan="4" style="text-align:center;">Memuat data...</td></tr></tbody>
                </table>
            </div>
        </section>

        <?php elseif($active_tab == 'menu'): ?>
            <section class="dashboard-section">
                <h2 class="section-title-sm">Kelola Stok & Tambah Menu</h2>
                <?= $msg_menu ?>

                <!-- ADD MENU FORM -->
                <div class="add-menu-box">
                    <h3 style="margin-bottom:15px; color:var(--primary-color);">Tambah Produk Baru</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <div class="form-row">
                            <div class="form-col"><label>Nama Menu</label><input type="text" name="nama_menu" required></div>
                            <div class="form-col"><label>Kategori</label><select name="kategori"><option value="Coffee">Coffee</option><option value="Non-Coffee">Non-Coffee</option><option value="Snack">Snack</option></select></div>
                        </div>
                        <div class="form-row">
                            <div class="form-col"><label>Harga (Rp)</label><input type="text" name="harga" required onkeyup="formatRupiahInput(this)"></div>
                            <div class="form-col"><label>Stok Awal</label><input type="number" name="stok" value="20" required></div>
                            <div class="form-col"><label>Gambar</label><input type="file" name="gambar" accept="image/*" required></div>
                        </div>
                        <button type="submit" name="add_menu" class="btn-action btn-process" style="width:200px;">Simpan Menu</button>
                    </form>
                </div>

                <!-- MASS UPDATE FORM -->
                <!-- Form Mass Update harus membungkus Checkbox, tapi tidak boleh membungkus Form Single Update -->
                <!-- Trik: Kita gunakan Form Mass Update hanya untuk submit via tombol atas. -->
                <form method="POST" id="massUpdateForm">
                    <div class="mass-update-box">
                        <h3 style="margin-bottom:10px;">Mass Update Stok</h3>
                        <div class="mass-actions">
                            <button type="button" class="primary-button btn-sm" onclick="selectAllLow()">Pilih Stok < 10</button>
                            <button type="button" class="danger-button btn-sm" onclick="selectAllOut()">Pilih Stok 0</button>
                            <button type="button" class="btn-action btn-cancel" style="width:auto; padding:5px 15px;" onclick="uncheckAll()">Reset</button>
                            
                            <div style="margin-left:auto; display:flex; gap:10px; align-items:center;">
                                <label>Set Stok Terpilih Jadi:</label>
                                <input type="number" name="mass_stock_val" class="form-control-sm" style="width:80px; padding:5px;" min="0">
                                <button type="submit" name="mass_update_stock" class="btn-action btn-process" style="width:auto; padding:5px 15px;" onclick="return confirm('Update stok item terpilih?')">Update Terpilih</button>
                            </div>
                        </div>
                    </div>

                    <div class="menu-grid">
                        <?php foreach($data_menu as $m): 
                            $is_out = $m['stok'] == 0;
                            $is_low = $m['stok'] > 0 && $m['stok'] < 10;
                            $card_class = $is_out ? 'out-stock-alert' : ($is_low ? 'low-stock-alert' : '');
                        ?>
                        <div class="menu-card <?= $card_class ?>">
                            <!-- Checkbox untuk Mass Update -->
                            <input type="checkbox" name="selected_ids[]" value="<?= $m['menu_id'] ?>" class="select-check <?= $is_out ? 'check-out' : '' ?> <?= $is_low ? 'check-low' : '' ?>">
                            
                            <!-- Label Status -->
                            <?php if($is_out): ?>
                                <div class="stock-label label-out">Out Of Stock!</div>
                            <?php elseif($is_low): ?>
                                <div class="stock-label label-low">Low Stock!</div>
                            <?php endif; ?>

                            <img src="../<?= $m['gambar'] ?>" width="100" style="object-fit:contain; height:100px;">
                            <div style="font-weight:bold; margin-bottom:10px; margin-top:10px;"><?= $m['nama_menu'] ?></div>
                            
                            <!-- SINGLE UPDATE AREA (Menggunakan AJAX atau form terpisah trick) -->
                            <!-- Karena tidak boleh nested form, kita tutup form mass update sementara di sini? Tidak bisa. -->
                            <!-- Solusi: Kita gunakan input biasa, dan saat tombol update diklik, kita kirim form terpisah via JS atau Form Attribute (HTML5) -->
                            <!-- TAPI, cara paling simple dan robust: Biarkan form mass update membungkus checkbox, 
                                 dan untuk single update kita buat form kecil yang posisinya di dalam grid tapi secara HTML valid?
                                 Gak bisa nested.
                                 
                                 SOLUSI VALID HTML:
                                 Kita tutup form Mass Update sebelum Grid, tapi input checkbox-nya pake attribut `form="massUpdateForm"`.
                                 Jadi Checkbox di mana aja bisa connect ke form di atas.
                            -->
                        </div>
                        <?php endforeach; ?>
                    </div>
                </form>
                
                <!-- REVISI STRUKTUR HTML AGAR SINGLE UPDATE FORM BISA JALAN -->
                <!-- Kita render ulang grid di bawah ini dengan struktur yang benar -->
                <script>document.querySelector('.menu-grid').remove(); // Hapus grid yang salah di atas</script>
                
                <div class="menu-grid">
                    <?php foreach($data_menu as $m): 
                        $is_out = $m['stok'] == 0;
                        $is_low = $m['stok'] > 0 && $m['stok'] < 10;
                        $card_class = $is_out ? 'out-stock-alert' : ($is_low ? 'low-stock-alert' : '');
                    ?>
                    <div class="menu-card <?= $card_class ?>">
                        <!-- Checkbox CONNECT KE FORM MASS UPDATE (Pake ID) -->
                        <input type="checkbox" name="selected_ids[]" value="<?= $m['menu_id'] ?>" form="massUpdateForm" class="select-check <?= $is_out ? 'check-out' : '' ?> <?= $is_low ? 'check-low' : '' ?>">
                        
                        <?php if($is_out): ?><div class="stock-label label-out">Out Of Stock!</div>
                        <?php elseif($is_low): ?><div class="stock-label label-low">Low Stock!</div><?php endif; ?>

                        <img src="../<?= $m['gambar'] ?>" width="100" style="object-fit:contain; height:100px;">
                        <div style="font-weight:bold; margin:10px 0;"><?= $m['nama_menu'] ?></div>
                        
                        <!-- FORM SINGLE UPDATE (Independent) -->
                        <form method="POST" class="single-update-form">
                            <input type="hidden" name="menu_id" value="<?= $m['menu_id'] ?>">
                            
                            <label>Harga (Rp):</label>
                            <input type="text" name="harga" value="<?= number_format($m['harga'],0,',','.') ?>" onkeyup="formatRupiahInput(this)">
                            
                            <label>Stok:</label>
                            <input type="number" name="stok" value="<?= $m['stok'] ?>" style="<?= $is_low||$is_out?'color:red; font-weight:bold;':'' ?>">
                            
                            <button type="submit" name="update_single" class="btn-action btn-process" style="padding:5px; font-size:0.8rem;">Update</button>
                            <a href="kasir.php?delete_menu=<?= $m['menu_id'] ?>&tab=menu" onclick="return confirm('Hapus menu ini?')" class="btn-action btn-cancel" style="padding:5px; font-size:0.8rem; margin-top:5px; text-decoration:none;">Hapus</a>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>

            </section>
        <?php endif; ?>

    </main>

    <audio id="notif-kasir" src="../assets/preview.mp3"></audio>

    <script>
    function formatRupiahInput(e){ e.value = e.value.replace(/[^,\d]/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, "."); }

    // Mass Select Functions
    function selectAllLow() { document.querySelectorAll('.check-low').forEach(c => c.checked = true); }
    function selectAllOut() { document.querySelectorAll('.check-out').forEach(c => c.checked = true); }
    function uncheckAll() { document.querySelectorAll('.select-check').forEach(c => c.checked = false); }

    const activeTab = "<?= $active_tab ?>";
    const limit = "<?= $limit ?>";
    const page = "<?= $page ?>";
    let lastUnpaidCount = <?= $count_unpaid ?>;
    let lastKitchenCount = <?= $count_kitchen ?>;

    function loadData() {
        if (activeTab === 'menu') return; 

        fetch(`kasir.php?ajax=1&limit=${limit}&page=${page}`)
            .then(res => res.json())
            .then(data => {
                const curUnpaid = data.counts.unpaid;
                const curKitchen = data.counts.kitchen;
                
                if(document.getElementById('count-unpaid')) document.getElementById('count-unpaid').innerText = curUnpaid;
                if(document.getElementById('count-kitchen')) document.getElementById('count-kitchen').innerText = curKitchen;

                const audio = document.getElementById('notif-kasir');
                if (curUnpaid > lastUnpaidCount || curKitchen > lastKitchenCount) {
                    audio.play().catch(e=>console.log(e));
                }
                lastUnpaidCount = curUnpaid;
                lastKitchenCount = curKitchen;

                if (activeTab === 'unpaid') {
                    let htmlUnpaid = data.unpaid.length ? '' : '<tr><td colspan="6" style="text-align:center">Tidak ada antrian bayar.</td></tr>';
                    data.unpaid.forEach(r => {
                        const colorMetode = r.metode_bayar === 'QRIS' ? '#6f42c1' : '#28a745';
                        htmlUnpaid += `<tr><td>${r.display_id}</td><td>${r.nama_pelanggan}</td><td style="font-weight:bold; color:${colorMetode}">${r.metode_bayar}</td><td class="items-cell">${r.items_detail}</td><td>Rp ${r.total_fmt}</td><td><button onclick="if(confirm('Terima Pembayaran?')) location.href='kasir.php?action=pay&order_id=${r.order_id}'" class="btn-action btn-pay"><i class="fas fa-check"></i> Terima</button><button onclick="if(confirm('Tolak Pesanan?')) location.href='kasir.php?action=cancel&order_id=${r.order_id}'" class="btn-action btn-cancel"><i class="fas fa-times"></i> Tolak</button></td></tr>`;
                    });
                    document.getElementById('tbody-unpaid').innerHTML = htmlUnpaid;

                    let htmlRiwayat = data.riwayat.length ? '' : '<tr><td colspan="5" style="text-align:center">Belum ada data riwayat.</td></tr>';
                    data.riwayat.forEach(r => {
                        let badge = '';
                        if(r.status_detail == 'Batal') badge = '<span class="badge bg-cancel">Batal</span>';
                        else if(r.status_detail == 'Menunggu') badge = '<span class="badge bg-waiting">Belum Diproses</span>';
                        else if(r.status_detail == 'Diproses') badge = '<span class="badge bg-process">Sedang Meracik</span>';
                        else if(r.status_detail == 'Ready') badge = '<span class="badge bg-ready">Siap Diambil</span>';
                        else if(r.status_detail == 'Selesai') badge = '<span class="badge bg-done">Selesai</span>';
                        let reason = (r.status_detail == 'Batal') ? `<div style="color:red; font-size:0.8rem; font-style:italic;">Ket: ${r.reason}</div>` : '';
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