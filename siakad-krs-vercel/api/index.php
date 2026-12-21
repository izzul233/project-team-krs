<?php
declare(strict_types=1);

// ===== KONFIGURASI & SECRET COOKIE =====
const APP_SECRET = 'siakad-krs-kelompok7-unila-2026';
$dbPath = is_writable('/tmp') ? '/tmp/siakad.sqlite' : __DIR__ . '/../siakad.sqlite';

// ===== KONEKSI DATABASE & AUTO-SEED =====
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

function initDb(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            nama TEXT NOT NULL,
            role TEXT NOT NULL,
            status TEXT DEFAULT 'Aktif',
            ips REAL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS mata_kuliah (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kode TEXT UNIQUE NOT NULL,
            nama TEXT NOT NULL,
            sks INTEGER NOT NULL,
            prasyarat TEXT DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS kelas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mk_kode TEXT NOT NULL,
            nama_kelas TEXT NOT NULL,
            hari TEXT NOT NULL,
            jam_mulai TEXT NOT NULL,
            jam_selesai TEXT NOT NULL,
            kuota INTEGER NOT NULL CHECK (kuota >= 1),
            terisi INTEGER DEFAULT 0,
            dosen_username TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS nilai_lulus (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mhs_username TEXT NOT NULL,
            mk_kode TEXT NOT NULL,
            nilai_angka REAL NOT NULL,
            huruf TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS krs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mhs_username TEXT NOT NULL,
            kelas_id INTEGER NOT NULL,
            status TEXT DEFAULT 'Menunggu persetujuan',
            catatan TEXT DEFAULT '',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS pengaturan (
            kunci TEXT PRIMARY KEY,
            nilai TEXT NOT NULL
        );
    ");

    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        $uStmt = $pdo->prepare("INSERT INTO users (username, password, nama, role, status, ips) VALUES (?,?,?,?,?,?)");
        $uStmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'Admin Akademik', 'admin', 'Aktif', 0]);
        $uStmt->execute(['2415061001', password_hash('mhs123', PASSWORD_DEFAULT), 'Muhammad Izzul (Aktif)', 'mahasiswa', 'Aktif', 3.20]);
        $uStmt->execute(['2415061002', password_hash('mhs123', PASSWORD_DEFAULT), 'Budi Santoso (Cuti)', 'mahasiswa', 'Cuti', 2.40]);
        $uStmt->execute(['dw001', password_hash('dw123', PASSWORD_DEFAULT), 'Ir. Sony Ferbangkara (Dosen Wali)', 'dosen_wali', 'Aktif', 0]);
        $uStmt->execute(['dsn001', password_hash('dsn123', PASSWORD_DEFAULT), 'Resty Annisa (Dosen A)', 'dosen', 'Aktif', 0]);
        $uStmt->execute(['dsn002', password_hash('dsn123', PASSWORD_DEFAULT), 'Mahendra Pratama (Dosen B)', 'dosen', 'Aktif', 0]);

        $mkStmt = $pdo->prepare("INSERT INTO mata_kuliah (kode, nama, sks, prasyarat) VALUES (?,?,?,?)");
        $mkStmt->execute(['SI101', 'Algoritma & Pemrograman', 3, '']);
        $mkStmt->execute(['SI201', 'Basis Data', 3, 'SI101']);
        $mkStmt->execute(['SI202', 'Manajemen Proyek SI', 3, '']);
        $mkStmt->execute(['SI203', 'Sistem Informasi Web', 3, '']);
        $mkStmt->execute(['SI204', 'Jaringan Komputer', 2, '']);

        $kStmt = $pdo->prepare("INSERT INTO kelas (mk_kode, nama_kelas, hari, jam_mulai, jam_selesai, kuota, terisi, dosen_username) VALUES (?,?,?,?,?,?,?,?)");
        $kStmt->execute(['SI201', 'SI201-A', 'Senin', '08:00', '09:40', 40, 12, 'dsn001']);
        $kStmt->execute(['SI202', 'SI202-A', 'Senin', '08:00', '09:40', 40, 10, 'dsn002']); // Sengaja bentrok dgn SI201-A untuk uji BB-13
        $kStmt->execute(['SI203', 'SI203-A', 'Selasa', '10:00', '11:40', 40, 40, 'dsn001']); // Sengaja penuh untuk uji BB-12
        $kStmt->execute(['SI204', 'SI204-A', 'Rabu', '13:00', '14:40', 30, 5, 'dsn001']);

        $nStmt = $pdo->prepare("INSERT INTO nilai_lulus (mhs_username, mk_kode, nilai_angka, huruf) VALUES (?,?,?,?)");
        $nStmt->execute(['2415061001', 'SI101', 88, 'A']); // Prasyarat SI201 sudah lulus

        $pdo->prepare("INSERT INTO pengaturan (kunci, nilai) VALUES ('periode_krs', 'aktif')")->execute();
    }
}
initDb($pdo);

// ===== HELPER AUTH (SIGNED COOKIE) =====
function setAuthCookie(string $username): void {
    $sig = hash_hmac('sha256', $username, APP_SECRET);
    $val = base64_encode($username . '|' . $sig);
    setcookie('siakad_auth', $val, [
        'expires' => time() + 86400,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clearAuthCookie(): void {
    setcookie('siakad_auth', '', ['expires' => time() - 3600, 'path' => '/']);
}

function getCurrentUser(PDO $pdo): ?array {
    if (empty($_COOKIE['siakad_auth'])) return null;
    $raw = base64_decode($_COOKIE['siakad_auth'], true);
    if (!$raw || !str_contains($raw, '|')) return null;
    [$username, $sig] = explode('|', $raw, 2);
    $expected = hash_hmac('sha256', $username, APP_SECRET);
    if (!hash_equals($expected, $sig)) return null;
    $st = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $st->execute([$username]);
    return $st->fetch() ?: null;
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function batasSKS(float $ips): int {
    if ($ips >= 3.00) return 24;
    if ($ips >= 2.50) return 21;
    if ($ips >= 2.00) return 18;
    return 15;
}

function angkaKeHuruf(float $nilai): array {
    if ($nilai >= 80) return ['A', 4];
    if ($nilai >= 70) return ['B', 3];
    if ($nilai >= 60) return ['C', 2];
    if ($nilai >= 50) return ['D', 1];
    return ['E', 0];
}

// ===== FUNGSI VALIDASI KRS (WHITE-BOX V(G) = 9) =====
function validasiKRS(array $mhs, array $daftarMK, bool $periodeAktif, array $lulusKode): array {
    if (!$periodeAktif) return [false, 'Ditolak: periode KRS tidak aktif']; // Baris 1
    if ($mhs['status'] !== 'Aktif') return [false, 'Ditolak: status mahasiswa tidak aktif (' . $mhs['status'] . ')']; // Baris 2
    if (count($daftarMK) === 0) return [false, 'Ditolak: KRS kosong']; // Baris 3

    $totalSKS = 0;
    foreach ($daftarMK as $mk) $totalSKS += (int)$mk['sks'];
    $batas = batasSKS((float)$mhs['ips']);
    if ($totalSKS > $batas) return [false, "Ditolak: SKS ($totalSKS melebihi batas $batas)"]; // Baris 4

    $sudahDipilih = [];
    foreach ($daftarMK as $mk) { // Baris 5
        if (!empty($mk['prasyarat']) && !in_array($mk['prasyarat'], $lulusKode, true)) { // Baris 6
            return [false, "Ditolak: prasyarat {$mk['prasyarat']} untuk {$mk['mk_kode']} belum lulus"];
        }
        if ((int)$mk['terisi'] >= (int)$mk['kuota']) { // Baris 7
            return [false, "Ditolak: kuota kelas {$mk['nama_kelas']} penuh ({$mk['terisi']}/{$mk['kuota']})"];
        }
        foreach ($sudahDipilih as $lain) { // Baris 8
            if ($lain['hari'] === $mk['hari'] && !($mk['jam_selesai'] <= $lain['jam_mulai'] || $mk['jam_mulai'] >= $lain['jam_selesai'])) {
                return [false, "Ditolak: jadwal bentrok antara {$lain['nama_kelas']} dan {$mk['nama_kelas']} ({$mk['hari']} {$mk['jam_mulai']}-{$mk['jam_selesai']})"];
            }
        }
        $sudahDipilih[] = $mk;
    }
    return [true, 'Diterima']; // Baris 9-10
}

// ===== ROUTING & AKSI =====
$page = $_GET['page'] ?? 'home';
$user = getCurrentUser($pdo);
$flash = '';
$flashType = 'ok';

if ($page === 'logout') {
    clearAuthCookie();
    header('Location: /?page=login');
    exit;
}

if ($page === 'export_csv' && $user && in_array($user['role'], ['admin', 'dosen_wali'], true)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_krs.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['NIM', 'Kode MK', 'Kelas', 'SKS', 'Status', 'Catatan']);
    $rows = $pdo->query("
        SELECT k.mhs_username, c.mk_kode, c.nama_kelas, m.sks, k.status, k.catatan
        FROM krs k
        JOIN kelas c ON c.id = k.kelas_id
        JOIN mata_kuliah m ON m.kode = c.mk_kode
        ORDER BY k.id DESC
    ")->fetchAll();
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

// LOGIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $st = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $st->execute([$u]);
    $found = $st->fetch();
    if ($found && password_verify($p, $found['password'])) {
        setAuthCookie($found['username']);
        header('Location: /?page=home');
        exit;
    }
    $flash = 'Login gagal: kredensial tidak valid.';
    $flashType = 'err';
}

// Wajib login kecuali halaman login
if (!$user && $page !== 'login') {
    header('Location: /?page=login');
    exit;
}

// AKSI POST TERPROTEKSI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $act = $_POST['action'] ?? '';

    // Admin: toggle periode KRS
    if ($act === 'toggle_periode' && $user['role'] === 'admin') {
        $cur = $pdo->query("SELECT nilai FROM pengaturan WHERE kunci='periode_krs'")->fetchColumn();
        $next = ($cur === 'aktif') ? 'tutup' : 'aktif';
        $pdo->prepare("UPDATE pengaturan SET nilai=? WHERE kunci='periode_krs'")->execute([$next]);
        $flash = "Periode KRS diubah menjadi: $next";
    }

    // Admin: tambah mata kuliah (BB-05, BB-06, BB-07)
    if ($act === 'tambah_mk' && $user['role'] === 'admin') {
        $kode = strtoupper(trim($_POST['kode'] ?? ''));
        $nama = trim($_POST['nama'] ?? '');
        $sks = (int)($_POST['sks'] ?? 0);
        $pra = strtoupper(trim($_POST['prasyarat'] ?? ''));
        if ($kode === '' || $nama === '' || $sks < 1) {
            $flash = 'Ditolak: kolom wajib diisi (kode, nama, SKS >= 1).';
            $flashType = 'err';
        } else {
            try {
                $pdo->prepare("INSERT INTO mata_kuliah (kode, nama, sks, prasyarat) VALUES (?,?,?,?)")->execute([$kode, $nama, $sks, $pra]);
                $flash = "Mata kuliah $kode ($nama) tersimpan.";
            } catch (PDOException $e) {
                $flash = "Ditolak: kode mata kuliah $kode sudah ada.";
                $flashType = 'err';
            }
        }
    }

    // Admin: tambah kelas (BB-08)
    if ($act === 'tambah_kelas' && $user['role'] === 'admin') {
        $mk_kode = trim($_POST['mk_kode'] ?? '');
        $nama_kelas = trim($_POST['nama_kelas'] ?? '');
        $hari = trim($_POST['hari'] ?? '');
        $jm = trim($_POST['jam_mulai'] ?? '');
        $js = trim($_POST['jam_selesai'] ?? '');
        $kuota = (int)($_POST['kuota'] ?? 0);
        $dsn = trim($_POST['dosen_username'] ?? 'dsn001');
        if ($kuota < 1) {
            $flash = 'Ditolak: kuota harus minimal 1.';
            $flashType = 'err';
        } else {
            $pdo->prepare("INSERT INTO kelas (mk_kode, nama_kelas, hari, jam_mulai, jam_selesai, kuota, terisi, dosen_username) VALUES (?,?,?,?,?,?,0,?)")
                ->execute([$mk_kode, $nama_kelas, $hari, $jm, $js, $kuota, $dsn]);
            $flash = "Kelas $nama_kelas berhasil dibuka.";
        }
    }

    // Mahasiswa: ajukan KRS (BB-09 s.d. BB-21)
    if ($act === 'ajukan_krs' && $user['role'] === 'mahasiswa') {
        $kelasIds = array_map('intval', $_POST['kelas_ids'] ?? []);
        $periodeAktif = ($pdo->query("SELECT nilai FROM pengaturan WHERE kunci='periode_krs'")->fetchColumn() === 'aktif');
        $lulus = $pdo->prepare("SELECT mk_kode FROM nilai_lulus WHERE mhs_username=? AND huruf IN ('A','B','C','D')");
        $lulus->execute([$user['username']]);
        $lulusKode = array_column($lulus->fetchAll(), 'mk_kode');

        $daftarMK = [];
        if (!empty($kelasIds)) {
            $in = implode(',', array_fill(0, count($kelasIds), '?'));
            $st = $pdo->prepare("SELECT c.*, m.nama AS mk_nama, m.sks, m.prasyarat FROM kelas c JOIN mata_kuliah m ON m.kode=c.mk_kode WHERE c.id IN ($in)");
            $st->execute($kelasIds);
            $daftarMK = $st->fetchAll();
        }

        [$ok, $msg] = validasiKRS($user, $daftarMK, $periodeAktif, $lulusKode);
        if (!$ok) {
            $flash = $msg;
            $flashType = 'err';
        } else {
            $pdo->prepare("DELETE FROM krs WHERE mhs_username=? AND status IN ('Menunggu persetujuan','Ditolak')")->execute([$user['username']]);
            $ins = $pdo->prepare("INSERT INTO krs (mhs_username, kelas_id, status, catatan) VALUES (?,?,'Menunggu persetujuan','')");
            foreach ($kelasIds as $kid) $ins->execute([$user['username'], $kid]);
            $flash = 'Diterima: KRS tersimpan dengan status Menunggu persetujuan.';
        }
    }

    // Dosen Wali: setujui / tolak KRS (BB-22, BB-23)
    if ($act === 'keputusan_krs' && $user['role'] === 'dosen_wali') {
        $mhs_u = $_POST['mhs_username'] ?? '';
        $status = ($_POST['keputusan'] ?? '') === 'setuju' ? 'Disetujui' : 'Ditolak';
        $catatan = trim($_POST['catatan'] ?? '');
        $pdo->prepare("UPDATE krs SET status=?, catatan=? WHERE mhs_username=?")->execute([$status, $catatan, $mhs_u]);
        $flash = "KRS $mhs_u diperbarui menjadi: $status.";
    }

    // Dosen: input nilai (BB-24, BB-25, BB-26)
    if ($act === 'input_nilai' && $user['role'] === 'dosen') {
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $mhs_u = $_POST['mhs_username'] ?? '';
        $nilai = (float)($_POST['nilai_angka'] ?? -1);
        $st = $pdo->prepare("SELECT * FROM kelas WHERE id=?");
        $st->execute([$kelas_id]);
        $kls = $st->fetch();
        if (!$kls || $kls['dosen_username'] !== $user['username']) {
            $flash = 'Ditolak: Anda hanya boleh mengubah nilai kelas yang Anda ampu.';
            $flashType = 'err';
        } elseif ($nilai < 0 || $nilai > 100) {
            $flash = 'Ditolak: rentang nilai harus 0 sampai 100.';
            $flashType = 'err';
        } else {
            [$huruf] = angkaKeHuruf($nilai);
            $pdo->prepare("DELETE FROM nilai_lulus WHERE mhs_username=? AND mk_kode=?")->execute([$mhs_u, $kls['mk_kode']]);
            $pdo->prepare("INSERT INTO nilai_lulus (mhs_username, mk_kode, nilai_angka, huruf) VALUES (?,?,?,?)")->execute([$mhs_u, $kls['mk_kode'], $nilai, $huruf]);
            $flash = "Nilai $mhs_u pada {$kls['mk_kode']} disimpan ($nilai / $huruf).";
        }
    }
}

// Data global untuk tampilan
$periodeAktif = ($pdo->query("SELECT nilai FROM pengaturan WHERE kunci='periode_krs'")->fetchColumn() === 'aktif');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SIAKAD-KRS | Kelompok 7 Unila</title>
<style>
  :root { --primary:#1d4ed8; --bg:#f1f5f9; --card:#fff; --text:#0f172a; --muted:#64748b; --ok:#15803d; --err:#b91c1c; --border:#e2e8f0; }
  * { box-sizing:border-box; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; }
  body { margin:0; background:var(--bg); color:var(--text); }
  header { background:var(--primary); color:#fff; padding:14px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; }
  header a { color:#fff; text-decoration:none; margin-left:14px; font-size:14px; }
  .wrap { max-width:1050px; margin:24px auto; padding:0 16px; }
  .card { background:var(--card); border:1px solid var(--border); border-radius:10px; padding:18px; margin-bottom:18px; box-shadow:0 1px 2px rgba(0,0,0,.04); }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:14px; }
  .btn { background:var(--primary); color:#fff; border:none; padding:9px 14px; border-radius:6px; cursor:pointer; font-size:14px; }
  .btn.red { background:#dc2626; } .btn.green { background:#16a34a; } .btn.gray { background:#475569; }
  input, select { width:100%; padding:8px 10px; border:1px solid var(--border); border-radius:6px; margin-top:4px; margin-bottom:10px; }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th, td { border-bottom:1px solid var(--border); padding:9px 8px; text-align:left; }
  th { background:#f8fafc; }
  .alert { padding:10px 14px; border-radius:6px; margin-bottom:16px; font-size:14px; }
  .alert.ok { background:#dcfce7; color:var(--ok); border:1px solid #bbf7d0; }
  .alert.err { background:#fee2e2; color:var(--err); border:1px solid #fecaca; }
  .badge { display:inline-block; padding:3px 8px; border-radius:99px; font-size:12px; font-weight:600; background:#e2e8f0; }
  .badge.ok { background:#dcfce7; color:var(--ok); }
  .badge.err { background:#fee2e2; color:var(--err); }
</style>
</head>
<body>

<?php if ($user): ?>
<header>
  <div><strong>SIAKAD-KRS</strong> · <small><?= h($user['nama']) ?> (<?= h($user['role']) ?>)</small></div>
  <nav>
    <a href="/?page=home">Dasbor</a>
    <a href="/?page=khs">KHS & IPS</a>
    <a href="/?page=uji">Uji WB/BB</a>
    <a href="/?page=logout">Keluar</a>
  </nav>
</header>
<?php endif; ?>

<div class="wrap">
<?php if ($flash): ?>
  <div class="alert <?= $flashType ?>"><?= h($flash) ?></div>
<?php endif; ?>

<?php if (!$user || $page === 'login'): ?>
  <div class="card" style="max-width:440px;margin:60px auto;">
    <h2 style="margin-top:0;">SIAKAD-KRS</h2>
    <p style="color:var(--muted);font-size:14px;">Prototype Kelompok 7 — Teknik Informatika Universitas Lampung</p>
    <form method="post">
      <input type="hidden" name="action" value="login">
      <label>Username / NIM</label>
      <input name="username" required placeholder="Contoh: 2415061001">
      <label>Password</label>
      <input type="password" name="password" required placeholder="Password">
      <button class="btn" style="width:100%;">Masuk</button>
    </form>
    <div style="background:#f8fafc;border:1px solid var(--border);border-radius:8px;padding:10px;margin-top:14px;font-size:12.5px;">
      <strong>Akun Demo:</strong><br>
      Admin: <code>admin</code> / <code>admin123</code><br>
      Mahasiswa Aktif: <code>2415061001</code> / <code>mhs123</code><br>
      Mahasiswa Cuti: <code>2415061002</code> / <code>mhs123</code><br>
      Dosen Wali: <code>dw001</code> / <code>dw123</code><br>
      Dosen A: <code>dsn001</code> / <code>dsn123</code> · Dosen B: <code>dsn002</code> / <code>dsn123</code>
    </div>
  </div>

<?php elseif ($page === 'uji'): ?>
  <div class="card">
    <h3 style="margin-top:0;">Pengujian White-Box Otomatis (<code>validasiKRS</code> — V(G) = 9)</h3>
    <p style="color:var(--muted);font-size:13px;">Seluruh jalur independen WB-01 s.d. WB-09 dijalankan langsung terhadap fungsi <code>validasiKRS()</code> di server.</p>
    <?php
      $mhsAktif = ['status'=>'Aktif','ips'=>3.00];
      $mhsCuti  = ['status'=>'Cuti','ips'=>3.00];
      $mkValid1 = ['mk_kode'=>'SI201','nama_kelas'=>'SI201-A','sks'=>3,'prasyarat'=>'SI101','kuota'=>40,'terisi'=>10,'hari'=>'Senin','jam_mulai'=>'08:00','jam_selesai'=>'09:40'];
      $mkValid2 = ['mk_kode'=>'SI204','nama_kelas'=>'SI204-A','sks'=>2,'prasyarat'=>'','kuota'=>30,'terisi'=>5,'hari'=>'Rabu','jam_mulai'=>'13:00','jam_selesai'=>'14:40'];
      $mkOver   = array_merge($mkValid1, ['sks'=>25]);
      $mkPenuh  = array_merge($mkValid1, ['terisi'=>40]);
      $mkBentrok= array_merge($mkValid2, ['nama_kelas'=>'SI202-A','hari'=>'Senin','jam_mulai'=>'08:00','jam_selesai'=>'09:40']);

      $cases = [
        ['WB-01', '1', validasiKRS($mhsAktif, [$mkValid1], false, ['SI101']), 'Ditolak: periode'],
        ['WB-02', '1-2', validasiKRS($mhsCuti, [$mkValid1], true, ['SI101']), 'Ditolak: status'],
        ['WB-03', '1-2-3', validasiKRS($mhsAktif, [], true, ['SI101']), 'Ditolak: KRS kosong'],
        ['WB-04', '1-2-3-4', validasiKRS($mhsAktif, [$mkOver], true, ['SI101']), 'Ditolak: SKS'],
        ['WB-05', '1-2-3-4-5-6', validasiKRS($mhsAktif, [$mkValid1], true, []), 'Ditolak: prasyarat'],
        ['WB-06', '1-2-3-4-5-6-7', validasiKRS($mhsAktif, [$mkPenuh], true, ['SI101']), 'Ditolak: kuota'],
        ['WB-07', '1-2-3-4-5-6-7-8', validasiKRS($mhsAktif, [$mkValid1, $mkBentrok], true, ['SI101']), 'Ditolak: bentrok'],
        ['WB-08', '1..8-5-9-10', validasiKRS($mhsAktif, [$mkValid1], true, ['SI101']), 'Diterima'],
        ['WB-09', '1..8-5..8-5-9-10', validasiKRS($mhsAktif, [$mkValid1, $mkValid2], true, ['SI101']), 'Diterima'],
      ];
    ?>
    <table>
      <tr><th>Kode</th><th>Jalur</th><th>Hasil Aktual</th><th>Harapan</th><th>Status</th></tr>
      <?php foreach ($cases as [$id, $jalur, [$ok, $res], $exp]):
        $lulus = str_contains($res, $exp);
      ?>
      <tr>
        <td><strong><?= $id ?></strong></td>
        <td><code><?= $jalur ?></code></td>
        <td><?= h($res) ?></td>
        <td><?= h($exp) ?></td>
        <td><span class="badge <?= $lulus ? 'ok' : 'err' ?>"><?= $lulus ? 'LULUS' : 'GAGAL' ?></span></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

<?php elseif ($page === 'khs'): ?>
  <div class="card">
    <h3 style="margin-top:0;">Simulasi & Rekap KHS (Bobot: A=4, B=3, C=2, D=1, E=0)</h3>
    <?php
      $targetNim = ($user['role'] === 'mahasiswa') ? $user['username'] : ($_GET['nim'] ?? '2415061001');
      if ($user['role'] === 'mahasiswa' && isset($_GET['nim']) && $_GET['nim'] !== $user['username']) {
          echo '<div class="alert err">Akses ditolak: Anda tidak dapat membuka data mahasiswa lain (BB-04).</div>';
          $targetNim = $user['username'];
      }
      $st = $pdo->prepare("SELECT n.*, m.nama, m.sks FROM nilai_lulus n JOIN mata_kuliah m ON m.kode=n.mk_kode WHERE n.mhs_username=?");
      $st->execute([$targetNim]);
      $rows = $st->fetchAll();
      $totSks = 0; $totMutu = 0;
      $bobotMap = ['A'=>4,'B'=>3,'C'=>2,'D'=>1,'E'=>0];
    ?>
    <p>NIM: <strong><?= h($targetNim) ?></strong></p>
    <table>
      <tr><th>Kode MK</th><th>Mata Kuliah</th><th>SKS</th><th>Nilai Angka</th><th>Huruf</th><th>Mutu</th></tr>
      <?php foreach ($rows as $r): $b = $bobotMap[$r['huruf']] ?? 0; $totSks += $r['sks']; $totMutu += $r['sks'] * $b; ?>
      <tr><td><?= h($r['mk_kode']) ?></td><td><?= h($r['nama']) ?></td><td><?= $r['sks'] ?></td><td><?= $r['nilai_angka'] ?></td><td><strong><?= $r['huruf'] ?></strong></td><td><?= $r['sks'] * $b ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p><strong>Total SKS:</strong> <?= $totSks ?> · <strong>IPS:</strong> <?= $totSks > 0 ? number_format($totMutu / $totSks, 2) : '0.00' ?></p>
  </div>

<?php else: ?>
  <?php if ($user['role'] === 'admin'): ?>
    <div class="card">
      <h3 style="margin-top:0;">Panel Admin Akademik</h3>
      <p>Status Periode KRS: <span class="badge <?= $periodeAktif ? 'ok' : 'err' ?>"><?= $periodeAktif ? 'AKTIF' : 'DITUTUP' ?></span></p>
      <form method="post" style="display:inline;">
        <input type="hidden" name="action" value="toggle_periode">
        <button class="btn gray"><?= $periodeAktif ? 'Tutup Periode KRS' : 'Buka Periode KRS' ?></button>
      </form>
      <a class="btn green" style="text-decoration:none;margin-left:8px;" href="/?page=export_csv">Ekspor Rekap KRS (CSV)</a>
    </div>
    <div class="grid">
      <div class="card">
        <h4 style="margin-top:0;">Tambah Mata Kuliah (BB-05 s.d. BB-07)</h4>
        <form method="post">
          <input type="hidden" name="action" value="tambah_mk">
          <label>Kode MK</label><input name="kode" placeholder="Misal: SI301">
          <label>Nama MK</label><input name="nama" placeholder="Misal: Keamanan Informasi">
          <label>SKS</label><input type="number" name="sks" value="3">
          <label>Prasyarat (opsional)</label><input name="prasyarat" placeholder="Misal: SI101">
          <button class="btn">Simpan MK</button>
        </form>
      </div>
      <div class="card">
        <h4 style="margin-top:0;">Buka Penawaran Kelas (BB-08)</h4>
        <form method="post">
          <input type="hidden" name="action" value="tambah_kelas">
          <label>Kode MK</label>
          <select name="mk_kode">
            <?php foreach ($pdo->query("SELECT kode, nama FROM mata_kuliah") as $mk): ?>
              <option value="<?= h($mk['kode']) ?>"><?= h($mk['kode'] . ' - ' . $mk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Nama Kelas</label><input name="nama_kelas" placeholder="SI201-B" required>
          <label>Hari</label><input name="hari" value="Kamis" required>
          <label>Jam Mulai - Selesai</label>
          <div style="display:flex;gap:8px;"><input name="jam_mulai" value="08:00"><input name="jam_selesai" value="09:40"></div>
          <label>Kuota</label><input type="number" name="kuota" value="35">
          <button class="btn">Buka Kelas</button>
        </form>
      </div>
    </div>

  <?php elseif ($user['role'] === 'mahasiswa'): ?>
    <div class="card">
      <h3 style="margin-top:0;">Pengisian KRS Mahasiswa</h3>
      <p>
        Status: <span class="badge <?= $user['status']==='Aktif'?'ok':'err' ?>"><?= h($user['status']) ?></span> ·
        IPS Lalu: <strong><?= number_format((float)$user['ips'], 2) ?></strong> ·
        Batas SKS: <strong><?= batasSKS((float)$user['ips']) ?> SKS</strong> ·
        Periode KRS: <span class="badge <?= $periodeAktif?'ok':'err' ?>"><?= $periodeAktif?'Dibuka':'Ditutup' ?></span>
      </p>
      <form method="post">
        <input type="hidden" name="action" value="ajukan_krs">
        <table>
          <tr><th>Pilih</th><th>Kelas</th><th>Mata Kuliah</th><th>SKS</th><th>Prasyarat</th><th>Jadwal</th><th>Kuota</th></tr>
          <?php foreach ($pdo->query("SELECT c.*, m.nama AS mk_nama, m.sks, m.prasyarat FROM kelas c JOIN mata_kuliah m ON m.kode=c.mk_kode") as $k): ?>
          <tr>
            <td><input type="checkbox" name="kelas_ids[]" value="<?= $k['id'] ?>" style="width:auto;"></td>
            <td><strong><?= h($k['nama_kelas']) ?></strong></td>
            <td><?= h($k['mk_nama']) ?></td>
            <td><?= $k['sks'] ?></td>
            <td><?= h($k['prasyarat'] ?: '-') ?></td>
            <td><?= h("{$k['hari']} {$k['jam_mulai']}-{$k['jam_selesai']}") ?></td>
            <td><?= $k['terisi'] ?>/<?= $k['kuota'] ?></td>
          </tr>
          <?php endforeach; ?>
        </table>
        <button class="btn" style="margin-top:14px;">Simpan & Validasi KRS</button>
      </form>
    </div>
    <div class="card">
      <h4 style="margin-top:0;">Status KRS Saya</h4>
      <?php
        $my = $pdo->prepare("SELECT k.*, c.nama_kelas, m.nama AS mk_nama, m.sks FROM krs k JOIN kelas c ON c.id=k.kelas_id JOIN mata_kuliah m ON m.kode=c.mk_kode WHERE k.mhs_username=?");
        $my->execute([$user['username']]);
        $myRows = $my->fetchAll();
      ?>
      <?php if (!$myRows): ?><p style="color:var(--muted);">Belum ada KRS yang diajukan.</p><?php else: ?>
      <table>
        <tr><th>Kelas</th><th>Mata Kuliah</th><th>SKS</th><th>Status</th><th>Catatan Dosen Wali</th></tr>
        <?php foreach ($myRows as $r): ?>
        <tr>
          <td><?= h($r['nama_kelas']) ?></td><td><?= h($r['mk_nama']) ?></td><td><?= $r['sks'] ?></td>
          <td><span class="badge <?= $r['status']==='Disetujui'?'ok':($r['status']==='Ditolak'?'err':'') ?>"><?= h($r['status']) ?></span></td>
          <td><?= h($r['catatan'] ?: '-') ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
    </div>

  <?php elseif ($user['role'] === 'dosen_wali'): ?>
    <div class="card">
      <h3 style="margin-top:0;">Persetujuan KRS (Dosen Wali)</h3>
      <a class="btn green" style="text-decoration:none;margin-bottom:12px;display:inline-block;" href="/?page=export_csv">Ekspor Rekap KRS (CSV)</a>
      <?php
        $pending = $pdo->query("SELECT mhs_username, GROUP_CONCAT(c.nama_kelas, ', ') AS kelas_list, SUM(m.sks) AS total_sks, k.status, k.catatan FROM krs k JOIN kelas c ON c.id=k.kelas_id JOIN mata_kuliah m ON m.kode=c.mk_kode GROUP BY mhs_username")->fetchAll();
      ?>
      <?php if (!$pending): ?><p style="color:var(--muted);">Belum ada pengajuan KRS masuk.</p><?php else: ?>
      <table>
        <tr><th>NIM</th><th>Kelas Diambil</th><th>Total SKS</th><th>Status</th><th>Aksi</th></tr>
        <?php foreach ($pending as $p): ?>
        <tr>
          <td><strong><?= h($p['mhs_username']) ?></strong></td>
          <td><?= h($p['kelas_list']) ?></td>
          <td><?= $p['total_sks'] ?></td>
          <td><span class="badge <?= $p['status']==='Disetujui'?'ok':($p['status']==='Ditolak'?'err':'') ?>"><?= h($p['status']) ?></span></td>
          <td>
            <form method="post" style="display:flex;gap:6px;align-items:center;">
              <input type="hidden" name="action" value="keputusan_krs">
              <input type="hidden" name="mhs_username" value="<?= h($p['mhs_username']) ?>">
              <input name="catatan" placeholder="Catatan..." value="<?= h($p['catatan']) ?>" style="margin:0;width:140px;">
              <button class="btn green" name="keputusan" value="setuju">Setujui</button>
              <button class="btn red" name="keputusan" value="tolak">Tolak</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
    </div>

  <?php elseif ($user['role'] === 'dosen'): ?>
    <div class="card">
      <h3 style="margin-top:0;">Input Nilai Kelas (BB-24 s.d. BB-26)</h3>
      <form method="post">
        <input type="hidden" name="action" value="input_nilai">
        <label>Pilih Kelas</label>
        <select name="kelas_id">
          <?php foreach ($pdo->query("SELECT id, nama_kelas, mk_kode, dosen_username FROM kelas") as $k): ?>
            <option value="<?= $k['id'] ?>"><?= h("{$k['nama_kelas']} ({$k['mk_kode']}) — Pengampu: {$k['dosen_username']}") ?></option>
          <?php endforeach; ?>
        </select>
        <label>NIM Mahasiswa</label>
        <input name="mhs_username" value="2415061001" required>
        <label>Nilai Angka (0–100)</label>
        <input type="number" step="0.1" name="nilai_angka" required placeholder="Contoh: 85">
        <button class="btn">Simpan Nilai</button>
      </form>
    </div>
  <?php endif; ?>
<?php endif; ?>
</div>
</body>
</html>