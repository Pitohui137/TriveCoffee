<?php
require_once '../config/koneksi.php';
checkRole(['manager']); 

// Folder upload gambar (relative dari folder admin)
$upload_dir = '../assets/image/menu/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

// ==========================================================
// LOGIKA MANAJEMEN MENU
// ==========================================================
$msg_menu = '';

// 1. Tambah Menu Baru
if (isset($_POST['add_menu'])) {
    $nama = sanitize($_POST['nama_menu']);
    
    // Hapus titik dari input harga agar masuk ke DB sebagai integer (ex: 20.000 -> 20000)
    $harga = (int)str_replace('.', '', $_POST['harga']); 
    $stok = (int)$_POST['stok'];
    $kategori = sanitize($_POST['kategori']);
    
    // Validasi & Upload Gambar
    $gambar_db = 'assets/image/kopi.png'; // Default jika tidak upload
    $upload_ok = true;

    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] == 0) {
        $filename = $_FILES['gambar']['name'];
        $file_tmp = $_FILES['gambar']['tmp_name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        // Proteksi Ekstensi File
        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
        
        if (!in_array($ext, $allowed_ext)) {
            $msg_menu = "<div class='alert danger-alert'>Gagal! Hanya format JPG, PNG, atau WEBP yang diperbolehkan.</div>";
            $upload_ok = false;
        } else {
            // Generate nama unik
            $new_filename = uniqid() . '.' . $ext;
            if (move_uploaded_file($file_tmp, $upload_dir . $new_filename)) {
                $gambar_db = 'assets/image/menu/' . $new_filename;
            } else {
                $msg_menu = "<div class='alert danger-alert'>Gagal mengupload gambar ke server.</div>";
                $upload_ok = false;
            }
        }
    }

    // Insert ke Database jika validasi lolos
    if ($upload_ok) {
        $stmt = $koneksi->prepare("INSERT INTO menu (nama_menu, harga, kategori, stok, gambar) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$nama, $harga, $kategori, $stok, $gambar_db])) {
            $msg_menu = "<div class='alert success-alert'>Menu berhasil ditambahkan!</div>";
        } else {
            $msg_menu = "<div class='alert danger-alert'>Gagal menyimpan data ke database.</div>";
        }
    }
}

// 2. Update Stok & Harga (Quick Edit)
if (isset($_POST['update_stock'])) {
    $id = (int)$_POST['menu_id'];
    $stok_baru = (int)$_POST['stok'];
    $harga_baru = (int)$_POST['harga']; // Quick edit tetap pakai number biasa biar cepat

    $stmt = $koneksi->prepare("UPDATE menu SET stok = ?, harga = ? WHERE menu_id = ?");
    if ($stmt->execute([$stok_baru, $harga_baru, $id])) {
        $msg_menu = "<div class='alert success-alert'>Data menu diperbarui!</div>";
    }
}

// 3. Hapus Menu
if (isset($_GET['delete_menu'])) {
    $id = (int)$_GET['delete_menu'];
    // Opsional: Hapus file gambar fisik jika perlu, di sini kita hapus data DB saja
    $stmt = $koneksi->prepare("DELETE FROM menu WHERE menu_id = ?");
    $stmt->execute([$id]);
    redirect('manager.php?tab=menu');
}

// ==========================================================
// LOGIKA LAPORAN
// ==========================================================
$tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-01');
$tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');
$active_tab = $_GET['tab'] ?? 'laporan';

function getLaporanDetailData($koneksi, $tgl_awal, $tgl_akhir) {
    $stmt = $koneksi->prepare("
        SELECT o.order_id, o.order_date, o.total_harga, o.metode_bayar, 
               u.nama as nama_pelanggan,
               (SELECT nama FROM users WHERE role = 'kasir' LIMIT 1) as nama_kasir,
               GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') AS items_detail
        FROM orders o
        JOIN users u ON o.user_id = u.user_id
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN menu m ON oi.menu_id = m.menu_id
        WHERE o.status_pembayaran = 'Paid'
        AND DATE(o.order_date) BETWEEN ? AND ?
        GROUP BY o.order_id ORDER BY o.order_date DESC
    ");
    $stmt->execute([$tgl_awal, $tgl_akhir]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// --- Export XLS Logic ---
if (isset($_GET['export']) && $_GET['export'] == 'xls') {
    $export_tgl_awal = $_GET['export_tgl_awal'] ?? date('Y-m-01');
    $export_tgl_akhir = $_GET['export_tgl_akhir'] ?? date('Y-m-d');
    $data_export = getLaporanDetailData($koneksi, $export_tgl_awal, $export_tgl_akhir);
    
    header("Content-type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=Laporan_TriveCoffee.xls");
    
    echo "<html><body><table border='1'><thead><tr><th>No</th><th>Tanggal</th><th>ID</th><th>Pelanggan</th><th>Detail</th><th>Total</th><th>Metode</th></tr></thead><tbody>";
    $no=1; $total=0;
    foreach($data_export as $r){
        $total+=$r['total_harga'];
        echo "<tr><td>".$no++."</td><td>".$r['order_date']."</td><td>ORD-".$r['order_id']."</td><td>".$r['nama_pelanggan']."</td><td>".$r['items_detail']."</td><td>".$r['total_harga']."</td><td>".$r['metode_bayar']."</td></tr>";
    }
    echo "<tr><td colspan='5' align='right'><b>TOTAL:</b></td><td><b>$total</b></td><td></td></tr></tbody></table></body></html>";
    exit;
}

// Data Dashboard & Laporan
$laporan = getLaporanDetailData($koneksi, $tgl_awal, $tgl_akhir);
$today = date('Y-m-d');
$pendapatan_today = $koneksi->query("SELECT SUM(total_harga) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date)='$today'")->fetchColumn() ?: 0;
$transaksi_today = $koneksi->query("SELECT COUNT(*) FROM orders WHERE status_pembayaran='Paid' AND DATE(order_date)='$today'")->fetchColumn();

// Data Menu (Untuk Tab Menu)
$data_menu = $koneksi->query("SELECT * FROM menu ORDER BY menu_id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Manajer | Trive Coffee</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="../style1.css">
    <style>
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 20px; }
        .menu-card { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 15px; text-align: center; }
        .menu-card img { width: 100px; height: 100px; object-fit: contain; margin-bottom: 10px; }
        .form-edit-stok input { width: 100%; padding: 5px; margin-bottom: 5px; text-align: center; border: 1px solid #ddd; border-radius: 4px; }
        .add-menu-box { background: #fff; padding: 20px; border-radius: 8px; margin-bottom: 30px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        .form-row { display: flex; gap: 15px; margin-bottom: 15px; }
        .form-col { flex: 1; }
        .form-col label { display: block; margin-bottom: 5px; font-size: 0.9rem; font-weight: 500; }
        .form-col input, .form-col select { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 5px; }
    </style>
</head>
<body>
    <header>
        <nav class="navbar section-content">
            <a href="manager.php" class="nav-logo"><h2 class="logo-text">☕ Trive Coffee</h2></a>
            <ul class="nav-menu">
                <li class="nav-item"><a href="manager.php?tab=laporan" class="nav-link <?= $active_tab=='laporan'?'active':'' ?>">Laporan</a></li>
                <li class="nav-item"><a href="manager.php?tab=menu" class="nav-link <?= $active_tab=='menu'?'active':'' ?>">Kelola Menu</a></li>
                <li class="nav-item"><a href="kasir.php" class="nav-link">Ke Kasir</a></li>
                <li class="nav-item"><a href="auth.php?logout=true" class="nav-link">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main class="section-content dashboard-main">
        <section class="dashboard-header">
            <div>
                <h1 class="section-title">Dashboard Manajer</h1>
                <p class="section-subtitle">Kelola laporan penjualan dan stok menu.</p>
            </div>
        </section>

        <!-- STATS -->
        <section class="dashboard-stats">
            <div class="stat-card"><h3>Pendapatan Hari Ini</h3><p class="stat-value">Rp <?= number_format($pendapatan_today,0,',','.') ?></p></div>
            <div class="stat-card"><h3>Transaksi Hari Ini</h3><p class="stat-value"><?= $transaksi_today ?></p></div>
        </section>

        <!-- TAB LAPORAN -->
        <?php if($active_tab == 'laporan'): ?>
        <section class="dashboard-section">
            <div class="section-header-inline">
                <h2 class="section-title-sm">Laporan Penjualan</h2>
                <div class="export-container">
                    <a href="manager.php?export=xls&export_tgl_awal=<?= $tgl_awal ?>&export_tgl_akhir=<?= $tgl_akhir ?>" class="success-button btn-sm"><i class="fas fa-file-excel"></i> Export Excel</a>
                    <button onclick="printLaporan()" class="primary-button btn-sm"><i class="fas fa-print"></i> Cetak</button>
                </div>
            </div>

            <form class="filter-form" method="GET">
                <input type="hidden" name="tab" value="laporan">
                <div class="form-group-inline"><label>Dari</label><input type="date" name="tgl_awal" value="<?= $tgl_awal ?>"></div>
                <div class="form-group-inline"><label>Sampai</label><input type="date" name="tgl_akhir" value="<?= $tgl_akhir ?>"></div>
                <button type="submit" class="primary-button btn-sm">Filter</button>
            </form>

            <div id="printable-area" class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>No</th><th>Tanggal</th><th>ID</th><th>Pelanggan</th><th>Kasir</th><th>Detail</th><th>Total</th><th>Metode</th></tr></thead>
                    <tbody>
                        <?php $no=1; foreach($laporan as $row): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($row['order_date'])) ?></td>
                            <td>ORD-<?= $row['order_id'] ?></td>
                            <td><?= htmlspecialchars($row['nama_pelanggan']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kasir']) ?></td>
                            <td><?= htmlspecialchars($row['items_detail']) ?></td>
                            <td>Rp <?= number_format($row['total_harga'],0,',','.') ?></td>
                            <td><?= $row['metode_bayar'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB KELOLA MENU -->
        <?php elseif($active_tab == 'menu'): ?>
        <section class="dashboard-section">
            <h2 class="section-title-sm">Manajemen Menu & Stok</h2>
            <?= $msg_menu ?>

            <!-- FORM TAMBAH MENU -->
            <div class="add-menu-box">
                <h3 style="margin-bottom:15px; color:var(--primary-color);">Tambah Menu Baru</h3>
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-col"><label>Nama Menu</label><input type="text" name="nama_menu" required placeholder="Contoh: Kopi Susu"></div>
                        <div class="form-col"><label>Kategori</label>
                            <select name="kategori">
                                <option value="Coffee">Coffee</option>
                                <option value="Non-Coffee">Non-Coffee</option>
                                <option value="Snack">Snack</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-col">
                            <label>Harga (Rp)</label>
                            <!-- Input text + Script formatting -->
                            <input type="text" id="input-harga" name="harga" required placeholder="Contoh: 15.000" onkeyup="formatRupiahInput(this)">
                        </div>
                        <div class="form-col"><label>Stok Awal</label><input type="number" name="stok" value="20" required></div>
                        <div class="form-col">
                            <label>Gambar (JPG, PNG, WEBP)</label>
                            <input type="file" name="gambar" accept=".jpg, .jpeg, .png, .webp" required>
                        </div>
                    </div>
                    <button type="submit" name="add_menu" class="primary-button">Simpan Menu</button>
                </form>
            </div>

            <!-- GRID DAFTAR MENU -->
            <div class="menu-grid">
                <?php foreach($data_menu as $m): ?>
                <div class="menu-card">
                    <img src="../<?= $m['gambar'] ?>" alt="Menu">
                    <form method="POST" class="form-edit-stok">
                        <input type="hidden" name="menu_id" value="<?= $m['menu_id'] ?>">
                        <input type="hidden" name="tab" value="menu">
                        
                        <div style="font-weight:bold; margin-bottom:5px;"><?= htmlspecialchars($m['nama_menu']) ?></div>
                        
                        <label style="font-size:0.8rem;">Harga (Rp):</label>
                        <input type="number" name="harga" value="<?= $m['harga'] ?>">
                        
                        <label style="font-size:0.8rem;">Stok:</label>
                        <input type="number" name="stok" value="<?= $m['stok'] ?>" style="<?= $m['stok']==0 ? 'border-color:red; color:red;' : '' ?>">
                        
                        <button type="submit" name="update_stock" class="secondary-button btn-sm" style="width:100%; margin-top:5px;">Update</button>
                        <a href="manager.php?delete_menu=<?= $m['menu_id'] ?>&tab=menu" onclick="return confirm('Hapus menu ini?')" class="danger-button btn-sm" style="display:block; margin-top:5px; text-align:center;">Hapus</a>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <script>
        function printLaporan() {
            const printContent = document.getElementById('printable-area').innerHTML;
            const win = window.open('', '', 'height=600,width=800');
            win.document.write('<html><head><title>Cetak Laporan</title>');
            win.document.write('<link rel="stylesheet" href="../style1.css">'); 
            win.document.write('<style>table {width:100%; border-collapse:collapse;} th, td {border:1px solid #000; padding:5px;} .status-badge {border:none;}</style>');
            win.document.write('</head><body><h2>Laporan Penjualan Trive Coffee</h2>');
            win.document.write(printContent);
            win.document.write('</body></html>');
            win.document.close();
            win.print();
        }

        // Script untuk Format Harga (Titik Ribuan) saat mengetik
        function formatRupiahInput(element) {
            let value = element.value.replace(/[^,\d]/g, '').toString();
            let split = value.split(',');
            let sisa = split[0].length % 3;
            let rupiah = split[0].substr(0, sisa);
            let ribuan = split[0].substr(sisa).match(/\d{3}/gi);

            if (ribuan) {
                let separator = sisa ? '.' : '';
                rupiah += separator + ribuan.join('.');
            }

            rupiah = split[1] != undefined ? rupiah + ',' + split[1] : rupiah;
            element.value = rupiah;
        }
    </script>
</body>
</html>