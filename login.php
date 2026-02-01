<?php
require_once 'config/koneksi.php';

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] == 'pelanggan') {
        redirect('dashboard.php');
    } else {
        redirect('admin/' . $_SESSION['role'] . '.php');
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = sanitize($_POST['login-email']);
    $password = $_POST['login-password'];

    // Cek apakah email ada
    $stmt = $koneksi->prepare("SELECT user_id, nama, password, role FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        // Email tidak ditemukan
        $error = "Akun belum terdaftar, silakan <a href='register.php' style='color:#721c24;font-weight:bold;text-decoration:underline;'>Register dulu</a>.";
    } else {
        // Email ada, cek password
        if (password_verify($password, $user['password'])) {

            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] == 'pelanggan') {
                redirect('dashboard.php');
            } elseif ($user['role'] == 'kasir') {
                redirect('admin/kasir.php');
            } elseif ($user['role'] == 'manager') {
                redirect('admin/manager.php');
            }

        } else {
            // Email ada tapi password salah
            $error = "Maaf Email/Password Anda Tidak Sesuai";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Trive Coffee</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="style1.css?v=2">
</head>
<body>
    <!-- Header / Navbar -->
    <header>
        <nav class="navbar section-content">
            <a href="index.php" class="nav-logo">
                <h2 class="logo-text">☕ Trive Coffee</h2>
            </a>
            <ul class="nav-menu">
                <button id="menu-close-button" class="fas fa-times"></button>
                <li class="nav-item">
                    <a href="login.php" class="nav-link active">Login</a>
                </li>
                <li class="nav-item">
                    <a href="register.php" class="nav-link">Register</a>
                </li>
            </ul>
            <button id="menu-open-button" class="fas fa-bars"></button>
        </nav>
    </header>

    <main>
        <section class="auth-section">
            <div class="section-content auth-content">
                <div class="auth-box">
                    <h2 class="section-title">Login</h2>
                    <p class="auth-subtitle">Masuk dulu biar bisa lanjut pesan kopi favorit kamu ☕</p>

                    <?php if ($error): ?>
                        <div class="alert danger-alert"><?= $error ?></div>
                    <?php endif; ?>

                    <form class="auth-form" method="POST" action="login.php">

                        <div class="form-group">
                            <label for="login-email">Email</label>
                            <input type="email" id="login-email" name="login-email" placeholder="contoh: kamu@mail.com" required>
                        </div>

                        <!-- PASSWORD + EYE ICON -->
                        <div class="form-group" style="position: relative;">
                            <label for="login-password">Password</label>
                            <input type="password" id="login-password" name="login-password" placeholder="••••••••" required>

                            <i id="togglePassword" 
                               class="fa-solid fa-eye"
                               style="position:absolute; right:10px; top:38px; cursor:pointer; color:#666;">
                            </i>
                        </div>

                        <button type="submit" class="button auth-button">Login</button>

                        <p class="auth-switch">
                            Belum punya akun?
                            <a href="register.php">Register dulu</a>
                        </p>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <script>
        const passwordInput = document.getElementById("login-password");
        const togglePassword = document.getElementById("togglePassword");

        togglePassword.style.display = "none";

        passwordInput.addEventListener("input", function() {
            togglePassword.style.display = passwordInput.value.length > 0 ? "block" : "none";
        });

        togglePassword.addEventListener("click", function () {
            const type = passwordInput.getAttribute("type") === "password" ? "text" : "password";
            passwordInput.setAttribute("type", type);

            this.classList.toggle("fa-eye");
            this.classList.toggle("fa-eye-slash");
        });
    </script>

    <script src="script.js"></script>
</body>
</html>
