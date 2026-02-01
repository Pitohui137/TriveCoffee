<?php
require_once 'config/koneksi.php';
checkRole(['pelanggan']);

$user_id = $_SESSION['user_id'];
$nama_pelanggan = $_SESSION['nama'];
$active_tab = $_GET['tab'] ?? 'pesan';

// Helper Format
function formatOrderID($date, $id) {
    return date('dm', strtotime($date)) . '-' . str_pad($id, 3, '0', STR_PAD_LEFT);
}

// ==========================================================
// 1. AJAX CHECK STATUS
// ==========================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == 'check_status' && isset($_GET['oid'])) {
    $oid = (int)$_GET['oid'];
    $stmt = $koneksi->prepare("SELECT status_pembayaran, status_pemesanan, metode_bayar FROM orders WHERE order_id = ? AND user_id = ?");
    $stmt->execute([$oid, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($order);
    exit;
}

// ==========================================================
// 2. UPDATE METODE BAYAR (AJAX POST)
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_payment_method'])) {
    $oid = (int)$_POST['order_id'];
    $new_method = sanitize($_POST['new_method']);
    
    $cek = $koneksi->prepare("SELECT status_pembayaran FROM orders WHERE order_id=? AND user_id=? AND status_pembayaran='Unpaid'");
    $cek->execute([$oid, $user_id]);
    
    if($cek->rowCount() > 0) {
        $koneksi->prepare("UPDATE orders SET metode_bayar=? WHERE order_id=?")->execute([$new_method, $oid]);
        echo json_encode(['status' => 'success', 'method' => $new_method]);
    } else {
        echo json_encode(['status' => 'error']);
    }
    exit;
}

// ==========================================================
// 3. LOGIKA ORDER AKTIF
// ==========================================================
$stmt_active = $koneksi->prepare("
    SELECT * FROM orders 
    WHERE user_id = ? 
    AND status_pembayaran != 'Canceled' 
    AND status_pemesanan != 'Selesai' 
    LIMIT 1
");
$stmt_active->execute([$user_id]);
$active_order = $stmt_active->fetch(PDO::FETCH_ASSOC);
$has_active_order = (bool)$active_order;

// Variabel Display
$display_oid = '';
$display_total = 0;
$display_items = [];
$display_items_json = '[]'; 
$active_status_bayar = '';
$active_status_pesan = '';
$active_method = '';

if ($has_active_order) {
    $display_oid = formatOrderID($active_order['order_date'], $active_order['order_id']);
    $display_total = number_format($active_order['total_harga'], 0, ',', '.');
    $active_status_bayar = $active_order['status_pembayaran'];
    $active_status_pesan = $active_order['status_pemesanan'];
    $active_method = $active_order['metode_bayar'];

    $stmt_items = $koneksi->prepare("SELECT m.menu_id, m.nama_menu, m.harga, oi.quantity, oi.subtotal FROM order_items oi JOIN menu m ON oi.menu_id = m.menu_id WHERE oi.order_id = ?");
    $stmt_items->execute([$active_order['order_id']]);
    $display_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
    $display_items_json = json_encode($display_items);
}

$success_message = '';
$error_message = '';
$trigger_modal_bayar = false;

// ==========================================================
// 4. PROSES ORDER BARU & EDIT ORDER
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['place_order'])) {
    
    $is_edit = isset($_POST['is_edit_mode']) && $_POST['is_edit_mode'] == '1';
    $edit_oid = isset($_POST['edit_order_id']) ? (int)$_POST['edit_order_id'] : 0;

    // Validasi dasar
    if ($has_active_order && !$is_edit) {
        $error_message = "Selesaikan pesanan aktif Anda terlebih dahulu.";
    } elseif ($is_edit && (!$has_active_order || $active_order['order_id'] != $edit_oid)) {
        $error_message = "Pesanan tidak valid untuk diedit.";
    } else {
        $metode_bayar = sanitize($_POST['metode_bayar']);
        $quantities = $_POST['quantity'] ?? [];
        $total_order = 0;
        $order_items_data = [];
        $stock_error = false;

        $koneksi->beginTransaction();
        try {
            // A. Jika Edit Mode: Kembalikan Stok Lama
            if ($is_edit) {
                $old_items = $koneksi->query("SELECT menu_id, quantity FROM order_items WHERE order_id = $edit_oid")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($old_items as $oi) {
                    $koneksi->prepare("UPDATE menu SET stok = stok + ? WHERE menu_id = ?")->execute([$oi['quantity'], $oi['menu_id']]);
                }
                $koneksi->exec("DELETE FROM order_items WHERE order_id = $edit_oid");
            }

            // B. Proses Item Baru
            foreach ($quantities as $menu_id => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $stmt_stok = $koneksi->prepare("SELECT harga, stok, nama_menu FROM menu WHERE menu_id = ? FOR UPDATE");
                    $stmt_stok->execute([$menu_id]);
                    $menu_data = $stmt_stok->fetch(PDO::FETCH_ASSOC);

                    if ($menu_data['stok'] < $qty) {
                        $stock_error = true;
                        $error_message = "Stok " . $menu_data['nama_menu'] . " tidak cukup (sisa: " . $menu_data['stok'] . ").";
                        break; 
                    }
                    $subtotal = $menu_data['harga'] * $qty;
                    $total_order += $subtotal;
                    $order_items_data[] = ['menu_id'=>$menu_id, 'quantity'=>$qty, 'subtotal'=>$subtotal];
                }
            }

            if ($stock_error || $total_order == 0) {
                if(!$error_message) $error_message = "Pilih minimal 1 item.";
                $koneksi->rollBack();
            } else {
                // C. Simpan Data
                if ($is_edit) {
                    $stmt_order = $koneksi->prepare("UPDATE orders SET total_harga = ?, metode_bayar = ? WHERE order_id = ?");
                    $stmt_order->execute([$total_order, $metode_bayar, $edit_oid]);
                    $order_id = $edit_oid;
                    $msg_param = "edit_success=1";
                } else {
                    $stmt_order = $koneksi->prepare("INSERT INTO orders (user_id, total_harga, metode_bayar, status_pembayaran, status_pemesanan) VALUES (?, ?, ?, 'Unpaid', 'Menunggu')");
                    $stmt_order->execute([$user_id, $total_order, $metode_bayar]);
                    $order_id = $koneksi->lastInsertId();
                    $msg_param = "new_order=1";
                }
                
                $stmt_item = $koneksi->prepare("INSERT INTO order_items (order_id, menu_id, quantity, subtotal) VALUES (?, ?, ?, ?)");
                $stmt_upd = $koneksi->prepare("UPDATE menu SET stok = stok - ? WHERE menu_id = ?");

                foreach ($order_items_data as $item) {
                    $stmt_item->execute([$order_id, $item['menu_id'], $item['quantity'], $item['subtotal']]);
                    $stmt_upd->execute([$item['quantity'], $item['menu_id']]);
                }

                $koneksi->commit();
                header("Location: dashboard.php?$msg_param");
                exit;
            }
        } catch (Exception $e) {
            $koneksi->rollBack();
            $error_message = "Gagal memproses pesanan: " . $e->getMessage();
        }
    }
}

// ==========================================================
// 5. PROSES PEMBATALAN
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cancel_order_submit'])) {
    $oid = (int)$_POST['cancel_order_id'];
    $reason = sanitize($_POST['cancel_reason']);
    $cek = $koneksi->query("SELECT status_pembayaran FROM orders WHERE order_id=$oid AND user_id=$user_id")->fetch();
    if($cek && $cek['status_pembayaran'] == 'Unpaid') {
        $items = $koneksi->query("SELECT menu_id, quantity FROM order_items WHERE order_id = $oid")->fetchAll();
        foreach ($items as $item) {
            $koneksi->query("UPDATE menu SET stok = stok + {$item['quantity']} WHERE menu_id = {$item['menu_id']}");
        }
        $stmt_cancel = $koneksi->prepare("UPDATE orders SET status_pembayaran='Canceled', status_pemesanan='Selesai', alasan_batal=? WHERE order_id=?");
        $stmt_cancel->execute([$reason, $oid]);
    }
    header("Location: dashboard.php?tab=riwayat");
    exit;
}

// Load Data Untuk load limit pada Best Seller
$top_menus = $koneksi->query("SELECT menu_id FROM order_items GROUP BY menu_id ORDER BY SUM(quantity) DESC LIMIT 1")->fetchAll(PDO::FETCH_COLUMN);
$menus = $koneksi->query("SELECT * FROM menu ORDER BY menu_id")->fetchAll(PDO::FETCH_ASSOC);
$history = $koneksi->query("SELECT * FROM orders WHERE user_id = $user_id ORDER BY order_date DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);

// Trigger Modal logic
if(isset($_GET['new_order']) && $has_active_order && $active_status_bayar == 'Unpaid') {
    $trigger_modal_bayar = true;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Pelanggan | Trive Coffee</title>
    <link rel="stylesheet" href="style1.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* --- ANIMATED PROGRESS STEPPER --- */
        .stepper-wrapper { margin-top: 25px; display: flex; justify-content: space-between; position: relative; margin-bottom: 30px; }
        .stepper-wrapper::before { position: absolute; top: 15px; left: 0; width: 100%; height: 6px; content: ''; z-index: 1; border-radius: 4px; background: #e0e0e0; }
        @keyframes flowAnim { 0% { background-position: 0 0; } 100% { background-position: 40px 0; } }
        .flow-lvl-1::before { background: linear-gradient(45deg, #e0e0e0 25%, #007bff 25%, #007bff 50%, #e0e0e0 50%, #e0e0e0 75%, #007bff 75%); background-size: 20px 20px; animation: flowAnim 2s linear infinite; }
        .flow-lvl-2::before { background: linear-gradient(45deg, #007bff 25%, #17a2b8 25%, #17a2b8 50%, #007bff 50%, #007bff 75%, #17a2b8 75%); background-size: 20px 20px; animation: flowAnim 1s linear infinite; }
        .flow-lvl-3::before { background: linear-gradient(45deg, #28a745 25%, #5dd879 25%, #5dd879 50%, #28a745 50%, #28a745 75%, #5dd879 75%); background-size: 20px 20px; animation: flowAnim 0.8s linear infinite; }

        .stepper-item { position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; flex: 1; }
        .step-counter { position: relative; z-index: 2; display: flex; justify-content: center; align-items: center; width: 40px; height: 40px; border-radius: 50%; background: #fff; border: 4px solid #e0e0e0; margin-bottom: 6px; color: #999; font-weight: bold; transition: 0.3s; }
        .step-name { color: #999; font-size: 0.75rem; font-weight: bold; text-align: center; }
        .stepper-item.active .step-counter { border-color: #007bff; color: #007bff; transform: scale(1.1); background:#fff; }
        .stepper-item.active .step-name { color: #007bff; }
        .stepper-item.completed .step-counter { background-color: #28a745; border-color: #28a745; color: #fff; }
        .stepper-item.completed .step-name { color: #28a745; }

        .menu-item-customer .image-wrapper { position: relative; width: 100%; height: 120px; overflow: hidden; border-radius: 8px; margin-bottom: 10px; }
        .menu-item-customer img { width: 100%; height: 100%; object-fit: contain; }
        .best-seller-badge { position: absolute; top: 0; left: 0; background: #ffc107; color: #333; font-size: 0.7rem; font-weight: bold; padding: 4px 8px; border-bottom-right-radius: 8px; z-index: 10; box-shadow: 2px 2px 5px rgba(0,0,0,0.2); }
        .habis-overlay { position: absolute; inset: 0; background: rgba(0, 0, 0, 0.6); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 1rem; z-index: 5; border-radius: 8px; backdrop-filter: blur(2px); letter-spacing: 1px; }

        .status-alert-box { padding: 20px; border-radius: 12px; margin-bottom: 25px; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1); background: #fff; border: 1px solid #ddd; }
        .status-badge { padding: 5px 12px; border-radius: 20px; font-size: 0.75rem; color: #fff !important; font-weight: 600; display: inline-block; min-width: 90px; text-align: center; }
        .bg-unpaid { background: #6c757d; } .bg-waiting { background: #17a2b8; } .bg-process { background: #007bff; } .bg-ready { background: #ffc107; color: #333 !important; } .bg-success { background: #28a745; } .bg-cancel { background: #dc3545; }
        
        .disabled-interaction { pointer-events: none; opacity: 0.6; filter: grayscale(90%); }
        .editing-mode .disabled-interaction { pointer-events: auto; opacity: 1; filter: none; }
        .editing-highlight { border: 2px solid #ffc107; transform: scale(1.02); transition: 0.3s; box-shadow: 0 0 15px rgba(255, 193, 7, 0.3); }

        .modal-overlay { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6); padding-top: 60px; backdrop-filter: blur(4px); }
        .modal-content { background-color: #fff; margin: 5% auto; padding: 25px; border-radius: 16px; width: 90%; max-width: 450px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.3); position: relative; }
        .modal-item-list { text-align: left; background: #f9f9f9; padding: 10px; border-radius: 8px; margin: 15px 0; max-height: 150px; overflow-y: auto; font-size: 0.9rem; }
        .modal-item-row { display: flex; justify-content: space-between; border-bottom: 1px dashed #ddd; padding: 5px 0; }
        .modal-total-row { display: flex; justify-content: space-between; font-weight: bold; margin-top: 10px; border-top: 2px solid #ddd; padding-top: 5px; }
        .payment-method-select { width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #ccc; margin-bottom: 15px; font-size: 1rem; }
        
        /* Instruksi Teks */
        .instruction-text { color:#555; font-size:0.95rem; margin-bottom:5px; }
        .oid-highlight { color:var(--primary-color); font-size:1.8rem; margin:10px 0; font-weight:bold; letter-spacing:1px; background:#f0f0f0; display:inline-block; padding:5px 15px; border-radius:8px; border:1px dashed #999; }
        .subtext-alert { color: #dc3545; font-weight: 500; margin-top: 5px; font-size: 0.95rem; }

        .checkmark-circle { width: 80px; height: 80px; position: relative; display: inline-block; vertical-align: top; margin-bottom: 20px; }
        .checkmark-circle .background { width: 80px; height: 80px; border-radius: 50%; background: #28a745; position: absolute; }
        .checkmark-circle .checkmark { border-radius: 5px; }
        .checkmark-circle .checkmark.draw:after { animation-delay: 100ms; animation-duration: 1s; animation-timing-function: ease; animation-name: checkmark; transform: scaleX(-1) rotate(135deg); }
        .checkmark-circle .checkmark:after { opacity: 1; height: 40px; width: 20px; transform-origin: left top; border-right: 7px solid white; border-top: 7px solid white; content: ''; left: 20px; top: 40px; position: absolute; }
        @keyframes checkmark { 0% { height: 0; width: 0; opacity: 1; } 20% { height: 0; width: 20px; opacity: 1; } 40% { height: 40px; width: 20px; opacity: 1; } 100% { height: 40px; width: 20px; opacity: 1; } }
    </style>
</head>
<body>
<header>
    <nav class="navbar section-content">
        <a href="#" class="nav-logo"><h2 class="logo-text">☕ Trive Coffee</h2></a>
        <ul class="nav-menu">
            <li><a href="dashboard.php?tab=pesan" class="nav-link <?= $active_tab=='pesan'?'active':'' ?>">Pesan</a></li>
            <li><a href="dashboard.php?tab=riwayat" class="nav-link <?= $active_tab=='riwayat'?'active':'' ?>">Riwayat</a></li>
            <li><a href="admin/auth.php?logout=true" class="nav-link">Logout</a></li>
        </ul>
    </nav>
</header>

<main class="section-content dashboard-main">
    <section class="dashboard-header">
        <h1 class="section-title">Halo, <?= htmlspecialchars($nama_pelanggan) ?> 👋</h1>
    </section>

    <?php if ($error_message): ?><div class="alert danger-alert"><?= $error_message ?></div><?php endif; ?>
    <?php if ($success_message): ?><div class="alert success-alert"><?= $success_message ?></div><?php endif; ?>

    <!-- STATUS TRACKER -->
    <?php if ($has_active_order): 
        $step1 = $step2 = $step3 = $step4 = ''; $flowClass = ''; 
        if ($active_status_bayar == 'Unpaid') { 
            $step1 = 'active'; 
        } else {
            $step1 = 'completed'; $flowClass = 'flow-lvl-1';
            if ($active_status_pesan == 'Menunggu') $step2 = 'active';
            elseif ($active_status_pesan == 'Diproses') { $step2 = 'completed'; $step3 = 'active'; $flowClass = 'flow-lvl-2'; }
            elseif ($active_status_pesan == 'Ready') { $step2 = 'completed'; $step3 = 'completed'; $step4 = 'active'; $flowClass = 'flow-lvl-3'; }
        }
    ?>
    
    <div class="status-alert-box">
        <div class="stepper-wrapper <?= $flowClass ?>">
            <div class="stepper-item <?= $step1 ?>"><div class="step-counter"><i class="fas fa-wallet"></i></div><div class="step-name">Bayar</div></div>
            <div class="stepper-item <?= $step2 ?>"><div class="step-counter"><i class="fas fa-hourglass-start"></i></div><div class="step-name">Antri</div></div>
            <div class="stepper-item <?= $step3 ?>"><div class="step-counter"><i class="fas fa-blender"></i></div><div class="step-name">Proses</div></div>
            <div class="stepper-item <?= $step4 ?>"><div class="step-counter"><i class="fas fa-bell"></i></div><div class="step-name">Ambil</div></div>
        </div>

        <?php if ($active_status_bayar == 'Unpaid'): ?>
            <h3>Pesanan Terkirim</h3>
            <p>Silakan selesaikan pembayaran untuk <b>No. Pesanan <?= $display_oid ?></b>.</p>
            <p class="subtext-alert">Silahkan selesaikan pembayaran terlebih dahulu dengan menemui kasir.</p>
            
            <div style="margin-top:15px; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                <button onclick="openPaymentInfo()" class="primary-button btn-sm">Lihat Pesanan</button>
                <button onclick="enableEditMode()" class="primary-button btn-sm" style="background:#ffc107; color:#333;">Edit Pesanan</button>
                <button onclick="openCancelModal('<?= $active_order['order_id'] ?>')" class="danger-button btn-sm">Batalkan Pesanan</button>
            </div>
        <?php elseif ($active_status_bayar == 'Paid' && $active_status_pesan == 'Menunggu'): ?>
            <h3>Belum Diproses</h3><p>Pembayaran sudah kami terima. Menunggu barista memproses pesanan.</p>
        <?php elseif ($active_status_pesan == 'Diproses'): ?>
            <h3 style="color:#007bff;">Sedang Diproses</h3><p>Barista kami sedang meracik pesananmu ❤️</p>
        <?php elseif ($active_status_pesan == 'Ready'): ?>
            <h3 style="color:#28a745;">PESANAN SIAP!</h3><p>Silahkan menuju kasir untuk mengambil No. Pesanan: <span style="background:#333; color:#fff; padding:2px 8px; border-radius:4px;"><?= $display_oid ?></span></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <!-- TAB PESAN -->
    <section id="tab-pesan" class="dashboard-section tab-content <?= $active_tab=='pesan'?'active':'' ?>">
        <h2 class="section-title-sm">Menu Kami</h2>
        
        <div id="menu-container-div" class="<?= $has_active_order ? 'disabled-interaction' : '' ?>">
            <form method="POST" action="dashboard.php" id="order-form">
                <input type="hidden" name="is_edit_mode" id="is_edit_mode" value="0">
                <input type="hidden" name="edit_order_id" id="edit_order_id_input" value="">

                <div class="menu-order-container">
                    <div class="menu-order-list">
                        <?php foreach ($menus as $menu): ?>
                        <div class="menu-item-customer" 
                                data-id="<?= $menu['menu_id'] ?>"
                                data-name="<?= htmlspecialchars($menu['nama_menu']) ?>"
                                data-price="<?= $menu['harga'] ?>"
                                data-stok="<?= $menu['stok'] ?>">

                            <div class="image-wrapper">
                                <?php if(in_array($menu['menu_id'], $top_menus)): ?>
                                    <div class="best-seller-badge"><i class="fas fa-star"></i> Best Seller</div>
                                <?php endif; ?>
                                <?php if($menu['stok'] <= 0): ?>
                                    <div class="habis-overlay">Habis</div>
                                <?php endif; ?>
                                <img src="<?= $menu['gambar'] ?>" class="menu-item-image">
                            </div>

                            <h3 class="menu-item-title"><?= $menu['nama_menu'] ?></h3>
                            <p class="menu-item-price">Rp <?= number_format($menu['harga'],0,',','.') ?></p>
                            <p><span class="badge-stok" id="stok-label-<?= $menu['menu_id'] ?>">Sisa Stok: <?= $menu['stok'] ?></span></p>

                            <div class="quantity-control">
                                <button type="button" class="quantity-btn minus-btn" data-id="<?= $menu['menu_id'] ?>">-</button>
                                <span class="quantity-display" id="qty-display-<?= $menu['menu_id'] ?>">0</span>
                                <input type="hidden" name="quantity[<?= $menu['menu_id'] ?>]" id="input-qty-<?= $menu['menu_id'] ?>" value="0">
                                <button type="button" class="quantity-btn plus-btn" data-id="<?= $menu['menu_id'] ?>" id="btn-plus-<?= $menu['menu_id'] ?>" <?= $menu['stok']<=0?'disabled':'' ?>>+</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="order-summary-wrapper">
                        <div class="order-summary-box sticky-summary" id="summary-box">
                            <h3 class="summary-title">Pesananmu</h3>
                            <div id="normal-summary-controls">
                                <div id="item-details-list"><p class="placeholder-text">Pilih menu dulu...</p></div>
                                <div class="summary-detail total"><span>Total:</span><span id="grand-total">Rp 0</span></div>
                                <label>Bayar via:</label>
                                <select name="metode_bayar" id="metode_bayar" class="form-control">
                                    <option value="Tunai">Tunai (Kasir)</option>
                                    <option value="QRIS">QRIS Trive Coffee</option>
                                </select>
                                <button type="button" id="confirm-order-btn" class="primary-button full-width" disabled>Pesan Sekarang</button>
                            </div>
                            <div id="edit-summary-controls" style="display:none;">
                                <div class="alert" style="background:#fff3cd; color:#856404; font-size:0.85rem; padding:10px; margin-bottom:10px;">
                                    <i class="fas fa-info-circle"></i> Mode Edit Aktif
                                </div>
                                <button type="button" id="confirm-edit-btn" class="primary-button full-width">Simpan Perubahan</button>
                                <button type="button" onclick="disableEditMode()" class="danger-button full-width" style="margin-top:10px; background:#6c757d;">Batal Edit</button>
                            </div>
                            <button type="submit" id="submit-order-form" name="place_order" style="display:none"></button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- TAB RIWAYAT -->
    <section id="tab-riwayat" class="dashboard-section tab-content <?= $active_tab=='riwayat'?'active':'' ?>">
        <h2 class="section-title-sm">Riwayat Jajan</h2>
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th>No. Pesanan</th><th>Waktu</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $o): 
                        $badgeClass = 'bg-unpaid'; $statusText = 'Belum Bayar';
                        if ($o['status_pembayaran'] == 'Unpaid') { $badgeClass = 'bg-unpaid'; } 
                        elseif ($o['status_pembayaran'] == 'Canceled') { $badgeClass = 'bg-cancel'; $statusText = 'Dibatalkan'; } 
                        else {
                            if ($o['status_pemesanan'] == 'Menunggu') { $badgeClass = 'bg-waiting'; $statusText = 'Belum Diproses'; }
                            elseif ($o['status_pemesanan'] == 'Diproses') { $badgeClass = 'bg-process'; $statusText = 'Sedang Diproses'; }
                            elseif ($o['status_pemesanan'] == 'Ready') { $badgeClass = 'bg-ready'; $statusText = 'Menunggu Pengambilan'; }
                            elseif ($o['status_pemesanan'] == 'Selesai') { $badgeClass = 'bg-success'; $statusText = 'Selesai'; }
                        }
                    ?>
                    <tr>
                        <td><?= formatOrderID($o['order_date'], $o['order_id']) ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($o['order_date'])) ?></td>
                        <td>Rp <?= number_format($o['total_harga'],0,',','.') ?></td>
                        <td><span class="status-badge <?= $badgeClass ?>"><?= $statusText ?></span>
                        <?php if($o['status_pembayaran'] == 'Canceled' && !empty($o['alasan_batal'])): ?>
                            <div style="color: #dc3545; font-size: 0.75rem; margin-top: 5px; font-weight: bold; font-style: italic;">Reason: <?= htmlspecialchars($o['alasan_batal']) ?></div>
                        <?php endif; ?>
                        </td>
                        <td><?php if ($o['status_pembayaran']=='Unpaid') echo "<button onclick=\"openCancelModal('".$o['order_id']."')\" class='danger-button btn-sm'>Batal</button>"; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- MODAL PEMBAYARAN -->
<div id="payment-modal" class="modal-overlay">
    <div class="modal-content">
        <h2 class="section-title-sm" id="modal-title">Pembayaran</h2>
        
        <div class="modal-item-list">
            <?php foreach($display_items as $item): ?>
            <div class="modal-item-row"><span><?= $item['quantity'] ?>x <?= $item['nama_menu'] ?></span><span><?= number_format($item['subtotal'],0,',','.') ?></span></div>
            <?php endforeach; ?>
            <div class="modal-total-row"><span>Total Bayar</span><span>Rp <?= $display_total ?></span></div>
        </div>

        <label style="display:block; text-align:left; margin-bottom:5px; font-size:0.9rem;">Metode Pembayaran:</label>
        <select id="modal-payment-select" class="payment-method-select" onchange="changePaymentMethodInModal()">
            <option value="Tunai" <?= $active_method=='Tunai'?'selected':'' ?>>Tunai (Kasir)</option>
            <option value="QRIS" <?= $active_method=='QRIS'?'selected':'' ?>>QRIS Trive Coffee</option>
        </select>

        <div id="qris-content" style="display:none;">
            <img src="assets/qris.jpg" style="max-width:180px; padding:5px; margin-bottom:10px;">
            <p class="instruction-text">Silahkan scan QRIS berikut dengan biaya nominal yang sudah ditentukan serta pergi ke kasir untuk memvalidasi pembayaran.</p>
            <div class="oid-highlight"><?= $display_oid ?></div>
        </div>

        <div id="tunai-content" style="display:none;">
            <p class="instruction-text">Silahkan pergi ke kasir dengan menyebutkan nomor pesanan dibawah:</p>
            <div class="oid-highlight"><?= $display_oid ?></div>
        </div>

        <button class="primary-button" onclick="savePaymentMethod()">Simpan</button>
    </div>
</div>

<div id="cancel-modal" class="modal-overlay">
    <div class="modal-content">
        <h2 class="section-title-sm">Batalkan Pesanan?</h2>
        <form method="POST" action="dashboard.php">
            <input type="hidden" name="cancel_order_id" id="cancel_order_id">
            <textarea name="cancel_reason" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:8px; margin:15px 0; height:80px;" placeholder="Alasan pembatalan..."></textarea>
            <div style="display:flex; gap:10px; justify-content:center;">
                <button type="submit" name="cancel_order_submit" class="danger-button">Konfirmasi</button>
                <button type="button" onclick="closeModal('cancel-modal')" class="primary-button" style="background:#777;">Kembali</button>
            </div>
        </form>
    </div>
</div>

<div id="status-popup-modal" class="modal-overlay">
    <div class="modal-content">
        <div class="checkmark-circle"><div class="background"></div><div class="checkmark draw"></div></div>
        <h2 id="popup-title">Status Berubah!</h2><p id="popup-message"></p>
        <button class="primary-button" onclick="window.location.reload()" style="margin-top:15px;">Oke</button>
    </div>
</div>

<audio id="notif-sound" src="assets/preview.mp3"></audio>

<script>
const activeOrderId = "<?= $active_order['order_id'] ?? 0 ?>"; 
const activeOrderMethod = "<?= $active_method ?>";
const hasActiveOrder = <?= $has_active_order ? 'true' : 'false' ?>;
const triggerModalBayar = <?= $trigger_modal_bayar ? 'true' : 'false' ?>;
const existingItems = <?= $display_items_json ?>;

// --- LOGIC CART UTAMA ---
let cart = {}; 
function formatRupiah(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n); }

function updateCart(id, change) {
    const el = document.querySelector(`.menu-item-customer[data-id="${id}"]`);
    if(!el) return;
    const name = el.dataset.name;
    const price = parseInt(el.dataset.price);
    let maxLimit = parseInt(el.dataset.maxLimit || el.dataset.stok); 
    if (!cart[id]) cart[id] = { name, price, qty: 0 };
    let newQty = cart[id].qty + change;
    
    if (newQty > maxLimit) { alert(`Stok cuma sisa ${maxLimit}`); return; }
    if (newQty < 0) newQty = 0;
    
    cart[id].qty = newQty;
    document.getElementById(`qty-display-${id}`).textContent = newQty;
    document.getElementById(`input-qty-${id}`).value = newQty;
    
    const btnPlus = document.getElementById(`btn-plus-${id}`);
    if(newQty >= maxLimit) btnPlus.disabled = true; else btnPlus.disabled = false;

    if (newQty === 0) delete cart[id];
    renderSummary();
}

function renderSummary() {
    let total = 0, count = 0, html = '';
    for (let id in cart) {
        let sub = cart[id].qty * cart[id].price;
        total += sub; count += cart[id].qty;
        html += `<div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>${cart[id].qty}x ${cart[id].name}</span><span>${formatRupiah(sub)}</span></div>`;
    }
    const itemList = document.getElementById('item-details-list');
    const grandTotal = document.getElementById('grand-total');
    const btn = document.getElementById('confirm-order-btn');
    const btnEdit = document.getElementById('confirm-edit-btn');
    if (count === 0) {
        itemList.innerHTML = '<p class="placeholder-text">Pilih menu dulu...</p>';
        if(btn) btn.disabled = true; if(btnEdit) btnEdit.disabled = true;
    } else {
        itemList.innerHTML = html;
        if(btn) btn.disabled = false; if(btnEdit) btnEdit.disabled = false;
    }
    grandTotal.textContent = formatRupiah(total);
}
document.querySelectorAll('.minus-btn').forEach(b => b.addEventListener('click', () => updateCart(b.dataset.id, -1)));
document.querySelectorAll('.plus-btn').forEach(b => b.addEventListener('click', () => updateCart(b.dataset.id, 1)));

// --- EDIT MODE ---
function enableEditMode() {
    if (!existingItems || existingItems.length === 0) return;
    document.getElementById('menu-container-div').classList.remove('disabled-interaction');
    document.getElementById('menu-container-div').classList.add('editing-mode');
    document.getElementById('summary-box').classList.add('editing-highlight');
    document.getElementById('is_edit_mode').value = '1';
    document.getElementById('edit_order_id_input').value = activeOrderId;
    cart = {}; 
    existingItems.forEach(item => {
        const el = document.querySelector(`.menu-item-customer[data-id="${item.menu_id}"]`);
        if(el) {
            let dbStok = parseInt(el.dataset.stok);
            let userQty = parseInt(item.quantity);
            el.dataset.maxLimit = dbStok + userQty;
            cart[item.menu_id] = { name: item.nama_menu, price: parseInt(item.harga), qty: userQty };
            document.getElementById(`qty-display-${item.menu_id}`).textContent = userQty;
            document.getElementById(`input-qty-${item.menu_id}`).value = userQty;
        }
    });
    renderSummary();
    document.getElementById('metode_bayar').value = activeOrderMethod;
    document.getElementById('normal-summary-controls').style.display = 'none';
    document.getElementById('edit-summary-controls').style.display = 'block';
    document.getElementById('menu-container-div').scrollIntoView({behavior: "smooth"});
}
function disableEditMode() { if(!confirm("Yakin ingin membatalkan edit?")) return; window.location.reload(); }
const confirmOrderBtn = document.getElementById('confirm-order-btn');
const confirmEditBtn = document.getElementById('confirm-edit-btn');
const submitOrderForm = document.getElementById('submit-order-form');
if(confirmOrderBtn) confirmOrderBtn.addEventListener('click', () => { if(confirm('Pesan sekarang?')) submitOrderForm.click(); });
if(confirmEditBtn) confirmEditBtn.addEventListener('click', () => { if(confirm('Simpan perubahan pesanan?')) submitOrderForm.click(); });

// --- MODAL & STATUS ---
function openPaymentInfo() { document.getElementById('payment-modal').style.display = 'block'; changePaymentMethodInModal(); }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
function openCancelModal(oid) { document.getElementById('cancel_order_id').value = oid; document.getElementById('cancel-modal').style.display = 'block'; }
function changePaymentMethodInModal() {
    const val = document.getElementById('modal-payment-select').value;
    document.getElementById('qris-content').style.display = val === 'QRIS' ? 'block' : 'none';
    document.getElementById('tunai-content').style.display = val === 'Tunai' ? 'block' : 'none';
}
function savePaymentMethod() {
    const fd = new FormData();
    fd.append('update_payment_method', '1'); fd.append('order_id', activeOrderId);
    fd.append('new_method', document.getElementById('modal-payment-select').value);
    fetch('dashboard.php', { method: 'POST', body: fd }).then(r=>r.json()).then(d=>{ if(d.status==='success') closeModal('payment-modal'); });
}

// Clean URL parameter
if (window.history.replaceState) {
    const url = new URL(window.location.href);
    if(url.searchParams.has('new_order')){
        url.searchParams.delete('new_order');
        window.history.replaceState(null, null, url);
    }
}

if(triggerModalBayar) openPaymentInfo();

// AUTO REFRESH
if (hasActiveOrder) {
    let lastPesan = "<?= $active_status_pesan ?>"; 
    let lastBayar = "<?= $active_status_bayar ?>"; 
    setInterval(() => {
        if(document.getElementById('is_edit_mode').value == '1') return;
        fetch(`dashboard.php?ajax=check_status&oid=${activeOrderId}`).then(r=>r.json()).then(data=>{
            if(!data) return;
            let change = false, title="", msg="";
            if (lastBayar==='Unpaid' && data.status_pembayaran==='Paid') { 
                title="Pembayaran Diterima!"; msg="Pesanan masuk antrian."; change=true; 
            }
            else if (lastPesan==='Menunggu' && data.status_pemesanan==='Diproses') { title="Diproses!"; msg="Barista sedang bekerja."; change=true; }
            else if (lastPesan==='Diproses' && data.status_pemesanan==='Ready') { title="Siap!"; msg="Ambil di kasir."; change=true; }
            else if (lastPesan==='Ready' && data.status_pemesanan==='Selesai') { title="Selesai!"; msg="Terima kasih."; change=true; }
            
            if(change) {
                // FORCE CLOSE MODAL BAYAR
                document.getElementById('payment-modal').style.display = 'none';
                
                document.getElementById('popup-title').innerText = title;
                document.getElementById('popup-message').innerText = msg;
                document.getElementById('status-popup-modal').style.display = 'block';
                document.getElementById('notif-sound').play().catch(()=>{});
                setTimeout(()=>window.location.reload(), 2500);
            }
        });
    }, 3000); 
}
</script>
</body>
</html>