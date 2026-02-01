<?php
require_once '../config/koneksi.php';

if (isset($_GET['logout'])) {
    session_destroy();
    redirect('../login.php');
}
?>