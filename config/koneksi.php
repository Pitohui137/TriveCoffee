<?php
// Mulai sesi
session_start();

// Kredensial Database
$host = "localhost";
$dbname = "projectsppsi";
$username = "root";
$password = "";

// Buat koneksi
try {
    $koneksi = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $koneksi->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // echo "Koneksi berhasil!"; // Untuk testing koneksi
} catch (PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}

// Fungsi untuk mengamankan input
function sanitize($data) {
    global $koneksi;
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Fungsi untuk redirect
function redirect($url) {
    header("Location: " . $url);
    exit();
}

// Cek apakah user sudah login
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        $path = strpos($_SERVER['PHP_SELF'], 'admin') !== false ? '../login.php' : 'login.php';
        redirect($path); 
    }
}

// Cek Role (Diperbarui: Memastikan $allowed_roles selalu array)
function checkRole($allowed_roles) {
    if (!is_array($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }
    
    checkLogin();
    $current_role = $_SESSION['role'];
    
    // Admin (manager/kasir) diizinkan melihat halaman admin lain,
    // tetapi aksi dibatasi di level file kasir.php/manager.php
    if ($current_role == 'pelanggan' && !in_array('pelanggan', $allowed_roles)) {
        die("Akses ditolak. Anda tidak memiliki izin untuk halaman ini.");
    }
    
    // Jika user adalah admin (kasir/manager) dan halaman yang diakses bukan halaman pelanggan,
    // kita biarkan, tapi kita pastikan dia tidak mengakses halaman yang hanya untuk Pelanggan.
    if (!in_array($current_role, ['pelanggan', 'kasir', 'manager'])) {
        die("Peran tidak valid.");
    }
}
?>