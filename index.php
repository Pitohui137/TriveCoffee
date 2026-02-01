<?php
require_once 'config/koneksi.php';

// Ambil data menu
$stmt_menu = $koneksi->query("SELECT * FROM menu");
$menus = $stmt_menu->fetchAll(PDO::FETCH_ASSOC);

// Tentukan status login
$is_logged_in = isset($_SESSION['user_id']);
$user_name = $is_logged_in ? htmlspecialchars($_SESSION['nama']) : 'Tamu';
$user_role = $is_logged_in ? $_SESSION['role'] : '';

// Tentukan link navigasi otentikasi
$auth_link_html = '';
if ($is_logged_in) {
    $dashboard_link = ($user_role == 'pelanggan') ? 'dashboard.php' : 'admin/' . $user_role . '.php';
    $auth_link_html = '
        <li class="nav-item">
            <a href="' . $dashboard_link . '" class="nav-link active">Halo, ' . explode(' ', $user_name)[0] . '</a>
        </li>
        <li class="nav-item">
            <a href="admin/auth.php?logout=true" class="nav-link">Logout</a>
        </li>
    ';
    $menu_action_link = 'dashboard.php?tab=pesan';
    $menu_action_text = 'Pesan';
} else {
    $auth_link_html = '
        <li class="nav-item">
            <a href="login.php" class="nav-link">Login</a>
        </li>
        <li class="nav-item">
            <a href="register.php" class="nav-link">Register</a>
        </li>
    ';
    $menu_action_link = 'login.php';
    $menu_action_text = 'Pesan';
}
?>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coffe Website | TriveCoffe</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel ="stylesheet" href="style1.css?1">
</head>
<body>
    <!-- Header / Navbar -->
    <header>
        <nav class="navbar section-content">
            <a href="#home" class="nav-logo">
                <h2 class="logo-text"> ☕ Trive Coffee</h2>
            </a>
            <ul class="nav-menu">
                <button id="menu-close-button" class="fas fa-times"></button>
            <li class="nav-item">
            <a href="#home" class="nav-link">Home</a>
        </li>
        <li class="nav-item">
            <a href="#about" class="nav-link">About</a>
        </li>
        <li class="nav-item">
            <a href="#menu" class="nav-link">Menu</a>
        </li>
        <li class="nav-item">
            <a href="#" id="contact-link" class="nav-link">Contact</a>
        </li>
        <?= $auth_link_html ?>
    </ul>

        <button id="menu-open-button" class="fas fa-bars"></button>
        </nav>
    </header>
    <main>
        <!-- Hero section -->
        <section class="hero-section" id="home">
         <div class="section-content">
           <div class="hero-details">
            <h2 class="title">Best Coffe</h2>
            <h3 class="subtitle">Make your day great with our special coffe</h3>
            <p class="description">Welcome to our coffe paradise, where every bean tells a story and every cup sparks joy.</p>

            <div class="button">
                <?php if ($is_logged_in && $user_role == 'pelanggan'): ?>
                    <a href="dashboard.php?tab=pesan" class="button order-now">Pesan Sekarang</a>
                <?php else: ?>
                    <!-- Tombol utama diarahkan ke login jika belum login -->
                    <a href="login.php" class="button order-now">Login untuk Pesan</a>
                <?php endif; ?>
                <a href="#" id="contact-btn-hero" class="button contact-us">Contact Us</a>
            </div>
           </div> 
           <div class="hero-image-wrapper">
            <img src="assets/image/kopi.png" alt="Hero"
            class="hero-image">
           </div>
         </div>   
        </section>

        <!-- About section -->
         <section class="about-section" id="about">
            <div class="section-content">
             <div class="about-image-wrapper">
               <img src="assets/image/logo.png" alt="About"
               class="about-image"> 
             </div>   
             <div class="about-details">
                <h2 class="section-title">About Us</h2>
                <p class="text">Trive Coffee hadir untuk nemenin hari-hari kamu dengan kopi enak, vibes nyaman, dan suasana yang bikin betah. Buat kami, kopi itu bukan cuma minuman, tapi mood booster, teman cerita, dan alasan buat berhenti sejenak dari hectic-nya hidup.
                    Di sini kamu bebas jadi diri sendiri—mau kerja, nongkrong, overthinking, atau healing pelan-pelan juga boleh. Dengan biji kopi pilihan dan racikan penuh rasa, kami siap nemenin setiap momen kamu, satu cangkir demi satu cangkir.
                    Welcome to Trive Coffee.
                    Tempat di mana rasa, suasana, dan cerita baru dimulai.
                </p>
                <div class="social-link-list">
                 <a href="#" class="social-link"><i class="fa-brands fa-facebook"></i></a>   
                    <a href="#" class="social-link"><i class="fa-brands fa-instagram"></i></a>
                    <a href="#" class="social-link"><i class="fa-brands fa-twitter"></i></a>
                </div>
             </div>
            </div>
         </section>

         <!-- Menu section -->
         <section class="menu-section" id="menu">
            <h2 class="section-title">Our Menu</h2>
            <div class="section-content">
                <ul class="menu-list">
                    <?php foreach ($menus as $menu): ?>
                    <li class="menu-item">
                        <img src="<?= $menu['gambar'] ?>" alt="<?= $menu['nama_menu'] ?>" class="menu-item-image">
                        <h3 class="menu-item-title"><?= $menu['nama_menu'] ?></h3>
                        <p class="menu-item-price">Rp <?= number_format($menu['harga'], 0, ',', '.') ?></p>
                        
                        <div class="quantity-control">
                            <!-- Tombol Pesan di menu selalu ada, mengarah ke dashboard jika login, atau ke login jika belum -->
                            <a href="<?= $menu_action_link ?>" class="primary-button btn-sm"><?= $menu_action_text ?></a>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            </section>
    </main>

    <!-- Modal Pop-up Contact -->
    <div id="contact-modal" class="modal-overlay">
        <div class="modal-content">
            <span class="modal-close-btn">&times;</span>
            <h2 class="section-title-sm">Hubungi Kami</h2>
            <p>Punya pertanyaan? Langsung chat tim Trive Coffee!</p>

            <div class="contact-links">
                <a href="https://wa.me/628123456789" target="_blank" class="contact-link-item whatsapp">
                    <i class="fab fa-whatsapp"></i>
                    <span>WhatsApp (0812-3456-789)</span>
                </a>
                <a href="tel:+628123456789" class="contact-link-item phone">
                    <i class="fas fa-phone"></i>
                    <span>Telepon Langsung</span>
                </a>
            </div>
        </div>
    </div>

    <script src="script.js"></script>
</body>
</html>