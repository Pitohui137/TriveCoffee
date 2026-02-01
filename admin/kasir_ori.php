<?php
require_once '../config/koneksi.php';
// Asumsi fungsi checkRole, sanitize, redirect sudah ada di koneksi.php
checkRole(['kasir', 'manager']);

$is_kasir = ($_SESSION['role'] == 'kasir');
$active_tab = $_GET['tab'] ?? 'unpaid';

// Konstanta untuk membatasi panjang tampilan item di tabel
const ITEM_PREVIEW_LENGTH = 40; 

/* ==========================================================
   AJAX MODE → Ambil Detail Item dengan Harga
========================================================== */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'item_detail' && isset($_GET['order_id'])) {
    $order_id = (int)$_GET['order_id'];

    $stmt = $koneksi->prepare("
        SELECT oi.quantity, m.nama_menu, m.harga, oi.subtotal
        FROM order_items oi
        JOIN menu m ON oi.menu_id = m.menu_id
        WHERE oi.order_id = ?
    ");
    $stmt->execute([$order_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header("Content-Type: application/json");
    echo json_encode($items);
    exit;
}


/* ==========================================================
   AJAX MODE → refresh hanya tabel (tanpa reload seluruh halaman)
========================================================== */
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {

    $today = date('Y-m-d');

    // DATA UNPAID
    $stmt = $koneksi->prepare("
        SELECT o.order_id, o.order_date, o.total_harga, o.metode_bayar, o.status_pembayaran, o.status_pemesanan,
               u.nama as nama_pelanggan,
               GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') as items_detail
        FROM orders o
        JOIN users u ON o.user_id = u.user_id
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN menu m ON oi.menu_id = m.menu_id
        WHERE DATE(o.order_date) = ? AND o.status_pembayaran = 'Unpaid'
        GROUP BY o.order_id ORDER BY o.order_date ASC
    ");
    $stmt->execute([$today]);
    $unpaid = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // DATA PAID
    $stmt2 = $koneksi->prepare("
        SELECT o.order_id, o.order_date, o.total_harga, o.metode_bayar, o.status_pembayaran, o.status_pemesanan,
               u.nama as nama_pelanggan,
               GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') as items_detail
        FROM orders o
        JOIN users u ON o.user_id = u.user_id
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN menu m ON oi.menu_id = m.menu_id
        WHERE DATE(o.order_date) = ? AND o.status_pembayaran = 'Paid'
        GROUP BY o.order_id ORDER BY o.order_date DESC
    ");
    $stmt2->execute([$today]);
    $paid = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    /* ============ RETURN ONLY TABLE DATA =============== */
    header("Content-Type: application/json");
    echo json_encode([
        "unpaid" => $unpaid,
        "paid"   => $paid
    ]);
    exit;
}

/* ==========================================================
   MASS ACTION & SINGLE ACTION (Status Pembayaran)
========================================================== */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mass_action'])) {
    if (!$is_kasir) die("Akses ditolak.");

    $order_ids = $_POST['selected_orders'] ?? [];
    $action = sanitize($_POST['action_type']);

    if (!empty($order_ids)) {
        $new_status = ($action == 'pay') ? 'Paid' : 'Canceled';
        $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
        
        $update_status_pemesanan = ($action == 'pay') ? ", status_pemesanan = 'Diproses'" : "";

        $stmt = $koneksi->prepare("UPDATE orders 
            SET status_pembayaran = ? $update_status_pemesanan
            WHERE order_id IN ($placeholders) AND status_pembayaran='Unpaid'");

        $stmt->execute(array_merge([$new_status], $order_ids));
        redirect("kasir.php?tab=unpaid");
    }
}

if (isset($_GET['action'], $_GET['order_id'])) {
    if (!$is_kasir) die("Akses ditolak.");

    $order_id = (int)$_GET['order_id'];
    $action = sanitize($_GET['action']);
    
    // Aksi untuk Status Pembayaran
    if ($action == 'pay' || $action == 'cancel') {
        $new_status = ($action == 'pay') ? 'Paid' : 'Canceled';
        $update_status_pemesanan = ($action == 'pay') ? ", status_pemesanan = 'Diproses'" : "";

        $stmt = $koneksi->prepare("UPDATE orders SET status_pembayaran=? $update_status_pemesanan
            WHERE order_id=? AND status_pembayaran='Unpaid'");
        $stmt->execute([$new_status, $order_id]);
        redirect("kasir.php?tab=unpaid");
    } 
    // Aksi untuk Status Pemesanan (hanya untuk Paid orders)
    else if (in_array($action, ['diproses', 'ready', 'selesai'])) {
        $new_order_status = ucfirst($action);
        $stmt = $koneksi->prepare("UPDATE orders SET status_pemesanan=? 
            WHERE order_id=? AND status_pembayaran='Paid'");
        $stmt->execute([$new_order_status, $order_id]);
        redirect("kasir.php?tab=paid");
    }
}


/* ==========================================================
   QUERY AWAL (untuk load pertama)
========================================================== */
$today = date('Y-m-d');

// unpaid
$stmt_unpaid = $koneksi->prepare("
    SELECT o.order_id, o.order_date, o.total_harga, o.metode_bayar, o.status_pembayaran, o.status_pemesanan,
           u.nama as nama_pelanggan,
           GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') as items_detail
    FROM orders o
    JOIN users u ON o.user_id=u.user_id
    JOIN order_items oi ON o.order_id=oi.order_id
    JOIN menu m ON oi.menu_id=m.menu_id
    WHERE DATE(o.order_date)=? AND o.status_pembayaran='Unpaid'
    GROUP BY o.order_id ORDER BY o.order_date ASC
");
$stmt_unpaid->execute([$today]);
$unpaid_orders = $stmt_unpaid->fetchAll(PDO::FETCH_ASSOC);

// paid
$stmt_paid = $koneksi->prepare("
    SELECT o.order_id, o.order_date, o.total_harga, o.metode_bayar, o.status_pembayaran, o.status_pemesanan,
           u.nama as nama_pelanggan,
           GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.nama_menu) SEPARATOR ' | ') as items_detail
    FROM orders o
    JOIN users u ON o.user_id=u.user_id
    JOIN order_items oi ON o.order_id=oi.order_id
    JOIN menu m ON oi.menu_id=m.menu_id
    WHERE DATE(o.order_date)=? AND o.status_pembayaran='Paid'
    GROUP BY o.order_id ORDER BY o.order_date DESC
");
$stmt_paid->execute([$today]);
$paid_orders = $stmt_paid->fetchAll(PDO::FETCH_ASSOC);

$total_orders = count($unpaid_orders) + count($paid_orders);

// Fungsi pembantu untuk badge status
function getStatusBadgeClass($status) {
    switch ($status) {
        case 'Unpaid':
            return 'proses';
        case 'Paid':
            return 'selesai';
        case 'Diproses':
            return 'proses';
        case 'Ready':
            return 'ready';
        case 'Selesai':
            return 'selesai';
        case 'Canceled':
            return 'batal';
        default:
            return '';
    }
}

// Fungsi untuk menampilkan item dengan tombol detail jika terlalu panjang
function formatItemsDetail($orderId, $itemsDetail, $maxLength) {
    $detail = htmlspecialchars($itemsDetail);
    if (strlen($detail) > $maxLength) {
        $preview = substr($detail, 0, $maxLength) . '...';
        // Tombol akan memanggil fungsi JS yang melakukan AJAX call
        return $preview . ' <button type="button" class="info-button btn-sm" onclick="showItemDetail(' . $orderId . ')">Detail</button>';
    }
    return $detail;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Kasir | Trive Coffee</title>
    <link rel="stylesheet" href="../style1.css">
    <style>
        /* Tambahkan style untuk tombol info */
        .info-button {
            background: var(--info-color); /* Ambil dari style1.css :root */
            color: var(--white-color);
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 500;
            transition: 0.2s;
        }
        .info-button:hover {
            background: #2980b9;
        }
        /* Style untuk modal detail item */
        .modal-overlay {
            display: none; 
            position: fixed;
            z-index: 1000; 
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.6); 
            backdrop-filter: blur(3px); 
            padding-top: 60px;
        }
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto; 
            padding: 20px;
            border: 1px solid #888;
            width: 90%;
            max-width: 600px;
            border-radius: 10px;
            position: relative;
        }
        .modal-close-btn {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .modal-close-btn:hover,
        .modal-close-btn:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
        .item-row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            border-bottom: 1px dashed #eee;
        }
        .item-row:last-child {
            border-bottom: none;
        }
        .item-name {
            font-weight: 500;
        }
        .item-price {
            font-weight: 600;
            color: var(--primary-color);
        }
    </style>
</head>
<body>

<header>
    <nav class="navbar section-content">
        <a href="kasir.php" class="nav-logo"><h2 class="logo-text">☕ Trive Coffee</h2></a>
        <ul class="nav-menu">
            <li class="nav-item"><a href="kasir.php?tab=unpaid" class="nav-link <?= $active_tab == 'unpaid' ? 'active' : '' ?>">Pesanan Masuk</a></li>
            <li class="nav-item"><a href="manager.php" class="nav-link">Laporan Manajer</a></li>
            <li class="nav-item"><a href="auth.php?logout=true" class="nav-link">Logout</a></li>
        </ul>
    </nav>
</header>

<main class="section-content dashboard-main">

    <section class="dashboard-header">
        <div>
            <h1 class="section-title">Halo, <?= htmlspecialchars($_SESSION['nama']) ?> 👋</h1>
            <p class="section-subtitle">Kelola pesanan pelanggan.</p>
        </div>
    </section>

    <section class="dashboard-stats">
        <div class="stat-card"><h3>Pesanan Hari Ini</h3><p class="stat-value"><?= $total_orders ?></p></div>
        <div class="stat-card"><h3>Sudah Dibayar</h3><p class="stat-value"><?= count($paid_orders) ?></p></div>
        <div class="stat-card"><h3>Belum Dibayar</h3><p class="stat-value"><?= count($unpaid_orders) ?></p></div>
    </section>

    <!-- TAB NAVIGATION -->
    <div class="tab-navigation">
        <a class="tab-link <?= $active_tab == 'unpaid' ? 'active' : '' ?>" data-tab="unpaid">Belum Dibayar (<?= count($unpaid_orders) ?>)</a>
        <a class="tab-link <?= $active_tab == 'paid' ? 'active' : '' ?>" data-tab="paid">Sudah Dibayar (<?= count($paid_orders) ?>)</a>
    </div>

    <!-- UNPAID SECTION -->
    <section class="dashboard-section tab-content <?= $active_tab == 'unpaid' ? 'active' : '' ?>" id="tab-unpaid">
        <h2 class="section-title-sm">Pesanan Baru (Unpaid)</h2>
        <div class="table-wrapper">
            <form method="POST" action="kasir.php" onsubmit="return confirm('Yakin ingin memproses aksi ini?');">
            <input type="hidden" name="mass_action" value="1">
            <?php if($is_kasir): ?>
            <div style="margin-bottom: 10px;">
                <select name="action_type" required>
                    <option value="">Pilih Aksi Massal</option>
                    <option value="pay">Bayar</option>
                    <option value="cancel">Batal</option>
                </select>
                <button type="submit" class="primary-button btn-sm">Terapkan</button>
            </div>
            <?php endif; ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all-unpaid"></th><th>ID</th><th>Waktu</th><th>Pelanggan</th>
                        <th>Total</th><th>Metode</th><th>Item</th><th>Status Bayar</th><th>Status Pesanan</th>
                        <?php if($is_kasir): ?><th>Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody id="tbody-unpaid">
                    <?php foreach ($unpaid_orders as $o): ?>
                        <tr>
                            <td><?php if($is_kasir): ?><input type="checkbox" name="selected_orders[]" value="<?= $o['order_id'] ?>"><?php endif; ?></td>
                            <td>ORD-<?= $o['order_id'] ?></td>
                            <td><?= date('H:i', strtotime($o['order_date'])) ?></td>
                            <td><?= htmlspecialchars($o['nama_pelanggan']) ?></td>
                            <td>Rp <?= number_format($o['total_harga'],0,',','.') ?></td>
                            <td><?= $o['metode_bayar'] ?></td>
                            <td><?= formatItemsDetail($o['order_id'], $o['items_detail'], ITEM_PREVIEW_LENGTH) ?></td>
                            <td><span class="status-badge <?= getStatusBadgeClass($o['status_pembayaran']) ?>"><?= $o['status_pembayaran'] ?></span></td>
                            <!-- Status Pemesanan untuk Unpaid selalu ditampilkan sebagai '-' -->
                            <td><span class="status-badge default">-</span></td>
                            <?php if($is_kasir): ?>
                            <td>
                                <button onclick="if(confirm('Yakin pesanan ini sudah dibayar?')) location.href='kasir.php?action=pay&order_id=<?= $o['order_id'] ?>'" class="secondary-button btn-sm">Dibayar</button>
                                <button onclick="if(confirm('Yakin ingin membatalkan pesanan ini?')) location.href='kasir.php?action=cancel&order_id=<?= $o['order_id'] ?>'" class="danger-button btn-sm">Batal</button>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </form>
        </div>
    </section>

    <!-- PAID SECTION -->
    <section class="dashboard-section tab-content <?= $active_tab == 'paid' ? 'active' : '' ?>" id="tab-paid">
        <h2 class="section-title-sm">Pesanan Sudah Dibayar (Paid)</h2>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th><th>Waktu</th><th>Pelanggan</th>
                        <th>Total</th><th>Metode</th><th>Item</th><th>Status Bayar</th><th>Status Pesanan</th>
                        <?php if($is_kasir): ?><th>Aksi Status</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody id="tbody-paid">
                    <?php foreach ($paid_orders as $o): ?>
                        <tr>
                            <td>ORD-<?= $o['order_id'] ?></td>
                            <td><?= date('H:i', strtotime($o['order_date'])) ?></td>
                            <td><?= htmlspecialchars($o['nama_pelanggan']) ?></td>
                            <td>Rp <?= number_format($o['total_harga'],0,',','.') ?></td>
                            <td><?= $o['metode_bayar'] ?></td>
                            <td><?= formatItemsDetail($o['order_id'], $o['items_detail'], ITEM_PREVIEW_LENGTH) ?></td>
                            <td><span class="status-badge <?= getStatusBadgeClass($o['status_pembayaran']) ?>"><?= $o['status_pembayaran'] ?></span></td>
                            <td><span class="status-badge <?= getStatusBadgeClass($o['status_pemesanan']) ?>"><?= $o['status_pemesanan'] ?></span></td>
                            <?php if($is_kasir): ?>
                            <td>
                                <?php if ($o['status_pemesanan'] == 'Diproses'): ?>
                                    <button onclick="if(confirm('Ubah status ke READY?')) location.href='kasir.php?action=ready&order_id=<?= $o['order_id'] ?>'" class="primary-button btn-sm">Ready</button>
                                <?php elseif ($o['status_pemesanan'] == 'Ready'): ?>
                                    <button onclick="if(confirm('Ubah status ke SELESAI?')) location.href='kasir.php?action=selesai&order_id=<?= $o['order_id'] ?>'" class="success-button btn-sm">Selesai</button>
                                <?php else: ?>
                                    <span class="text-success">Selesai</span>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<!-- MODAL DETAIL ITEM -->
<div id="itemDetailModal" class="modal-overlay">
    <div class="modal-content">
        <span class="modal-close-btn" onclick="closeItemDetailModal()">&times;</span>
        <h3 class="section-title-sm">Detail Pesanan <span id="modalOrderId"></span></h3>
        <div id="modalItemContent" style="margin-top: 15px;">
            <!-- Konten detail item akan dimuat di sini -->
        </div>
    </div>
</div>

<!-- ===========================
     JAVASCRIPT
=========================== -->
<script>
// Fungsi untuk memformat angka menjadi mata uang Rupiah
function formatRupiah(angka) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(angka);
}

// Fungsi untuk menampilkan modal detail item
function showItemDetail(orderId) {
    document.getElementById('modalOrderId').textContent = 'ORD-' + orderId;
    const contentDiv = document.getElementById('modalItemContent');
    contentDiv.innerHTML = 'Memuat detail...';
    document.getElementById('itemDetailModal').style.display = 'block';

    // AJAX call untuk mendapatkan detail item lengkap dengan harga
    fetch(`kasir.php?ajax=item_detail&order_id=${orderId}`)
        .then(r => r.json())
        .then(items => {
            let html = '';
            let grandTotal = 0;
            
            items.forEach(item => {
                const totalItemPrice = item.quantity * item.harga;
                grandTotal += totalItemPrice;
                
                html += `
                    <div class="item-row">
                        <span class="item-name">${item.quantity}x ${item.nama_menu}</span>
                        <span class="item-price">${formatRupiah(totalItemPrice)}</span>
                    </div>
                `;
            });

            // Tambahkan total harga di bagian bawah
            html += `
                <div class="item-row" style="border-top: 2px solid #333; margin-top: 10px; padding-top: 10px;">
                    <span class="item-name">GRAND TOTAL</span>
                    <span class="item-price">${formatRupiah(grandTotal)}</span>
                </div>
            `;
            
            contentDiv.innerHTML = html;
        })
        .catch(error => {
            contentDiv.innerHTML = 'Gagal memuat detail pesanan.';
            console.error('Error loading item detail:', error);
        });
}

function closeItemDetailModal() {
    document.getElementById('itemDetailModal').style.display = 'none';
}

// Menutup modal jika user klik di luar modal
window.onclick = function(event) {
    const modal = document.getElementById('itemDetailModal');
    if (event.target == modal) {
        closeItemDetailModal();
    }
}


// Fungsi untuk toggle tab
document.querySelectorAll('.tab-navigation .tab-link').forEach(link => {
    link.addEventListener('click', function() {
        history.pushState(null, '', 'kasir.php?tab=' + this.dataset.tab);
        document.querySelectorAll('.tab-link').forEach(l => l.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
        this.classList.add('active');
        document.getElementById('tab-' + this.dataset.tab).classList.add('active');
    });
});

// Select All Checkbox
const selectAllUnpaid = document.getElementById('select-all-unpaid');
if (selectAllUnpaid) {
    selectAllUnpaid.addEventListener('change', function() {
        document.querySelectorAll('#tbody-unpaid input[type="checkbox"]').forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });
}

// Konstanta untuk preview length (harus sama dengan PHP)
const ITEM_PREVIEW_LENGTH = 40; 

// Fungsi untuk format detail item di JS (untuk AJAX)
function formatItemsDetailJs(orderId, itemsDetail) {
    const detail = itemsDetail;
    if (detail.length > ITEM_PREVIEW_LENGTH) {
        const preview = detail.substring(0, ITEM_PREVIEW_LENGTH) + '...';
        // Tombol Detail sekarang hanya perlu orderId
        return `${preview} <button type="button" class="info-button btn-sm" onclick='showItemDetail(${orderId})'>Detail</button>`;
    }
    return detail;
}


// Fungsi untuk mendapatkan badge class (sudah ada di PHP, diulang untuk JS)
function getStatusBadgeClass(status) {
    switch (status) {
        case 'Unpaid': return 'proses';
        case 'Paid': return 'selesai';
        case 'Diproses': return 'proses';
        case 'Ready': return 'ready';
        case 'Selesai': return 'selesai';
        case 'Canceled': return 'batal';
        default: return '';
    }
}

// Fungsi untuk mendapatkan Aksi Status Pemesanan
function getStatusActions(orderId, statusPemesanan, isKasir) {
    if (!isKasir) return '';
    
    if (statusPemesanan === 'Diproses') {
        return `<button onclick="if(confirm('Ubah status ke READY?')) location.href='kasir.php?action=ready&order_id=${orderId}'" class="primary-button btn-sm">Ready</button>`;
    } else if (statusPemesanan === 'Ready') {
        return `<button onclick="if(confirm('Ubah status ke SELESAI?')) location.href='kasir.php?action=selesai&order_id=${orderId}'" class="success-button btn-sm">Selesai</button>`;
    } else {
        return `<span class="text-success">Selesai</span>`;
    }
}


// Fungsi untuk mendapatkan Aksi Status Pembayaran
function getPaymentActions(orderId, isKasir) {
    if (!isKasir) return '';
    return `
        <button onclick="if(confirm('Yakin pesanan ini sudah dibayar?')) location.href='kasir.php?action=pay&order_id=${orderId}'" class="secondary-button btn-sm">Dibayar</button>
        <button onclick="if(confirm('Yakin ingin membatalkan pesanan ini?')) location.href='kasir.php?action=cancel&order_id=${orderId}'" class="danger-button btn-sm">Batal</button>
    `;
}

/* ===========================
     AUTO REFRESH 2 DETIK
=========================== */
const isKasir = <?= $is_kasir ? 'true' : 'false' ?>;

setInterval(() => {
    fetch("kasir.php?ajax=1")
    .then(r => r.json())
    .then(data => {
        // update unpaid
        let html_unpaid = "";
        data.unpaid.forEach(o => {
            html_unpaid += `
                <tr>
                    <td>${isKasir ? `<input type="checkbox" name="selected_orders[]" value="${o.order_id}">` : ''}</td>
                    <td>ORD-${o.order_id}</td>
                    <td>${new Date(o.order_date).toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'})}</td>
                    <td>${o.nama_pelanggan}</td>
                    <td>Rp ${o.total_harga.toLocaleString('id-ID')}</td>
                    <td>${o.metode_bayar}</td>
                    <td>${formatItemsDetailJs(o.order_id, o.items_detail)}</td>
                    <td><span class="status-badge ${getStatusBadgeClass(o.status_pembayaran)}">${o.status_pembayaran}</span></td>
                    <td><span class="status-badge default">-</span></td>
                    ${isKasir ? `<td>${getPaymentActions(o.order_id, isKasir)}</td>` : ''}
                </tr>
            `;
        });
        document.getElementById("tbody-unpaid").innerHTML = html_unpaid;

        // update paid
        let html_paid = "";
        data.paid.forEach(o => {
            html_paid += `
                <tr>
                    <td>ORD-${o.order_id}</td>
                    <td>${new Date(o.order_date).toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'})}</td>
                    <td>${o.nama_pelanggan}</td>
                    <td>Rp ${o.total_harga.toLocaleString('id-ID')}</td>
                    <td>${o.metode_bayar}</td>
                    <td>${formatItemsDetailJs(o.order_id, o.items_detail)}</td>
                    <td><span class="status-badge ${getStatusBadgeClass(o.status_pembayaran)}">${o.status_pembayaran}</span></td>
                    <td><span class="status-badge ${getStatusBadgeClass(o.status_pemesanan)}">${o.status_pemesanan}</span></td>
                    ${isKasir ? `<td>${getStatusActions(o.order_id, o.status_pemesanan, isKasir)}</td>` : ''}
                </tr>
            `;
        });
        document.getElementById("tbody-paid").innerHTML = html_paid;
    });
}, 2000);
</script>

</body>
</html>