CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT UNIQUE NOT NULL,
  password TEXT NOT NULL,
  nama TEXT NOT NULL,
  role TEXT NOT NULL, -- admin | mahasiswa | dosen_wali | dosen
  status TEXT DEFAULT 'Aktif', -- Aktif | Cuti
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
  status TEXT DEFAULT 'Menunggu persetujuan', -- Menunggu persetujuan | Disetujui | Ditolak
  catatan TEXT DEFAULT '',
  created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pengaturan (
  kunci TEXT PRIMARY KEY,
  nilai TEXT NOT NULL
);