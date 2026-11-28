<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/koneksi.php';

$error_message = '';
$setup_required = false;
$database_ready = $db_connected && $koneksi instanceof mysqli;

if ($database_ready) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $result = mysqli_query($koneksi, 'SELECT (SELECT COUNT(*) FROM admin)+(SELECT COUNT(*) FROM guru)+(SELECT COUNT(*) FROM siswa) AS total');
        $setup_required = (int)mysqli_fetch_assoc($result)['total'] === 0;
    } catch (Throwable $error) {
        error_log('learnEDC login: ' . $error->getMessage());
        $database_ready = false;
        $error_message = 'Database belum siap. Pastikan skema learnedc.sql sudah diimpor.';
    }
}

if (!empty($_SESSION['account_id']) && !empty($_SESSION['role'])) {
    header('Location: app.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!$database_ready) {
        $error_message = 'Koneksi database tidak tersedia. Periksa konfigurasi koneksi.php.';
    } elseif (!hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error_message = 'Sesi formulir tidak valid. Muat ulang halaman dan coba kembali.';
    } elseif (($_POST['action'] ?? '') === 'setup_admin') {
        $name = trim((string)($_POST['nama_admin'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if (!$setup_required) {
            $error_message = 'Setup awal sudah dikunci karena akun sekolah telah tersedia. Silakan masuk dengan akun yang ada.';
        } elseif ($name === '' || $username === '' || strlen($password) < 10) {
            $error_message = 'Nama, username, dan password minimal 10 karakter wajib diisi.';
        } else {
            try {
                $stmt = mysqli_prepare($koneksi, 'INSERT INTO admin (nama_admin,username,password,email) VALUES (?,?,?,?)');
                $email = trim((string)($_POST['email'] ?? ''));
                $hash = password_hash($password, PASSWORD_DEFAULT);
                mysqli_stmt_bind_param($stmt, 'ssss', $name, $username, $hash, $email);
                mysqli_stmt_execute($stmt);
                $accountId = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($stmt);
                session_regenerate_id(true);
                $_SESSION['account_id'] = $accountId;
                $_SESSION['name'] = $name;
                $_SESSION['user'] = $username;
                $_SESSION['role'] = 'Admin Utama';
                $_SESSION['roles'] = ['Admin Utama'];
                header('Location: app.php');
                exit;
            } catch (Throwable $error) {
                error_log('learnEDC setup: ' . $error->getMessage());
                $error_message = 'Akun admin gagal dibuat. Pastikan username belum digunakan.';
            }
        }
    } else {
        $identity = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($identity === '' || $password === '') {
            $error_message = 'Username, NIP, atau NISN dan password wajib diisi.';
        } else {
            $accounts = [
                ['table' => 'admin', 'id' => 'admin_id', 'name' => 'nama_admin', 'role' => "'Admin Utama'", 'identifier' => 'username'],
                ['table' => 'guru', 'id' => 'guru_id', 'name' => 'nama_guru', 'role' => 'peran', 'identifier' => 'username'],
                ['table' => 'siswa', 'id' => 'siswa_id', 'name' => 'nama_siswa', 'role' => "'Siswa'", 'identifier' => 'username'],
            ];
            foreach ($accounts as $account) {
                try {
                    if ($account['table'] === 'guru') {
                        $sql = 'SELECT guru_id AS account_id,nama_guru AS account_name,username,password,peran AS account_role FROM guru WHERE username=? OR nip=? LIMIT 1';
                        $stmt = mysqli_prepare($koneksi, $sql);
                        mysqli_stmt_bind_param($stmt, 'ss', $identity, $identity);
                    } elseif ($account['table'] === 'siswa') {
                        $sql = 'SELECT siswa_id AS account_id,nama_siswa AS account_name,username,password,\'Siswa\' AS account_role FROM siswa WHERE username=? OR nisn=? LIMIT 1';
                        $stmt = mysqli_prepare($koneksi, $sql);
                        mysqli_stmt_bind_param($stmt, 'ss', $identity, $identity);
                    } else {
                        $sql = 'SELECT admin_id AS account_id,nama_admin AS account_name,username,password,\'Admin Utama\' AS account_role FROM admin WHERE username=? LIMIT 1';
                        $stmt = mysqli_prepare($koneksi, $sql);
                        mysqli_stmt_bind_param($stmt, 's', $identity);
                    }
                    mysqli_stmt_execute($stmt);
                    $result = mysqli_stmt_get_result($stmt);
                    $user = $result ? mysqli_fetch_assoc($result) : null;
                    mysqli_stmt_close($stmt);
                    if (!$user) {
                        continue;
                    }
                    $storedPassword = (string)$user['password'];
                    $validPassword = password_verify($password, $storedPassword);
                    $legacyPassword = !$validPassword && hash_equals($storedPassword, $password);
                    if (!$validPassword && !$legacyPassword) {
                        break;
                    }
                    if ($legacyPassword) {
                        $update = mysqli_prepare($koneksi, 'UPDATE ' . $account['table'] . ' SET password=? WHERE ' . $account['id'] . '=?');
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $id = (int)$user['account_id'];
                        mysqli_stmt_bind_param($update, 'si', $newHash, $id);
                        mysqli_stmt_execute($update);
                        mysqli_stmt_close($update);
                    }
                    $validRoles = ['Admin Utama', 'Guru Mapel', 'Guru Piket', 'Wali Kelas', 'Siswa'];
                    $storedRoles = array_values(array_filter(explode(',', (string)$user['account_role']), static function ($assignedRole) { return $assignedRole !== 'Petugas Perpustakaan'; }));
                    $accountRoles = array_values(array_filter($storedRoles, static function ($assignedRole) use ($validRoles) { return in_array($assignedRole, $validRoles, true); }));
                    if (!$accountRoles || count($accountRoles) !== count($storedRoles)) {
                        $error_message = 'Peran akun belum dikonfigurasi dengan benar. Hubungi Admin Utama.';
                        break;
                    }
                    session_regenerate_id(true);
                    $_SESSION['account_id'] = (int)$user['account_id'];
                    $_SESSION['name'] = (string)$user['account_name'];
                    $_SESSION['user'] = (string)$user['username'];
                    $_SESSION['role'] = $accountRoles[0];
                    $_SESSION['roles'] = $accountRoles;
                    header('Location: app.php');
                    exit;
                } catch (Throwable $error) {
                    error_log('learnEDC authentication: ' . $error->getMessage());
                    $error_message = 'Login tidak dapat diproses. Pastikan skema database telah diperbarui.';
                    break;
                }
            }
            if ($error_message === '') {
                $error_message = 'Username/NIP/NISN atau password salah.';
            }
        }
    }
}
?>
<?php
$logo_src = 'assets/logo.png';
if (!file_exists(__DIR__ . '/assets/logo.png') && file_exists(__DIR__ . '/public/assets/logo.png')) {
    $logo_src = 'public/assets/logo.png';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Learn's EDC</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <div class="bg-watermarks" aria-hidden="true">
        <div class="watermark-item wm-top-left"><img src="<?= htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8') ?>" alt=""><span>LEARN'S EDC</span></div>
        <div class="watermark-item wm-bottom-left"><img src="<?= htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8') ?>" alt=""><span>LEARN'S EDC</span></div>
        <div class="watermark-item wm-right"><img src="<?= htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8') ?>" alt=""><span>LEARN'S EDC</span></div>
        <div class="watermark-item wm-bottom-right"><span>LEARN'S EDC</span></div>
    </div>
    <main class="login-card">
        <div class="card-logo"><img src="<?= htmlspecialchars($logo_src, ENT_QUOTES, 'UTF-8') ?>" alt="Logo Learn's EDC"></div>
        <h1 class="brand-title">LEARN'S EDC</h1>
        <p class="brand-subtitle">Education Data Center &mdash; Sistem Manajemen Sekolah</p>
        <?php if ($error_message !== ''): ?><div class="alert alert-error"><span>⚠️ <?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></span></div><?php endif; ?>
        <?php if (!$database_ready): ?><div class="alert alert-error"><span>⚠️ Database learnedc tidak terhubung. Periksa server MySQL dan kredensial di koneksi.php.</span></div><?php endif; ?>
        <?php if ($setup_required): ?>
            <form method="post" class="login-form" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="setup_admin">
                <div class="form-group"><label for="nama_admin" class="form-label">Nama Admin Utama</label><input id="nama_admin" name="nama_admin" class="form-input" placeholder="Masukkan nama lengkap..." autocomplete="name" required></div>
                <div class="form-group"><label for="username" class="form-label">Username</label><input id="username" name="username" class="form-input" placeholder="Buat username..." autocomplete="username" required></div>
                <div class="form-group"><label for="email" class="form-label">Email (Opsional)</label><input id="email" name="email" type="email" class="form-input" placeholder="Masukkan email..." autocomplete="email"></div>
                <div class="form-group"><label for="password" class="form-label">Password (Minimal 10 Karakter)</label><input id="password" name="password" type="password" class="form-input" placeholder="Buat password..." minlength="10" autocomplete="new-password" required></div>
                <button class="btn-submit" type="submit" <?= !$database_ready ? 'disabled' : '' ?>><span class="btn-icon">&#x1F510;</span><span>Buat Akun Admin Utama</span></button>
            </form>
        <?php else: ?>
            <form method="post" class="login-form" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group"><label for="username" class="form-label">Username / NIP / NISN</label><input id="username" name="username" class="form-input" placeholder="Masukkan Username..." value="<?= htmlspecialchars((string)($_POST['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" required autofocus></div>
                <div class="form-group"><label for="password" class="form-label">Password</label><input id="password" name="password" type="password" class="form-input" placeholder="Masukkan Password..." autocomplete="current-password" required></div>
                <button class="btn-submit" type="submit" <?= !$database_ready ? 'disabled' : '' ?>><span class="btn-icon">&#x1F510;</span><span>Masuk ke learnEDC</span></button>
            </form>
        <?php endif; ?>
        <footer class="card-footer">&copy; <?= date('Y') ?> Learn's EDC &middot; Sistem Informasi Manajemen Sekolah</footer>
    </main>
</body>
</html>
