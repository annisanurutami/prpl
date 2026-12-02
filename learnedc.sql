-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 02, 2026 at 02:50 AM
-- Server version: 8.4.3
-- PHP Version: 8.4.26

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `learnedc`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `admin_id` int NOT NULL,
  `nama_admin` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`admin_id`, `nama_admin`, `username`, `password`, `email`) VALUES
(2, 'kelompok', 'kelompok', '$2y$12$gt9RQUOnWeJqdD0zlWbwb.abiX2tIhJ.wT8sMVfSiP33y/wg4h3Mi', 'kelompok@gmail.com');

-- --------------------------------------------------------

--
-- Table structure for table `guru`
--

CREATE TABLE `guru` (
  `guru_id` int NOT NULL,
  `nip` varchar(20) NOT NULL,
  `nama_guru` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `no_hp` varchar(15) DEFAULT NULL,
  `peran` set('Guru Mapel','Guru Piket','Wali Kelas') NOT NULL DEFAULT 'Guru Mapel'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `guru`
--

INSERT INTO `guru` (`guru_id`, `nip`, `nama_guru`, `username`, `password`, `email`, `no_hp`, `peran`) VALUES
(37, '198504122010011004', 'Gani Abilawa Cakra Buana', 'Ganicakra', '$2y$12$kVOKMkvW5jHAuGoAA.hun.AtRCDJpHVexV4QMFuXgZEVzJc7Cmg0K', 'ganicakra@example.com', '0812-3456-7890', 'Guru Mapel'),
(38, '199008232015032007', 'Rio A.M. Gymnastiar', 'Riogy', '$2y$12$8b.KYUhz4GuKbEe4seKIVuZ42IaDFNJPPQfsCaVGabqwU04enAX5S', 'riogy@example.com', '0857-9012-3456', 'Guru Mapel'),
(39, '198811052014021002', 'Raka Kurnia Adi Wiguna', 'rakawigu', '$2y$12$cxvV4H6MyuUFHn4dnxAg/O3KOx7zNJnzG/z57wi23kUcI4VAV/mQ.', 'rakawigu@example.com', '0813-4567-8901', 'Guru Mapel'),
(40, '199502192019032011', 'Oki Dwi Hartanto, S.Ds', 'okihar', '$2y$12$xqBhKri37K6yngotuKA92ujeAtA.oYjW3AWtA2cdzBqdpU/tXl4WG', 'okihar@example.com', '0878-1234-5678', 'Guru Mapel'),
(41, '199207302018011005', 'Egitia Setiawan', 'egi', '$2y$12$IQfvGkY9jHnQp7f4tnfs/uLfRRYopTprvJgbc6IHc6sveuMyCsgXS', 'egi@example.com', '0821-8765-4321', 'Guru Mapel'),
(42, '199812142022032009', 'Purwanto', 'pur', '$2y$12$beonBX/999GHOojS8pIPx.yolWyZNsydvcEAFaWod91JMaFACbkge', 'pur@example.com', '0896-5432-1098', 'Guru Mapel');

-- --------------------------------------------------------

--
-- Table structure for table `jadwal_pelajaran`
--

CREATE TABLE `jadwal_pelajaran` (
  `jadwal_id` int NOT NULL,
  `kelas_id` int NOT NULL,
  `mapel_id` int NOT NULL,
  `guru_id` int NOT NULL,
  `tahun_ajaran_id` int NOT NULL,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat') NOT NULL,
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `jadwal_pelajaran`
--

INSERT INTO `jadwal_pelajaran` (`jadwal_id`, `kelas_id`, `mapel_id`, `guru_id`, `tahun_ajaran_id`, `hari`, `jam_mulai`, `jam_selesai`) VALUES
(2, 37, 8, 41, 15, 'Senin', '08:00:00', '09:00:00'),
(3, 37, 7, 41, 15, 'Senin', '09:00:00', '09:30:00'),
(4, 38, 8, 37, 15, 'Senin', '08:00:00', '09:00:00'),
(5, 38, 7, 37, 15, 'Senin', '09:00:00', '09:30:00'),
(6, 33, 9, 42, 15, 'Senin', '08:00:00', '09:00:00'),
(7, 33, 10, 38, 15, 'Jumat', '07:00:00', '09:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `jadwal_piket_guru`
--

CREATE TABLE `jadwal_piket_guru` (
  `piket_guru_id` int NOT NULL,
  `guru_id` int NOT NULL,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat') NOT NULL,
  `lokasi_piket` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `jadwal_piket_guru`
--

INSERT INTO `jadwal_piket_guru` (`piket_guru_id`, `guru_id`, `hari`, `lokasi_piket`) VALUES
(4, 41, 'Senin', 'Gedung a'),
(5, 38, 'Selasa', 'Gedung a');

-- --------------------------------------------------------

--
-- Table structure for table `jadwal_piket_murid`
--

CREATE TABLE `jadwal_piket_murid` (
  `piket_murid_id` int NOT NULL,
  `siswa_id` int NOT NULL,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `jadwal_piket_murid`
--

INSERT INTO `jadwal_piket_murid` (`piket_murid_id`, `siswa_id`, `hari`) VALUES
(1, 9, 'Senin'),
(2, 15, 'Senin');

-- --------------------------------------------------------

--
-- Table structure for table `jenis_pelanggaran`
--

CREATE TABLE `jenis_pelanggaran` (
  `jenis_pelanggaran_id` int NOT NULL,
  `nama_pelanggaran` varchar(150) NOT NULL,
  `poin` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `jenis_pelanggaran`
--

INSERT INTO `jenis_pelanggaran` (`jenis_pelanggaran_id`, `nama_pelanggaran`, `poin`) VALUES
(1, 'terlambat', 2),
(2, 'Memakai narkoba', 100),
(3, 'miinum minuman keras', 50),
(4, 'mewarnai rambut', 10);

-- --------------------------------------------------------

--
-- Table structure for table `jurusan`
--

CREATE TABLE `jurusan` (
  `jurusan_id` int NOT NULL,
  `nama_jurusan` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `jurusan`
--

INSERT INTO `jurusan` (`jurusan_id`, `nama_jurusan`) VALUES
(7, 'Desain Komunikasi Visual'),
(6, 'Rekayasa Perangkat Lunak'),
(8, 'Teknik komputer & Jaringan');

-- --------------------------------------------------------

--
-- Table structure for table `kelas`
--

CREATE TABLE `kelas` (
  `kelas_id` int NOT NULL,
  `nama_kelas` varchar(50) NOT NULL,
  `tingkat_kelas_id` int NOT NULL,
  `jurusan` varchar(50) DEFAULT NULL,
  `wali_kelas_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `kelas`
--

INSERT INTO `kelas` (`kelas_id`, `nama_kelas`, `tingkat_kelas_id`, `jurusan`, `wali_kelas_id`) VALUES
(33, '12 rpl 1', 16, 'Rekayasa Perangkat Lunak', 38),
(34, '12 tkj 1', 16, 'Teknik komputer & Jaringan', 39),
(35, '12 rpl 2', 16, 'Rekayasa Perangkat Lunak', 41),
(36, '12 tkj 2', 16, 'Teknik komputer & Jaringan', 37),
(37, '12 dkv 1', 16, 'Desain Komunikasi Visual', 42),
(38, '12 dkv 2', 16, 'Desain Komunikasi Visual', 40);

-- --------------------------------------------------------

--
-- Table structure for table `mapel_jurusan`
--

CREATE TABLE `mapel_jurusan` (
  `mapel_id` int NOT NULL,
  `jurusan_id` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `mapel_jurusan`
--

INSERT INTO `mapel_jurusan` (`mapel_id`, `jurusan_id`) VALUES
(9, 6),
(10, 6),
(7, 7),
(8, 7),
(11, 8),
(12, 8);

-- --------------------------------------------------------

--
-- Table structure for table `mapel_tingkat_kelas`
--

CREATE TABLE `mapel_tingkat_kelas` (
  `mapel_id` int NOT NULL,
  `tingkat_kelas_id` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `mapel_tingkat_kelas`
--

INSERT INTO `mapel_tingkat_kelas` (`mapel_id`, `tingkat_kelas_id`) VALUES
(7, 16),
(8, 16),
(9, 16),
(10, 16),
(11, 16),
(12, 16);

-- --------------------------------------------------------

--
-- Table structure for table `mata_pelajaran`
--

CREATE TABLE `mata_pelajaran` (
  `mapel_id` int NOT NULL,
  `kode_mapel` varchar(10) NOT NULL,
  `nama_mapel` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `mata_pelajaran`
--

INSERT INTO `mata_pelajaran` (`mapel_id`, `kode_mapel`, `nama_mapel`) VALUES
(7, 'MECA2C752', 'Sketsa dan Ilustrasi'),
(8, 'MBD101E87', 'Menerapkan Design Brief'),
(9, 'M0F906B06', 'Orientasi Dasar Pengembangan Perangkat Lunak dan Gim'),
(10, 'M51E8A099', 'Pemrograman Web'),
(11, 'M688F3D99', 'Teknologi Jaringan Kabel dan Nirkabel'),
(12, 'M496660AA', 'Administrasi Sistem Jaringan');

-- --------------------------------------------------------

--
-- Table structure for table `nilai_siswa`
--

CREATE TABLE `nilai_siswa` (
  `nilai_id` int NOT NULL,
  `siswa_id` int NOT NULL,
  `mapel_id` int NOT NULL,
  `tahun_ajaran_id` int NOT NULL,
  `nilai_tugas` decimal(5,2) DEFAULT '0.00',
  `nilai_uts` decimal(5,2) DEFAULT '0.00',
  `nilai_uas` decimal(5,2) DEFAULT '0.00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `nilai_siswa`
--

INSERT INTO `nilai_siswa` (`nilai_id`, `siswa_id`, `mapel_id`, `tahun_ajaran_id`, `nilai_tugas`, `nilai_uts`, `nilai_uas`) VALUES
(1, 9, 9, 15, 98.00, 89.00, 88.00),
(2, 9, 10, 15, 90.00, 87.00, 40.00),
(3, 15, 10, 15, 90.00, 88.00, 89.00);

-- --------------------------------------------------------

--
-- Table structure for table `pelanggaran_siswa`
--

CREATE TABLE `pelanggaran_siswa` (
  `pelanggaran_id` int NOT NULL,
  `siswa_id` int NOT NULL,
  `guru_piket_id` int DEFAULT NULL,
  `jenis_pelanggaran_id` int DEFAULT NULL,
  `nama_pelanggaran` varchar(150) NOT NULL,
  `poin` int DEFAULT '0',
  `tanggal` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pengumuman`
--

CREATE TABLE `pengumuman` (
  `pengumuman_id` int NOT NULL,
  `judul` varchar(150) NOT NULL,
  `isi_pengumuman` text NOT NULL,
  `audiens` enum('Semua','Guru') NOT NULL DEFAULT 'Semua',
  `tanggal_post` datetime DEFAULT CURRENT_TIMESTAMP,
  `admin_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `pengumuman`
--

INSERT INTO `pengumuman` (`pengumuman_id`, `judul`, `isi_pengumuman`, `audiens`, `tanggal_post`, `admin_id`) VALUES
(3, 'hari guru', 'tanggal 25 november peringatan hari guru', 'Semua', '2026-11-13 08:10:26', 2);

-- --------------------------------------------------------

--
-- Table structure for table `presensi_siswa`
--

CREATE TABLE `presensi_siswa` (
  `presensi_id` int NOT NULL,
  `jadwal_id` int DEFAULT NULL,
  `kelas_id` int NOT NULL,
  `siswa_id` int NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('Hadir','Izin','Sakit','Alpha') NOT NULL,
  `status_persetujuan` enum('Menunggu','Disetujui') NOT NULL DEFAULT 'Menunggu',
  `sumber_input` enum('Wali Kelas','Guru Piket','Guru Mapel') NOT NULL DEFAULT 'Guru Mapel',
  `diinput_oleh` int DEFAULT NULL,
  `disetujui_oleh` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `presensi_siswa`
--

INSERT INTO `presensi_siswa` (`presensi_id`, `jadwal_id`, `kelas_id`, `siswa_id`, `tanggal`, `status`, `status_persetujuan`, `sumber_input`, `diinput_oleh`, `disetujui_oleh`) VALUES
(2, 6, 33, 9, '2026-11-13', 'Hadir', 'Disetujui', 'Guru Mapel', NULL, NULL),
(3, 7, 33, 9, '2026-11-13', 'Hadir', 'Disetujui', 'Guru Mapel', NULL, NULL),
(4, 7, 33, 15, '2026-11-13', 'Hadir', 'Disetujui', 'Guru Mapel', NULL, NULL),
(7, NULL, 33, 9, '2026-12-02', 'Sakit', 'Disetujui', 'Guru Piket', 38, 38);

-- --------------------------------------------------------

--
-- Table structure for table `prestasi_murid`
--

CREATE TABLE `prestasi_murid` (
  `prestasi_id` int NOT NULL,
  `siswa_id` int NOT NULL,
  `nama_prestasi` varchar(150) NOT NULL,
  `tingkat` enum('Sekolah','Kota','Provinsi','Nasional') NOT NULL,
  `tanggal` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `prestasi_murid`
--

INSERT INTO `prestasi_murid` (`prestasi_id`, `siswa_id`, `nama_prestasi`, `tingkat`, `tanggal`) VALUES
(1, 9, 'lomba classmeet juara 1 membuat game', 'Sekolah', '2025-12-27'),
(2, 15, 'lomba basket', 'Sekolah', '2026-11-13');

-- --------------------------------------------------------

--
-- Table structure for table `siswa`
--

CREATE TABLE `siswa` (
  `siswa_id` int NOT NULL,
  `nisn` varchar(10) NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `jenis_kelamin` enum('L','P') NOT NULL,
  `kelas_id` int DEFAULT NULL,
  `tahun_ajaran_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `siswa`
--

INSERT INTO `siswa` (`siswa_id`, `nisn`, `nama_siswa`, `username`, `password`, `jenis_kelamin`, `kelas_id`, `tahun_ajaran_id`) VALUES
(9, '0081234567', 'Annisa Nur Utami', 'runa', '$2y$12$.lcR26aUgWz6XPbGp7ktj.F4Ry65wuIUCFg55HHg0x6zQxDvivxUO', 'P', 33, 17),
(10, '0079876543', 'Yodhy Pratama Rustam', 'yota', '$2y$12$q2OOVYqaMBWrY1KDYTtUVOSFU74jp596V4H2wZ6y/dq04Sv5Ft.QO', 'L', 35, 17),
(11, '0085544332', 'Felicia', 'eli', '$2y$12$eEbX..gxA/fk8lCUMUx2ruf4D8fUkDsCx0KmowaxTaJAjfHKNG7Ma', 'P', 37, 17),
(12, '0071122334', 'Christabele', 'abel', '$2y$12$xngEKGfs8goCfyXBjuRapOm1EkcvLKWWRFs4BemCZZdW2/lUiM9oi', 'P', 38, 17),
(13, '0089988776', 'tito', 'tito', '$2y$12$SRZgV2F/3neDnspNFpkcbuf5Pi/D633qnNxNa1JrkiWcrQo0K4ySa', 'L', 34, 17),
(14, '0073344556', 'steven', 'steven', '$2y$12$xhjXh/ligaorKU8UlSBBd.rgoNdWVN68Tczs1qwpqoquZpjD3YIde', 'L', 36, 17),
(15, '3099817497', 'naura', 'nau', '$2y$12$alU6oKqlHt5zHHmL.XXZt.K0VTWwjJzh3WeNTi.Sqw0X0PoAmcDAu', 'P', 33, 17);

-- --------------------------------------------------------

--
-- Table structure for table `tahun_ajaran`
--

CREATE TABLE `tahun_ajaran` (
  `tahun_ajaran_id` int NOT NULL,
  `tahun_ajaran` varchar(10) NOT NULL,
  `semester` enum('Ganjil','Genap') NOT NULL,
  `status_aktif` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `tahun_ajaran`
--

INSERT INTO `tahun_ajaran` (`tahun_ajaran_id`, `tahun_ajaran`, `semester`, `status_aktif`) VALUES
(15, '2026/2027', 'Ganjil', 1),
(16, '2025/2026', 'Ganjil', 0),
(17, '2024/2025', 'Ganjil', 0);

-- --------------------------------------------------------

--
-- Table structure for table `tingkat_kelas`
--

CREATE TABLE `tingkat_kelas` (
  `tingkat_kelas_id` int NOT NULL,
  `nama_tingkat` varchar(30) NOT NULL,
  `urutan` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `tingkat_kelas`
--

INSERT INTO `tingkat_kelas` (`tingkat_kelas_id`, `nama_tingkat`, `urutan`) VALUES
(16, '12', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `guru`
--
ALTER TABLE `guru`
  ADD PRIMARY KEY (`guru_id`),
  ADD UNIQUE KEY `nip` (`nip`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `jadwal_pelajaran`
--
ALTER TABLE `jadwal_pelajaran`
  ADD PRIMARY KEY (`jadwal_id`),
  ADD KEY `kelas_id` (`kelas_id`),
  ADD KEY `mapel_id` (`mapel_id`),
  ADD KEY `guru_id` (`guru_id`),
  ADD KEY `tahun_ajaran_id` (`tahun_ajaran_id`);

--
-- Indexes for table `jadwal_piket_guru`
--
ALTER TABLE `jadwal_piket_guru`
  ADD PRIMARY KEY (`piket_guru_id`),
  ADD KEY `guru_id` (`guru_id`);

--
-- Indexes for table `jadwal_piket_murid`
--
ALTER TABLE `jadwal_piket_murid`
  ADD PRIMARY KEY (`piket_murid_id`),
  ADD KEY `siswa_id` (`siswa_id`);

--
-- Indexes for table `jenis_pelanggaran`
--
ALTER TABLE `jenis_pelanggaran`
  ADD PRIMARY KEY (`jenis_pelanggaran_id`),
  ADD UNIQUE KEY `nama_pelanggaran` (`nama_pelanggaran`);

--
-- Indexes for table `jurusan`
--
ALTER TABLE `jurusan`
  ADD PRIMARY KEY (`jurusan_id`),
  ADD UNIQUE KEY `nama_jurusan` (`nama_jurusan`);

--
-- Indexes for table `kelas`
--
ALTER TABLE `kelas`
  ADD PRIMARY KEY (`kelas_id`),
  ADD KEY `wali_kelas_id` (`wali_kelas_id`),
  ADD KEY `tingkat_kelas_id` (`tingkat_kelas_id`);

--
-- Indexes for table `mapel_jurusan`
--
ALTER TABLE `mapel_jurusan`
  ADD PRIMARY KEY (`mapel_id`,`jurusan_id`),
  ADD KEY `jurusan_id` (`jurusan_id`);

--
-- Indexes for table `mapel_tingkat_kelas`
--
ALTER TABLE `mapel_tingkat_kelas`
  ADD PRIMARY KEY (`mapel_id`,`tingkat_kelas_id`),
  ADD KEY `tingkat_kelas_id` (`tingkat_kelas_id`);

--
-- Indexes for table `mata_pelajaran`
--
ALTER TABLE `mata_pelajaran`
  ADD PRIMARY KEY (`mapel_id`),
  ADD UNIQUE KEY `kode_mapel` (`kode_mapel`);

--
-- Indexes for table `nilai_siswa`
--
ALTER TABLE `nilai_siswa`
  ADD PRIMARY KEY (`nilai_id`),
  ADD KEY `siswa_id` (`siswa_id`),
  ADD KEY `mapel_id` (`mapel_id`),
  ADD KEY `tahun_ajaran_id` (`tahun_ajaran_id`);

--
-- Indexes for table `pelanggaran_siswa`
--
ALTER TABLE `pelanggaran_siswa`
  ADD PRIMARY KEY (`pelanggaran_id`),
  ADD KEY `siswa_id` (`siswa_id`),
  ADD KEY `guru_piket_id` (`guru_piket_id`),
  ADD KEY `pelanggaran_siswa_ibfk_3` (`jenis_pelanggaran_id`);

--
-- Indexes for table `pengumuman`
--
ALTER TABLE `pengumuman`
  ADD PRIMARY KEY (`pengumuman_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `presensi_siswa`
--
ALTER TABLE `presensi_siswa`
  ADD PRIMARY KEY (`presensi_id`),
  ADD UNIQUE KEY `uniq_presensi_jadwal_siswa_tanggal` (`jadwal_id`,`siswa_id`,`tanggal`),
  ADD KEY `siswa_id` (`siswa_id`),
  ADD KEY `presensi_siswa_kelas_id` (`kelas_id`);

--
-- Indexes for table `prestasi_murid`
--
ALTER TABLE `prestasi_murid`
  ADD PRIMARY KEY (`prestasi_id`),
  ADD KEY `siswa_id` (`siswa_id`);

--
-- Indexes for table `siswa`
--
ALTER TABLE `siswa`
  ADD PRIMARY KEY (`siswa_id`),
  ADD UNIQUE KEY `nisn` (`nisn`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `kelas_id` (`kelas_id`),
  ADD KEY `tahun_ajaran_id` (`tahun_ajaran_id`);

--
-- Indexes for table `tahun_ajaran`
--
ALTER TABLE `tahun_ajaran`
  ADD PRIMARY KEY (`tahun_ajaran_id`),
  ADD UNIQUE KEY `uniq_tahun_ajaran_semester` (`tahun_ajaran`,`semester`);

--
-- Indexes for table `tingkat_kelas`
--
ALTER TABLE `tingkat_kelas`
  ADD PRIMARY KEY (`tingkat_kelas_id`),
  ADD UNIQUE KEY `nama_tingkat` (`nama_tingkat`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `admin_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `guru`
--
ALTER TABLE `guru`
  MODIFY `guru_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `jadwal_pelajaran`
--
ALTER TABLE `jadwal_pelajaran`
  MODIFY `jadwal_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `jadwal_piket_guru`
--
ALTER TABLE `jadwal_piket_guru`
  MODIFY `piket_guru_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `jadwal_piket_murid`
--
ALTER TABLE `jadwal_piket_murid`
  MODIFY `piket_murid_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `jenis_pelanggaran`
--
ALTER TABLE `jenis_pelanggaran`
  MODIFY `jenis_pelanggaran_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `jurusan`
--
ALTER TABLE `jurusan`
  MODIFY `jurusan_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `kelas`
--
ALTER TABLE `kelas`
  MODIFY `kelas_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `mata_pelajaran`
--
ALTER TABLE `mata_pelajaran`
  MODIFY `mapel_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `nilai_siswa`
--
ALTER TABLE `nilai_siswa`
  MODIFY `nilai_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `pelanggaran_siswa`
--
ALTER TABLE `pelanggaran_siswa`
  MODIFY `pelanggaran_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `pengumuman`
--
ALTER TABLE `pengumuman`
  MODIFY `pengumuman_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `presensi_siswa`
--
ALTER TABLE `presensi_siswa`
  MODIFY `presensi_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `prestasi_murid`
--
ALTER TABLE `prestasi_murid`
  MODIFY `prestasi_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `siswa`
--
ALTER TABLE `siswa`
  MODIFY `siswa_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `tahun_ajaran`
--
ALTER TABLE `tahun_ajaran`
  MODIFY `tahun_ajaran_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `tingkat_kelas`
--
ALTER TABLE `tingkat_kelas`
  MODIFY `tingkat_kelas_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `jadwal_pelajaran`
--
ALTER TABLE `jadwal_pelajaran`
  ADD CONSTRAINT `jadwal_pelajaran_ibfk_1` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`kelas_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `jadwal_pelajaran_ibfk_2` FOREIGN KEY (`mapel_id`) REFERENCES `mata_pelajaran` (`mapel_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `jadwal_pelajaran_ibfk_3` FOREIGN KEY (`guru_id`) REFERENCES `guru` (`guru_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `jadwal_pelajaran_ibfk_4` FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran` (`tahun_ajaran_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `jadwal_piket_guru`
--
ALTER TABLE `jadwal_piket_guru`
  ADD CONSTRAINT `jadwal_piket_guru_ibfk_1` FOREIGN KEY (`guru_id`) REFERENCES `guru` (`guru_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `jadwal_piket_murid`
--
ALTER TABLE `jadwal_piket_murid`
  ADD CONSTRAINT `jadwal_piket_murid_ibfk_1` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`siswa_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `kelas`
--
ALTER TABLE `kelas`
  ADD CONSTRAINT `kelas_ibfk_1` FOREIGN KEY (`wali_kelas_id`) REFERENCES `guru` (`guru_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `kelas_ibfk_2` FOREIGN KEY (`tingkat_kelas_id`) REFERENCES `tingkat_kelas` (`tingkat_kelas_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `mapel_jurusan`
--
ALTER TABLE `mapel_jurusan`
  ADD CONSTRAINT `mapel_jurusan_ibfk_1` FOREIGN KEY (`mapel_id`) REFERENCES `mata_pelajaran` (`mapel_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `mapel_jurusan_ibfk_2` FOREIGN KEY (`jurusan_id`) REFERENCES `jurusan` (`jurusan_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `mapel_tingkat_kelas`
--
ALTER TABLE `mapel_tingkat_kelas`
  ADD CONSTRAINT `mapel_tingkat_kelas_ibfk_1` FOREIGN KEY (`mapel_id`) REFERENCES `mata_pelajaran` (`mapel_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `mapel_tingkat_kelas_ibfk_2` FOREIGN KEY (`tingkat_kelas_id`) REFERENCES `tingkat_kelas` (`tingkat_kelas_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `nilai_siswa`
--
ALTER TABLE `nilai_siswa`
  ADD CONSTRAINT `nilai_siswa_ibfk_1` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`siswa_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `nilai_siswa_ibfk_2` FOREIGN KEY (`mapel_id`) REFERENCES `mata_pelajaran` (`mapel_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `nilai_siswa_ibfk_3` FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran` (`tahun_ajaran_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pelanggaran_siswa`
--
ALTER TABLE `pelanggaran_siswa`
  ADD CONSTRAINT `pelanggaran_siswa_ibfk_1` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`siswa_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `pelanggaran_siswa_ibfk_2` FOREIGN KEY (`guru_piket_id`) REFERENCES `guru` (`guru_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `pelanggaran_siswa_ibfk_3` FOREIGN KEY (`jenis_pelanggaran_id`) REFERENCES `jenis_pelanggaran` (`jenis_pelanggaran_id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pengumuman`
--
ALTER TABLE `pengumuman`
  ADD CONSTRAINT `pengumuman_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `presensi_siswa`
--
ALTER TABLE `presensi_siswa`
  ADD CONSTRAINT `presensi_siswa_ibfk_1` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal_pelajaran` (`jadwal_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `presensi_siswa_ibfk_2` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`siswa_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `presensi_siswa_kelas_ibfk` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`kelas_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `prestasi_murid`
--
ALTER TABLE `prestasi_murid`
  ADD CONSTRAINT `prestasi_murid_ibfk_1` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`siswa_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `siswa`
--
ALTER TABLE `siswa`
  ADD CONSTRAINT `siswa_ibfk_1` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`kelas_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `siswa_ibfk_2` FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran` (`tahun_ajaran_id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
