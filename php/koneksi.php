<?php
$conn = new mysqli("localhost", "root", "", "spk_siswa");

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
?>