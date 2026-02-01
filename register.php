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
    $nama = sanitize($_POST['reg-name']);
    $email = sanitize($_POST['reg-email']);
    $password = $_POST['reg-password'];
    $confirm_password = $_POST['reg-confirm'];

    if ($password !== $confirm_password) {
        $error = "Konfirmasi password tidak cocok!";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter!";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $role = 'pelanggan';

        try {
            $stmt = $koneksi->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$nama, $email, $hashed_password, $role]);

            $user_id = $koneksi->lastInsertId();
            $_SESSION['user_id'] = $user_id;
            $_SESSION['nama'] = $nama;
            $_SESSION['role'] = $role;

            redirect('dashboard.php');
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = "Email sudah terdaftar. Silakan gunakan email lain.";
            } else {
                $error = "Terjadi kesalahan saat registrasi.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Trive Coffee</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="style1.css?">
</head>
<body>

    <header>
        <nav class="navbar section-content">
            <a href="index.php" class="nav-logo">
                <h2 class="logo-text">☕ Trive Coffee</h2>
            </a>
            <ul class="nav-menu">
                <button id="menu-close-button" class="fas fa-times"></button>
                <li class="nav-item">
                    <a href="login.php" class="nav-link">Login</a>
                </li>
                <li class="nav-item">
                    <a href="register.php" class="nav-link active">Register</a>
                </li>
            </ul>
            <button id="menu-open-button" class="fas fa-bars"></button>
        </nav>
    </header>

    <main>
        <section class="auth-section">
            <div class="section-content auth-content">
                <div class="auth-box">
                    <h2 class="section-title">Register</h2>
                    <p class="auth-subtitle">Bikin akun dulu biar tiap pesen kopi jadi lebih gampang ✨</p>

                    <?php if ($error): ?>
                        <div class="alert danger-alert"><?= $error ?></div>
                    <?php endif; ?>

                    <form class="auth-form" method="POST" action="register.php">
                        
                        <div class="form-group">
                            <label for="reg-name">Nama Lengkap</label>
                            <input type="text" id="reg-name" name="reg-name" placeholder="Nama kamu" required>
                        </div>

                        <div class="form-group">
                            <label for="reg-email">Email</label>
                            <input type="email" id="reg-email" name="reg-email" placeholder="contoh: kamu@mail.com" required>
                        </div>

                        <!-- PASSWORD -->
                        <div class="form-group" style="position: relative;">
                            <label for="reg-password">Password</label>
                            <input type="password" id="reg-password" name="reg-password" placeholder="Minimal 6 karakter" required>

                            <i id="toggleRegPassword"
                               class="fa-solid fa-eye"
                               style="position:absolute; right:10px; top:38px; cursor:pointer; color:#666; display:none;">
                            </i>
                        </div>

                        <!-- CONFIRM PASSWORD -->
                        <div class="form-group" style="position: relative;">
                            <label for="reg-confirm">Konfirmasi Password</label>
                            <input type="password" id="reg-confirm" name="reg-confirm" placeholder="Ulangi password" required>

                            <i id="toggleRegConfirm"
                               class="fa-solid fa-eye"
                               style="position:absolute; right:10px; top:38px; cursor:pointer; color:#666; display:none;">
                            </i>
                        </div>

                        <button type="submit" class="button auth-button">Buat Akun</button>

                        <p class="auth-switch">
                            Udah punya akun?
                            <a href="login.php">Login aja</a>
                        </p>
                    </form>

                </div>
            </div>
        </section>
    </main>

    <!-- REVEAL PASSWORD SCRIPT -->
    <script>
        const regPass = document.getElementById("reg-password");
        const regConfirm = document.getElementById("reg-confirm");

        const togglePass = document.getElementById("toggleRegPassword");
        const toggleConfirm = document.getElementById("toggleRegConfirm");

        // Munculkan icon saat user mengetik
        regPass.addEventListener("input", () => {
            togglePass.style.display = regPass.value.length > 0 ? "block" : "none";
        });

        regConfirm.addEventListener("input", () => {
            toggleConfirm.style.display = regConfirm.value.length > 0 ? "block" : "none";
        });

        // Toggle untuk password utama
        togglePass.addEventListener("click", function () {
            const type = regPass.getAttribute("type") === "password" ? "text" : "password";
            regPass.setAttribute("type", type);
            this.classList.toggle("fa-eye");
            this.classList.toggle("fa-eye-slash");
        });

        // Toggle untuk konfirmasi password
        toggleConfirm.addEventListener("click", function () {
            const type = regConfirm.getAttribute("type") === "password" ? "text" : "password";
            regConfirm.setAttribute("type", type);
            this.classList.toggle("fa-eye");
            this.classList.toggle("fa-eye-slash");
        });
    </script>

    <script src="script.js?"></script>
</body>
</html>
