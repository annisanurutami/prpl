<?php

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'learnedc';

// Inisialisasi variabel koneksi
$koneksi = null;
$db_connected = false;
$db_error = '';

try {
    // Menonaktifkan laporan error mysqli bawaan agar tidak menampilkan fatal error jika DB belum dibuat
    mysqli_report(MYSQLI_REPORT_OFF);
    
    $koneksi = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);
    
    if ($koneksi) {
        $db_connected = true;
        mysqli_set_charset($koneksi, "utf8mb4");
    } else {
        $db_error = mysqli_connect_error();
    }
} catch (Exception $e) {
    $db_connected = false;
    $db_error = $e->getMessage();
}

/**
 * Helper function untuk mendapatkan koneksi
 */
function getDbConnection() {
    global $koneksi;
    return $koneksi;
}
