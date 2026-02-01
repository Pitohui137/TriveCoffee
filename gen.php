<?php
$password_plain = 'manager123';
$hashed_password = password_hash($password_plain, PASSWORD_DEFAULT);

echo "Password Plain: " . $password_plain . "<br>";
echo "Hash Baru (Bcrypt): " . $hashed_password . "<br>";
?>