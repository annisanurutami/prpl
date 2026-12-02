<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/koneksi.php';

if (empty($_SESSION['account_id']) || empty($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

if (!$db_connected || !$koneksi) {
    http_response_code(503);
    exit('Database learnedc tidak dapat dihubungkan. Periksa konfigurasi koneksi.php.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function db_all(string $sql, string $types = '', array $params = []): array
{
    global $koneksi;
    $stmt = mysqli_prepare($koneksi, $sql);
    if ($types !== '') {
        $args = [$types];
        foreach ($params as $key => $value) {
            $args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $args);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);
    return $rows;
}

function db_run(string $sql, string $types = '', array $params = []): int
{
    global $koneksi;
    $stmt = mysqli_prepare($koneksi, $sql);
    if ($types !== '') {
        $args = [$types];
        foreach ($params as $key => $value) {
            $args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $args);
    }
    mysqli_stmt_execute($stmt);
    $id = (int)mysqli_insert_id($koneksi);
    mysqli_stmt_close($stmt);
    return $id;
}

if (!db_all("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pengumuman' AND COLUMN_NAME='audiens'")) {
    db_run("ALTER TABLE pengumuman ADD COLUMN audiens ENUM('Semua','Guru') NOT NULL DEFAULT 'Semua' AFTER isi_pengumuman");
}

db_run('CREATE TABLE IF NOT EXISTS mapel_jurusan (
    mapel_id INT NOT NULL,
    jurusan_id INT NOT NULL,
    PRIMARY KEY (mapel_id, jurusan_id),
    KEY jurusan_id (jurusan_id),
    CONSTRAINT mapel_jurusan_ibfk_1 FOREIGN KEY (mapel_id) REFERENCES mata_pelajaran (mapel_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT mapel_jurusan_ibfk_2 FOREIGN KEY (jurusan_id) REFERENCES jurusan (jurusan_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
db_run('INSERT IGNORE INTO mapel_jurusan (mapel_id,jurusan_id)
    SELECT m.mapel_id,j.jurusan_id FROM mata_pelajaran m
    CROSS JOIN jurusan j
    WHERE NOT EXISTS (SELECT 1 FROM mapel_jurusan mj WHERE mj.mapel_id=m.mapel_id)');

$attendanceApprovalColumnAdded = false;
$attendanceApprovalColumn = db_all("SELECT COLUMN_DEFAULT FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='status_persetujuan'");
$attendanceApprovalDefaultNeedsUpdate = $attendanceApprovalColumn && (string)$attendanceApprovalColumn[0]['COLUMN_DEFAULT'] !== 'Menunggu';
if (!$attendanceApprovalColumn) {
    db_run("ALTER TABLE presensi_siswa ADD COLUMN status_persetujuan ENUM('Menunggu','Disetujui') NOT NULL DEFAULT 'Menunggu' AFTER status");
    $attendanceApprovalColumnAdded = true;
}
if (!db_all("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='sumber_input'")) {
    db_run("ALTER TABLE presensi_siswa ADD COLUMN sumber_input ENUM('Wali Kelas','Guru Piket','Guru Mapel') NOT NULL DEFAULT 'Guru Mapel' AFTER status_persetujuan");
}
if (!db_all("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='diinput_oleh'")) {
    db_run('ALTER TABLE presensi_siswa ADD COLUMN diinput_oleh INT DEFAULT NULL AFTER sumber_input');
}
if (!db_all("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='disetujui_oleh'")) {
    db_run('ALTER TABLE presensi_siswa ADD COLUMN disetujui_oleh INT DEFAULT NULL AFTER diinput_oleh');
}
if ($attendanceApprovalColumnAdded) {
    db_run('UPDATE presensi_siswa SET status_persetujuan="Disetujui" WHERE status="Hadir"');
}
if ($attendanceApprovalDefaultNeedsUpdate) {
    db_run('UPDATE presensi_siswa SET status_persetujuan="Menunggu" WHERE status IN ("Izin","Sakit","Alpha") AND sumber_input="Guru Mapel" AND diinput_oleh IS NULL AND disetujui_oleh IS NULL');
    db_run("ALTER TABLE presensi_siswa MODIFY COLUMN status_persetujuan ENUM('Menunggu','Disetujui') NOT NULL DEFAULT 'Menunggu'");
}
$attendanceClassColumn = db_all("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='kelas_id'");
if (!$attendanceClassColumn) {
    db_run('ALTER TABLE presensi_siswa ADD COLUMN kelas_id INT DEFAULT NULL AFTER jadwal_id');
}
if (db_all('SELECT presensi_id FROM presensi_siswa WHERE kelas_id IS NULL LIMIT 1')) {
    db_run('UPDATE presensi_siswa p JOIN jadwal_pelajaran j ON j.jadwal_id=p.jadwal_id SET p.kelas_id=j.kelas_id WHERE p.kelas_id IS NULL');
}
if (db_all('SELECT presensi_id FROM presensi_siswa WHERE kelas_id IS NULL LIMIT 1')) {
    throw new RuntimeException('Kelas pada data presensi lama tidak dapat ditentukan dari jadwal.');
}
$attendanceClassColumn = db_all("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='kelas_id'");
if ($attendanceClassColumn && $attendanceClassColumn[0]['IS_NULLABLE'] === 'YES') {
    db_run('ALTER TABLE presensi_siswa MODIFY COLUMN kelas_id INT NOT NULL');
}
if (!db_all("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND INDEX_NAME='presensi_siswa_kelas_id'")) {
    db_run('ALTER TABLE presensi_siswa ADD KEY presensi_siswa_kelas_id (kelas_id)');
}
if (!db_all("SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='kelas_id' AND REFERENCED_TABLE_NAME='kelas'")) {
    db_run('ALTER TABLE presensi_siswa ADD CONSTRAINT presensi_siswa_kelas_ibfk FOREIGN KEY (kelas_id) REFERENCES kelas (kelas_id) ON DELETE CASCADE ON UPDATE CASCADE');
}
$attendanceLessonColumn = db_all("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='presensi_siswa' AND COLUMN_NAME='jadwal_id'");
if ($attendanceLessonColumn && $attendanceLessonColumn[0]['IS_NULLABLE'] === 'NO') {
    db_run('ALTER TABLE presensi_siswa MODIFY COLUMN jadwal_id INT DEFAULT NULL');
}

function profile_account_config(string $role): array
{
    if ($role === 'Admin Utama') {
        return ['table' => 'admin', 'id' => 'admin_id', 'name' => 'nama_admin', 'prefix' => 'admin'];
    }
    if ($role === 'Siswa') {
        return ['table' => 'siswa', 'id' => 'siswa_id', 'name' => 'nama_siswa', 'prefix' => 'siswa'];
    }
    if (in_array($role, ['Guru Mapel', 'Guru Piket', 'Wali Kelas'], true)) {
        return ['table' => 'guru', 'id' => 'guru_id', 'name' => 'nama_guru', 'prefix' => 'guru'];
    }
    throw new RuntimeException('Jenis akun tidak dikenal.');
}

function profile_photo_files(string $prefix, int $accountId): array
{
    $directory = __DIR__ . '/uploads/profiles';
    if (!is_dir($directory)) {
        return [];
    }

    $files = glob($directory . '/' . $prefix . '-' . $accountId . '-*');
    if ($files === false) {
        throw new RuntimeException('Foto profil gagal dibaca.');
    }

    return array_values(array_filter($files, static function ($path) use ($prefix, $accountId) {
        return preg_match('/^' . preg_quote($prefix, '/') . '-' . $accountId . '-[a-f0-9]{12}\.(jpg|png|webp)$/', basename($path)) === 1;
    }));
}

function current_profile_photo(string $prefix, int $accountId): ?string
{
    $files = profile_photo_files($prefix, $accountId);
    if (!$files) {
        return null;
    }
    usort($files, static function ($first, $second) {
        return filemtime($second) <=> filemtime($first);
    });
    return $files[0];
}

function save_profile_photo(array $upload, string $prefix, int $accountId): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Foto gagal diunggah. Pilih ulang foto dan coba kembali.');
    }
    if ((int)($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto maksimal 5 MB.');
    }

    $temporaryPath = (string)($upload['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('File foto tidak valid.');
    }
    $image = @getimagesize($temporaryPath);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = is_array($image) ? (string)($image['mime'] ?? '') : '';
    if (!isset($extensions[$mime]) || (int)$image[0] > 6000 || (int)$image[1] > 6000) {
        throw new RuntimeException('Foto harus berupa JPG, PNG, atau WebP dengan dimensi maksimal 6000 × 6000 piksel.');
    }

    $directory = __DIR__ . '/uploads/profiles';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan foto profil tidak dapat dibuat.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Folder penyimpanan foto profil tidak dapat ditulis.');
    }

    $filename = $prefix . '-' . $accountId . '-' . bin2hex(random_bytes(6)) . '.' . $extensions[$mime];
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new RuntimeException('Foto profil gagal disimpan.');
    }

    return $destination;
}

function remove_old_profile_photos(string $prefix, int $accountId, string $keepPath): void
{
    foreach (profile_photo_files($prefix, $accountId) as $path) {
        if ($path !== $keepPath && !@unlink($path)) {
            error_log('learnEDC profile photo cleanup failed: ' . $path);
            throw new RuntimeException('Foto baru tersimpan, tetapi foto profil lama gagal dihapus. Hubungi administrator.');
        }
    }
}

function require_fields(array $fields): array
{
    $values = [];
    foreach ($fields as $key => $label) {
        $value = trim((string)($_POST[$key] ?? ''));
        if ($value === '') {
            throw new RuntimeException($label . ' wajib diisi.');
        }
        $values[$key] = $value;
    }
    return $values;
}

function current_academic_year(): array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $month = (int)$now->format('n');
    $startYear = (int)$now->format('Y') - ($month < 7 ? 1 : 0);
    $academicYear = $startYear . '/' . ($startYear + 1);
    $semester = $month < 7 ? 'Genap' : 'Ganjil';
    $rows = db_all('SELECT tahun_ajaran_id FROM tahun_ajaran WHERE tahun_ajaran=? AND semester=?', 'ss', [$academicYear, $semester]);
    if (!$rows) {
        db_run('INSERT IGNORE INTO tahun_ajaran (tahun_ajaran,semester,status_aktif) VALUES (?,?,1)', 'ss', [$academicYear, $semester]);
        $rows = db_all('SELECT tahun_ajaran_id FROM tahun_ajaran WHERE tahun_ajaran=? AND semester=?', 'ss', [$academicYear, $semester]);
    }
    if (!$rows) throw new RuntimeException('Tahun ajaran aktif gagal disiapkan.');
    $yearId = (int)$rows[0]['tahun_ajaran_id'];
    db_run('UPDATE tahun_ajaran SET status_aktif=IF(tahun_ajaran_id=?,1,0) WHERE status_aktif<>IF(tahun_ajaran_id=?,1,0)', 'ii', [$yearId, $yearId]);
    return ['tahun_ajaran_id' => $yearId, 'tahun_ajaran' => $academicYear, 'semester' => $semester];
}

function recent_academic_years(string $currentAcademicYear, int $count = 3): array
{
    if (!preg_match('/^(\d{4})\/(\d{4})$/', $currentAcademicYear, $matches)) {
        throw new RuntimeException('Format tahun ajaran aktif tidak valid.');
    }
    $startYear = (int)$matches[1];
    $years = [];
    for ($offset = 0; $offset < $count; $offset++) {
        $year = $startYear - $offset;
        $years[] = $year . '/' . ($year + 1);
    }
    return $years;
}

function generate_mapel_code(): string
{
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $code = 'M' . strtoupper(bin2hex(random_bytes(4)));
        if (!db_all('SELECT mapel_id FROM mata_pelajaran WHERE kode_mapel=?', 's', [$code])) {
            return $code;
        }
    }
    throw new RuntimeException('Kode mata pelajaran otomatis gagal dibuat. Silakan coba kembali.');
}

function options(array $rows, string $valueKey, string $labelKey, string $placeholder = 'Pilih...', $selected = null): string
{
    $html = '<option value=""' . ($selected === null || $selected === '' ? ' selected' : '') . '>' . h($placeholder) . '</option>';
    foreach ($rows as $row) {
        $isSelected = $selected !== null && (string)$row[$valueKey] === (string)$selected;
        $html .= '<option value="' . h($row[$valueKey]) . '"' . ($isSelected ? ' selected' : '') . '>' . h($row[$labelKey]) . '</option>';
    }
    return $html;
}

function has_role(string $role): bool
{
    return (string)($_SESSION['role'] ?? '') === $role;
}

function grade_checkboxes(array $levels, array $selected = []): void
{
    echo '<fieldset class="role-options"><legend>Tingkat yang menggunakan mata pelajaran <small>Pilih satu tingkat</small></legend><div class="role-options-list">';
    foreach ($levels as $level) {
        $levelId = (int)$level['tingkat_kelas_id'];
        echo '<label class="role-option"><input type="radio" name="tingkat_kelas_ids[]" value="' . $levelId . '" ' . ($selected && $selected[0] === $levelId ? 'checked' : '') . ' required><span>Kelas ' . h($level['nama_tingkat']) . '</span></label>';
    }
    echo '</div></fieldset>';
}

function major_checkboxes(array $majors, array $selected = []): void
{
    echo '<fieldset class="role-options"><legend>Jurusan yang menggunakan mata pelajaran <small>Pilih satu atau beberapa</small></legend><div class="role-options-list">';
    foreach ($majors as $major) {
        $majorId = (int)$major['jurusan_id'];
        echo '<label class="role-option"><input type="checkbox" name="jurusan_ids[]" value="' . $majorId . '" ' . (in_array($majorId, $selected, true) ? 'checked' : '') . '><span>' . h($major['nama_jurusan']) . '</span></label>';
    }
    echo '</div></fieldset>';
}

function field(string $label, string $name, string $type = 'text', string $attributes = '', bool $required = true): void
{
    echo '<label class="field"><span>' . h($label) . '</span><input name="' . h($name) . '" type="' . h($type) . '" ' . $attributes . ($required ? ' required' : '') . '></label>';
}

function select_field(string $label, string $name, string $options, string $attributes = '', bool $required = true): void
{
    echo '<label class="field"><span>' . h($label) . '</span><select name="' . h($name) . '" ' . $attributes . ($required ? ' required' : '') . '>' . $options . '</select></label>';
}

function submit_form(string $action, string $label): void
{
    echo '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="' . h($action) . '"><button class="button primary" type="submit">' . h($label) . '</button>';
}

function render_table(array $headers, array $rows, array $actions = []): void
{
    if (!$rows) {
        echo '<div class="empty-state">Belum ada data untuk ditampilkan.</div>';
        return;
    }
    echo '<div class="table-wrap"><table' . ($actions ? ' class="has-actions"' : '') . '><thead><tr>';
    foreach ($headers as $header) {
        echo '<th>' . h($header) . '</th>';
    }
    if ($actions) {
        echo '<th>Aksi</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $rowIndex => $row) {
        echo '<tr>';
        foreach ($row as $value) {
            echo '<td>' . h($value) . '</td>';
        }
        if ($actions) {
            echo '<td class="action-cell">' . ($actions[$rowIndex] ?? '') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

$availableTeacherRoles = ['Guru Mapel', 'Guru Piket', 'Wali Kelas'];
if (in_array((string)($_SESSION['role'] ?? ''), $availableTeacherRoles, true)) {
    $currentTeacher = db_all('SELECT peran FROM guru WHERE guru_id=?', 'i', [(int)$_SESSION['account_id']]);
    if (!$currentTeacher) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }
    $storedTeacherRoles = explode(',', (string)$currentTeacher[0]['peran']);
    $_SESSION['roles'] = in_array('Guru Mapel', $storedTeacherRoles, true) ? ['Guru Mapel'] : [];
    $hasPiketSchedule = (bool)db_all('SELECT piket_guru_id FROM jadwal_piket_guru WHERE guru_id=? LIMIT 1', 'i', [(int)$_SESSION['account_id']]);
    if ($hasPiketSchedule) $_SESSION['roles'][] = 'Guru Piket';
    $hasHomeroomClass = (bool)db_all('SELECT kelas_id FROM kelas WHERE wali_kelas_id=? LIMIT 1', 'i', [(int)$_SESSION['account_id']]);
    if ($hasHomeroomClass) {
        $_SESSION['roles'][] = 'Wali Kelas';
        $_SESSION['roles'] = array_values(array_unique($_SESSION['roles']));
    } else {
        $_SESSION['roles'] = array_values(array_diff($_SESSION['roles'], ['Wali Kelas']));
    }
    if (!$_SESSION['roles']) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }
    if (!in_array((string)$_SESSION['role'], $_SESSION['roles'], true)) {
        $_SESSION['role'] = $_SESSION['roles'][0];
    }
} else {
    $_SESSION['roles'] = [(string)$_SESSION['role']];
}

$roles = [
    'Admin Utama' => 'Admin Utama',
    'Guru Mapel' => 'Guru Mapel',
    'Guru Piket' => 'Guru Piket',
    'Wali Kelas' => 'Wali Kelas',
    'Siswa' => 'Siswa',
];
$role = (string)$_SESSION['role'];
$assignedRoles = $_SESSION['roles'];
$roleLabels = [
    'Admin Utama' => 'Admin Utama',
    'Guru Mapel' => 'Guru Mata Pelajaran',
    'Guru Piket' => 'Guru Piket',
    'Wali Kelas' => 'Wali Kelas',
    'Siswa' => 'Siswa',
];
$menuIcons = [
    'home' => 'fa-house',
    'guru' => 'fa-chalkboard-user',
    'siswa' => 'fa-user-graduate',
    'kelas' => 'fa-users',
    'mapel' => 'fa-book-open',
    'tingkat' => 'fa-layer-group',
    'jadwal' => 'fa-calendar-check',
    'pengaturan' => 'fa-gear',
    'piket' => 'fa-clipboard-check',
    'pengumuman' => 'fa-bullhorn',
    'presensi' => 'fa-clipboard-user',
    'nilai' => 'fa-square-poll-vertical',
    'pelanggaran' => 'fa-triangle-exclamation',
    'jenis_pelanggaran' => 'fa-list-check',
    'prestasi' => 'fa-trophy',
    'jadwal_saya' => 'fa-calendar-days',
    'nilai_saya' => 'fa-square-poll-vertical',
    'presensi_saya' => 'fa-clipboard-user',
    'pengumuman_saya' => 'fa-bullhorn',
    'piket_saya' => 'fa-clipboard-check',
    'prestasi_saya' => 'fa-trophy',
    'pelanggaran_saya' => 'fa-triangle-exclamation',
];
$menus = [
    'Admin Utama' => ['home' => 'Ringkasan', 'guru' => 'Data Guru', 'siswa' => 'Data Siswa', 'kelas' => 'Kelas', 'mapel' => 'Mata Pelajaran', 'tingkat' => 'Tingkat Kelas', 'jadwal' => 'Jadwal KBM', 'piket' => 'Jadwal Piket', 'pengumuman' => 'Pengumuman', 'jenis_pelanggaran' => 'Jenis Pelanggaran'],
    'Guru Mapel' => ['home' => 'Ringkasan', 'jadwal' => 'Jadwal Mengajar', 'presensi' => 'Absensi Hari Ini', 'nilai' => 'Input Nilai', 'piket' => 'Jadwal Piket Guru'],
    'Guru Piket' => ['home' => 'Ringkasan', 'presensi' => 'Input Piket', 'piket' => 'Jadwal Piket', 'pelanggaran' => 'Catatan Ketertiban'],
    'Wali Kelas' => ['home' => 'Ringkasan', 'kelas' => 'Data Kelas', 'presensi' => 'Absensi & Persetujuan', 'nilai' => 'Input Nilai', 'piket' => 'Piket Kelas', 'prestasi' => 'Prestasi Siswa'],
    'Siswa' => [
        'home' => 'Dashboard Saya',
        'jadwal_saya' => 'Jadwal Pelajaran',
        'nilai_saya' => 'Nilai Saya',
        'presensi_saya' => 'Presensi Saya',
        'pengumuman_saya' => 'Pengumuman',
        'piket_saya' => 'Piket Kelas',
        'prestasi_saya' => 'Prestasi Saya',
        'pelanggaran_saya' => 'Catatan BK',
    ],
];
$availableMenus = $menus[$role] ?? [];
$availableMenus['pengaturan'] = 'Pengaturan';
$displayRole = $roleLabels[$role] ?? $role;
$switchableRoles = array_values(array_filter($assignedRoles, static function ($assignedRole) use ($menus) {
    return isset($menus[$assignedRole]);
}));
$allowed = array_keys($availableMenus);
$module = (string)($_GET['module'] ?? 'home');
if (!in_array($module, $allowed, true)) {
    $module = 'home';
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$activeAcademicYear = current_academic_year();
$recentAcademicYears = recent_academic_years($activeAcademicYear['tahun_ajaran']);
$announcementAudienceFilter = $role === 'Admin Utama'
    ? '1=1'
    : (has_role('Siswa') ? "audiens='Semua'" : "(audiens='Semua' OR audiens='Guru')");
$actionFlash = $_SESSION['action_flash'] ?? null;
unset($_SESSION['action_flash']);
$notice = is_array($actionFlash) ? (string)($actionFlash['message'] ?? '') : '';
$noticeType = is_array($actionFlash) ? (string)($actionFlash['type'] ?? 'success') : 'success';
$noticeAction = is_array($actionFlash) ? (string)($actionFlash['action'] ?? '') : '';
$action = '';
$transactionOpen = false;

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman dan coba kembali.');
        }
        $action = (string)($_POST['action'] ?? '');
        $accountId = (int)$_SESSION['account_id'];
        $role = (string)$_SESSION['role'];
        switch ($action) {
            case 'switch_role':
                $nextRole = (string)($_POST['active_role'] ?? '');
                if (!in_array($nextRole, $_SESSION['roles'] ?? [], true) || !isset($menus[$nextRole])) {
                    throw new RuntimeException('Peran yang dipilih tidak tersedia untuk akun ini.');
                }
                $_SESSION['role'] = $nextRole;
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['action_flash'] = [
                    'message' => 'Yeay! Sekarang kamu masuk ke mode ' . $nextRole . '.',
                    'type' => 'success',
                    'action' => 'switch_role',
                ];
                session_regenerate_id(true);
                header('Location: app.php?module=home');
                exit;
            case 'save_profile':
                $v = require_fields(['nama_pengguna' => 'Nama', 'username_pengguna' => 'Username']);
                if (mb_strlen($v['nama_pengguna'], 'UTF-8') > 100) throw new RuntimeException('Nama maksimal 100 karakter.');
                if (mb_strlen($v['username_pengguna'], 'UTF-8') > 50) throw new RuntimeException('Username maksimal 50 karakter.');
                $profile = profile_account_config($role);
                foreach (['admin' => 'admin_id', 'guru' => 'guru_id', 'siswa' => 'siswa_id'] as $table => $idColumn) {
                    $usernameRows = $table === $profile['table']
                        ? db_all("SELECT {$idColumn} FROM {$table} WHERE username=? AND {$idColumn}<>? LIMIT 1", 'si', [$v['username_pengguna'], $accountId])
                        : db_all("SELECT {$idColumn} FROM {$table} WHERE username=? LIMIT 1", 's', [$v['username_pengguna']]);
                    if ($usernameRows) throw new RuntimeException('Username sudah digunakan oleh akun lain.');
                }
                $password = (string)($_POST['password_baru'] ?? '');
                if ($password !== '' && strlen($password) < 10) throw new RuntimeException('Password baru minimal 10 karakter.');
                $newPhoto = save_profile_photo($_FILES['foto_profil'] ?? [], $profile['prefix'], $accountId);
                try {
                    if ($password !== '') {
                        db_run("UPDATE {$profile['table']} SET {$profile['name']}=?,username=?,password=? WHERE {$profile['id']}=?", 'sssi', [
                            $v['nama_pengguna'], $v['username_pengguna'], password_hash($password, PASSWORD_DEFAULT), $accountId
                        ]);
                    } else {
                        db_run("UPDATE {$profile['table']} SET {$profile['name']}=?,username=? WHERE {$profile['id']}=?", 'ssi', [
                            $v['nama_pengguna'], $v['username_pengguna'], $accountId
                        ]);
                    }
                } catch (Throwable $error) {
                    if ($newPhoto !== null && is_file($newPhoto) && !@unlink($newPhoto)) {
                        error_log('learnEDC failed to clean up an uncommitted profile photo: ' . $newPhoto);
                    }
                    throw $error;
                }
                $_SESSION['name'] = $v['nama_pengguna'];
                $_SESSION['user'] = $v['username_pengguna'];
                if ($newPhoto !== null) {
                    remove_old_profile_photos($profile['prefix'], $accountId, $newPhoto);
                }
                $notice = 'Profil berhasil diperbarui.';
                break;
            case 'save_teacher':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola guru.');
                $v = require_fields(['nip' => 'NIP', 'nama_guru' => 'Nama guru', 'username' => 'Username']);
                $teacherId = (int)($_POST['guru_id'] ?? 0);
                $teacher = $teacherId ? db_all('SELECT guru_id,peran FROM guru WHERE guru_id=?', 'i', [$teacherId]) : [];
                if ($teacherId && !$teacher) throw new RuntimeException('Data guru tidak ditemukan.');
                $oldRoles = $teacher ? explode(',', (string)$teacher[0]['peran']) : [];
                $hasHomeroomClass = $teacherId && db_all('SELECT kelas_id FROM kelas WHERE wali_kelas_id=? LIMIT 1', 'i', [$teacherId]);
                $hasPiketSchedule = $teacherId && db_all('SELECT piket_guru_id FROM jadwal_piket_guru WHERE guru_id=? LIMIT 1', 'i', [$teacherId]);
                $preservedRoles = [];
                if ($hasPiketSchedule) $preservedRoles[] = 'Guru Piket';
                if ($hasHomeroomClass) $preservedRoles[] = 'Wali Kelas';
                $selectedRoles = $_POST['peran'] ?? [];
                if (!is_array($selectedRoles)) throw new RuntimeException('Pilihan peran guru tidak valid.');
                foreach ($selectedRoles as $selectedRole) {
                    if (!is_string($selectedRole)) throw new RuntimeException('Pilihan peran guru tidak valid.');
                }
                $selectedRoles = array_values(array_unique($selectedRoles));
                if (array_diff($selectedRoles, ['Guru Mapel'])) throw new RuntimeException('Peran guru tidak valid.');
                if (!$selectedRoles && !$preservedRoles) throw new RuntimeException('Pilih sedikitnya satu peran untuk akun guru.');
                $roleValue = implode(',', array_values(array_intersect($availableTeacherRoles, array_merge($selectedRoles, $preservedRoles))));
                $email = trim((string)($_POST['email'] ?? ''));
                $phone = trim((string)($_POST['no_hp'] ?? ''));
                $password = (string)($_POST['password'] ?? '');
                if ($teacherId) {
                    if ($password !== '' && strlen($password) < 10) throw new RuntimeException('Password baru minimal 10 karakter.');
                    $roleLinks = [
                        'Guru Mapel' => [['jadwal_pelajaran', 'guru_id']],
                        'Wali Kelas' => [['kelas', 'wali_kelas_id']],
                    ];
                    foreach ($roleLinks as $linkedRole => $links) {
                        if (!in_array($linkedRole, $oldRoles, true) || in_array($linkedRole, $selectedRoles, true) || in_array($linkedRole, $preservedRoles, true)) continue;
                        foreach ($links as [$table, $column]) {
                            if (db_all("SELECT 1 FROM {$table} WHERE {$column}=? LIMIT 1", 'i', [$teacherId])) {
                                throw new RuntimeException('Peran ' . $linkedRole . ' tidak dapat dihapus karena masih dipakai data terkait.');
                            }
                        }
                    }
                    if ($password !== '') {
                        db_run('UPDATE guru SET nip=?,nama_guru=?,username=?,email=?,no_hp=?,peran=?,password=? WHERE guru_id=?', 'sssssssi', [$v['nip'], $v['nama_guru'], $v['username'], $email, $phone, $roleValue, password_hash($password, PASSWORD_DEFAULT), $teacherId]);
                    } else {
                        db_run('UPDATE guru SET nip=?,nama_guru=?,username=?,email=?,no_hp=?,peran=? WHERE guru_id=?', 'ssssssi', [$v['nip'], $v['nama_guru'], $v['username'], $email, $phone, $roleValue, $teacherId]);
                    }
                    $notice = 'Data guru berhasil diperbarui.';
                } else {
                    if ($password === '' || strlen($password) < 10) throw new RuntimeException('Password akun minimal 10 karakter.');
                    db_run('INSERT INTO guru (nip,nama_guru,username,password,email,no_hp,peran) VALUES (?,?,?,?,?,?,?)', 'sssssss', [$v['nip'], $v['nama_guru'], $v['username'], password_hash($password, PASSWORD_DEFAULT), $email, $phone, $roleValue]);
                    $notice = 'Akun guru berhasil dibuat.';
                }
                break;
            case 'delete_teacher':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak menghapus guru.');
                $teacherId = (int)($_POST['guru_id'] ?? 0);
                if (!$teacherId) throw new RuntimeException('Data guru tidak valid.');
                foreach (['kelas' => 'wali_kelas_id', 'jadwal_pelajaran' => 'guru_id', 'jadwal_piket_guru' => 'guru_id', 'pelanggaran_siswa' => 'guru_piket_id', 'ekstrakurikuler' => 'pembina_guru_id'] as $table => $column) {
                    if (db_all("SELECT 1 FROM {$table} WHERE {$column}=? LIMIT 1", 'i', [$teacherId])) throw new RuntimeException('Guru masih terhubung ke data ' . str_replace('_', ' ', $table) . '. Ubah relasi tersebut sebelum menghapus guru.');
                }
                db_run('DELETE FROM guru WHERE guru_id=?', 'i', [$teacherId]);
                $notice = 'Data guru berhasil dihapus.';
                break;
            case 'save_student':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola siswa.');
                $v = require_fields(['nisn' => 'NISN', 'nama_siswa' => 'Nama siswa', 'username' => 'Username', 'jenis_kelamin' => 'Jenis kelamin']);
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $student = $studentId ? db_all('SELECT siswa_id FROM siswa WHERE siswa_id=?', 'i', [$studentId]) : [];
                if ($studentId && !$student) throw new RuntimeException('Data siswa tidak ditemukan.');
                $classId = (int)($_POST['kelas_id'] ?? 0);
                $academicYear = trim((string)($_POST['tahun_ajaran'] ?? ''));
                $semester = (string)($_POST['semester'] ?? $activeAcademicYear['semester']);
                if (!in_array($v['jenis_kelamin'], ['L', 'P'], true)) throw new RuntimeException('Jenis kelamin tidak valid.');
                if (!in_array($semester, ['Ganjil', 'Genap'], true)) throw new RuntimeException('Pilih semester yang valid.');
                $password = (string)($_POST['password'] ?? '');
                if ((!$studentId || $password !== '') && strlen($password) < 10) throw new RuntimeException('Password akun minimal 10 karakter.');
                if (db_all('SELECT siswa_id FROM siswa WHERE username=? AND siswa_id<>? LIMIT 1', 'si', [$v['username'], $studentId])) throw new RuntimeException('Username sudah digunakan oleh siswa lain.');
                if (db_all('SELECT siswa_id FROM siswa WHERE nisn=? AND siswa_id<>? LIMIT 1', 'si', [$v['nisn'], $studentId])) throw new RuntimeException('NISN sudah digunakan oleh siswa lain.');
                if (!$classId || !db_all('SELECT kelas_id FROM kelas WHERE kelas_id=?', 'i', [$classId])) throw new RuntimeException('Pilih kelas dari data kelas yang tersedia.');
                $academicYearIsValid = in_array($academicYear, $recentAcademicYears, true);
                if (!$academicYearIsValid && $studentId) {
                    $currentStudentYear = db_all('SELECT ta.tahun_ajaran FROM siswa s JOIN tahun_ajaran ta ON ta.tahun_ajaran_id=s.tahun_ajaran_id WHERE s.siswa_id=?', 'i', [$studentId]);
                    $academicYearIsValid = $currentStudentYear && (string)$currentStudentYear[0]['tahun_ajaran'] === $academicYear;
                }
                if (!$academicYearIsValid) throw new RuntimeException('Pilih tahun ajaran dari tiga pilihan yang tersedia.');
                $academicYearRows = db_all('SELECT tahun_ajaran_id FROM tahun_ajaran WHERE tahun_ajaran=? AND semester=?', 'ss', [$academicYear, $semester]);
                if (!$academicYearRows) {
                    db_run('INSERT IGNORE INTO tahun_ajaran (tahun_ajaran,semester,status_aktif) VALUES (?,?,0)', 'ss', [$academicYear, $semester]);
                    $academicYearRows = db_all('SELECT tahun_ajaran_id FROM tahun_ajaran WHERE tahun_ajaran=? AND semester=?', 'ss', [$academicYear, $semester]);
                }
                if (!$academicYearRows) throw new RuntimeException('Tahun ajaran yang dipilih gagal disiapkan.');
                if ($studentId) {
                    if ($password !== '') {
                        db_run('UPDATE siswa SET nisn=?,nama_siswa=?,username=?,password=?,jenis_kelamin=?,kelas_id=?,tahun_ajaran_id=? WHERE siswa_id=?', 'sssssiii', [$v['nisn'], $v['nama_siswa'], $v['username'], password_hash($password, PASSWORD_DEFAULT), $v['jenis_kelamin'], $classId, (int)$academicYearRows[0]['tahun_ajaran_id'], $studentId]);
                    } else {
                        db_run('UPDATE siswa SET nisn=?,nama_siswa=?,username=?,jenis_kelamin=?,kelas_id=?,tahun_ajaran_id=? WHERE siswa_id=?', 'ssssiii', [$v['nisn'], $v['nama_siswa'], $v['username'], $v['jenis_kelamin'], $classId, (int)$academicYearRows[0]['tahun_ajaran_id'], $studentId]);
                    }
                    $notice = 'Data siswa berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO siswa (nisn,nama_siswa,username,password,jenis_kelamin,kelas_id,tahun_ajaran_id) VALUES (?,?,?,?,?,?,?)', 'sssssii', [$v['nisn'], $v['nama_siswa'], $v['username'], password_hash($password, PASSWORD_DEFAULT), $v['jenis_kelamin'], $classId, (int)$academicYearRows[0]['tahun_ajaran_id']]);
                    $notice = 'Data siswa berhasil ditambahkan.';
                }
                break;
            case 'delete_student':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak menghapus siswa.');
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                if (!$studentId || !db_all('SELECT siswa_id FROM siswa WHERE siswa_id=?', 'i', [$studentId])) throw new RuntimeException('Data siswa tidak ditemukan.');
                db_run('DELETE FROM siswa WHERE siswa_id=?', 'i', [$studentId]);
                $notice = 'Data siswa berhasil dihapus beserta data akademik terkait.';
                break;
            case 'save_class':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola kelas.');
                $v = require_fields(['nama_kelas' => 'Nama kelas']);
                $gradeLevelId = (int)($_POST['tingkat_kelas_id'] ?? 0);
                if (!$gradeLevelId || !db_all('SELECT tingkat_kelas_id FROM tingkat_kelas WHERE tingkat_kelas_id=?', 'i', [$gradeLevelId])) throw new RuntimeException('Pilih tingkat kelas dari data yang tersedia.');
                $teacherId = (int)($_POST['wali_kelas_id'] ?? 0);
                if ($teacherId && !db_all('SELECT guru_id FROM guru WHERE guru_id=?', 'i', [$teacherId])) throw new RuntimeException('Wali kelas harus dipilih dari data guru yang tersedia.');
                $classId = (int)($_POST['kelas_id'] ?? 0);
                if ($teacherId && db_all('SELECT kelas_id FROM kelas WHERE wali_kelas_id=? AND kelas_id<>? LIMIT 1', 'ii', [$teacherId, $classId])) {
                    throw new RuntimeException('Guru tersebut sudah menjadi wali kelas di kelas lain.');
                }
                $major = trim((string)($_POST['jurusan'] ?? ''));
                $knownMajors = array_column(db_all('SELECT nama_jurusan FROM jurusan'), 'nama_jurusan');
                if ($major !== '' && !in_array($major, $knownMajors, true)) throw new RuntimeException('Jurusan harus dipilih dari data jurusan yang tersedia.');
                $major = $major === '' ? null : $major;
                if ($classId) {
                    if (!db_all('SELECT kelas_id FROM kelas WHERE kelas_id=?', 'i', [$classId])) throw new RuntimeException('Data kelas tidak ditemukan.');
                    db_run('UPDATE kelas SET nama_kelas=?,tingkat_kelas_id=?,jurusan=?,wali_kelas_id=? WHERE kelas_id=?', 'sisii', [$v['nama_kelas'], $gradeLevelId, $major, $teacherId ?: null, $classId]);
                    $notice = 'Data kelas berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO kelas (nama_kelas,tingkat_kelas_id,jurusan,wali_kelas_id) VALUES (?,?,?,?)', 'sisi', [$v['nama_kelas'], $gradeLevelId, $major, $teacherId ?: null]);
                    $notice = 'Data kelas berhasil ditambahkan.';
                }
                break;
            case 'delete_class':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak menghapus kelas.');
                $classId = (int)($_POST['kelas_id'] ?? 0);
                if (!$classId) throw new RuntimeException('Data kelas tidak valid.');
                if (db_all('SELECT 1 FROM siswa WHERE kelas_id=? LIMIT 1', 'i', [$classId]) || db_all('SELECT 1 FROM jadwal_pelajaran WHERE kelas_id=? LIMIT 1', 'i', [$classId])) {
                    throw new RuntimeException('Kelas masih memiliki siswa atau jadwal. Pindahkan data terkait sebelum menghapus kelas.');
                }
                db_run('DELETE FROM kelas WHERE kelas_id=?', 'i', [$classId]);
                $notice = 'Data kelas berhasil dihapus.';
                break;
            case 'save_mapel':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola mata pelajaran.');
                $v = require_fields(['nama_mapel' => 'Nama mata pelajaran']);
                $mapelId = (int)($_POST['mapel_id'] ?? 0);
                $isMapelEdit = $mapelId > 0;
                $mapel = $mapelId ? db_all('SELECT mapel_id,kode_mapel FROM mata_pelajaran WHERE mapel_id=?', 'i', [$mapelId]) : [];
                if ($mapelId && !$mapel) throw new RuntimeException('Data mata pelajaran tidak ditemukan.');
                $mapelCode = $mapelId ? (string)$mapel[0]['kode_mapel'] : generate_mapel_code();
                $postedGradeIds = (array)($_POST['tingkat_kelas_ids'] ?? []);
                $selectedGradeIds = [];
                foreach ($postedGradeIds as $postedGradeId) {
                    $gradeId = filter_var($postedGradeId, FILTER_VALIDATE_INT);
                    if ($gradeId === false || $gradeId < 1) throw new RuntimeException('Pilihan tingkat kelas tidak valid.');
                    $selectedGradeIds[] = (int)$gradeId;
                }
                $selectedGradeIds = array_values(array_unique($selectedGradeIds));
                $validGradeIds = array_map('intval', array_column(db_all('SELECT tingkat_kelas_id FROM tingkat_kelas'), 'tingkat_kelas_id'));
                if (count($selectedGradeIds) !== 1 || array_diff($selectedGradeIds, $validGradeIds)) throw new RuntimeException('Pilih tepat satu tingkat kelas yang valid untuk mata pelajaran.');
                $postedMajorIds = (array)($_POST['jurusan_ids'] ?? []);
                $selectedMajorIds = [];
                foreach ($postedMajorIds as $postedMajorId) {
                    $majorId = filter_var($postedMajorId, FILTER_VALIDATE_INT);
                    if ($majorId === false || $majorId < 1) throw new RuntimeException('Pilihan jurusan tidak valid.');
                    $selectedMajorIds[] = (int)$majorId;
                }
                $selectedMajorIds = array_values(array_unique($selectedMajorIds));
                $validMajorIds = array_map('intval', array_column(db_all('SELECT jurusan_id FROM jurusan'), 'jurusan_id'));
                if (!$selectedMajorIds || array_diff($selectedMajorIds, $validMajorIds)) throw new RuntimeException('Pilih sedikitnya satu jurusan untuk mata pelajaran.');
                if ($mapelId) {
                    $scheduledGrades = array_map('intval', array_column(db_all('SELECT DISTINCT k.tingkat_kelas_id FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id WHERE j.mapel_id=?', 'i', [$mapelId]), 'tingkat_kelas_id'));
                    if (array_diff($scheduledGrades, $selectedGradeIds)) throw new RuntimeException('Tingkat mata pelajaran tidak dapat dihapus selama masih dipakai jadwal KBM.');
                    $scheduledMajors = array_map('intval', array_column(db_all('SELECT DISTINCT mj.jurusan_id FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN jurusan jr ON jr.nama_jurusan=k.jurusan JOIN mapel_jurusan mj ON mj.mapel_id=j.mapel_id AND mj.jurusan_id=jr.jurusan_id WHERE j.mapel_id=?', 'i', [$mapelId]), 'jurusan_id'));
                    if (array_diff($scheduledMajors, $selectedMajorIds)) throw new RuntimeException('Jurusan mata pelajaran tidak dapat dihapus selama masih dipakai jadwal KBM.');
                }
                mysqli_begin_transaction($koneksi);
                $transactionOpen = true;
                if ($mapelId) {
                    db_run('UPDATE mata_pelajaran SET nama_mapel=? WHERE mapel_id=?', 'si', [$v['nama_mapel'], $mapelId]);
                    db_run('DELETE FROM mapel_tingkat_kelas WHERE mapel_id=?', 'i', [$mapelId]);
                    db_run('DELETE FROM mapel_jurusan WHERE mapel_id=?', 'i', [$mapelId]);
                } else {
                    $mapelId = db_run('INSERT INTO mata_pelajaran (kode_mapel,nama_mapel) VALUES (?,?)', 'ss', [$mapelCode, $v['nama_mapel']]);
                }
                foreach ($selectedGradeIds as $gradeId) {
                    db_run('INSERT INTO mapel_tingkat_kelas (mapel_id,tingkat_kelas_id) VALUES (?,?)', 'ii', [$mapelId, $gradeId]);
                }
                foreach ($selectedMajorIds as $majorId) {
                    db_run('INSERT INTO mapel_jurusan (mapel_id,jurusan_id) VALUES (?,?)', 'ii', [$mapelId, $majorId]);
                }
                mysqli_commit($koneksi);
                $transactionOpen = false;
                $notice = $isMapelEdit ? 'Data mata pelajaran berhasil diperbarui.' : 'Mata pelajaran berhasil ditambahkan.';
                break;
            case 'delete_mapel':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola mata pelajaran.');
                $mapelId = (int)($_POST['mapel_id'] ?? 0);
                if (!$mapelId) throw new RuntimeException('Data mata pelajaran tidak valid.');
                if (db_all('SELECT jadwal_id FROM jadwal_pelajaran WHERE mapel_id=? LIMIT 1', 'i', [$mapelId])) throw new RuntimeException('Mata pelajaran masih digunakan pada jadwal KBM.');
                db_run('DELETE FROM mata_pelajaran WHERE mapel_id=?', 'i', [$mapelId]);
                $notice = 'Mata pelajaran berhasil dihapus.';
                break;
            case 'save_grade_level':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola tingkat kelas.');
                $v = require_fields(['nama_tingkat' => 'Tingkat kelas']);
                if (mb_strlen($v['nama_tingkat'], 'UTF-8') > 30) throw new RuntimeException('Nama tingkat kelas maksimal 30 karakter.');
                $gradeLevelId = (int)($_POST['tingkat_kelas_id'] ?? 0);
                if ($gradeLevelId) {
                    if (db_all('SELECT tingkat_kelas_id FROM tingkat_kelas WHERE nama_tingkat=? AND tingkat_kelas_id<>?', 'si', [$v['nama_tingkat'], $gradeLevelId])) throw new RuntimeException('Tingkat kelas tersebut sudah terdaftar.');
                    if (!db_all('SELECT tingkat_kelas_id FROM tingkat_kelas WHERE tingkat_kelas_id=?', 'i', [$gradeLevelId])) throw new RuntimeException('Tingkat kelas tidak ditemukan.');
                    db_run('UPDATE tingkat_kelas SET nama_tingkat=? WHERE tingkat_kelas_id=?', 'si', [$v['nama_tingkat'], $gradeLevelId]);
                    $notice = 'Data tingkat kelas berhasil diperbarui.';
                } else {
                    if (db_all('SELECT tingkat_kelas_id FROM tingkat_kelas WHERE nama_tingkat=?', 's', [$v['nama_tingkat']])) throw new RuntimeException('Tingkat kelas tersebut sudah terdaftar.');
                    $maxOrder = db_all('SELECT COALESCE(MAX(urutan),0)+1 AS urutan FROM tingkat_kelas');
                    db_run('INSERT INTO tingkat_kelas (nama_tingkat,urutan) VALUES (?,?)', 'si', [$v['nama_tingkat'], (int)$maxOrder[0]['urutan']]);
                    $notice = 'Tingkat kelas berhasil ditambahkan.';
                }
                break;
            case 'delete_grade_level':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola tingkat kelas.');
                $gradeLevelId = (int)($_POST['tingkat_kelas_id'] ?? 0);
                if (!$gradeLevelId) throw new RuntimeException('Tingkat kelas tidak valid.');
                if (db_all('SELECT kelas_id FROM kelas WHERE tingkat_kelas_id=? LIMIT 1', 'i', [$gradeLevelId]) || db_all('SELECT mapel_id FROM mapel_tingkat_kelas WHERE tingkat_kelas_id=? LIMIT 1', 'i', [$gradeLevelId])) throw new RuntimeException('Tingkat kelas masih dipakai oleh kelas atau mata pelajaran.');
                db_run('DELETE FROM tingkat_kelas WHERE tingkat_kelas_id=?', 'i', [$gradeLevelId]);
                $notice = 'Tingkat kelas berhasil dihapus.';
                break;
            case 'save_violation_type':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola jenis pelanggaran.');
                $v = require_fields(['nama_pelanggaran' => 'Nama pelanggaran', 'poin' => 'Poin BK']);
                $typeId = (int)($_POST['jenis_pelanggaran_id'] ?? 0);
                $points = filter_var($v['poin'], FILTER_VALIDATE_INT);
                if (mb_strlen($v['nama_pelanggaran'], 'UTF-8') > 150 || $points === false || $points < 0 || $points > 2147483647) throw new RuntimeException('Nama pelanggaran atau poin BK tidak valid.');
                if (db_all('SELECT jenis_pelanggaran_id FROM jenis_pelanggaran WHERE nama_pelanggaran=? AND jenis_pelanggaran_id<>?', 'si', [$v['nama_pelanggaran'], $typeId])) throw new RuntimeException('Nama pelanggaran tersebut sudah terdaftar.');
                if ($typeId) {
                    if (!db_all('SELECT jenis_pelanggaran_id FROM jenis_pelanggaran WHERE jenis_pelanggaran_id=?', 'i', [$typeId])) throw new RuntimeException('Jenis pelanggaran tidak ditemukan.');
                    db_run('UPDATE jenis_pelanggaran SET nama_pelanggaran=?,poin=? WHERE jenis_pelanggaran_id=?', 'sii', [$v['nama_pelanggaran'], $points, $typeId]);
                    $notice = 'Jenis pelanggaran berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO jenis_pelanggaran (nama_pelanggaran,poin) VALUES (?,?)', 'si', [$v['nama_pelanggaran'], $points]);
                    $notice = 'Jenis pelanggaran berhasil ditambahkan.';
                }
                break;
            case 'delete_violation_type':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola jenis pelanggaran.');
                $typeId = (int)($_POST['jenis_pelanggaran_id'] ?? 0);
                if (!$typeId || !db_all('SELECT jenis_pelanggaran_id FROM jenis_pelanggaran WHERE jenis_pelanggaran_id=?', 'i', [$typeId])) throw new RuntimeException('Jenis pelanggaran tidak ditemukan.');
                db_run('DELETE FROM jenis_pelanggaran WHERE jenis_pelanggaran_id=?', 'i', [$typeId]);
                $notice = 'Jenis pelanggaran berhasil dihapus. Catatan lama tetap tersimpan.';
                break;
            case 'save_major':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola jurusan.');
                $v = require_fields(['nama_jurusan' => 'Nama jurusan']);
                if (mb_strlen($v['nama_jurusan'], 'UTF-8') > 50) throw new RuntimeException('Nama jurusan maksimal 50 karakter.');
                $majorId = (int)($_POST['jurusan_id'] ?? 0);
                if (db_all('SELECT jurusan_id FROM jurusan WHERE nama_jurusan=? AND jurusan_id<>?', 'si', [$v['nama_jurusan'], $majorId])) throw new RuntimeException('Jurusan tersebut sudah terdaftar.');
                if ($majorId) {
                    $existingMajor = db_all('SELECT nama_jurusan FROM jurusan WHERE jurusan_id=?', 'i', [$majorId]);
                    if (!$existingMajor) throw new RuntimeException('Data jurusan tidak ditemukan.');
                    db_run('UPDATE jurusan SET nama_jurusan=? WHERE jurusan_id=?', 'si', [$v['nama_jurusan'], $majorId]);
                    db_run('UPDATE kelas SET jurusan=? WHERE jurusan=?', 'ss', [$v['nama_jurusan'], $existingMajor[0]['nama_jurusan']]);
                    $notice = 'Data jurusan berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO jurusan (nama_jurusan) VALUES (?)', 's', [$v['nama_jurusan']]);
                    $notice = 'Jurusan berhasil ditambahkan.';
                }
                break;
            case 'delete_major':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola jurusan.');
                $majorId = (int)($_POST['jurusan_id'] ?? 0);
                $major = $majorId ? db_all('SELECT nama_jurusan FROM jurusan WHERE jurusan_id=?', 'i', [$majorId]) : [];
                if (!$major) throw new RuntimeException('Data jurusan tidak ditemukan.');
                if (db_all('SELECT kelas_id FROM kelas WHERE jurusan=? LIMIT 1', 's', [$major[0]['nama_jurusan']])) throw new RuntimeException('Jurusan masih digunakan oleh kelas. Ubah jurusan kelas terkait sebelum menghapusnya.');
                if (db_all('SELECT mapel_id FROM mapel_jurusan WHERE jurusan_id=? LIMIT 1', 'i', [$majorId])) throw new RuntimeException('Jurusan masih digunakan oleh mata pelajaran. Ubah pilihan jurusan di mata pelajaran terkait sebelum menghapusnya.');
                db_run('DELETE FROM jurusan WHERE jurusan_id=?', 'i', [$majorId]);
                $notice = 'Jurusan berhasil dihapus.';
                break;
            case 'save_lesson':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengelola jadwal KBM.');
                $v = require_fields(['hari' => 'Hari', 'jam_mulai' => 'Jam mulai', 'jam_selesai' => 'Jam selesai']);
                $lessonId = (int)($_POST['jadwal_id'] ?? 0);
                $ids = [(int)($_POST['kelas_id'] ?? 0), (int)($_POST['mapel_id'] ?? 0), (int)($_POST['guru_id'] ?? 0)];
                if (in_array(0, $ids, true) || !in_array($v['hari'], ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'], true) || $v['jam_mulai'] >= $v['jam_selesai']) throw new RuntimeException('Periksa pilihan kelas, mapel, guru, hari, dan waktu.');
                if ($lessonId && !db_all('SELECT jadwal_id FROM jadwal_pelajaran WHERE jadwal_id=?', 'i', [$lessonId])) throw new RuntimeException('Jadwal KBM tidak ditemukan.');
                if (!db_all("SELECT guru_id FROM guru WHERE guru_id=? AND FIND_IN_SET('Guru Mapel',peran)>0", 'i', [$ids[2]])) throw new RuntimeException('Guru pada jadwal harus memiliki peran Guru Mapel.');
                $selectedClass = db_all('SELECT tingkat_kelas_id,jurusan FROM kelas WHERE kelas_id=?', 'i', [$ids[0]]);
                if (!$selectedClass || !db_all('SELECT mapel_id FROM mapel_tingkat_kelas WHERE mapel_id=? AND tingkat_kelas_id=?', 'ii', [$ids[1], (int)$selectedClass[0]['tingkat_kelas_id']])) {
                    throw new RuntimeException('Mata pelajaran tidak tersedia untuk tingkat kelas yang dipilih.');
                }
                $classMajor = trim((string)$selectedClass[0]['jurusan']);
                if ($classMajor !== '' && !db_all('SELECT mj.mapel_id FROM mapel_jurusan mj JOIN jurusan j ON j.jurusan_id=mj.jurusan_id WHERE mj.mapel_id=? AND j.nama_jurusan=?', 'is', [$ids[1], $classMajor])) {
                    throw new RuntimeException('Mata pelajaran tidak tersedia untuk jurusan kelas yang dipilih.');
                }
                if ($lessonId) {
                    db_run('UPDATE jadwal_pelajaran SET kelas_id=?,mapel_id=?,guru_id=?,hari=?,jam_mulai=?,jam_selesai=? WHERE jadwal_id=?', 'iiisssi', [$ids[0], $ids[1], $ids[2], $v['hari'], $v['jam_mulai'], $v['jam_selesai'], $lessonId]);
                    $notice = 'Jadwal pelajaran berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO jadwal_pelajaran (kelas_id,mapel_id,guru_id,tahun_ajaran_id,hari,jam_mulai,jam_selesai) VALUES (?,?,?,?,?,?,?)', 'iiiisss', [$ids[0], $ids[1], $ids[2], $activeAcademicYear['tahun_ajaran_id'], $v['hari'], $v['jam_mulai'], $v['jam_selesai']]);
                    $notice = 'Jadwal pelajaran berhasil dibuat.';
                }
                break;
            case 'delete_lesson':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak menghapus jadwal KBM.');
                $lessonId = (int)($_POST['jadwal_id'] ?? 0);
                if (!$lessonId || !db_all('SELECT jadwal_id FROM jadwal_pelajaran WHERE jadwal_id=?', 'i', [$lessonId])) throw new RuntimeException('Jadwal KBM tidak ditemukan.');
                if (db_all('SELECT presensi_id FROM presensi_siswa WHERE jadwal_id=? LIMIT 1', 'i', [$lessonId])) throw new RuntimeException('Jadwal ini masih memiliki data presensi. Hapus atau pindahkan presensi terlebih dahulu.');
                db_run('DELETE FROM jadwal_pelajaran WHERE jadwal_id=?', 'i', [$lessonId]);
                $notice = 'Jadwal pelajaran berhasil dihapus.';
                break;
            case 'save_teacher_duty':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak mengatur jadwal piket.');
                $v = require_fields(['hari' => 'Hari']);
                $teacherId = (int)($_POST['guru_id'] ?? 0);
                $dutyId = (int)($_POST['piket_guru_id'] ?? 0);
                if (!$teacherId || !in_array($v['hari'], ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'], true)) throw new RuntimeException('Guru atau hari piket tidak valid.');
                if (!db_all('SELECT guru_id FROM guru WHERE guru_id=?', 'i', [$teacherId])) throw new RuntimeException('Pilih guru dari data yang tersedia.');
                if ($dutyId) {
                    if (!db_all('SELECT piket_guru_id FROM jadwal_piket_guru WHERE piket_guru_id=?', 'i', [$dutyId])) throw new RuntimeException('Jadwal piket guru tidak ditemukan.');
                    db_run('UPDATE jadwal_piket_guru SET guru_id=?,hari=?,lokasi_piket=? WHERE piket_guru_id=?', 'issi', [$teacherId, $v['hari'], trim((string)($_POST['lokasi_piket'] ?? '')), $dutyId]);
                    $notice = 'Jadwal piket guru berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO jadwal_piket_guru (guru_id,hari,lokasi_piket) VALUES (?,?,?)', 'iss', [$teacherId, $v['hari'], trim((string)($_POST['lokasi_piket'] ?? ''))]);
                    $notice = 'Jadwal piket guru berhasil ditambahkan.';
                }
                break;
            case 'delete_teacher_duty':
                if ($role !== 'Admin Utama') throw new RuntimeException('Anda tidak berhak menghapus jadwal piket guru.');
                $dutyId = (int)($_POST['piket_guru_id'] ?? 0);
                if (!$dutyId || !db_all('SELECT piket_guru_id FROM jadwal_piket_guru WHERE piket_guru_id=?', 'i', [$dutyId])) throw new RuntimeException('Jadwal piket guru tidak ditemukan.');
                db_run('DELETE FROM jadwal_piket_guru WHERE piket_guru_id=?', 'i', [$dutyId]);
                $notice = 'Jadwal piket guru berhasil dihapus.';
                break;
            case 'save_announcement':
                if ($role !== 'Admin Utama') throw new RuntimeException('Hanya Admin Utama yang dapat mempublikasikan pengumuman.');
                $v = require_fields(['judul' => 'Judul', 'isi_pengumuman' => 'Isi pengumuman']);
                $audience = (string)($_POST['audiens'] ?? '');
                if (!in_array($audience, ['Semua', 'Guru'], true)) throw new RuntimeException('Pilih audiens pengumuman yang valid.');
                $announcementId = (int)($_POST['pengumuman_id'] ?? 0);
                if ($announcementId) {
                    if (!db_all('SELECT pengumuman_id FROM pengumuman WHERE pengumuman_id=?', 'i', [$announcementId])) throw new RuntimeException('Pengumuman tidak ditemukan.');
                    db_run('UPDATE pengumuman SET judul=?,isi_pengumuman=?,audiens=? WHERE pengumuman_id=?', 'sssi', [$v['judul'], $v['isi_pengumuman'], $audience, $announcementId]);
                    $notice = 'Pengumuman berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO pengumuman (judul,isi_pengumuman,audiens,admin_id) VALUES (?,?,?,?)', 'sssi', [$v['judul'], $v['isi_pengumuman'], $audience, $accountId]);
                    $notice = 'Pengumuman berhasil dipublikasikan.';
                }
                break;
            case 'delete_announcement':
                if ($role !== 'Admin Utama') throw new RuntimeException('Hanya Admin Utama yang dapat menghapus pengumuman.');
                $announcementId = (int)($_POST['pengumuman_id'] ?? 0);
                if (!$announcementId || !db_all('SELECT pengumuman_id FROM pengumuman WHERE pengumuman_id=?', 'i', [$announcementId])) throw new RuntimeException('Pengumuman tidak ditemukan.');
                db_run('DELETE FROM pengumuman WHERE pengumuman_id=?', 'i', [$announcementId]);
                $notice = 'Pengumuman berhasil dihapus.';
                break;
            case 'save_class_duty':
                if (!has_role('Wali Kelas')) throw new RuntimeException('Hanya Wali Kelas yang dapat mengatur piket kelas.');
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $day = (string)($_POST['hari'] ?? '');
                $dutyId = (int)($_POST['piket_murid_id'] ?? 0);
                if (!$studentId || !in_array($day, ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'], true)) throw new RuntimeException('Pilih siswa dan hari piket yang valid.');
                if (!db_all('SELECT s.siswa_id FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE s.siswa_id=? AND k.wali_kelas_id=?', 'ii', [$studentId, $accountId])) throw new RuntimeException('Siswa bukan anggota kelas yang Anda walikan.');
                if ($dutyId) {
                    if (!db_all('SELECT p.piket_murid_id FROM jadwal_piket_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.piket_murid_id=? AND k.wali_kelas_id=?', 'ii', [$dutyId, $accountId])) throw new RuntimeException('Jadwal piket bukan milik kelas yang Anda walikan.');
                }
                if (db_all('SELECT piket_murid_id FROM jadwal_piket_murid WHERE siswa_id=? AND hari=? AND piket_murid_id<>?', 'isi', [$studentId, $day, $dutyId])) throw new RuntimeException('Siswa sudah memiliki jadwal piket pada hari tersebut.');
                if ($dutyId) {
                    db_run('UPDATE jadwal_piket_murid SET siswa_id=?,hari=? WHERE piket_murid_id=?', 'isi', [$studentId, $day, $dutyId]);
                    $notice = 'Jadwal piket kelas berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO jadwal_piket_murid (siswa_id,hari) VALUES (?,?)', 'is', [$studentId, $day]);
                    $notice = 'Jadwal piket kelas berhasil disimpan.';
                }
                break;
            case 'delete_class_duty':
                if (!has_role('Wali Kelas')) throw new RuntimeException('Hanya Wali Kelas yang dapat menghapus jadwal piket kelas.');
                $dutyId = (int)($_POST['piket_murid_id'] ?? 0);
                if (!$dutyId || !db_all('SELECT p.piket_murid_id FROM jadwal_piket_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.piket_murid_id=? AND k.wali_kelas_id=?', 'ii', [$dutyId, $accountId])) throw new RuntimeException('Jadwal piket bukan milik kelas yang Anda walikan.');
                db_run('DELETE FROM jadwal_piket_murid WHERE piket_murid_id=?', 'i', [$dutyId]);
                $notice = 'Jadwal piket kelas berhasil dihapus.';
                break;
            case 'save_attendance':
                if (!has_role('Guru Piket') && !has_role('Wali Kelas')) throw new RuntimeException('Hanya Guru Piket atau Wali Kelas yang dapat menginput absensi.');
                $lessonId = null;
                $classId = (int)($_POST['kelas_id'] ?? 0);
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $attendanceId = (int)($_POST['presensi_id'] ?? 0);
                $date = (string)($_POST['tanggal'] ?? '');
                $status = (string)($_POST['status'] ?? '');
                if ($attendanceId) throw new RuntimeException('Absensi yang sudah dikirim tidak dapat diubah dari formulir input.');
                $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
                $validDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Jakarta'));
                if (!$validDate || $validDate->format('Y-m-d') !== $date || $date !== $today->format('Y-m-d') || !in_array($status, ['Izin', 'Sakit', 'Alpha'], true)) {
                    throw new RuntimeException('Absensi hanya dapat dicatat untuk siswa tidak hadir pada tanggal hari ini.');
                }
                if (has_role('Wali Kelas')) {
                    $studentClass = db_all('SELECT s.kelas_id FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE s.siswa_id=? AND k.wali_kelas_id=?', 'ii', [$studentId, $accountId]);
                    if (!$studentClass) throw new RuntimeException('Siswa bukan anggota kelas yang Anda walikan.');
                    $classId = (int)$studentClass[0]['kelas_id'];
                } else {
                    if (!$classId || !db_all('SELECT kelas_id FROM kelas WHERE kelas_id=?', 'i', [$classId])) throw new RuntimeException('Pilih kelas yang valid.');
                }
                if (!db_all('SELECT siswa_id FROM siswa WHERE siswa_id=? AND kelas_id=?', 'ii', [$studentId, $classId])) throw new RuntimeException('Siswa tidak berada di kelas yang dipilih atau dapat Anda kelola.');
                $existingAttendance = db_all('SELECT presensi_id FROM presensi_siswa WHERE siswa_id=? AND tanggal=? LIMIT 1', 'is', [$studentId, $date]);
                if ($existingAttendance) {
                    throw new RuntimeException('Absensi siswa pada tanggal ini sudah tercatat.');
                }
                $approvalStatus = has_role('Wali Kelas') ? 'Disetujui' : 'Menunggu';
                $inputSource = has_role('Wali Kelas') ? 'Wali Kelas' : 'Guru Piket';
                $approverId = has_role('Wali Kelas') ? $accountId : null;
                db_run(
                    'INSERT INTO presensi_siswa (jadwal_id,kelas_id,siswa_id,tanggal,status,status_persetujuan,sumber_input,diinput_oleh,disetujui_oleh) VALUES (?,?,?,?,?,?,?,?,?)',
                    'iiissssii',
                    [$lessonId, $classId, $studentId, $date, $status, $approvalStatus, $inputSource, $accountId, $approverId]
                );
                $notice = has_role('Wali Kelas')
                    ? 'Absensi siswa berhasil dicatat dan langsung disetujui.'
                    : 'Absensi berhasil dikirim dan menunggu persetujuan wali kelas.';
                break;
            case 'approve_attendance':
                if (!has_role('Wali Kelas')) throw new RuntimeException('Hanya Wali Kelas yang dapat menyetujui absensi.');
                $attendanceId = (int)($_POST['presensi_id'] ?? 0);
                $pendingAttendance = db_all(
                    'SELECT p.presensi_id FROM presensi_siswa p JOIN kelas k ON k.kelas_id=p.kelas_id WHERE p.presensi_id=? AND k.wali_kelas_id=? AND p.status_persetujuan="Menunggu" AND p.status<>"Hadir"',
                    'ii',
                    [$attendanceId, $accountId]
                );
                if (!$attendanceId || !$pendingAttendance) throw new RuntimeException('Pengajuan absensi tidak ditemukan atau bukan milik kelas yang Anda walikan.');
                db_run('UPDATE presensi_siswa SET status_persetujuan="Disetujui",disetujui_oleh=? WHERE presensi_id=? AND status_persetujuan="Menunggu"', 'ii', [$accountId, $attendanceId]);
                $notice = 'Pengajuan absensi berhasil disetujui.';
                break;
            case 'delete_attendance':
                if (!has_role('Guru Piket') && !has_role('Wali Kelas')) throw new RuntimeException('Anda tidak berhak menghapus pengajuan absensi.');
                $attendanceId = (int)($_POST['presensi_id'] ?? 0);
                $ownedAttendance = has_role('Wali Kelas')
                    ? db_all('SELECT p.presensi_id FROM presensi_siswa p JOIN kelas k ON k.kelas_id=p.kelas_id WHERE p.presensi_id=? AND k.wali_kelas_id=?', 'ii', [$attendanceId, $accountId])
                    : db_all('SELECT presensi_id FROM presensi_siswa WHERE presensi_id=? AND diinput_oleh=? AND status_persetujuan="Menunggu"', 'ii', [$attendanceId, $accountId]);
                if (!$attendanceId || !$ownedAttendance) throw new RuntimeException('Presensi ini bukan data yang Anda kelola.');
                db_run('DELETE FROM presensi_siswa WHERE presensi_id=?', 'i', [$attendanceId]);
                $notice = 'Pengajuan absensi berhasil dihapus.';
                break;
            case 'save_grade':
                if (!has_role('Guru Mapel') && !has_role('Wali Kelas')) throw new RuntimeException('Hanya Guru Mapel atau Wali Kelas yang dapat menginput nilai.');
                $lessonId = (int)($_POST['jadwal_id'] ?? 0);
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $lesson = has_role('Wali Kelas')
                    ? db_all('SELECT j.kelas_id,j.mapel_id,j.tahun_ajaran_id FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id WHERE j.jadwal_id=? AND k.wali_kelas_id=?', 'ii', [$lessonId, $accountId])
                    : db_all('SELECT kelas_id,mapel_id,tahun_ajaran_id FROM jadwal_pelajaran WHERE jadwal_id=? AND guru_id=?', 'ii', [$lessonId, $accountId]);
                if (!$lesson || !db_all('SELECT siswa_id FROM siswa WHERE siswa_id=? AND kelas_id=?', 'ii', [$studentId, (int)$lesson[0]['kelas_id']])) throw new RuntimeException('Siswa tidak berada di kelas yang dapat Anda kelola pada jadwal tersebut.');
                $grades = [];
                foreach (['nilai_tugas', 'nilai_uts', 'nilai_uas'] as $key) {
                    $grades[$key] = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_FLOAT);
                    if ($grades[$key] === false || $grades[$key] < 0 || $grades[$key] > 100) throw new RuntimeException('Setiap nilai harus berada pada rentang 0–100.');
                }
                $gradeId = (int)($_POST['nilai_id'] ?? 0);
                if ($gradeId) {
                    $ownedGrade = has_role('Wali Kelas')
                        ? db_all('SELECT n.nilai_id FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE n.nilai_id=? AND k.wali_kelas_id=?', 'ii', [$gradeId, $accountId])
                        : db_all('SELECT n.nilai_id FROM nilai_siswa n WHERE n.nilai_id=? AND EXISTS (SELECT 1 FROM jadwal_pelajaran j WHERE j.guru_id=? AND j.mapel_id=n.mapel_id AND j.tahun_ajaran_id=n.tahun_ajaran_id AND j.kelas_id=(SELECT s.kelas_id FROM siswa s WHERE s.siswa_id=n.siswa_id))', 'ii', [$gradeId, $accountId]);
                    if (!$ownedGrade) throw new RuntimeException('Nilai ini bukan data yang Anda kelola.');
                    if (db_all('SELECT nilai_id FROM nilai_siswa WHERE siswa_id=? AND mapel_id=? AND tahun_ajaran_id=? AND nilai_id<>?', 'iiii', [$studentId, (int)$lesson[0]['mapel_id'], (int)$lesson[0]['tahun_ajaran_id'], $gradeId])) throw new RuntimeException('Nilai siswa untuk mata pelajaran dan tahun ajaran tersebut sudah ada.');
                    db_run('UPDATE nilai_siswa SET siswa_id=?,mapel_id=?,tahun_ajaran_id=?,nilai_tugas=?,nilai_uts=?,nilai_uas=? WHERE nilai_id=?', 'iiidddi', [$studentId, (int)$lesson[0]['mapel_id'], (int)$lesson[0]['tahun_ajaran_id'], $grades['nilai_tugas'], $grades['nilai_uts'], $grades['nilai_uas'], $gradeId]);
                    $notice = 'Nilai berhasil diperbarui.';
                    break;
                }
                $existing = db_all('SELECT nilai_id FROM nilai_siswa WHERE siswa_id=? AND mapel_id=? AND tahun_ajaran_id=?', 'iii', [$studentId, (int)$lesson[0]['mapel_id'], (int)$lesson[0]['tahun_ajaran_id']]);
                if ($existing) db_run('UPDATE nilai_siswa SET nilai_tugas=?,nilai_uts=?,nilai_uas=? WHERE nilai_id=?', 'dddi', [$grades['nilai_tugas'], $grades['nilai_uts'], $grades['nilai_uas'], (int)$existing[0]['nilai_id']]);
                else db_run('INSERT INTO nilai_siswa (siswa_id,mapel_id,tahun_ajaran_id,nilai_tugas,nilai_uts,nilai_uas) VALUES (?,?,?,?,?,?)', 'iiiddd', [$studentId, (int)$lesson[0]['mapel_id'], (int)$lesson[0]['tahun_ajaran_id'], $grades['nilai_tugas'], $grades['nilai_uts'], $grades['nilai_uas']]);
                $notice = 'Nilai tugas, UTS, dan UAS berhasil disimpan.';
                break;
            case 'delete_grade':
                if (!has_role('Guru Mapel') && !has_role('Wali Kelas')) throw new RuntimeException('Hanya Guru Mapel atau Wali Kelas yang dapat menghapus nilai.');
                $gradeId = (int)($_POST['nilai_id'] ?? 0);
                $ownedGrade = has_role('Wali Kelas')
                    ? db_all('SELECT n.nilai_id FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE n.nilai_id=? AND k.wali_kelas_id=?', 'ii', [$gradeId, $accountId])
                    : db_all('SELECT n.nilai_id FROM nilai_siswa n WHERE n.nilai_id=? AND EXISTS (SELECT 1 FROM jadwal_pelajaran j WHERE j.guru_id=? AND j.mapel_id=n.mapel_id AND j.tahun_ajaran_id=n.tahun_ajaran_id AND j.kelas_id=(SELECT s.kelas_id FROM siswa s WHERE s.siswa_id=n.siswa_id))', 'ii', [$gradeId, $accountId]);
                if (!$gradeId || !$ownedGrade) throw new RuntimeException('Nilai ini bukan data yang Anda kelola.');
                db_run('DELETE FROM nilai_siswa WHERE nilai_id=?', 'i', [$gradeId]);
                $notice = 'Nilai berhasil dihapus.';
                break;
            case 'save_violation':
                if (!has_role('Guru Piket') && !has_role('Wali Kelas')) throw new RuntimeException('Hanya Guru Piket atau Wali Kelas yang dapat mencatat pelanggaran.');
                $v = require_fields(['tanggal' => 'Tanggal']);
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $violationId = (int)($_POST['pelanggaran_id'] ?? 0);
                $typeId = (int)($_POST['jenis_pelanggaran_id'] ?? 0);
                $violationType = $typeId ? db_all('SELECT nama_pelanggaran,poin FROM jenis_pelanggaran WHERE jenis_pelanggaran_id=?', 'i', [$typeId]) : [];
                if (!$studentId || !$violationType || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['tanggal'])) throw new RuntimeException('Siswa, jenis pelanggaran, atau tanggal tidak valid.');
                $violationName = (string)$violationType[0]['nama_pelanggaran'];
                $points = (int)$violationType[0]['poin'];
                if (has_role('Wali Kelas') && !db_all('SELECT s.siswa_id FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE s.siswa_id=? AND k.wali_kelas_id=?', 'ii', [$studentId, $accountId])) throw new RuntimeException('Siswa bukan anggota kelas yang Anda walikan.');
                if ($violationId) {
                    $ownedViolation = has_role('Wali Kelas')
                        ? db_all('SELECT p.pelanggaran_id FROM pelanggaran_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.pelanggaran_id=? AND k.wali_kelas_id=?', 'ii', [$violationId, $accountId])
                        : db_all('SELECT pelanggaran_id FROM pelanggaran_siswa WHERE pelanggaran_id=? AND guru_piket_id=?', 'ii', [$violationId, $accountId]);
                    if (!$ownedViolation) throw new RuntimeException('Catatan ini bukan data yang Anda kelola.');
                    db_run('UPDATE pelanggaran_siswa SET siswa_id=?,jenis_pelanggaran_id=?,nama_pelanggaran=?,poin=?,tanggal=? WHERE pelanggaran_id=?', 'iisisi', [$studentId, $typeId, $violationName, $points, $v['tanggal'], $violationId]);
                    $notice = 'Catatan pelanggaran berhasil diperbarui.';
                } else {
                    if (has_role('Guru Piket')) {
                        db_run('INSERT INTO pelanggaran_siswa (siswa_id,guru_piket_id,jenis_pelanggaran_id,nama_pelanggaran,poin,tanggal) VALUES (?,?,?,?,?,?)', 'iiisis', [$studentId, $accountId, $typeId, $violationName, $points, $v['tanggal']]);
                    } else {
                        db_run('INSERT INTO pelanggaran_siswa (siswa_id,jenis_pelanggaran_id,nama_pelanggaran,poin,tanggal) VALUES (?,?,?,?,?)', 'iisis', [$studentId, $typeId, $violationName, $points, $v['tanggal']]);
                    }
                    $notice = 'Pelanggaran dan poin BK berhasil dicatat.';
                }
                break;
            case 'delete_violation':
                if (!has_role('Guru Piket') && !has_role('Wali Kelas')) throw new RuntimeException('Hanya Guru Piket atau Wali Kelas yang dapat menghapus catatan pelanggaran.');
                $violationId = (int)($_POST['pelanggaran_id'] ?? 0);
                $ownedViolation = has_role('Wali Kelas')
                    ? db_all('SELECT p.pelanggaran_id FROM pelanggaran_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.pelanggaran_id=? AND k.wali_kelas_id=?', 'ii', [$violationId, $accountId])
                    : db_all('SELECT pelanggaran_id FROM pelanggaran_siswa WHERE pelanggaran_id=? AND guru_piket_id=?', 'ii', [$violationId, $accountId]);
                if (!$violationId || !$ownedViolation) throw new RuntimeException('Catatan ini bukan data yang Anda kelola.');
                db_run('DELETE FROM pelanggaran_siswa WHERE pelanggaran_id=?', 'i', [$violationId]);
                $notice = 'Catatan pelanggaran berhasil dihapus.';
                break;
            case 'save_achievement':
                if (!has_role('Wali Kelas')) throw new RuntimeException('Hanya Wali Kelas yang dapat mencatat prestasi.');
                $v = require_fields(['nama_prestasi' => 'Nama prestasi', 'tingkat' => 'Tingkat', 'tanggal' => 'Tanggal']);
                $studentId = (int)($_POST['siswa_id'] ?? 0);
                $achievementId = (int)($_POST['prestasi_id'] ?? 0);
                if (!has_role('Wali Kelas') || !$studentId || !db_all('SELECT s.siswa_id FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE s.siswa_id=? AND k.wali_kelas_id=?', 'ii', [$studentId, $accountId])) throw new RuntimeException('Siswa bukan anggota kelas yang Anda walikan.');
                if (!in_array($v['tingkat'], ['Sekolah', 'Kota', 'Provinsi', 'Nasional'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['tanggal'])) throw new RuntimeException('Tingkat atau tanggal prestasi tidak valid.');
                if ($achievementId) {
                    if (!db_all('SELECT p.prestasi_id FROM prestasi_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.prestasi_id=? AND k.wali_kelas_id=?', 'ii', [$achievementId, $accountId])) throw new RuntimeException('Prestasi ini bukan data kelas yang Anda walikan.');
                    db_run('UPDATE prestasi_murid SET siswa_id=?,nama_prestasi=?,tingkat=?,tanggal=? WHERE prestasi_id=?', 'isssi', [$studentId, $v['nama_prestasi'], $v['tingkat'], $v['tanggal'], $achievementId]);
                    $notice = 'Prestasi siswa berhasil diperbarui.';
                } else {
                    db_run('INSERT INTO prestasi_murid (siswa_id,nama_prestasi,tingkat,tanggal) VALUES (?,?,?,?)', 'isss', [$studentId, $v['nama_prestasi'], $v['tingkat'], $v['tanggal']]);
                    $notice = 'Prestasi siswa berhasil dicatat.';
                }
                break;
            case 'delete_achievement':
                if (!has_role('Wali Kelas')) throw new RuntimeException('Hanya Wali Kelas yang dapat menghapus prestasi.');
                $achievementId = (int)($_POST['prestasi_id'] ?? 0);
                if (!$achievementId || !db_all('SELECT p.prestasi_id FROM prestasi_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.prestasi_id=? AND k.wali_kelas_id=?', 'ii', [$achievementId, $accountId])) throw new RuntimeException('Prestasi ini bukan data kelas yang Anda walikan.');
                db_run('DELETE FROM prestasi_murid WHERE prestasi_id=?', 'i', [$achievementId]);
                $notice = 'Prestasi siswa berhasil dihapus.';
                break;
            default:
                throw new RuntimeException('Aksi tidak dikenali.');
        }
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $editRedirects = [
            'save_teacher' => ['guru_id', 'guru'],
            'save_student' => ['siswa_id', 'siswa'],
            'save_class' => ['kelas_id', 'kelas'],
            'save_mapel' => ['mapel_id', 'mapel'],
            'save_grade_level' => ['tingkat_kelas_id', 'tingkat'],
            'save_major' => ['jurusan_id', 'tingkat'],
            'save_announcement' => ['pengumuman_id', 'pengumuman'],
            'save_lesson' => ['jadwal_id', 'jadwal'],
            'save_teacher_duty' => ['piket_guru_id', 'piket'],
            'save_class_duty' => ['piket_murid_id', 'piket'],
            'save_attendance' => ['presensi_id', 'presensi'],
            'save_grade' => ['nilai_id', 'nilai'],
            'save_violation' => ['pelanggaran_id', 'pelanggaran'],
            'save_violation_type' => ['jenis_pelanggaran_id', 'jenis_pelanggaran'],
            'save_achievement' => ['prestasi_id', 'prestasi'],
        ];
        if (isset($editRedirects[$action])) {
            [$editIdField, $editModule] = $editRedirects[$action];
            if ($action === 'save_violation' && has_role('Wali Kelas')) {
                $editModule = 'prestasi';
            }
            if ((int)($_POST[$editIdField] ?? 0) > 0) {
                $_SESSION['action_flash'] = [
                    'message' => $notice,
                    'type' => 'success',
                    'action' => $action,
                ];
                header('Location: app.php?module=' . rawurlencode($editModule));
                exit;
            }
        }
    }
} catch (Throwable $error) {
    if ($transactionOpen && isset($koneksi) && $koneksi instanceof mysqli) {
        try {
            mysqli_rollback($koneksi);
        } catch (Throwable $rollbackError) {
            error_log('learnEDC rollback: ' . $rollbackError->getMessage());
        }
    }
    $notice = $error instanceof RuntimeException ? $error->getMessage() : 'Operasi gagal. Periksa data dan relasi database, lalu coba kembali.';
    $noticeType = 'error';
    if (!$error instanceof RuntimeException) {
        error_log('learnEDC: ' . $error->getMessage());
    }
}

$name = (string)($_SESSION['name'] ?? $_SESSION['user'] ?? 'Pengguna');
$profile = profile_account_config($role);
$profileRows = db_all("SELECT username FROM {$profile['table']} WHERE {$profile['id']}=?", 'i', [(int)$_SESSION['account_id']]);
$username = (string)($profileRows[0]['username'] ?? $_SESSION['user'] ?? '');
$profilePhotoPath = current_profile_photo($profile['prefix'], (int)$_SESSION['account_id']);
$profilePhotoUrl = $profilePhotoPath === null
    ? ''
    : 'uploads/profiles/' . rawurlencode(basename($profilePhotoPath)) . '?v=' . filemtime($profilePhotoPath);
$title = $availableMenus[$module] ?? 'Ringkasan';
$moduleIcon = [
    'home' => 'fa-house',
    'guru' => 'fa-chalkboard-user',
    'siswa' => 'fa-user-graduate',
    'pengumuman' => 'fa-bullhorn',
    'jadwal' => 'fa-calendar-days',
    'kelas' => 'fa-people-roof',
    'pengaturan' => 'fa-gear',
][$module] ?? 'fa-graduation-cap';
$logo_src = file_exists(__DIR__ . '/assets/logo.png') ? 'assets/logo.png' : 'public/assets/logo.png';
$classes = db_all('SELECT k.kelas_id,k.nama_kelas,k.tingkat_kelas_id,k.jurusan,t.nama_tingkat,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat,IF(k.jurusan IS NULL OR k.jurusan="","",CONCAT(" · ",k.jurusan))) AS label FROM kelas k JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id ORDER BY t.urutan,k.nama_kelas');
$gradeLevels = db_all('SELECT tingkat_kelas_id,nama_tingkat,urutan FROM tingkat_kelas ORDER BY urutan,nama_tingkat');
$majors = db_all('SELECT jurusan_id,nama_jurusan FROM jurusan ORDER BY nama_jurusan');
$subjectTeachers = db_all("SELECT guru_id,nama_guru FROM guru WHERE FIND_IN_SET('Guru Mapel',peran)>0 ORDER BY nama_guru");
$dutyTeachers = db_all('SELECT guru_id,nama_guru FROM guru ORDER BY nama_guru');
$classBeingEdited = $role === 'Admin Utama' && $module === 'kelas' ? max(0, (int)($_GET['edit_kelas'] ?? 0)) : 0;
$classGuardians = db_all(
    'SELECT g.guru_id,g.nama_guru FROM guru g WHERE NOT EXISTS (SELECT 1 FROM kelas k WHERE k.wali_kelas_id=g.guru_id AND k.kelas_id<>?) OR EXISTS (SELECT 1 FROM kelas k WHERE k.wali_kelas_id=g.guru_id AND k.kelas_id=?) ORDER BY g.nama_guru',
    'ii',
    [$classBeingEdited, $classBeingEdited]
);
$students = db_all('SELECT siswa_id,nama_siswa,kelas_id FROM siswa ORDER BY nama_siswa');
$violationTypes = db_all('SELECT jenis_pelanggaran_id,nama_pelanggaran,poin,CONCAT(nama_pelanggaran," — ",poin," poin") AS label FROM jenis_pelanggaran ORDER BY nama_pelanggaran');
$guardianStudents = db_all('SELECT s.siswa_id,s.nama_siswa FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=? ORDER BY s.nama_siswa', 'i', [(int)$_SESSION['account_id']]);
$teacherStudents = has_role('Wali Kelas')
    ? $guardianStudents
    : (has_role('Guru Piket')
        ? $students
        : db_all('SELECT DISTINCT s.siswa_id,s.nama_siswa FROM siswa s JOIN jadwal_pelajaran j ON j.kelas_id=s.kelas_id WHERE j.guru_id=? AND j.tahun_ajaran_id=? ORDER BY s.nama_siswa', 'ii', [(int)$_SESSION['account_id'], (int)$activeAcademicYear['tahun_ajaran_id']]));
$subjects = db_all('SELECT m.mapel_id,m.kode_mapel,m.nama_mapel,GROUP_CONCAT(DISTINCT mt.tingkat_kelas_id ORDER BY t.urutan SEPARATOR ",") AS grade_ids,GROUP_CONCAT(DISTINCT mj.jurusan_id ORDER BY mj.jurusan_id SEPARATOR ",") AS major_ids FROM mata_pelajaran m JOIN mapel_tingkat_kelas mt ON mt.mapel_id=m.mapel_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=mt.tingkat_kelas_id JOIN mapel_jurusan mj ON mj.mapel_id=m.mapel_id GROUP BY m.mapel_id,m.kode_mapel,m.nama_mapel ORDER BY m.nama_mapel');
$lessons = has_role('Wali Kelas')
    ? db_all('SELECT j.jadwal_id,j.kelas_id,j.mapel_id,j.tahun_ajaran_id,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat," · ",m.nama_mapel," · ",j.hari," ",TIME_FORMAT(j.jam_mulai,"%H:%i")) AS label FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE k.wali_kelas_id=? AND j.tahun_ajaran_id=? ORDER BY FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),j.jam_mulai', 'ii', [(int)$_SESSION['account_id'], (int)$activeAcademicYear['tahun_ajaran_id']])
    : (has_role('Guru Piket')
        ? db_all('SELECT j.jadwal_id,j.kelas_id,j.mapel_id,j.tahun_ajaran_id,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat," · ",m.nama_mapel," · ",j.hari," ",TIME_FORMAT(j.jam_mulai,"%H:%i")) AS label FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE j.tahun_ajaran_id=? ORDER BY k.nama_kelas,FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),j.jam_mulai', 'i', [(int)$activeAcademicYear['tahun_ajaran_id']])
        : db_all('SELECT j.jadwal_id,j.kelas_id,j.mapel_id,j.tahun_ajaran_id,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat," · ",m.nama_mapel," · ",j.hari," ",TIME_FORMAT(j.jam_mulai,"%H:%i")) AS label FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE j.guru_id=? AND j.tahun_ajaran_id=? ORDER BY FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),j.jam_mulai', 'ii', [(int)$_SESSION['account_id'], (int)$activeAcademicYear['tahun_ajaran_id']]));
$publicLessons = db_all('SELECT j.jadwal_id,k.kelas_id,j.mapel_id,j.guru_id,j.hari,TIME_FORMAT(j.jam_mulai,"%H:%i") AS mulai,TIME_FORMAT(j.jam_selesai,"%H:%i") AS selesai,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat) AS nama_kelas,m.nama_mapel,g.nama_guru FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id JOIN guru g ON g.guru_id=j.guru_id ORDER BY k.nama_kelas,FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),j.jam_mulai');

?><!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · learnEDC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="css/admin.css?v=20261109-5">
    <link rel="stylesheet" href="css/app.css?v=20261111-7">
</head>
<body>
<div class="admin-wrapper">
    <header class="navbar-admin">
        <div class="navbar-brand-section">
            <button type="button" class="navbar-toggle-btn" id="sidebarToggleBtn" aria-label="Buka menu"><i class="fa-solid fa-bars"></i></button>
            <a href="app.php" class="brand-link">
                <img src="<?= h($logo_src) ?>" alt="Learn's EDC" class="brand-logo-img">
                <span class="brand-text-group"><span class="brand-title">LEARN'S EDC</span><span class="brand-subtitle">Education Management</span></span>
            </a>
        </div>
        <div class="navbar-search-section">
            <div class="search-box"><i class="fa-solid fa-magnifying-glass search-icon"></i><input class="search-input page-search-input" id="pageSearch" type="search" placeholder="Cari data di halaman ini..." aria-label="Cari data di halaman ini"><span class="search-result-count" id="pageSearchStatus" aria-live="polite"></span></div>
        </div>
        <div class="navbar-actions-section">
            <div class="time-capsule" aria-label="Waktu lokal perangkat">
                <span class="time-hour" id="liveTimeClock">--:--:--</span>
                <span class="time-date" id="liveDateText">Memuat tanggal...</span>
                <span class="time-zone" id="liveTimeZone"></span>
            </div>
            <a class="notif-button-wrapper" href="app.php?module=home" title="Buka ringkasan dan pengumuman" aria-label="Buka ringkasan dan pengumuman">
                <span class="notif-btn" aria-hidden="true"><i class="fa-solid fa-bell"></i></span>
            </a>
            <div class="profile-section">
                <div class="profile-display">
                    <div class="profile-avatar-circle"><?php if ($profilePhotoUrl !== ''): ?><img src="<?= h($profilePhotoUrl) ?>" alt="Foto profil"><?php else: ?><?= h(mb_strtoupper(mb_substr($name, 0, 1))) ?><?php endif; ?></div>
                    <div class="profile-info"><span class="profile-name"><?= h($name) ?></span><span class="profile-role"><?= h($displayRole) ?></span></div>
                </div>
            </div>
        </div>
    </header>
    <div class="admin-body">
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <aside class="sidebar-admin" id="sidebarAdmin">
            <div class="sidebar-admin-mobile-header">
                <span class="brand-title">MENU LEARN'S EDC</span>
                <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup menu"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="sidebar-role-card"><span class="role-badge-label">ROLE AKTIF</span><span class="role-badge-title"><?= h($displayRole) ?></span></div>
            <?php if (count($switchableRoles) > 1): ?>
                <div class="role-switcher">
                    <span class="role-switcher-label">Ganti akun/peran</span>
                    <form method="post" class="role-switcher-form">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="switch_role">
                        <select id="activeRoleSelect" name="active_role" aria-label="Pilih peran" onchange="this.form.requestSubmit()">
                            <?php foreach ($switchableRoles as $switchableRole): ?>
                                <option value="<?= h($switchableRole) ?>" <?= $switchableRole === $role ? 'selected' : '' ?>><?= h($roleLabels[$switchableRole] ?? $switchableRole) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            <?php endif; ?>
            <div class="sidebar-section-title">MENU UTAMA</div>
            <ul class="sidebar-menu-list">
            <?php foreach ($availableMenus as $key => $label): ?>
                <?php if ($key === 'pengaturan') continue; ?>
                <?php $menuIcon = $menuIcons[$key] ?? 'fa-circle-dot'; $iconClass = $key === 'siswa' ? 'icon-siswa' : ($key === 'pengumuman' ? 'icon-pengumuman' : ($key === 'jadwal' ? 'icon-jadwal' : 'icon-guru')); ?>
                <li class="sidebar-menu-item"><a class="sidebar-link <?= $module === $key ? 'active' : '' ?>" href="app.php?module=<?= h($key) ?>"><span class="sidebar-icon <?= h($iconClass) ?>"><i class="fa-solid <?= h($menuIcon) ?>"></i></span><span class="sidebar-text"><?= h($label) ?></span></a></li>
            <?php endforeach; ?>
            </ul>
            <div class="sidebar-bottom-group">
                <a href="app.php?module=pengaturan" class="sidebar-link btn-setting <?= $module === 'pengaturan' ? 'active' : '' ?>"><span class="sidebar-icon"><i class="fa-solid fa-gear"></i></span><span class="sidebar-text">Pengaturan</span></a>
                <a href="logout.php" class="sidebar-link btn-logout" id="logoutLink"><span class="sidebar-icon"><i class="fa-solid fa-arrow-right-from-bracket"></i></span><span class="sidebar-text">Keluar (Logout)</span></a>
            </div>
        </aside>
        <main class="admin-content module-<?= h($module) ?>">
        <header class="page-header-banner app-page-header">
            <div class="banner-icon-box"><i class="fa-solid <?= h($moduleIcon) ?>"></i></div>
            <div class="banner-title-group"><h1 class="banner-title"><?= h($title) ?></h1><p class="banner-subtitle"><?= h($displayRole) ?> · Sistem Informasi Sekolah</p></div>
        </header>
        <?php if ($notice !== ''): ?><div class="action-flash" data-type="<?= h($noticeType) ?>" data-action="<?= h($noticeAction ?: $action) ?>" data-message="<?= h($notice) ?>" hidden></div><?php endif; ?>
        <?php
        $teacherId = (int)$_SESSION['account_id'];
        $studentId = (int)$_SESSION['account_id'];
        $classId = 0;
        $studentPortalData = [];
        if (has_role('Siswa')) {
            $studentRow = db_all('SELECT s.siswa_id,s.nama_siswa,s.kelas_id,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat) AS nama_kelas,ta.tahun_ajaran,ta.semester FROM siswa s LEFT JOIN kelas k ON k.kelas_id=s.kelas_id LEFT JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id LEFT JOIN tahun_ajaran ta ON ta.tahun_ajaran_id=s.tahun_ajaran_id WHERE s.siswa_id=?', 'i', [$studentId]);
            $classId = (int)($studentRow[0]['kelas_id'] ?? 0);
            $studentPortalData = [
                'lessons' => $classId ? db_all('SELECT hari,TIME_FORMAT(jam_mulai,"%H:%i") AS mulai,TIME_FORMAT(jam_selesai,"%H:%i") AS selesai,nama_mapel,nama_guru FROM jadwal_pelajaran j JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id JOIN guru g ON g.guru_id=j.guru_id WHERE kelas_id=? AND tahun_ajaran_id=? ORDER BY FIELD(hari,"Senin","Selasa","Rabu","Kamis","Jumat"),jam_mulai', 'ii', [$classId, $activeAcademicYear['tahun_ajaran_id']]) : [],
                'grades' => db_all('SELECT m.nama_mapel,n.nilai_tugas,n.nilai_uts,n.nilai_uas FROM nilai_siswa n JOIN mata_pelajaran m ON m.mapel_id=n.mapel_id WHERE n.siswa_id=? ORDER BY m.nama_mapel', 'i', [$studentId]),
                'attendance' => db_all('SELECT status,COUNT(*) AS jumlah FROM presensi_siswa WHERE siswa_id=? GROUP BY status', 'i', [$studentId]),
                'attendance_rows' => db_all('SELECT p.tanggal,p.status,COALESCE(m.nama_mapel,"Piket harian") AS nama_mapel FROM presensi_siswa p LEFT JOIN jadwal_pelajaran j ON j.jadwal_id=p.jadwal_id LEFT JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE p.siswa_id=? ORDER BY p.tanggal DESC', 'i', [$studentId]),
                'violations' => db_all('SELECT tanggal,nama_pelanggaran,poin FROM pelanggaran_siswa WHERE siswa_id=? ORDER BY tanggal DESC', 'i', [$studentId]),
                'achievements' => db_all('SELECT nama_prestasi,tingkat,tanggal FROM prestasi_murid WHERE siswa_id=? ORDER BY tanggal DESC', 'i', [$studentId]),
                'duty' => db_all('SELECT hari FROM jadwal_piket_murid WHERE siswa_id=? ORDER BY FIELD(hari,"Senin","Selasa","Rabu","Kamis","Jumat")', 'i', [$studentId]),
                'class_duty' => $classId ? db_all('SELECT p.hari,s.nama_siswa FROM jadwal_piket_murid p JOIN siswa s ON s.siswa_id=p.siswa_id WHERE s.kelas_id=? ORDER BY FIELD(p.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),s.nama_siswa', 'i', [$classId]) : [],
                'announcements' => db_all('SELECT judul,isi_pengumuman,DATE_FORMAT(tanggal_post,"%d %M %Y") AS tanggal FROM pengumuman WHERE ' . $announcementAudienceFilter . ' ORDER BY tanggal_post DESC'),
            ];
        }
        ?>
        <?php if ($module === 'pengaturan'): ?>
            <section class="panel">
                <div class="panel-heading"><div><span class="eyebrow">AKUN SAYA</span><h2>Pengaturan Profil</h2></div></div>
                <form method="post" class="form-grid one-column profile-settings-form" enctype="multipart/form-data">
                    <div class="profile-settings-photo">
                        <div class="profile-settings-avatar" id="profilePhotoPreview"><?php if ($profilePhotoUrl !== ''): ?><img src="<?= h($profilePhotoUrl) ?>" alt="Foto profil saat ini"><?php else: ?><?= h(mb_strtoupper(mb_substr($name, 0, 1))) ?><?php endif; ?></div>
                        <div><strong>Foto profil</strong><small>JPG, PNG, atau WebP · Maksimal 5 MB</small></div>
                    </div>
                    <label class="field"><span>Ganti foto profil</span><input id="profilePhotoInput" name="foto_profil" type="file" accept="image/jpeg,image/png,image/webp"></label>
                    <label class="field"><span>Nama tampilan</span><input name="nama_pengguna" value="<?= h($name) ?>" maxlength="100" required></label>
                    <label class="field"><span>Username</span><input name="username_pengguna" value="<?= h($username) ?>" maxlength="50" autocomplete="username" required></label>
                    <label class="field"><span>Password baru (opsional)</span><input name="password_baru" type="password" minlength="10" autocomplete="new-password" placeholder="Kosongkan jika tidak ingin mengganti password"></label>
                    <p class="form-note">Username harus unik. Password baru minimal 10 karakter. Foto lama akan dihapus setelah foto baru berhasil disimpan.</p>
                    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="action" value="save_profile">
                    <button class="button primary" type="submit">Simpan perubahan profil</button>
                </form>
            </section>
        <?php elseif ($module === 'home'): ?>
            <?php
            $announcements = has_role('Siswa')
                ? array_slice($studentPortalData['announcements'], 0, 5)
                : db_all('SELECT judul,isi_pengumuman,DATE_FORMAT(tanggal_post,"%d %M %Y") AS tanggal FROM pengumuman WHERE ' . $announcementAudienceFilter . ' ORDER BY tanggal_post DESC LIMIT 5');
            ?>
            <?php if (has_role('Siswa')): ?>
                <?php
                $attendance = $studentPortalData['attendance'];
                $achievements = $studentPortalData['achievements'];
                $violationPoints = array_sum(array_map(static function ($row) { return (int)$row['poin']; }, $studentPortalData['violations']));
                ?>
                <section class="welcome"><div><span class="eyebrow">DASHBOARD SISWA</span><h2>Halo, <?= h($name) ?> 👋</h2><p><?= h($studentRow[0]['nama_kelas'] ?? 'Kelas belum ditentukan') ?> · <?= h(!empty($studentRow[0]['tahun_ajaran']) ? $studentRow[0]['tahun_ajaran'] . ' · ' . $studentRow[0]['semester'] : 'Tahun ajaran belum ditentukan') ?> · Pilih menu untuk membuka tiap bagian secara terpisah.</p></div><div class="welcome-icon">✦</div></section>
                <section class="stat-grid">
                    <?php $attendanceTotal = 0; $attendancePresent = 0; foreach ($attendance as $attendanceItem) { $attendanceTotal += (int)$attendanceItem['jumlah']; if ($attendanceItem['status'] === 'Hadir') $attendancePresent = (int)$attendanceItem['jumlah']; } ?>
                    <article class="stat-card"><span>Presensi tercatat</span><strong><?= $attendanceTotal ?></strong><small>Hadir <?= $attendancePresent ?> kali</small></article>
                    <article class="stat-card"><span>Poin pelanggaran BK</span><strong><?= $violationPoints ?></strong><small>Total poin tercatat</small></article>
                    <article class="stat-card"><span>Prestasi</span><strong><?= count($achievements) ?></strong><small>Prestasi yang dicatat</small></article>
                </section>
            <?php else: ?>
                <?php
                $metrics = [
                    ['Siswa terdaftar', 'SELECT COUNT(*) AS n FROM siswa'],
                    ['Guru terdaftar', 'SELECT COUNT(*) AS n FROM guru'],
                    ['Kelas aktif', 'SELECT COUNT(*) AS n FROM kelas'],
                    ['Pengumuman', 'SELECT COUNT(*) AS n FROM pengumuman'],
                ];
                if (has_role('Guru Mapel')) {
                    $metrics[0] = ['Jadwal mengajar', 'SELECT COUNT(*) AS n FROM jadwal_pelajaran WHERE guru_id=' . $teacherId];
                    $metrics[1] = ['Presensi hari ini', 'SELECT COUNT(*) AS n FROM presensi_siswa p WHERE p.tanggal=CURDATE() AND EXISTS (SELECT 1 FROM jadwal_pelajaran j WHERE j.guru_id=' . $teacherId . ' AND j.kelas_id=p.kelas_id AND j.tahun_ajaran_id=' . (int)$activeAcademicYear['tahun_ajaran_id'] . ')'];
                } elseif (has_role('Guru Piket')) {
                    $metrics[0] = ['Catatan pelanggaran', 'SELECT COUNT(*) AS n FROM pelanggaran_siswa WHERE guru_piket_id=' . $teacherId];
                    $metrics[1] = ['Poin tercatat', 'SELECT COALESCE(SUM(poin),0) AS n FROM pelanggaran_siswa WHERE guru_piket_id=' . $teacherId];
                } elseif (has_role('Wali Kelas')) {
                    $metrics[0] = ['Siswa di kelas', 'SELECT COUNT(*) AS n FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=' . $teacherId];
                    $metrics[1] = ['Prestasi tercatat', 'SELECT COUNT(*) AS n FROM prestasi_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=' . $teacherId];
                }
                ?>
                <section class="welcome"><div><span class="eyebrow">PORTAL SEKOLAH</span><h2>Selamat datang, <?= h($name) ?></h2><p>Kelola aktivitas belajar dan data sekolah dari satu tempat.</p></div><div class="welcome-icon">✦</div></section>
                <section class="stat-grid"><?php foreach ($metrics as [$label, $sql]): $metric = db_all($sql); ?><article class="stat-card"><span><?= h($label) ?></span><strong><?= h($metric[0]['n'] ?? 0) ?></strong><small>Data dalam sistem</small></article><?php endforeach; ?></section>
                <section class="panel"><div class="panel-heading"><div><span class="eyebrow">TERBARU</span><h2>Pengumuman Sekolah</h2></div></div><?php foreach ($announcements as $item): ?><div class="announcement"><small><?= h($item['tanggal']) ?></small><b><?= h($item['judul']) ?></b><p><?= h($item['isi_pengumuman']) ?></p></div><?php endforeach; ?><?php if (!$announcements): ?><div class="empty-state">Belum ada pengumuman sekolah.</div><?php endif; ?></section>
            <?php endif; ?>
        <?php elseif (has_role('Siswa') && in_array($module, ['jadwal_saya','nilai_saya','presensi_saya','pengumuman_saya','piket_saya','prestasi_saya','pelanggaran_saya'], true)): ?>
            <?php if ($module === 'jadwal_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Jadwal Pelajaran Saya</h2></div><?php render_table(['Hari','Mulai','Selesai','Mata pelajaran','Guru'], array_map(static function ($r) { return [$r['hari'],$r['mulai'],$r['selesai'],$r['nama_mapel'],$r['nama_guru']]; }, $studentPortalData['lessons'])); ?></section>
            <?php elseif ($module === 'nilai_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Rekap Nilai</h2></div><?php render_table(['Mata pelajaran','Tugas','UTS','UAS'], array_map(static function ($r) { return [$r['nama_mapel'],$r['nilai_tugas'],$r['nilai_uts'],$r['nilai_uas']]; }, $studentPortalData['grades'])); ?></section>
            <?php elseif ($module === 'presensi_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Riwayat Presensi</h2></div><?php render_table(['Tanggal','Keterangan','Status'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_mapel'],$r['status']]; }, $studentPortalData['attendance_rows'])); ?></section>
            <?php elseif ($module === 'pengumuman_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Pengumuman Sekolah</h2></div><?php foreach ($studentPortalData['announcements'] as $item): ?><article class="announcement"><small><?= h($item['tanggal']) ?></small><b><?= h($item['judul']) ?></b><p><?= h($item['isi_pengumuman']) ?></p></article><?php endforeach; ?><?php if (!$studentPortalData['announcements']): ?><div class="empty-state">Belum ada pengumuman sekolah.</div><?php endif; ?></section>
            <?php elseif ($module === 'piket_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Jadwal Piket Saya</h2></div><?php render_table(['Hari'], array_map(static function ($r) { return [$r['hari']]; }, $studentPortalData['duty'])); ?></section>
                <section class="panel"><div class="panel-heading"><h2>Jadwal Piket Kelas</h2></div><?php render_table(['Hari','Siswa'], array_map(static function ($r) { return [$r['hari'],$r['nama_siswa']]; }, $studentPortalData['class_duty'])); ?></section>
            <?php elseif ($module === 'prestasi_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Prestasi Saya</h2></div><?php render_table(['Prestasi','Tingkat','Tanggal'], array_map(static function ($r) { return [$r['nama_prestasi'],$r['tingkat'],$r['tanggal']]; }, $studentPortalData['achievements'])); ?></section>
            <?php elseif ($module === 'pelanggaran_saya'): ?>
                <section class="panel"><div class="panel-heading"><h2>Catatan BK</h2></div><?php render_table(['Tanggal','Catatan','Poin'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_pelanggaran'],$r['poin']]; }, $studentPortalData['violations'])); ?></section>
            <?php endif; ?>
        <?php elseif ($module === 'jenis_pelanggaran'): ?>
            <?php
            $editViolationTypeId = (int)($_GET['edit_jenis_pelanggaran'] ?? 0);
            $editViolationTypeRows = $editViolationTypeId ? db_all('SELECT jenis_pelanggaran_id,nama_pelanggaran,poin FROM jenis_pelanggaran WHERE jenis_pelanggaran_id=?', 'i', [$editViolationTypeId]) : [];
            $editViolationType = $editViolationTypeRows[0] ?? null;
            $violationTypeActions = [];
            foreach ($violationTypes as $violationType) {
                $violationTypeActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka jenis pelanggaran ini untuk diedit?" href="app.php?module=jenis_pelanggaran&amp;edit_jenis_pelanggaran=' . (int)$violationType['jenis_pelanggaran_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus jenis pelanggaran ini? Catatan yang sudah dibuat tetap tersimpan."><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_violation_type"><input type="hidden" name="jenis_pelanggaran_id" value="' . (int)$violationType['jenis_pelanggaran_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus jenis pelanggaran"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2><?= $editViolationType ? 'Edit Jenis Pelanggaran' : 'Tambah Jenis Pelanggaran' ?></h2></div></div><form method="post" class="form-grid"><?php if ($editViolationType): ?><input type="hidden" name="jenis_pelanggaran_id" value="<?= (int)$editViolationType['jenis_pelanggaran_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_violation_type"><label class="field"><span>Nama pelanggaran</span><input name="nama_pelanggaran" maxlength="150" value="<?= h($editViolationType['nama_pelanggaran'] ?? '') ?>" required></label><label class="field"><span>Poin BK</span><input name="poin" type="number" min="0" max="2147483647" step="1" value="<?= h($editViolationType['poin'] ?? '') ?>" required></label><button class="button primary" type="submit"><?= $editViolationType ? 'Simpan perubahan' : 'Tambah jenis pelanggaran' ?></button><?php if ($editViolationType): ?><a class="button outline cancel-button" href="app.php?module=jenis_pelanggaran">Batal edit</a><?php endif; ?></form><p class="form-note">Poin akan diisi otomatis sesuai jenis pelanggaran yang dipilih wali kelas atau guru piket.</p></section>
            <section class="panel"><div class="panel-heading"><h2>Daftar Jenis Pelanggaran</h2></div><?php render_table(['Nama pelanggaran','Poin BK'], array_map(static function ($r) { return [$r['nama_pelanggaran'],$r['poin']]; }, $violationTypes), $violationTypeActions); ?></section>
        <?php elseif ($module === 'guru'): ?>
            <?php
            $rows = db_all('SELECT g.guru_id,g.nip,g.nama_guru,g.username,g.peran,g.email,g.no_hp,EXISTS(SELECT 1 FROM jadwal_piket_guru p WHERE p.guru_id=g.guru_id) AS is_guru_piket,EXISTS(SELECT 1 FROM kelas k WHERE k.wali_kelas_id=g.guru_id) AS is_wali_kelas FROM guru g ORDER BY g.nama_guru');
            $editTeacherId = (int)($_GET['edit_guru'] ?? 0);
            $editTeacherRows = $editTeacherId ? db_all('SELECT guru_id,nip,nama_guru,username,peran,email,no_hp FROM guru WHERE guru_id=?', 'i', [$editTeacherId]) : [];
            $editTeacher = $editTeacherRows[0] ?? null;
            $teacherActions = [];
            foreach ($rows as $teacherRow) {
                $teacherActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka data untuk mengedit guru ini?" href="app.php?module=guru&amp;edit_guru=' . (int)$teacherRow['guru_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus guru ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_teacher"><input type="hidden" name="guru_id" value="' . (int)$teacherRow['guru_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus guru"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            $teacherRoleCounts = ['Guru Mapel' => 0, 'Guru Piket' => 0, 'Wali Kelas' => 0];
            foreach ($rows as $teacherRow) {
                $teacherRoles = explode(',', (string)$teacherRow['peran']);
                if (in_array('Guru Mapel', $teacherRoles, true)) $teacherRoleCounts['Guru Mapel']++;
                if ((int)$teacherRow['is_guru_piket'] === 1) $teacherRoleCounts['Guru Piket']++;
                if ((int)$teacherRow['is_wali_kelas'] === 1) $teacherRoleCounts['Wali Kelas']++;
            }
            ?>
            <section class="stat-grid module-stats">
                <article class="stat-card"><span>Total akun pengajar</span><strong><?= count($rows) ?></strong><small>Guru dan petugas terdaftar</small></article>
                <?php foreach ($teacherRoleCounts as $teacherRoleLabel => $teacherRoleCount): ?>
                    <article class="stat-card"><span><?= h($teacherRoleLabel) ?></span><strong><?= $teacherRoleCount ?></strong><small>Akun dengan peran ini</small></article>
                <?php endforeach; ?>
            </section>
            <section class="panel module-entry-panel"><div class="panel-heading"><div><span class="eyebrow">KELOLA AKUN</span><h2><?= $editTeacher ? 'Edit Data Guru' : 'Tambah Guru' ?></h2></div></div>
                <form method="post" class="form-grid">
                    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="action" value="save_teacher">
                    <?php if ($editTeacher): ?><input type="hidden" name="guru_id" value="<?= (int)$editTeacher['guru_id'] ?>"><?php endif; ?>
                    <label class="field"><span>NIP</span><input name="nip" value="<?= h($editTeacher['nip'] ?? '') ?>" required></label>
                    <label class="field"><span>Nama lengkap</span><input name="nama_guru" value="<?= h($editTeacher['nama_guru'] ?? '') ?>" required></label>
                    <label class="field"><span>Username</span><input name="username" value="<?= h($editTeacher['username'] ?? '') ?>" required></label>
                    <label class="field"><span><?= $editTeacher ? 'Password baru (opsional)' : 'Password awal' ?></span><input name="password" type="password" minlength="10" <?= $editTeacher ? '' : 'required' ?>></label>
                    <label class="field"><span>Email (opsional)</span><input name="email" type="email" value="<?= h($editTeacher['email'] ?? '') ?>"></label>
                    <label class="field"><span>Nomor HP (opsional)</span><input name="no_hp" value="<?= h($editTeacher['no_hp'] ?? '') ?>"></label>
                    <fieldset class="role-options"><legend>Peran guru <small>Guru Piket mengikuti Jadwal Piket; Wali Kelas mengikuti penugasan di menu Kelas</small></legend><div class="role-options-list">
                        <label class="role-option"><input type="checkbox" name="peran[]" value="Guru Mapel" <?= (!$editTeacher || in_array('Guru Mapel', explode(',', (string)$editTeacher['peran']), true)) ? 'checked' : '' ?>><span>Guru Mapel</span></label>
                    </div></fieldset>
                    <button class="button primary" type="submit"><?= $editTeacher ? 'Simpan perubahan' : 'Simpan akun' ?></button>
                    <?php if ($editTeacher): ?><a class="button outline cancel-button" href="app.php?module=guru"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?>
                </form>
            </section>
            <section class="panel module-list-panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2>Daftar Guru</h2></div><span class="count"><?= count($rows) ?> akun</span></div>
                <?php render_table(['NIP','Nama','Username','Peran','Email','No. HP'], array_map(static function ($r) {
                    $roles = explode(',', (string)$r['peran']);
                    $labels = [];
                    if (in_array('Guru Mapel', $roles, true)) $labels[] = 'Guru Mapel';
                    if ((int)$r['is_guru_piket'] === 1) $labels[] = 'Guru Piket';
                    if ((int)$r['is_wali_kelas'] === 1) $labels[] = 'Wali Kelas';
                    return [$r['nip'],$r['nama_guru'],$r['username'],implode(', ', $labels),$r['email'] ?: '—',$r['no_hp'] ?: '—'];
                }, $rows), $teacherActions); ?>
            </section>
        <?php elseif ($module === 'siswa'): ?>
            <?php
            $rows = db_all('SELECT s.siswa_id,s.nisn,s.nama_siswa,s.username,s.jenis_kelamin,s.kelas_id,s.tahun_ajaran_id,COALESCE(CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat),"Belum ditempatkan") AS nama_kelas,COALESCE(ta.tahun_ajaran,"Belum ditentukan") AS tahun_ajaran,COALESCE(ta.semester,"—") AS semester,COALESCE(NULLIF(k.jurusan,""),"Tanpa jurusan") AS jurusan FROM siswa s LEFT JOIN kelas k ON k.kelas_id=s.kelas_id LEFT JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id LEFT JOIN tahun_ajaran ta ON ta.tahun_ajaran_id=s.tahun_ajaran_id ORDER BY ta.tahun_ajaran DESC,jurusan,s.nama_siswa');
            $editStudentId = $role === 'Admin Utama' ? (int)($_GET['edit_siswa'] ?? 0) : 0;
            $editStudentRows = $editStudentId ? db_all('SELECT s.siswa_id,s.nisn,s.nama_siswa,s.username,s.jenis_kelamin,s.kelas_id,ta.tahun_ajaran,ta.semester FROM siswa s LEFT JOIN tahun_ajaran ta ON ta.tahun_ajaran_id=s.tahun_ajaran_id WHERE s.siswa_id=?', 'i', [$editStudentId]) : [];
            $editStudent = $editStudentRows[0] ?? null;
            $studentGroups = [];
            foreach ($rows as $studentRow) {
                $studentGroups[$studentRow['tahun_ajaran']][$studentRow['jurusan']][] = $studentRow;
            }
            $maleStudentCount = count(array_filter($rows, static function ($student) { return $student['jenis_kelamin'] === 'L'; }));
            $femaleStudentCount = count(array_filter($rows, static function ($student) { return $student['jenis_kelamin'] === 'P'; }));
            $studentYearChoices = $recentAcademicYears;
            if ($editStudent && (string)$editStudent['tahun_ajaran'] !== '' && !in_array((string)$editStudent['tahun_ajaran'], $studentYearChoices, true)) $studentYearChoices[] = (string)$editStudent['tahun_ajaran'];
            $studentYearOptions = '<option value="">Pilih tahun ajaran</option>';
            foreach ($studentYearChoices as $academicYearOption) {
                $selectedYear = $editStudent ? $academicYearOption === (string)$editStudent['tahun_ajaran'] : $academicYearOption === $activeAcademicYear['tahun_ajaran'];
                $studentYearOptions .= '<option value="' . h($academicYearOption) . '"' . ($selectedYear ? ' selected' : '') . '>' . h($academicYearOption) . '</option>';
            }
            ?>
            <section class="stat-grid module-stats">
                <article class="stat-card"><span>Total siswa</span><strong><?= count($rows) ?></strong><small>Seluruh tahun ajaran</small></article>
                <article class="stat-card"><span>Laki-laki</span><strong><?= $maleStudentCount ?></strong><small>Siswa terdaftar</small></article>
                <article class="stat-card"><span>Perempuan</span><strong><?= $femaleStudentCount ?></strong><small>Siswa terdaftar</small></article>
                <article class="stat-card"><span>Rombongan belajar</span><strong><?= count($classes) ?></strong><small>Kelas tersedia</small></article>
            </section>
            <section class="panel module-entry-panel"><div class="panel-heading"><div><span class="eyebrow">PENDAFTARAN</span><h2><?= $editStudent ? 'Edit Data Siswa' : 'Tambah Siswa' ?></h2></div></div><form method="post" class="form-grid"><?php if ($editStudent): ?><input type="hidden" name="siswa_id" value="<?= (int)$editStudent['siswa_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_student"><?php field('NISN','nisn','text','value="'.h($editStudent['nisn'] ?? '').'"'); field('Nama lengkap','nama_siswa','text','value="'.h($editStudent['nama_siswa'] ?? '').'"'); field('Username','username','text','value="'.h($editStudent['username'] ?? '').'"'); field($editStudent ? 'Password baru (opsional)' : 'Password awal','password','password','minlength="10"',$editStudent ? false : true); select_field('Jenis kelamin','jenis_kelamin','<option value="">Pilih</option><option value="L"'.(($editStudent['jenis_kelamin'] ?? '') === 'L' ? ' selected' : '').'>Laki-laki</option><option value="P"'.(($editStudent['jenis_kelamin'] ?? '') === 'P' ? ' selected' : '').'>Perempuan</option>'); select_field('Kelas','kelas_id',options($classes,'kelas_id','label',$classes ? 'Pilih kelas' : 'Belum ada rombongan belajar',$editStudent['kelas_id'] ?? null)); select_field('Tahun ajaran','tahun_ajaran',$studentYearOptions); select_field('Semester','semester','<option value="">Pilih semester</option><option value="Ganjil"'.(($editStudent['semester'] ?? $activeAcademicYear['semester']) === 'Ganjil' ? ' selected' : '').'>Ganjil</option><option value="Genap"'.(($editStudent['semester'] ?? $activeAcademicYear['semester']) === 'Genap' ? ' selected' : '').'>Genap</option>'); ?><button class="button primary" type="submit"><?= $editStudent ? 'Simpan perubahan' : 'Simpan siswa' ?></button><?php if ($editStudent): ?><a class="button outline cancel-button" href="app.php?module=siswa"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?></form><p class="form-note">Pilihan tahun ajaran menampilkan tiga tahun terakhir. Semester baru mengikuti semester aktif (<?= h($activeAcademicYear['semester']) ?>).</p><?php if (!$classes): ?><p class="form-note">Pilihan Kelas berisi rombongan belajar, bukan tingkat saja. Buat rombongan belajar di <a href="app.php?module=kelas">menu Kelas</a> dengan memilih tingkat yang sudah ditambahkan.</p><?php endif; ?></section>
            <section class="panel module-list-panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2>Daftar Siswa</h2></div><span class="count"><?= count($rows) ?> siswa</span></div>
                <?php foreach ($studentGroups as $academicYearLabel => $majorGroups): ?>
                    <div class="student-year-group" data-search-group>
                        <h3 class="student-year-heading">Tahun Ajaran <?= h($academicYearLabel) ?></h3>
                        <?php foreach ($majorGroups as $majorLabel => $studentRows): ?>
                            <h4 class="student-major-heading">Jurusan: <?= h($majorLabel) ?></h4>
                            <?php
                            $groupActions = array_map(static function ($studentRow) { return '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka data siswa ini untuk diedit?" href="app.php?module=siswa&amp;edit_siswa=' . (int)$studentRow['siswa_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus siswa ini? Data akademik terkait juga akan terhapus."><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_student"><input type="hidden" name="siswa_id" value="' . (int)$studentRow['siswa_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus siswa"><i class="fa-solid fa-trash"></i></button></form></div>'; }, $studentRows);
                            render_table(['NISN','Nama','Username','JK','Kelas','Semester'], array_map(static function ($r) { return [$r['nisn'],$r['nama_siswa'],$r['username'],$r['jenis_kelamin'],$r['nama_kelas'],$r['semester']]; }, $studentRows), $groupActions);
                            ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$rows): ?><div class="empty-state">Belum ada data untuk ditampilkan.</div><?php endif; ?>
            </section>
        <?php elseif ($module === 'kelas'): ?>
            <?php
            if (has_role('Wali Kelas')) {
                $classRows = db_all('SELECT k.kelas_id,k.nama_kelas,t.nama_tingkat AS tingkat,k.jurusan FROM kelas k JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id WHERE k.wali_kelas_id=?', 'i', [$teacherId]);
                $classId = (int)($classRows[0]['kelas_id'] ?? 0);
                $rows = $classId ? db_all('SELECT k.nama_kelas,s.nisn,s.nama_siswa,s.jenis_kelamin FROM siswa s JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=? ORDER BY k.nama_kelas,s.nama_siswa', 'i', [$teacherId]) : [];
            } else {
                $classRows = db_all('SELECT k.kelas_id,k.nama_kelas,t.nama_tingkat AS tingkat,k.jurusan,k.wali_kelas_id,COALESCE(g.nama_guru,"Belum ditentukan") AS wali FROM kelas k JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id LEFT JOIN guru g ON g.guru_id=k.wali_kelas_id ORDER BY t.urutan,k.nama_kelas');
            }
            $editClassId = (int)($_GET['edit_kelas'] ?? 0);
            $editClassRows = $role === 'Admin Utama' && $editClassId ? db_all('SELECT kelas_id,nama_kelas,tingkat_kelas_id,jurusan,wali_kelas_id FROM kelas WHERE kelas_id=?', 'i', [$editClassId]) : [];
            $editClass = $editClassRows[0] ?? null;
            ?>
            <?php if ($role === 'Admin Utama'): ?>
                <section class="panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2><?= $editClass ? 'Edit Data Kelas' : 'Tambah Kelas' ?></h2></div></div>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="save_class">
                        <?php if ($editClass): ?><input type="hidden" name="kelas_id" value="<?= (int)$editClass['kelas_id'] ?>"><?php endif; ?>
                        <label class="field"><span>Nama kelas / rombongan</span><input name="nama_kelas" value="<?= h($editClass['nama_kelas'] ?? '') ?>" required></label>
                        <?php select_field('Tingkat kelas','tingkat_kelas_id',options($gradeLevels,'tingkat_kelas_id','nama_tingkat','Pilih tingkat',$editClass['tingkat_kelas_id'] ?? null)); ?>
                        <?php select_field('Jurusan (opsional)','jurusan',options($majors,'nama_jurusan','nama_jurusan','Tanpa jurusan',$editClass['jurusan'] ?? null),'',false); ?>
                        <?php select_field('Wali kelas (opsional)','wali_kelas_id',options($classGuardians,'guru_id','nama_guru','Belum ditentukan',$editClass['wali_kelas_id'] ?? null),'',false); ?>
                        <button class="button primary" type="submit"><?= $editClass ? 'Simpan perubahan' : 'Simpan kelas' ?></button>
                        <?php if ($editClass): ?><a class="button outline cancel-button" href="app.php?module=kelas"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?>
                    </form>
                    <?php if (!$gradeLevels): ?><p class="form-note">Belum ada tingkat kelas. Tambahkan terlebih dahulu di <a href="app.php?module=tingkat">menu Tingkat Kelas</a>.</p><?php else: ?><p class="form-note">Pilih tingkat kelas untuk membuat rombongan belajar. Rombongan yang disimpan akan tersedia saat mendaftarkan siswa dan membuat jadwal.</p><?php endif; ?>
                </section>
            <?php endif; ?>
            <section class="panel"><div class="panel-heading"><div><span class="eyebrow">DATA AKADEMIK</span><h2><?= has_role('Wali Kelas') ? (count($classRows) === 1 ? h($classRows[0]['nama_kelas']) : (count($classRows) > 1 ? 'Siswa di kelas yang saya walikan' : 'Kelas belum ditetapkan')) : 'Daftar Kelas' ?></h2></div></div>
                <?php
                if (has_role('Wali Kelas')) {
                    render_table(['Kelas','NISN','Nama siswa','Jenis kelamin'], array_map(static function ($r) { return [$r['nama_kelas'],$r['nisn'],$r['nama_siswa'],$r['jenis_kelamin']]; }, $rows));
                } else {
                    $classActions = [];
                    if ($role === 'Admin Utama') {
                        foreach ($classRows as $classRow) {
                            $classActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka data untuk mengedit kelas ini?" href="app.php?module=kelas&amp;edit_kelas=' . (int)$classRow['kelas_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus kelas ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_class"><input type="hidden" name="kelas_id" value="' . (int)$classRow['kelas_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus kelas"><i class="fa-solid fa-trash"></i></button></form></div>';
                        }
                    }
                    render_table(['Nama kelas','Tingkat','Jurusan','Wali kelas'], array_map(static function ($r) { return [$r['nama_kelas'],$r['tingkat'],$r['jurusan'] ?: '—',$r['wali']]; }, $classRows), $classActions);
                }
                ?>
            </section>
        <?php elseif ($module === 'mapel'): ?>
            <?php
            $editMapelId = (int)($_GET['edit_mapel'] ?? 0);
            $editMapelRows = $editMapelId ? db_all('SELECT mapel_id,kode_mapel,nama_mapel FROM mata_pelajaran WHERE mapel_id=?', 'i', [$editMapelId]) : [];
            $editMapel = $editMapelRows[0] ?? null;
            $selectedMapelGrades = $editMapel ? array_map('intval', array_column(db_all('SELECT tingkat_kelas_id FROM mapel_tingkat_kelas WHERE mapel_id=?', 'i', [$editMapelId]), 'tingkat_kelas_id')) : [];
            $selectedMapelMajors = $editMapel ? array_map('intval', array_column(db_all('SELECT jurusan_id FROM mapel_jurusan WHERE mapel_id=?', 'i', [$editMapelId]), 'jurusan_id')) : [];
            $rows = db_all('SELECT m.mapel_id,m.kode_mapel,m.nama_mapel,GROUP_CONCAT(DISTINCT CONCAT("Kelas ",t.nama_tingkat) ORDER BY t.urutan SEPARATOR ", ") AS tingkat,GROUP_CONCAT(DISTINCT j.nama_jurusan ORDER BY j.nama_jurusan SEPARATOR ", ") AS jurusan FROM mata_pelajaran m JOIN mapel_tingkat_kelas mt ON mt.mapel_id=m.mapel_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=mt.tingkat_kelas_id JOIN mapel_jurusan mj ON mj.mapel_id=m.mapel_id JOIN jurusan j ON j.jurusan_id=mj.jurusan_id GROUP BY m.mapel_id,m.kode_mapel,m.nama_mapel ORDER BY m.nama_mapel');
            $mapelActions = [];
            foreach ($rows as $mapelRow) {
                $mapelActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka data untuk mengedit mata pelajaran ini?" href="app.php?module=mapel&amp;edit_mapel=' . (int)$mapelRow['mapel_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus mata pelajaran ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_mapel"><input type="hidden" name="mapel_id" value="' . (int)$mapelRow['mapel_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus mata pelajaran"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><div><span class="eyebrow">KURIKULUM</span><h2><?= $editMapel ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran' ?></h2></div></div><form method="post" class="form-grid">
                <?php if ($editMapel): ?><input type="hidden" name="mapel_id" value="<?= (int)$editMapel['mapel_id'] ?>"><?php endif; ?>
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_mapel">
                <label class="field"><span>Kode mapel</span><input value="<?= h($editMapel['kode_mapel'] ?? 'Dibuat otomatis saat disimpan') ?>" readonly></label>
                <label class="field"><span>Nama mapel</span><input name="nama_mapel" value="<?= h($editMapel['nama_mapel'] ?? '') ?>" required></label>
                <?php major_checkboxes($majors, $selectedMapelMajors); ?>
                <?php grade_checkboxes($gradeLevels, $selectedMapelGrades); ?>
                <p class="form-note">Pilih jurusan yang memakai mata pelajaran ini. Pilihan ini akan menyaring mapel saat membuat Jadwal KBM. Mapel lama awalnya tersedia untuk semua jurusan; sesuaikan pilihan jurusannya lewat tombol Edit.</p>
                <button class="button primary" type="submit"><?= $editMapel ? 'Simpan perubahan' : 'Simpan mapel' ?></button>
                <?php if ($editMapel): ?><a class="button outline cancel-button" href="app.php?module=mapel"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?>
            </form></section>
            <section class="panel"><div class="panel-heading"><h2>Daftar Mata Pelajaran</h2></div><?php render_table(['Kode','Nama mata pelajaran','Jurusan','Tingkat kelas'], array_map(static function ($r) { return [$r['kode_mapel'],$r['nama_mapel'],$r['jurusan'],$r['tingkat']]; }, $rows), $mapelActions); ?></section>
        <?php elseif ($module === 'tingkat'): ?>
            <?php
            $editGradeLevelId = (int)($_GET['edit_tingkat'] ?? 0);
            $editGradeLevelRows = $editGradeLevelId ? db_all('SELECT tingkat_kelas_id,nama_tingkat FROM tingkat_kelas WHERE tingkat_kelas_id=?', 'i', [$editGradeLevelId]) : [];
            $editGradeLevel = $editGradeLevelRows[0] ?? null;
            $editMajorId = (int)($_GET['edit_jurusan'] ?? 0);
            $editMajorRows = $editMajorId ? db_all('SELECT jurusan_id,nama_jurusan FROM jurusan WHERE jurusan_id=?', 'i', [$editMajorId]) : [];
            $editMajor = $editMajorRows[0] ?? null;
            $gradeActions = [];
            foreach ($gradeLevels as $gradeLevel) {
                $gradeActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Ubah nama tingkat kelas ' . h($gradeLevel['nama_tingkat']) . '?" href="app.php?module=tingkat&amp;edit_tingkat=' . (int)$gradeLevel['tingkat_kelas_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus tingkat kelas ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_grade_level"><input type="hidden" name="tingkat_kelas_id" value="' . (int)$gradeLevel['tingkat_kelas_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus tingkat kelas"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            $majorActions = [];
            foreach ($majors as $major) {
                $majorActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka jurusan ini untuk diedit?" href="app.php?module=tingkat&amp;edit_jurusan=' . (int)$major['jurusan_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus jurusan ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_major"><input type="hidden" name="jurusan_id" value="' . (int)$major['jurusan_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus jurusan"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2><?= $editGradeLevel ? 'Edit Tingkat Kelas' : 'Tambah Tingkat Kelas' ?></h2></div></div><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_grade_level"><?php if ($editGradeLevel): ?><input type="hidden" name="tingkat_kelas_id" value="<?= (int)$editGradeLevel['tingkat_kelas_id'] ?>"><?php endif; ?><label class="field"><span>Nama tingkat kelas</span><input name="nama_tingkat" maxlength="30" value="<?= h($editGradeLevel['nama_tingkat'] ?? '') ?>" placeholder="Contoh: 1, 2, 7, atau TK A" required></label><button class="button primary" type="submit"><?= $editGradeLevel ? 'Simpan perubahan' : 'Simpan tingkat' ?></button><?php if ($editGradeLevel): ?><a class="button outline cancel-button" href="app.php?module=tingkat"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?></form><p class="form-note">Daftar awal kelas 1–12 sudah tersedia dan bisa disesuaikan dengan jenjang sekolah.</p></section>
            <section class="panel"><div class="panel-heading"><h2>Daftar Tingkat Kelas</h2></div><?php render_table(['Tingkat kelas'], array_map(static function ($r) { return ['Kelas ' . $r['nama_tingkat']]; }, $gradeLevels), $gradeActions); ?></section>
            <section class="panel"><div class="panel-heading"><div><span class="eyebrow">MASTER DATA</span><h2><?= $editMajor ? 'Edit Jurusan' : 'Tambah Jurusan' ?></h2></div></div><form method="post" class="form-grid"><?php if ($editMajor): ?><input type="hidden" name="jurusan_id" value="<?= (int)$editMajor['jurusan_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_major"><label class="field"><span>Nama jurusan</span><input name="nama_jurusan" maxlength="50" value="<?= h($editMajor['nama_jurusan'] ?? '') ?>" placeholder="Contoh: RPL, IPA, atau IPS" required></label><button class="button primary" type="submit"><?= $editMajor ? 'Simpan perubahan' : 'Simpan jurusan' ?></button><?php if ($editMajor): ?><a class="button outline cancel-button" href="app.php?module=tingkat">Batal edit</a><?php endif; ?></form><p class="form-note">Jurusan yang ditambahkan akan tersedia sebagai pilihan saat mengelola kelas.</p></section>
            <section class="panel"><div class="panel-heading"><h2>Daftar Jurusan</h2></div><?php render_table(['Nama jurusan'], array_map(static function ($r) { return [$r['nama_jurusan']]; }, $majors), $majorActions); ?></section>
        <?php elseif ($module === 'jadwal'): ?>
            <?php
            $rows = $role === 'Admin Utama' ? $publicLessons : db_all('SELECT j.jadwal_id,k.kelas_id,j.mapel_id,j.guru_id,hari,TIME_FORMAT(jam_mulai,"%H:%i") AS mulai,TIME_FORMAT(jam_selesai,"%H:%i") AS selesai,CONCAT(k.nama_kelas," · Kelas ",t.nama_tingkat) AS nama_kelas,m.nama_mapel,g.nama_guru FROM jadwal_pelajaran j JOIN kelas k ON k.kelas_id=j.kelas_id JOIN tingkat_kelas t ON t.tingkat_kelas_id=k.tingkat_kelas_id JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id JOIN guru g ON g.guru_id=j.guru_id WHERE j.guru_id=? ORDER BY k.nama_kelas,FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),j.jam_mulai', 'i', [$teacherId]);
            $editLessonId = $role === 'Admin Utama' ? (int)($_GET['edit_jadwal'] ?? 0) : 0;
            $editLessonRows = $editLessonId ? db_all('SELECT jadwal_id,kelas_id,mapel_id,guru_id,hari,TIME_FORMAT(jam_mulai,"%H:%i") AS jam_mulai,TIME_FORMAT(jam_selesai,"%H:%i") AS jam_selesai FROM jadwal_pelajaran WHERE jadwal_id=?', 'i', [$editLessonId]) : [];
            $editLesson = $editLessonRows[0] ?? null;
            $lessonsByClass = [];
            foreach ($rows as $lessonRow) {
                $classKey = (int)$lessonRow['kelas_id'];
                if (!isset($lessonsByClass[$classKey])) {
                    $lessonsByClass[$classKey] = [
                        'name' => (string)$lessonRow['nama_kelas'],
                        'lessons' => [],
                    ];
                }
                $lessonsByClass[$classKey]['lessons'][] = $lessonRow;
            }
            $lessonDayCount = count(array_unique(array_column($rows, 'hari')));
            $lessonClassCount = count(array_unique(array_column($rows, 'nama_kelas')));
            $lessonSubjectCount = count(array_unique(array_column($rows, 'nama_mapel')));
            $lessonClassOptions = '<option value=""' . ($editLesson ? '' : ' selected') . '>Pilih kelas</option>';
            $majorIdsByName = [];
            foreach ($majors as $major) {
                $majorIdsByName[(string)$major['nama_jurusan']] = (int)$major['jurusan_id'];
            }
            foreach ($classes as $class) {
                $classMajorId = $majorIdsByName[(string)$class['jurusan']] ?? 0;
                $selectedClass = $editLesson && (int)$editLesson['kelas_id'] === (int)$class['kelas_id'];
                $lessonClassOptions .= '<option value="' . (int)$class['kelas_id'] . '" data-grade-id="' . (int)$class['tingkat_kelas_id'] . '" data-major-id="' . $classMajorId . '"' . ($selectedClass ? ' selected' : '') . '>' . h($class['label']) . '</option>';
            }
            $lessonSubjectOptions = '<option value=""' . ($editLesson ? '' : ' selected') . '>Pilih mata pelajaran</option>';
            foreach ($subjects as $subject) {
                $subjectMajorNames = array_map(static function ($majorId) use ($majors) {
                    foreach ($majors as $major) {
                        if ((int)$major['jurusan_id'] === (int)$majorId) return (string)$major['nama_jurusan'];
                    }
                    return '';
                }, explode(',', (string)$subject['major_ids']));
                $subjectLabel = (string)$subject['nama_mapel'] . ' · ' . implode(', ', array_filter($subjectMajorNames));
                $selectedSubject = $editLesson && (int)$editLesson['mapel_id'] === (int)$subject['mapel_id'];
                $lessonSubjectOptions .= '<option value="' . (int)$subject['mapel_id'] . '" data-grade-ids="' . h($subject['grade_ids']) . '" data-major-ids="' . h($subject['major_ids']) . '"' . ($selectedSubject ? ' selected' : '') . '>' . h($subjectLabel) . '</option>';
            }
            ?>
            <section class="stat-grid module-stats">
                <article class="stat-card"><span>Jadwal tersimpan</span><strong><?= count($rows) ?></strong><small>Jam pelajaran</small></article>
                <article class="stat-card"><span>Hari aktif</span><strong><?= $lessonDayCount ?></strong><small>Dari Senin sampai Jumat</small></article>
                <article class="stat-card"><span>Kelas terjadwal</span><strong><?= $lessonClassCount ?></strong><small>Rombongan belajar</small></article>
                <article class="stat-card"><span>Mata pelajaran</span><strong><?= $lessonSubjectCount ?></strong><small>Dalam jadwal</small></article>
            </section>
            <?php if ($role === 'Admin Utama'): ?><section class="panel module-entry-panel"><div class="panel-heading"><div><span class="eyebrow">JADWAL KBM</span><h2><?= $editLesson ? 'Edit Jadwal Pelajaran' : 'Tambah Jadwal Pelajaran' ?></h2></div></div><form method="post" class="form-grid"><?php if ($editLesson): ?><input type="hidden" name="jadwal_id" value="<?= (int)$editLesson['jadwal_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_lesson"><?php select_field('Kelas','kelas_id',$lessonClassOptions,'id="lesson-class"'); select_field('Mata pelajaran','mapel_id',$lessonSubjectOptions,'id="lesson-subject"'); select_field('Guru','guru_id',options($subjectTeachers,'guru_id','nama_guru','Pilih guru',$editLesson['guru_id'] ?? null)); select_field('Hari','hari','<option value="">Pilih hari</option>'.implode('', array_map(static function ($day) use ($editLesson) { return '<option value="'.h($day).'"'.(($editLesson['hari'] ?? '') === $day ? ' selected' : '').'>'.h($day).'</option>'; }, ['Senin','Selasa','Rabu','Kamis','Jumat']))); field('Jam mulai','jam_mulai','time','value="'.h($editLesson['jam_mulai'] ?? '').'"'); field('Jam selesai','jam_selesai','time','value="'.h($editLesson['jam_selesai'] ?? '').'"'); ?><button class="button primary" type="submit"><?= $editLesson ? 'Simpan perubahan' : 'Simpan jadwal' ?></button><?php if ($editLesson): ?><a class="button outline cancel-button" href="app.php?module=jadwal"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?></form><p class="form-note">Tahun ajaran <?= h($activeAcademicYear['tahun_ajaran']) ?> · <?= h($activeAcademicYear['semester']) ?> ditetapkan otomatis. Setelah kelas dipilih, daftar mapel disaring menurut tingkat dan jurusannya.</p><?php if (!$classes): ?><p class="form-note">Belum ada rombongan belajar untuk dijadwalkan. Buat kelas terlebih dahulu di <a href="app.php?module=kelas">menu Kelas</a>.</p><?php endif; ?></section><?php endif; ?>
            <section class="module-list-panel schedule-panel">
                <div class="panel-heading"><div><span class="eyebrow">AKADEMIK</span><h2><?= has_role('Guru Mapel') && $role !== 'Admin Utama' ? 'Jadwal Mengajar Saya' : 'Jadwal Pelajaran' ?></h2></div><span class="count"><?= h($activeAcademicYear['tahun_ajaran']) ?> · <?= h($activeAcademicYear['semester']) ?></span></div>
                <?php if (!$lessonsByClass): ?>
                    <div class="panel"><div class="empty-state">Belum ada jadwal pelajaran untuk ditampilkan.</div></div>
                <?php else: ?>
                    <?php foreach ($lessonsByClass as $classSchedule): ?>
                        <?php
                        $lessonActions = [];
                        if ($role === 'Admin Utama') {
                            foreach ($classSchedule['lessons'] as $scheduledLesson) {
                                $lessonActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka jadwal ini untuk diedit?" href="app.php?module=jadwal&amp;edit_jadwal=' . (int)$scheduledLesson['jadwal_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus jadwal pelajaran ini? Jika ada presensi terkait, hapus atau pindahkan presensinya terlebih dahulu."><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_lesson"><input type="hidden" name="jadwal_id" value="' . (int)$scheduledLesson['jadwal_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus jadwal"><i class="fa-solid fa-trash"></i></button></form></div>';
                            }
                        }
                        ?>
                        <section class="panel">
                            <div class="panel-heading"><h2><?= h($classSchedule['name']) ?></h2></div>
                            <?php render_table(['Hari','Mulai','Selesai','Mata pelajaran','Guru'], array_map(static function ($r) { return [$r['hari'],$r['mulai'],$r['selesai'],$r['nama_mapel'],$r['nama_guru']]; }, $classSchedule['lessons']), $lessonActions); ?>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php elseif ($module === 'piket'): ?>
            <?php
            $editTeacherDutyId = $role === 'Admin Utama' ? (int)($_GET['edit_teacher_duty'] ?? 0) : 0;
            $editTeacherDutyRows = $editTeacherDutyId ? db_all('SELECT piket_guru_id,guru_id,hari,lokasi_piket FROM jadwal_piket_guru WHERE piket_guru_id=?', 'i', [$editTeacherDutyId]) : [];
            $editTeacherDuty = $editTeacherDutyRows[0] ?? null;
            $editClassDutyId = has_role('Wali Kelas') ? (int)($_GET['edit_class_duty'] ?? 0) : 0;
            $editClassDutyRows = $editClassDutyId ? db_all('SELECT p.piket_murid_id,p.siswa_id,p.hari FROM jadwal_piket_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.piket_murid_id=? AND k.wali_kelas_id=?', 'ii', [$editClassDutyId, $teacherId]) : [];
            $editClassDuty = $editClassDutyRows[0] ?? null;
            if ($role === 'Admin Utama') {
                $teacherDuties = db_all('SELECT p.piket_guru_id,p.guru_id,g.nama_guru,p.hari,p.lokasi_piket FROM jadwal_piket_guru p JOIN guru g ON g.guru_id=p.guru_id ORDER BY FIELD(p.hari,"Senin","Selasa","Rabu","Kamis","Jumat")');
                $homeroomDuties = [];
            } elseif (has_role('Wali Kelas')) {
                $teacherDuties = db_all('SELECT p.piket_guru_id,p.guru_id,g.nama_guru,p.hari,p.lokasi_piket FROM jadwal_piket_guru p JOIN guru g ON g.guru_id=p.guru_id WHERE p.guru_id=? ORDER BY FIELD(p.hari,"Senin","Selasa","Rabu","Kamis","Jumat")', 'i', [$teacherId]);
                $homeroomDuties = db_all('SELECT p.piket_murid_id,p.siswa_id,k.nama_kelas,p.hari,s.nama_siswa FROM jadwal_piket_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=? ORDER BY k.nama_kelas,FIELD(p.hari,"Senin","Selasa","Rabu","Kamis","Jumat"),s.nama_siswa', 'i', [$teacherId]);
            } else {
                $teacherDuties = db_all('SELECT p.piket_guru_id,p.guru_id,g.nama_guru,p.hari,p.lokasi_piket FROM jadwal_piket_guru p JOIN guru g ON g.guru_id=p.guru_id WHERE p.guru_id=? ORDER BY FIELD(p.hari,"Senin","Selasa","Rabu","Kamis","Jumat")', 'i', [$teacherId]);
                $homeroomDuties = [];
            }
            ?>
            <?php if ($role === 'Admin Utama'): ?>
                <section class="panel">
                    <div class="panel-heading"><h2><?= $editTeacherDuty ? 'Edit Jadwal Piket Guru' : 'Tambah Jadwal Piket Guru' ?></h2></div>
                    <form method="post" class="form-grid"><?php if ($editTeacherDuty): ?><input type="hidden" name="piket_guru_id" value="<?= (int)$editTeacherDuty['piket_guru_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_teacher_duty"><?php select_field('Guru','guru_id',options($dutyTeachers,'guru_id','nama_guru','Pilih guru',$editTeacherDuty['guru_id'] ?? null)); select_field('Hari','hari','<option value="">Pilih hari</option>'.implode('', array_map(static function ($day) use ($editTeacherDuty) { return '<option value="'.h($day).'"'.(($editTeacherDuty['hari'] ?? '') === $day ? ' selected' : '').'>'.h($day).'</option>'; }, ['Senin','Selasa','Rabu','Kamis','Jumat']))); field('Lokasi piket','lokasi_piket','text','value="'.h($editTeacherDuty['lokasi_piket'] ?? '').'"',false); ?><button class="button primary" type="submit"><?= $editTeacherDuty ? 'Simpan perubahan' : 'Simpan piket guru' ?></button><?php if ($editTeacherDuty): ?><a class="button outline cancel-button" href="app.php?module=piket"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?></form>
                </section>
            <?php endif; ?>
            <?php if (has_role('Wali Kelas')): ?>
                <section class="panel"><div class="panel-heading"><h2>Jadwal Piket Guru Saya</h2></div><?php render_table(['Guru','Hari','Lokasi'], array_map(static function ($r) { return [$r['nama_guru'],$r['hari'],$r['lokasi_piket'] ?: '—']; }, $teacherDuties)); ?></section>
                <section class="panel"><div class="panel-heading"><h2><?= $editClassDuty ? 'Edit Jadwal Piket Kelas' : 'Atur Jadwal Piket Kelas' ?></h2></div><?php if ($guardianStudents): ?><form method="post" class="form-grid"><?php if ($editClassDuty): ?><input type="hidden" name="piket_murid_id" value="<?= (int)$editClassDuty['piket_murid_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_class_duty"><?php select_field('Siswa','siswa_id',options($guardianStudents,'siswa_id','nama_siswa','Pilih siswa',$editClassDuty['siswa_id'] ?? null)); select_field('Hari piket','hari','<option value="">Pilih hari</option>'.implode('', array_map(static function ($day) use ($editClassDuty) { return '<option value="'.h($day).'"'.(($editClassDuty['hari'] ?? '') === $day ? ' selected' : '').'>'.h($day).'</option>'; }, ['Senin','Selasa','Rabu','Kamis','Jumat']))); ?><button class="button primary" type="submit"><?= $editClassDuty ? 'Simpan perubahan' : 'Simpan piket kelas' ?></button><?php if ($editClassDuty): ?><a class="button outline cancel-button" href="app.php?module=piket"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal edit</a><?php endif; ?></form><?php else: ?><div class="empty-state">Belum ada siswa di kelas yang Anda walikan.</div><?php endif; ?></section>
                <?php
                $classDutyActions = [];
                foreach ($homeroomDuties as $dutyRow) {
                    $classDutyActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka jadwal piket ini untuk diedit?" href="app.php?module=piket&amp;edit_class_duty=' . (int)$dutyRow['piket_murid_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus jadwal piket siswa ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_class_duty"><input type="hidden" name="piket_murid_id" value="' . (int)$dutyRow['piket_murid_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus jadwal piket"><i class="fa-solid fa-trash"></i></button></form></div>';
                }
                ?>
                <section class="panel"><div class="panel-heading"><h2>Jadwal Piket Siswa di Kelas Saya</h2></div><?php render_table(['Kelas','Hari','Siswa'], array_map(static function ($r) { return [$r['nama_kelas'],$r['hari'],$r['nama_siswa']]; }, $homeroomDuties), $classDutyActions); ?></section>
            <?php else: ?>
                <?php
                $teacherDutyActions = [];
                if ($role === 'Admin Utama') {
                    foreach ($teacherDuties as $dutyRow) {
                        $teacherDutyActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka jadwal piket ini untuk diedit?" href="app.php?module=piket&amp;edit_teacher_duty=' . (int)$dutyRow['piket_guru_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus jadwal piket guru ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_teacher_duty"><input type="hidden" name="piket_guru_id" value="' . (int)$dutyRow['piket_guru_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus jadwal piket"><i class="fa-solid fa-trash"></i></button></form></div>';
                    }
                }
                ?>
                <section class="panel"><div class="panel-heading"><h2><?= $role === 'Admin Utama' ? 'Jadwal Piket Guru' : 'Jadwal Piket Saya' ?></h2></div><?php render_table(['Guru','Hari','Lokasi'], array_map(static function ($r) { return [$r['nama_guru'],$r['hari'],$r['lokasi_piket'] ?: '—']; }, $teacherDuties), $teacherDutyActions); ?></section>
            <?php endif; ?>
        <?php elseif ($module === 'pengumuman'): ?>
            <?php
            $editAnnouncementId = (int)($_GET['edit_pengumuman'] ?? 0);
            $editAnnouncementRows = $editAnnouncementId ? db_all('SELECT pengumuman_id,judul,isi_pengumuman,audiens FROM pengumuman WHERE pengumuman_id=?', 'i', [$editAnnouncementId]) : [];
            $editAnnouncement = $editAnnouncementRows[0] ?? null;
            $rows = db_all('SELECT pengumuman_id,judul,isi_pengumuman,audiens,DATE_FORMAT(tanggal_post,"%d-%m-%Y %H:%i") AS tanggal FROM pengumuman ORDER BY tanggal_post DESC');
            ?>
            <div class="announcement-layout">
                <section class="panel announcement-compose-panel">
                    <div class="panel-heading"><div><span class="eyebrow">PENGUMUMAN SEKOLAH</span><h2><?= $editAnnouncement ? 'Edit Pengumuman' : 'Buat Pengumuman Baru' ?></h2></div></div>
                    <form method="post" class="form-grid one-column announcement-form">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="save_announcement">
                        <?php if ($editAnnouncement): ?><input type="hidden" name="pengumuman_id" value="<?= (int)$editAnnouncement['pengumuman_id'] ?>"><?php endif; ?>
                        <label class="field"><span>Judul pengumuman</span><input name="judul" value="<?= h($editAnnouncement['judul'] ?? '') ?>" required></label>
                        <label class="field"><span>Isi pengumuman</span><textarea name="isi_pengumuman" rows="7" placeholder="Tuliskan informasi untuk warga sekolah..." required><?= h($editAnnouncement['isi_pengumuman'] ?? '') ?></textarea></label>
                        <label class="field"><span>Tampilkan untuk</span><select name="audiens" required><option value="Semua" <?= ($editAnnouncement['audiens'] ?? 'Semua') === 'Semua' ? 'selected' : '' ?>>Semua warga sekolah</option><option value="Guru" <?= ($editAnnouncement['audiens'] ?? '') === 'Guru' ? 'selected' : '' ?>>Guru saja</option></select></label>
                        <p class="form-note">Pengumuman hanya untuk guru tidak akan ditampilkan kepada akun siswa.</p>
                        <button class="button primary" type="submit"><?= $editAnnouncement ? 'Simpan perubahan' : 'Publikasikan pengumuman' ?></button>
                        <?php if ($editAnnouncement): ?><a class="button outline cancel-button" href="app.php?module=pengumuman">Batal edit</a><?php endif; ?>
                    </form>
                </section>
                <section class="panel announcement-history-panel">
                    <div class="panel-heading"><div><span class="eyebrow">ARSIP</span><h2>Riwayat Pengumuman</h2></div><span class="count"><?= count($rows) ?> pengumuman</span></div>
                    <div class="announcement-list">
                        <?php foreach ($rows as $announcementRow): ?>
                            <article class="announcement announcement-card">
                                <small><?= h($announcementRow['tanggal']) ?> · <?= $announcementRow['audiens'] === 'Guru' ? 'Guru saja' : 'Semua warga sekolah' ?></small>
                                <b><?= h($announcementRow['judul']) ?></b>
                                <p><?= h($announcementRow['isi_pengumuman']) ?></p>
                                <div class="action-buttons">
                                    <a class="btn-action-edit" data-confirm="Buka pengumuman ini untuk diedit?" href="app.php?module=pengumuman&amp;edit_pengumuman=<?= (int)$announcementRow['pengumuman_id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                    <form method="post" data-confirm="Yakin ingin menghapus pengumuman ini?">
                                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="action" value="delete_announcement">
                                        <input type="hidden" name="pengumuman_id" value="<?= (int)$announcementRow['pengumuman_id'] ?>">
                                        <button class="btn-action-delete" type="submit" aria-label="Hapus pengumuman"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?><div class="empty-state">Belum ada pengumuman.</div><?php endif; ?>
                    </div>
                </section>
            </div>
        <?php elseif ($module === 'presensi'): ?>
            <?php
            $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            $todayDate = $today->format('Y-m-d');
            if (has_role('Wali Kelas')) {
                $rows = db_all(
                    'SELECT p.presensi_id,p.tanggal,s.nama_siswa,COALESCE(m.nama_mapel,"Piket harian") AS nama_mapel,p.status,p.status_persetujuan,p.sumber_input FROM presensi_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=p.kelas_id LEFT JOIN jadwal_pelajaran j ON j.jadwal_id=p.jadwal_id LEFT JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE k.wali_kelas_id=? AND p.status IN ("Izin","Sakit","Alpha") AND (p.status_persetujuan="Menunggu" OR p.tanggal=?) ORDER BY p.status_persetujuan="Menunggu" DESC,p.tanggal DESC,s.nama_siswa LIMIT 100',
                    'is',
                    [$teacherId, $todayDate]
                );
            } elseif (has_role('Guru Piket')) {
                $rows = db_all(
                    'SELECT p.presensi_id,p.tanggal,s.nama_siswa,COALESCE(m.nama_mapel,"Piket harian") AS nama_mapel,p.status,p.status_persetujuan,p.sumber_input FROM presensi_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id LEFT JOIN jadwal_pelajaran j ON j.jadwal_id=p.jadwal_id LEFT JOIN mata_pelajaran m ON m.mapel_id=j.mapel_id WHERE p.diinput_oleh=? AND p.sumber_input="Guru Piket" ORDER BY p.tanggal DESC,s.nama_siswa LIMIT 100',
                    'i',
                    [$teacherId]
                );
            } else {
                $rows = db_all(
                    'SELECT DISTINCT p.presensi_id,p.tanggal,s.nama_siswa,COALESCE(m.nama_mapel,"Piket harian") AS nama_mapel,p.status FROM presensi_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id LEFT JOIN jadwal_pelajaran report_j ON report_j.jadwal_id=p.jadwal_id LEFT JOIN mata_pelajaran m ON m.mapel_id=report_j.mapel_id WHERE p.tanggal=? AND p.status<>"Hadir" AND p.status_persetujuan="Disetujui" AND EXISTS (SELECT 1 FROM jadwal_pelajaran own_j WHERE own_j.guru_id=? AND own_j.kelas_id=p.kelas_id AND own_j.tahun_ajaran_id=? AND own_j.hari=CASE DAYOFWEEK(p.tanggal) WHEN 2 THEN "Senin" WHEN 3 THEN "Selasa" WHEN 4 THEN "Rabu" WHEN 5 THEN "Kamis" WHEN 6 THEN "Jumat" ELSE "" END) ORDER BY s.nama_siswa LIMIT 100',
                    'sii',
                    [$todayDate, $teacherId, (int)$activeAcademicYear['tahun_ajaran_id']]
                );
            }
            $attendanceActions = [];
            foreach ($rows as $attendanceRow) {
                $attendanceActions[] = has_role('Wali Kelas') && $attendanceRow['status_persetujuan'] === 'Menunggu'
                    ? '<form method="post" data-confirm="Setujui absensi siswa ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="approve_attendance"><input type="hidden" name="presensi_id" value="' . (int)$attendanceRow['presensi_id'] . '"><button class="button primary" type="submit">Setujui</button></form>'
                    : '';
            }
            ?>
            <?php if (!has_role('Guru Mapel')): ?>
                <?php
                $isHomeroomAttendance = has_role('Wali Kelas');
                $attendanceStudentOptions = '';
                if (!$isHomeroomAttendance) {
                    foreach ($teacherStudents as $student) {
                        $attendanceStudentOptions .= '<option value="' . (int)$student['siswa_id'] . '" data-class-id="' . (int)$student['kelas_id'] . '">' . h($student['nama_siswa']) . '</option>';
                    }
                }
                ?>
                <section class="panel">
                    <div class="panel-heading"><h2><?= $isHomeroomAttendance ? 'Input Absensi Siswa' : 'Input Piket Siswa Tidak Hadir' ?></h2></div>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="save_attendance">
                        <?php if ($isHomeroomAttendance): ?>
                            <?php select_field('Siswa di kelas yang saya walikan','siswa_id',options($teacherStudents,'siswa_id','nama_siswa','Pilih siswa')); ?>
                        <?php else: ?>
                            <?php select_field('Kelas','kelas_id',options($classes,'kelas_id','label','Pilih kelas'),'id="attendance-class"'); ?>
                            <?php select_field('Siswa','siswa_id','<option value="">Pilih siswa</option>'.$attendanceStudentOptions,'id="attendance-student"'); ?>
                        <?php endif; ?>
                        <?php field('Tanggal','tanggal','date','id="attendance-date" value="'.h($todayDate).'" max="'.h($todayDate).'"'); ?>
                        <p class="form-hint" id="attendance-weekday" aria-live="polite"></p>
                        <?php select_field('Status ketidakhadiran','status','<option value="">Pilih status</option><option value="Izin">Izin</option><option value="Sakit">Sakit</option><option value="Alpha">Alpha</option>'); ?>
                        <button class="button primary" type="submit"><?= $isHomeroomAttendance ? 'Simpan dan setujui' : 'Kirim untuk persetujuan' ?></button>
                    </form>
                    <p class="form-hint"><?= $isHomeroomAttendance ? 'Pilih siswa dari kelas yang Anda walikan dan alasan ketidakhadirannya. Absensi langsung disetujui.' : 'Pengajuan hanya untuk tanggal hari ini dan baru terlihat oleh guru mapel setelah disetujui wali kelas.' ?></p>
                </section>
            <?php endif; ?>
            <section class="panel"><div class="panel-heading"><h2><?= has_role('Guru Mapel') ? 'Siswa Tidak Hadir Hari Ini' : (has_role('Wali Kelas') ? 'Absensi Hari Ini & Menunggu Persetujuan' : 'Pengajuan Absensi Saya') ?></h2></div><?php if (has_role('Guru Mapel')): ?><?php render_table(['Tanggal','Siswa','Keterangan','Status'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_mapel'],$r['status']]; }, $rows)); ?><?php elseif (has_role('Wali Kelas')): ?><?php render_table(['Tanggal','Siswa','Keterangan','Status','Persetujuan','Sumber'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_mapel'],$r['status'],$r['status_persetujuan'],$r['sumber_input']]; }, $rows), $attendanceActions); ?><?php else: ?><?php render_table(['Tanggal','Siswa','Keterangan','Status','Persetujuan'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_mapel'],$r['status'],$r['status_persetujuan']]; }, $rows)); ?><?php endif; ?></section>
        <?php elseif ($module === 'nilai'): ?>
            <?php
            $editGradeId = (has_role('Guru Mapel') || has_role('Wali Kelas')) ? (int)($_GET['edit_nilai'] ?? 0) : 0;
            $editGradeRows = [];
            if ($editGradeId) {
                $editGradeRows = has_role('Wali Kelas')
                    ? db_all('SELECT n.nilai_id,n.siswa_id,n.mapel_id,n.tahun_ajaran_id,s.kelas_id,n.nilai_tugas,n.nilai_uts,n.nilai_uas FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE n.nilai_id=? AND k.wali_kelas_id=?', 'ii', [$editGradeId, $teacherId])
                    : db_all('SELECT n.nilai_id,n.siswa_id,n.mapel_id,n.tahun_ajaran_id,s.kelas_id,n.nilai_tugas,n.nilai_uts,n.nilai_uas FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id WHERE n.nilai_id=? AND EXISTS (SELECT 1 FROM jadwal_pelajaran j WHERE j.guru_id=? AND j.mapel_id=n.mapel_id AND j.tahun_ajaran_id=n.tahun_ajaran_id AND j.kelas_id=s.kelas_id)', 'ii', [$editGradeId, $teacherId]);
            }
            $editGrade = $editGradeRows[0] ?? null;
            $editGradeLessonId = '';
            if ($editGrade) foreach ($lessons as $lessonOption) {
                if ((int)$lessonOption['kelas_id'] === (int)$editGrade['kelas_id'] && (int)$lessonOption['mapel_id'] === (int)$editGrade['mapel_id'] && (int)$lessonOption['tahun_ajaran_id'] === (int)$editGrade['tahun_ajaran_id']) {
                    $editGradeLessonId = (int)$lessonOption['jadwal_id'];
                    break;
                }
            }
            $rows = has_role('Wali Kelas')
                ? db_all('SELECT n.nilai_id,n.siswa_id,n.mapel_id,n.tahun_ajaran_id,s.nama_siswa,m.nama_mapel,n.nilai_tugas,n.nilai_uts,n.nilai_uas FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id JOIN mata_pelajaran m ON m.mapel_id=n.mapel_id WHERE k.wali_kelas_id=? ORDER BY s.nama_siswa,m.nama_mapel', 'i', [$teacherId])
                : db_all('SELECT n.nilai_id,n.siswa_id,n.mapel_id,n.tahun_ajaran_id,s.nama_siswa,m.nama_mapel,n.nilai_tugas,n.nilai_uts,n.nilai_uas FROM nilai_siswa n JOIN siswa s ON s.siswa_id=n.siswa_id JOIN mata_pelajaran m ON m.mapel_id=n.mapel_id WHERE EXISTS (SELECT 1 FROM jadwal_pelajaran j WHERE j.guru_id=? AND j.mapel_id=n.mapel_id AND j.tahun_ajaran_id=n.tahun_ajaran_id AND j.kelas_id=s.kelas_id) ORDER BY s.nama_siswa,m.nama_mapel', 'i', [$teacherId]);
            $gradeActions = [];
            foreach ($rows as $gradeRow) {
                $gradeActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka nilai ini untuk diedit?" href="app.php?module=nilai&amp;edit_nilai=' . (int)$gradeRow['nilai_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus nilai siswa ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_grade"><input type="hidden" name="nilai_id" value="' . (int)$gradeRow['nilai_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus nilai"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><h2><?= $editGrade ? 'Edit Nilai Akademik' : 'Input Nilai Akademik' ?></h2></div><form method="post" class="form-grid"><?php if ($editGrade): ?><input type="hidden" name="nilai_id" value="<?= (int)$editGrade['nilai_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_grade"><?php select_field(has_role('Wali Kelas') ? 'Jadwal di kelas yang saya walikan' : 'Jadwal mengajar','jadwal_id',options($lessons,'jadwal_id','label','Pilih jadwal',$editGradeLessonId)); select_field(has_role('Wali Kelas') ? 'Siswa di kelas yang saya walikan' : 'Siswa di kelas yang diajar','siswa_id',options($teacherStudents,'siswa_id','nama_siswa','Pilih siswa',$editGrade['siswa_id'] ?? null)); field('Nilai tugas (0–100)','nilai_tugas','number','min="0" max="100" step="0.01" value="'.h($editGrade['nilai_tugas'] ?? '').'"'); field('Nilai UTS (0–100)','nilai_uts','number','min="0" max="100" step="0.01" value="'.h($editGrade['nilai_uts'] ?? '').'"'); field('Nilai UAS (0–100)','nilai_uas','number','min="0" max="100" step="0.01" value="'.h($editGrade['nilai_uas'] ?? '').'"'); ?><button class="button primary" type="submit"><?= $editGrade ? 'Simpan perubahan' : 'Simpan nilai' ?></button><?php if ($editGrade): ?><a class="button outline cancel-button" href="app.php?module=nilai">Batal edit</a><?php endif; ?></form></section><section class="panel"><div class="panel-heading"><h2><?= has_role('Wali Kelas') ? 'Rekap Nilai Kelas' : 'Rekap Nilai yang Dikelola' ?></h2></div><?php render_table(['Siswa','Mata pelajaran','Tugas','UTS','UAS'], array_map(static function ($r) { return [$r['nama_siswa'],$r['nama_mapel'],$r['nilai_tugas'],$r['nilai_uts'],$r['nilai_uas']]; }, $rows), $gradeActions); ?></section>
        <?php elseif ($module === 'pelanggaran'): ?>
            <?php
            $editViolationId = has_role('Guru Piket') ? (int)($_GET['edit_pelanggaran'] ?? 0) : 0;
            $editViolationRows = $editViolationId ? db_all('SELECT pelanggaran_id,siswa_id,jenis_pelanggaran_id,nama_pelanggaran,poin,tanggal FROM pelanggaran_siswa WHERE pelanggaran_id=? AND guru_piket_id=?', 'ii', [$editViolationId, $teacherId]) : [];
            $editViolation = $editViolationRows[0] ?? null;
            $rows = db_all('SELECT p.pelanggaran_id,p.siswa_id,p.tanggal,s.nama_siswa,k.nama_kelas,p.nama_pelanggaran,p.poin FROM pelanggaran_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id LEFT JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.guru_piket_id=? ORDER BY p.tanggal DESC', 'i', [$teacherId]);
            $violationActions = [];
            foreach ($rows as $violationRow) {
                $violationActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka catatan ini untuk diedit?" href="app.php?module=pelanggaran&amp;edit_pelanggaran=' . (int)$violationRow['pelanggaran_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus catatan pelanggaran ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_violation"><input type="hidden" name="pelanggaran_id" value="' . (int)$violationRow['pelanggaran_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus catatan"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><h2><?= $editViolation ? 'Edit Catatan Ketertiban' : 'Catat Ketertiban & Poin BK' ?></h2></div><form method="post" class="form-grid"><?php if ($editViolation): ?><input type="hidden" name="pelanggaran_id" value="<?= (int)$editViolation['pelanggaran_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_violation"><?php select_field('Siswa','siswa_id',options($students,'siswa_id','nama_siswa','Pilih siswa',$editViolation['siswa_id'] ?? null)); select_field('Pelanggaran','jenis_pelanggaran_id',options($violationTypes,'jenis_pelanggaran_id','label','Pilih pelanggaran',$editViolation['jenis_pelanggaran_id'] ?? null)); field('Tanggal','tanggal','date','value="'.h($editViolation['tanggal'] ?? date('Y-m-d')).'"'); ?><button class="button primary" type="submit"><?= $editViolation ? 'Simpan perubahan' : 'Simpan catatan' ?></button><?php if ($editViolation): ?><a class="button outline cancel-button" href="app.php?module=pelanggaran">Batal edit</a><?php endif; ?></form><p class="form-note">Poin BK akan terisi otomatis sesuai jenis pelanggaran yang dipilih.</p></section><section class="panel"><div class="panel-heading"><h2>Riwayat Catatan</h2></div><?php render_table(['Tanggal','Siswa','Kelas','Pelanggaran','Poin'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_kelas'] ?: '—',$r['nama_pelanggaran'],$r['poin']]; }, $rows), $violationActions); ?></section>
        <?php elseif ($module === 'prestasi'): ?>
            <?php
            $classRows = db_all('SELECT kelas_id FROM kelas WHERE wali_kelas_id=?', 'i', [$teacherId]);
            $classId = (int)($classRows[0]['kelas_id'] ?? 0);
            $editAchievementId = has_role('Wali Kelas') ? (int)($_GET['edit_prestasi'] ?? 0) : 0;
            $editAchievementRows = $editAchievementId ? db_all('SELECT p.prestasi_id,p.siswa_id,p.nama_prestasi,p.tingkat,p.tanggal FROM prestasi_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.prestasi_id=? AND k.wali_kelas_id=?', 'ii', [$editAchievementId, $teacherId]) : [];
            $editAchievement = $editAchievementRows[0] ?? null;
            $editViolationId = (int)($_GET['edit_pelanggaran'] ?? 0);
            $editViolationRows = $editViolationId ? db_all('SELECT p.pelanggaran_id,p.siswa_id,p.jenis_pelanggaran_id,p.nama_pelanggaran,p.poin,p.tanggal FROM pelanggaran_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE p.pelanggaran_id=? AND k.wali_kelas_id=?', 'ii', [$editViolationId, $teacherId]) : [];
            $editViolation = $editViolationRows[0] ?? null;
            $rows = $classId ? db_all('SELECT p.prestasi_id,p.siswa_id,p.tanggal,s.nama_siswa,p.nama_prestasi,p.tingkat FROM prestasi_murid p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=? ORDER BY p.tanggal DESC', 'i', [$teacherId]) : [];
            $classViolations = $classId ? db_all('SELECT p.pelanggaran_id,p.siswa_id,p.tanggal,s.nama_siswa,p.nama_pelanggaran,p.poin FROM pelanggaran_siswa p JOIN siswa s ON s.siswa_id=p.siswa_id JOIN kelas k ON k.kelas_id=s.kelas_id WHERE k.wali_kelas_id=? ORDER BY p.tanggal DESC,s.nama_siswa', 'i', [$teacherId]) : [];
            $achievementActions = [];
            foreach ($rows as $achievementRow) {
                $achievementActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka prestasi ini untuk diedit?" href="app.php?module=prestasi&amp;edit_prestasi=' . (int)$achievementRow['prestasi_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus prestasi siswa ini?"><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_achievement"><input type="hidden" name="prestasi_id" value="' . (int)$achievementRow['prestasi_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus prestasi"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            $classViolationActions = [];
            foreach ($classViolations as $violationRow) {
                $classViolationActions[] = '<div class="action-buttons"><a class="btn-action-edit" data-confirm="Buka catatan BK ini untuk diedit?" href="app.php?module=prestasi&amp;edit_pelanggaran=' . (int)$violationRow['pelanggaran_id'] . '"><i class="fa-solid fa-pen"></i> Edit</a><form method="post" data-confirm="Yakin ingin menghapus catatan BK ini? Catatan ini juga tidak akan terlihat lagi di akun siswa."><input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '"><input type="hidden" name="action" value="delete_violation"><input type="hidden" name="pelanggaran_id" value="' . (int)$violationRow['pelanggaran_id'] . '"><button class="btn-action-delete" type="submit" aria-label="Hapus catatan BK"><i class="fa-solid fa-trash"></i></button></form></div>';
            }
            ?>
            <section class="panel"><div class="panel-heading"><h2><?= $editAchievement ? 'Edit Prestasi Siswa' : 'Catat Prestasi Siswa' ?></h2></div><?php if ($classId): ?><form method="post" class="form-grid"><?php if ($editAchievement): ?><input type="hidden" name="prestasi_id" value="<?= (int)$editAchievement['prestasi_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_achievement"><?php select_field('Siswa','siswa_id',options($guardianStudents,'siswa_id','nama_siswa','Pilih siswa',$editAchievement['siswa_id'] ?? null)); field('Nama prestasi','nama_prestasi','text','value="'.h($editAchievement['nama_prestasi'] ?? '').'"'); select_field('Tingkat','tingkat','<option value="">Pilih tingkat</option>'.implode('', array_map(static function ($level) use ($editAchievement) { return '<option value="'.h($level).'"'.(($editAchievement['tingkat'] ?? '') === $level ? ' selected' : '').'>'.h($level).'</option>'; }, ['Sekolah','Kota','Provinsi','Nasional']))); field('Tanggal','tanggal','date','value="'.h($editAchievement['tanggal'] ?? date('Y-m-d')).'"'); ?><button class="button primary" type="submit"><?= $editAchievement ? 'Simpan perubahan' : 'Simpan prestasi' ?></button><?php if ($editAchievement): ?><a class="button outline cancel-button" href="app.php?module=prestasi">Batal edit</a><?php endif; ?></form><?php else: ?><div class="empty-state">Akun Anda belum ditetapkan sebagai wali kelas. Hubungi Admin Utama.</div><?php endif; ?></section><section class="panel"><div class="panel-heading"><h2>Prestasi Kelas</h2></div><?php render_table(['Tanggal','Siswa','Prestasi','Tingkat'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_prestasi'],$r['tingkat']]; }, $rows), $achievementActions); ?></section>
            <section class="panel"><div class="panel-heading"><h2><?= $editViolation ? 'Edit Catatan BK Siswa' : 'Catat Pelanggaran Siswa' ?></h2></div><?php if ($classId): ?><form method="post" class="form-grid"><?php if ($editViolation): ?><input type="hidden" name="pelanggaran_id" value="<?= (int)$editViolation['pelanggaran_id'] ?>"><?php endif; ?><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save_violation"><?php select_field('Siswa','siswa_id',options($guardianStudents,'siswa_id','nama_siswa','Pilih siswa',$editViolation['siswa_id'] ?? null)); select_field('Pelanggaran','jenis_pelanggaran_id',options($violationTypes,'jenis_pelanggaran_id','label','Pilih pelanggaran',$editViolation['jenis_pelanggaran_id'] ?? null)); field('Tanggal','tanggal','date','value="'.h($editViolation['tanggal'] ?? date('Y-m-d')).'"'); ?><button class="button primary" type="submit"><?= $editViolation ? 'Simpan perubahan' : 'Simpan catatan BK' ?></button><?php if ($editViolation): ?><a class="button outline cancel-button" href="app.php?module=prestasi">Batal edit</a><?php endif; ?></form><p class="form-note">Poin BK akan terisi otomatis sesuai jenis pelanggaran yang dipilih. Catatan yang disimpan akan muncul pada menu Catatan BK milik siswa.</p><?php else: ?><div class="empty-state">Akun Anda belum ditetapkan sebagai wali kelas. Hubungi Admin Utama.</div><?php endif; ?></section><section class="panel"><div class="panel-heading"><h2>Catatan BK Kelas</h2></div><?php render_table(['Tanggal','Siswa','Pelanggaran','Poin'], array_map(static function ($r) { return [$r['tanggal'],$r['nama_siswa'],$r['nama_pelanggaran'],$r['poin']]; }, $classViolations), $classViolationActions); ?></section>
        <?php endif; ?>
        <footer class="footer">Learn's EDC · Sistem Informasi Sekolah</footer>
        </main>
    </div>
</div>
<div class="action-toast-region" id="actionToastRegion" aria-live="polite" aria-atomic="true"></div>
<dialog class="action-confirm-dialog" id="actionConfirmDialog" aria-labelledby="actionConfirmTitle" aria-describedby="actionConfirmDescription">
    <div class="action-confirm-art" id="actionConfirmArt" aria-hidden="true">🧸</div>
    <p class="action-confirm-eyebrow" id="actionConfirmEyebrow">CEK DULU YUK!</p>
    <h2 id="actionConfirmTitle">Yakin mau melanjutkan?</h2>
    <p id="actionConfirmDescription"></p>
    <div class="action-confirm-buttons">
        <button type="button" class="action-confirm-cancel" id="cancelActionConfirm">Jangan dulu</button>
        <button type="button" class="action-confirm-delete" id="acceptActionConfirm">Lanjutkan</button>
    </div>
</dialog>
<dialog class="logout-dialog" id="logoutDialog" aria-labelledby="logoutDialogTitle" aria-describedby="logoutDialogDescription">
    <div class="logout-dialog-art" aria-hidden="true"><i class="fa-solid fa-moon"></i><span>✦</span></div>
    <p class="logout-dialog-eyebrow">SEBENTAR LAGI!</p>
    <h2 id="logoutDialogTitle">Mau istirahat dulu?</h2>
    <p id="logoutDialogDescription">Kamu yakin ingin keluar dari akun learnEDC?</p>
    <div class="logout-dialog-actions">
        <button type="button" class="logout-dialog-cancel" id="cancelLogout">Tetap di sini</button>
        <a href="logout.php" class="logout-dialog-confirm"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i> Ya, keluar</a>
    </div>
</dialog>
<script>
(() => {
    const toastRegion = document.getElementById('actionToastRegion');
    let activeToastTimer;
    const showToast = (message, type = 'success', action = '') => {
        window.clearTimeout(activeToastTimer);
        toastRegion.replaceChildren();
        const toast = document.createElement('section');
        toast.className = 'action-toast ' + (type === 'error' ? 'is-error' : 'is-success');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        const art = document.createElement('span');
        art.className = 'action-toast-art';
        art.setAttribute('aria-hidden', 'true');
        art.textContent = action === 'switch_role'
            ? '🔄'
            : (action ? actionEntity(action).icon : (type === 'error' ? '🙈' : '🎉'));
        const copy = document.createElement('span');
        copy.className = 'action-toast-copy';
        const title = document.createElement('strong');
        title.textContent = type === 'error' ? 'Ups, belum berhasil!' : 'Yeay, berhasil!';
        const detail = document.createElement('span');
        detail.textContent = message;
        copy.append(title, detail);
        const close = document.createElement('button');
        close.className = 'action-toast-close';
        close.type = 'button';
        close.setAttribute('aria-label', 'Tutup pemberitahuan');
        close.textContent = '×';
        close.addEventListener('click', () => toast.remove());
        const progress = document.createElement('span');
        progress.className = 'action-toast-progress';
        toast.append(art, copy, close, progress);
        toastRegion.append(toast);
        activeToastTimer = window.setTimeout(() => {
            toast.classList.add('is-leaving');
            window.setTimeout(() => toast.remove(), 220);
        }, 5200);
    };
    const confirmDialog = document.getElementById('actionConfirmDialog');
    const confirmDescription = document.getElementById('actionConfirmDescription');
    const confirmArt = document.getElementById('actionConfirmArt');
    const confirmEyebrow = document.getElementById('actionConfirmEyebrow');
    const confirmTitle = document.getElementById('actionConfirmTitle');
    const confirmAccept = document.getElementById('acceptActionConfirm');
    let pendingForm = null;
    let pendingHref = null;
    const actionEntities = {
        teacher: { label: 'guru', icon: '🧑‍🏫' },
        student: { label: 'siswa', icon: '🎒' },
        class: { label: 'kelas', icon: '🏫' },
        kelas: { label: 'kelas', icon: '🏫' },
        mapel: { label: 'mata pelajaran', icon: '📚' },
        grade_level: { label: 'tingkat kelas', icon: '🔢' },
        tingkat: { label: 'tingkat kelas', icon: '🔢' },
        jadwal: { label: 'jadwal pelajaran', icon: '🗓️' },
        teacher_duty: { label: 'jadwal piket guru', icon: '🧹' },
        class_duty: { label: 'jadwal piket kelas', icon: '🧹' },
        attendance: { label: 'presensi', icon: '📝' },
        presensi: { label: 'presensi', icon: '📝' },
        nilai: { label: 'nilai', icon: '📊' },
        pelanggaran: { label: 'catatan BK', icon: '💬' },
        prestasi: { label: 'prestasi', icon: '🏆' },
        guru: { label: 'guru', icon: '🧑‍🏫' },
        major: { label: 'jurusan', icon: '🎓' },
        announcement: { label: 'pengumuman', icon: '📣' },
        lesson: { label: 'jadwal pelajaran', icon: '🗓️' },
        teacher_duty: { label: 'jadwal piket guru', icon: '🧹' },
        class_duty: { label: 'jadwal piket kelas', icon: '🧹' },
        attendance: { label: 'presensi', icon: '📝' },
        grade: { label: 'nilai', icon: '📊' },
        violation: { label: 'catatan BK', icon: '💬' },
        achievement: { label: 'prestasi', icon: '🏆' },
        profile: { label: 'profil', icon: '👤' },
    };
    const actionEntity = (action) => {
        const key = action.replace(/^(save|delete)_/, '');
        return actionEntities[key] || { label: key.replaceAll('_', ' '), icon: '✨' };
    };
    const actionFlash = document.querySelector('.action-flash');
    if (actionFlash) showToast(actionFlash.dataset.message || '', actionFlash.dataset.type || 'success', actionFlash.dataset.action || '');

    const openActionConfirm = ({ operation, entity, message }) => {
        const operationDetails = {
            add: { verb: 'menambahkan', icon: '➕', title: 'Siap menambahkan data?', button: 'Ya, tambahkan' },
            edit: { verb: 'menyimpan perubahan', icon: '✏️', title: 'Simpan perubahan ini?', button: 'Ya, simpan' },
            delete: { verb: 'menghapus', icon: '🗑️', title: 'Yakin mau menghapus?', button: 'Iya, hapus' },
            open: { verb: 'mengedit', icon: '🪄', title: 'Lanjut ke halaman edit?', button: 'Ya, buka' },
        }[operation];
        confirmArt.textContent = operationDetails.icon;
        confirmEyebrow.textContent = operation === 'delete' ? 'CEK DULU YUK!' : 'KONFIRMASI DULU YUK!';
        confirmTitle.textContent = operationDetails.title;
        confirmDescription.textContent = message || `Kamu akan ${operationDetails.verb} ${entity.label}. Lanjutkan?`;
        confirmAccept.textContent = operationDetails.button;
        confirmAccept.classList.toggle('is-destructive', operation === 'delete');
        confirmDialog.showModal();
    };
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.confirmed === 'true') {
            delete form.dataset.confirmed;
            return;
        }
        const action = form.querySelector('input[name="action"]')?.value || '';
        const isDelete = action.startsWith('delete_');
        const isSave = action.startsWith('save_');
        if (!form.dataset.confirm && !isDelete && !isSave) return;
        event.preventDefault();
        pendingForm = form;
        const entity = action ? actionEntity(action) : { label: 'data ini', icon: '✨' };
        const editIdFields = {
            save_profile: 'profile_id',
            save_teacher: 'guru_id',
            save_student: 'siswa_id',
            save_class: 'kelas_id',
            save_mapel: 'mapel_id',
            save_grade_level: 'tingkat_kelas_id',
            save_major: 'jurusan_id',
            save_announcement: 'pengumuman_id',
            save_lesson: 'jadwal_id',
            save_teacher_duty: 'piket_guru_id',
            save_class_duty: 'piket_murid_id',
            save_attendance: 'presensi_id',
            save_grade: 'nilai_id',
            save_violation: 'pelanggaran_id',
            save_achievement: 'prestasi_id',
        };
        const isEdit = action === 'save_profile' || (isSave && Boolean(editIdFields[action] && form.elements.namedItem(editIdFields[action])?.value));
        openActionConfirm({
            operation: isDelete ? 'delete' : (isEdit ? 'edit' : 'add'),
            entity,
            message: form.dataset.confirm || '',
        });
    });
    document.addEventListener('click', (event) => {
        const link = event.target.closest('a.btn-action-edit[data-confirm]');
        if (!link) return;
        event.preventDefault();
        pendingHref = link.href;
        const editKey = Array.from(new URL(link.href).searchParams.keys()).find((key) => key.startsWith('edit_')) || '';
        const entity = actionEntity('save_' + editKey.replace(/^edit_/, ''));
        openActionConfirm({ operation: 'open', entity, message: link.dataset.confirm || '' });
    });
    document.getElementById('cancelActionConfirm').addEventListener('click', () => confirmDialog.close());
    document.getElementById('acceptActionConfirm').addEventListener('click', () => {
        if (pendingHref) {
            const href = pendingHref;
            pendingHref = null;
            confirmDialog.close();
            window.location.assign(href);
            return;
        }
        if (!pendingForm) return;
        const form = pendingForm;
        pendingForm = null;
        confirmDialog.close();
        form.dataset.confirmed = 'true';
        form.requestSubmit();
    });
    confirmDialog.addEventListener('close', () => {
        pendingForm = null;
        pendingHref = null;
    });

    const timeElement = document.getElementById('liveTimeClock');
    const dateElement = document.getElementById('liveDateText');
    const zoneElement = document.getElementById('liveTimeZone');
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const jakartaZones = {
        'Asia/Jakarta': 'WIB',
        'Asia/Pontianak': 'WIB',
        'Asia/Pangkal_Pinang': 'WIB',
        'Asia/Makassar': 'WITA',
        'Asia/Ujung_Pandang': 'WITA',
        'Asia/Denpasar': 'WITA',
        'Asia/Jayapura': 'WIT',
    };
    const timeFormatter = new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23'
    });
    const dateFormatter = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    });
    const zoneFormatter = new Intl.DateTimeFormat('id-ID', { timeZoneName: 'short' });
    const zonePart = zoneFormatter.formatToParts(new Date()).find((part) => part.type === 'timeZoneName');
    zoneElement.textContent = jakartaZones[zone] || (zonePart ? zonePart.value : zone);
    const updateClock = () => {
        const now = new Date();
        timeElement.textContent = timeFormatter.format(now);
        dateElement.textContent = dateFormatter.format(now);
    };
    updateClock();
    window.setInterval(updateClock, 1000);

    const sidebar = document.getElementById('sidebarAdmin');
    const backdrop = document.getElementById('sidebarBackdrop');
    const close = () => {
        sidebar.classList.remove('open');
        backdrop.classList.remove('show');
    };
    document.getElementById('sidebarToggleBtn').addEventListener('click', () => {
        sidebar.classList.add('open');
        backdrop.classList.add('show');
    });
    document.getElementById('sidebarCloseBtn').addEventListener('click', close);
    backdrop.addEventListener('click', close);
    const logoutLink = document.getElementById('logoutLink');
    const logoutDialog = document.getElementById('logoutDialog');
    const cancelLogout = document.getElementById('cancelLogout');
    logoutLink.addEventListener('click', (event) => {
        event.preventDefault();
        close();
        logoutDialog.showModal();
    });
    cancelLogout.addEventListener('click', () => logoutDialog.close());
    logoutDialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        logoutDialog.close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && logoutDialog.open) {
            logoutDialog.close();
        }
    });
    logoutDialog.addEventListener('close', () => logoutLink.focus());
    const pageSearchStatus = document.getElementById('pageSearchStatus');
    const pageSearchInputs = Array.from(document.querySelectorAll('.page-search-input'));
    if (pageSearchInputs.length) {
        const searchableTables = Array.from(document.querySelectorAll('.table-wrap'));
        const searchableAnnouncements = Array.from(document.querySelectorAll('.announcement'));
        const searchableGroups = Array.from(document.querySelectorAll('[data-search-group]'));
        const tableFilters = new Map();
        const announcementFilters = new Map();
        let pageQuery = '';

        const createFilterField = (labelText, control) => {
            const label = document.createElement('label');
            label.className = 'table-filter-field';
            const caption = document.createElement('span');
            caption.textContent = labelText;
            label.append(caption, control);
            return label;
        };

        searchableTables.forEach((tableWrap) => {
            const table = tableWrap.querySelector('table');
            const headers = Array.from(table?.querySelectorAll('thead th') || []);
            const rows = Array.from(tableWrap.querySelectorAll('tbody tr'));
            if (!table || !headers.length || !rows.length) return;

            const valueInput = document.createElement('input');
            valueInput.className = 'table-filter-value';
            valueInput.type = 'search';
            valueInput.placeholder = 'Ketik untuk memfilter data...';
            valueInput.setAttribute('aria-label', 'Ketik kata kunci untuk memfilter data');

            const resetButton = document.createElement('button');
            resetButton.className = 'table-filter-reset';
            resetButton.type = 'button';
            resetButton.textContent = 'Reset filter';

            const resultCount = document.createElement('span');
            resultCount.className = 'table-filter-count';
            resultCount.setAttribute('aria-live', 'polite');

            const controls = document.createElement('div');
            controls.className = 'table-filter-bar';
            controls.append(
                createFilterField('Filter data', valueInput),
                resetButton,
                resultCount
            );
            tableWrap.insertBefore(controls, table);
            tableFilters.set(tableWrap, {
                valueInput,
                resultCount,
                totalRows: rows.length
            });
        });

        const announcementParents = new Set(searchableAnnouncements.map((announcement) => announcement.parentElement));
        announcementParents.forEach((container) => {
            if (!container) return;
            const announcements = Array.from(container.querySelectorAll('.announcement'));
            if (!announcements.length) return;

            const valueInput = document.createElement('input');
            valueInput.className = 'announcement-filter-value';
            valueInput.type = 'search';
            valueInput.placeholder = 'Ketik untuk memfilter pengumuman...';
            valueInput.setAttribute('aria-label', 'Ketik kata kunci untuk memfilter pengumuman');

            const resetButton = document.createElement('button');
            resetButton.className = 'table-filter-reset';
            resetButton.type = 'button';
            resetButton.textContent = 'Reset filter';

            const controls = document.createElement('div');
            controls.className = 'announcement-filter-bar';
            controls.append(
                createFilterField('Filter pengumuman', valueInput),
                resetButton
            );
            container.insertBefore(controls, announcements[0]);
            announcementFilters.set(container, { valueInput });
        });

        const applyPageSearch = (value) => {
            pageQuery = value.trim().toLocaleLowerCase('id-ID');
            searchableTables.forEach((tableWrap) => {
                const rows = Array.from(tableWrap.querySelectorAll('tbody tr'));
                let visibleRows = 0;
                const filter = tableFilters.get(tableWrap);
                const columnQuery = filter ? filter.valueInput.value.trim().toLocaleLowerCase('id-ID') : '';
                rows.forEach((row) => {
                    const rowText = row.textContent.toLocaleLowerCase('id-ID');
                    const matches = (!pageQuery || rowText.includes(pageQuery))
                        && (!columnQuery || rowText.includes(columnQuery));
                    row.hidden = !matches;
                    if (matches) visibleRows += 1;
                });
                let emptyState = tableWrap.querySelector('.search-empty-state');
                if (!emptyState) {
                    emptyState = document.createElement('div');
                    emptyState.className = 'empty-state search-empty-state';
                    emptyState.textContent = 'Tidak ada data yang cocok.';
                    emptyState.hidden = true;
                    tableWrap.appendChild(emptyState);
                }
                emptyState.hidden = (!pageQuery && !columnQuery) || visibleRows > 0;
                if (filter) {
                    filter.resultCount.textContent = `Menampilkan ${visibleRows} dari ${filter.totalRows} baris`;
                }
            });
            searchableAnnouncements.forEach((announcement) => {
                const container = announcement.parentElement;
                const filter = announcementFilters.get(container);
                const announcementQuery = filter ? filter.valueInput.value.trim().toLocaleLowerCase('id-ID') : '';
                const matchesPageQuery = !pageQuery || announcement.textContent.toLocaleLowerCase('id-ID').includes(pageQuery);
                const matchesAnnouncementQuery = !announcementQuery || announcement.textContent.toLocaleLowerCase('id-ID').includes(announcementQuery);
                announcement.hidden = !(matchesPageQuery && matchesAnnouncementQuery);
            });
            searchableGroups.forEach((group) => {
                const visibleRows = Array.from(group.querySelectorAll('tbody tr')).some((row) => !row.hidden);
                group.hidden = Boolean(pageQuery || Array.from(group.querySelectorAll('.table-filter-value')).some((input) => input.value.trim())) && !visibleRows;
            });
        };
        tableFilters.forEach((filter) => {
            filter.valueInput.addEventListener('input', () => applyPageSearch(pageQuery));
            filter.valueInput.closest('.table-filter-bar').querySelector('.table-filter-reset').addEventListener('click', () => {
                filter.valueInput.value = '';
                applyPageSearch(pageQuery);
            });
        });
        announcementFilters.forEach((filter, container) => {
            filter.valueInput.addEventListener('input', () => applyPageSearch(pageQuery));
            filter.valueInput.closest('.announcement-filter-bar').querySelector('.table-filter-reset').addEventListener('click', () => {
                filter.valueInput.value = '';
                applyPageSearch(pageQuery);
            });

            const emptyState = document.createElement('div');
            emptyState.className = 'empty-state announcement-filter-empty';
            emptyState.textContent = 'Tidak ada pengumuman yang cocok.';
            emptyState.hidden = true;
            container.appendChild(emptyState);
        });
        const updateAnnouncementEmptyStates = () => {
            announcementFilters.forEach((filter, container) => {
                const announcements = Array.from(container.querySelectorAll('.announcement'));
                const hasVisible = announcements.some((announcement) => !announcement.hidden);
                const isFiltering = Boolean(pageQuery || filter.valueInput.value.trim());
                const emptyState = container.querySelector('.announcement-filter-empty');
                if (emptyState) emptyState.hidden = !isFiltering || hasVisible;
            });
        };
        pageSearchInputs.forEach((pageSearch) => {
            pageSearch.addEventListener('input', () => {
                pageSearchInputs.forEach((input) => {
                    if (input !== pageSearch) input.value = pageSearch.value;
                });
                applyPageSearch(pageSearch.value);
                updateAnnouncementEmptyStates();
            });
        });
        tableFilters.forEach((filter) => {
            filter.valueInput.addEventListener('input', updateAnnouncementEmptyStates);
        });
        announcementFilters.forEach((filter) => {
            filter.valueInput.addEventListener('input', updateAnnouncementEmptyStates);
            filter.valueInput.closest('.announcement-filter-bar').querySelector('.table-filter-reset').addEventListener('click', updateAnnouncementEmptyStates);
        });
        applyPageSearch(pageSearchInputs[0].value);
        updateAnnouncementEmptyStates();
        document.querySelectorAll('.table-filter-bar, .announcement-filter-bar').forEach((filterBar) => filterBar.remove());
        const updateSearchCount = () => {
            if (!pageSearch.value.trim()) {
                pageSearchStatus.textContent = '';
                return;
            }
            const visibleRows = document.querySelectorAll('.table-wrap tbody tr:not([hidden])').length;
            const visibleCards = document.querySelectorAll('.announcement:not([hidden])').length;
            pageSearchStatus.textContent = `${visibleRows + visibleCards} hasil`;
        };
        pageSearch.addEventListener('input', updateSearchCount);
        updateSearchCount();
    }
    const profilePhotoInput = document.getElementById('profilePhotoInput');
    const profilePhotoPreview = document.getElementById('profilePhotoPreview');
    if (profilePhotoInput && profilePhotoPreview) {
        profilePhotoInput.addEventListener('change', () => {
            const file = profilePhotoInput.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                showToast('Pilih foto JPG, PNG, atau WebP dengan ukuran maksimal 5 MB.', 'error', 'save_profile');
                profilePhotoInput.value = '';
                return;
            }
            const previewUrl = URL.createObjectURL(file);
            const previewImage = document.createElement('img');
            previewImage.src = previewUrl;
            previewImage.alt = 'Pratinjau foto profil';
            previewImage.onload = () => URL.revokeObjectURL(previewUrl);
            profilePhotoPreview.replaceChildren(previewImage);
        });
    }
    const lessonClass = document.getElementById('lesson-class');
    const lessonSubject = document.getElementById('lesson-subject');
    if (lessonClass && lessonSubject) {
        const subjectPlaceholder = lessonSubject.options[0];
        const updateLessonSubjects = () => {
            const gradeId = lessonClass.selectedOptions[0].dataset.gradeId || '';
            const majorId = lessonClass.selectedOptions[0].dataset.majorId || '';
            let availableCount = 0;
            Array.from(lessonSubject.options).slice(1).forEach((option) => {
                const gradeIds = (option.dataset.gradeIds || '').split(',');
                const majorIds = (option.dataset.majorIds || '').split(',');
                const matchesGrade = gradeId !== '' && gradeIds.includes(gradeId);
                const matchesMajor = majorId === '' || majorIds.includes(majorId);
                const available = matchesGrade && matchesMajor;
                option.hidden = !available;
                option.disabled = !available;
                if (available) availableCount += 1;
            });
            subjectPlaceholder.textContent = gradeId && !availableCount
                ? (majorId ? 'Tidak ada mapel untuk tingkat dan jurusan ini' : 'Tidak ada mata pelajaran untuk tingkat ini')
                : 'Pilih mata pelajaran';
            subjectPlaceholder.disabled = Boolean(gradeId) && !availableCount;
            lessonSubject.disabled = !gradeId || !availableCount;
            if (lessonSubject.selectedOptions[0] !== subjectPlaceholder && lessonSubject.selectedOptions[0].disabled) {
                lessonSubject.value = '';
                lessonSubject.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };
        lessonClass.addEventListener('change', () => {
            lessonSubject.value = '';
            updateLessonSubjects();
        });
        updateLessonSubjects();
    }
    const attendanceClass = document.getElementById('attendance-class');
    const attendanceStudent = document.getElementById('attendance-student');
    if (attendanceClass && attendanceStudent) {
        const studentPlaceholder = attendanceStudent.options[0];
        const updateAttendanceStudents = (resetStudent = false) => {
            if (resetStudent) attendanceStudent.value = '';
            const classId = attendanceClass.value;
            let availableCount = 0;
            Array.from(attendanceStudent.options).slice(1).forEach((option) => {
                const available = classId !== '' && option.dataset.classId === classId;
                option.hidden = !available;
                option.disabled = !available;
                if (available) availableCount += 1;
            });
            studentPlaceholder.textContent = !classId
                ? 'Pilih kelas terlebih dahulu'
                : (availableCount ? 'Pilih siswa' : 'Belum ada siswa di kelas ini');
            studentPlaceholder.disabled = Boolean(classId) && !availableCount;
            attendanceStudent.disabled = !classId || !availableCount;
        };
        attendanceClass.addEventListener('change', () => updateAttendanceStudents(true));
        updateAttendanceStudents();
    }
    const attendanceDate = document.getElementById('attendance-date');
    const attendanceWeekday = document.getElementById('attendance-weekday');
    if (attendanceDate && attendanceWeekday) {
        const updateAttendanceWeekday = () => {
            if (!attendanceDate.value) {
                attendanceWeekday.textContent = '';
                return;
            }
            const [year, month, day] = attendanceDate.value.split('-').map(Number);
            const date = new Date(year, month - 1, day);
            attendanceWeekday.textContent = `Hari: ${date.toLocaleDateString('id-ID', { weekday: 'long' })}`;
        };
        attendanceDate.addEventListener('change', updateAttendanceWeekday);
        updateAttendanceWeekday();
    }
    const styledSelects = [];
    let styledSelectSequence = 0;
    const closeStyledSelects = (except = null) => {
        styledSelects.forEach((control) => {
            if (control === except || !control.wrapper.classList.contains('is-open')) return;
            control.wrapper.classList.remove('is-open', 'is-open-up');
            control.trigger.setAttribute('aria-expanded', 'false');
            control.menu.hidden = true;
        });
    };
    const enhanceSelect = (select) => {
        if (select.dataset.styledSelect === 'true' || select.multiple || select.size > 1) return;
        select.dataset.styledSelect = 'true';
        const wrapper = document.createElement('div');
        wrapper.className = 'styled-select';
        const trigger = document.createElement('button');
        trigger.className = 'styled-select-trigger';
        trigger.type = 'button';
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-autocomplete', 'none');
        const fieldLabel = select.closest('label.field');
        const labelNode = fieldLabel?.querySelector('span');
        const label = labelNode?.textContent?.trim() || select.name || 'Pilihan';
        if (labelNode && !labelNode.id) labelNode.id = `select-label-${++styledSelectSequence}`;
        trigger.setAttribute('aria-label', label);
        if (labelNode?.id) trigger.setAttribute('aria-labelledby', labelNode.id);
        const value = document.createElement('span');
        value.className = 'styled-select-value';
        const menu = document.createElement('div');
        menu.className = 'styled-select-menu';
        menu.id = `styled-select-list-${++styledSelectSequence}`;
        menu.setAttribute('role', 'listbox');
        menu.hidden = true;
        trigger.setAttribute('aria-controls', menu.id);
        if (select.required) trigger.setAttribute('aria-required', 'true');
        select.insertAdjacentElement('beforebegin', wrapper);
        wrapper.append(select, trigger, menu);
        if (fieldLabel) {
            const fieldContainer = document.createElement('div');
            fieldContainer.className = fieldLabel.className;
            while (fieldLabel.firstChild) fieldContainer.appendChild(fieldLabel.firstChild);
            fieldLabel.replaceWith(fieldContainer);
        }
        select.classList.add('styled-select-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        trigger.append(value);
        const control = { select, wrapper, trigger, menu, value, refresh: null };
        let typeahead = '';
        let typeaheadTimer;
        const syncValue = () => {
            const selected = select.selectedOptions[0];
            value.textContent = selected?.textContent?.trim() || 'Pilih...';
            trigger.disabled = select.disabled;
            trigger.classList.toggle('is-placeholder', !select.value);
            trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid') || 'false');
            menu.querySelectorAll('[role="option"]').forEach((optionButton) => {
                const selectedOption = select.options[Number(optionButton.dataset.optionIndex)];
                const isSelected = selectedOption === selected;
                optionButton.setAttribute('aria-selected', String(isSelected));
                if (isSelected) optionButton.classList.add('is-selected');
                else optionButton.classList.remove('is-selected');
            });
        };
        const selectOption = (option) => {
            if (!option || option.disabled || option.hidden || select.disabled) return;
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            select.dispatchEvent(new Event('input', { bubbles: true }));
            syncValue();
            wrapper.classList.remove('is-open', 'is-open-up');
            trigger.setAttribute('aria-expanded', 'false');
            menu.hidden = true;
            trigger.focus();
        };
        const makeOption = (option, index) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'styled-select-option';
            item.setAttribute('role', 'option');
            item.dataset.optionIndex = String(index);
            item.dataset.searchText = option.textContent.trim().toLocaleLowerCase('id-ID');
            item.textContent = option.textContent.trim();
            item.disabled = option.disabled;
            item.hidden = option.hidden;
            item.setAttribute('aria-selected', String(option === select.selectedOptions[0]));
            if (option === select.selectedOptions[0]) item.classList.add('is-selected');
            item.addEventListener('click', () => selectOption(option));
            return item;
        };
        const renderOptions = () => {
            menu.replaceChildren();
            Array.from(select.children).forEach((child) => {
                if (child instanceof HTMLOptGroupElement) {
                    const group = document.createElement('div');
                    group.className = 'styled-select-group';
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', child.label);
                    child.querySelectorAll('option').forEach((option) => {
                        const item = makeOption(option, Array.from(select.options).indexOf(option));
                        item.disabled = item.disabled || child.disabled;
                        group.append(item);
                    });
                    menu.append(group);
                } else if (child instanceof HTMLOptionElement) {
                    menu.append(makeOption(child, Array.from(select.options).indexOf(child)));
                }
            });
            syncValue();
        };
        const enabledOptions = () => Array.from(menu.querySelectorAll('[role="option"]:not(:disabled):not([hidden])'));
        const openMenu = (focusSelected = false) => {
            if (select.disabled) return;
            closeStyledSelects(control);
            wrapper.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            menu.hidden = false;
            const bounds = wrapper.getBoundingClientRect();
            const roomBelow = window.innerHeight - bounds.bottom;
            const roomAbove = bounds.top;
            wrapper.classList.toggle('is-open-up', roomBelow < Math.min(menu.scrollHeight, 260) && roomAbove > roomBelow);
            if (focusSelected) {
                const selected = menu.querySelector('[role="option"].is-selected:not(:disabled):not([hidden])');
                (selected || enabledOptions()[0])?.focus();
            }
        };
        control.refresh = renderOptions;
        trigger.addEventListener('click', () => {
            if (menu.hidden) openMenu();
            else {
                wrapper.classList.remove('is-open', 'is-open-up');
                trigger.setAttribute('aria-expanded', 'false');
                menu.hidden = true;
            }
        });
        trigger.addEventListener('keydown', (event) => {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                openMenu(true);
            }
        });
        menu.addEventListener('keydown', (event) => {
            const options = enabledOptions();
            const currentIndex = options.indexOf(document.activeElement);
            let nextIndex = currentIndex;
            if (event.key === 'ArrowDown') nextIndex = Math.min(options.length - 1, currentIndex + 1);
            else if (event.key === 'ArrowUp') nextIndex = Math.max(0, currentIndex - 1);
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = options.length - 1;
            else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                selectOption(select.options[Number(document.activeElement.dataset.optionIndex)]);
                return;
            } else if (event.key === 'Escape' || event.key === 'Tab') {
                wrapper.classList.remove('is-open', 'is-open-up');
                trigger.setAttribute('aria-expanded', 'false');
                menu.hidden = true;
                trigger.focus();
                return;
            } else if (event.key.length === 1 && !event.ctrlKey && !event.altKey && !event.metaKey) {
                typeahead += event.key.toLocaleLowerCase('id-ID');
                window.clearTimeout(typeaheadTimer);
                typeaheadTimer = window.setTimeout(() => { typeahead = ''; }, 700);
                const match = options.find((optionButton) => optionButton.dataset.searchText.startsWith(typeahead));
                if (match) {
                    event.preventDefault();
                    match.focus();
                }
                return;
            } else {
                return;
            }
            event.preventDefault();
            options[nextIndex]?.focus();
        });
        select.addEventListener('change', syncValue);
        select.form?.addEventListener('reset', () => window.setTimeout(syncValue));
        select.addEventListener('invalid', (event) => {
            event.preventDefault();
            trigger.setAttribute('aria-invalid', 'true');
            openMenu();
            trigger.focus();
        });
        const observer = new MutationObserver(renderOptions);
        observer.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'hidden', 'label', 'selected'] });
        styledSelects.push(control);
        renderOptions();
    };
    document.querySelectorAll('select').forEach(enhanceSelect);
    document.addEventListener('pointerdown', (event) => {
        if (!event.target.closest('.styled-select')) closeStyledSelects();
    });
    document.addEventListener('click', (event) => {
        const option = event.target.closest('.styled-select-option');
        if (option) {
            const wrapper = option.closest('.styled-select');
            const trigger = wrapper?.querySelector('.styled-select-trigger');
            if (trigger) trigger.focus();
        }
    });
})();
</script>
</body>
</html>
