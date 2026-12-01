# 🍱 Sistem Basis Data & Aplikasi Web Manajemen Katering — Dapur Sugu

**Proyek Fase 4 — Mata Kuliah Basis Data (KOM2206)**  
**IPB University** | **Paralel 5 — Kelompok 11**

[![Live Demo](https://img.shields.io/badge/Live_Demo-Railway-0B0D0E?style=for-the-badge&logo=railway&logoColor=white)](https://dapur-sugu-production.up.railway.app)
![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Database-316192?style=for-the-badge&logo=postgresql&logoColor=white)

---

## 🌐 Akses Aplikasi Live

Aplikasi web Dapur Sugu telah di-deploy dan dapat diakses secara langsung melalui tautan berikut:  
👉 **[https://dapur-sugu-production.up.railway.app](https://dapur-sugu-production.up.railway.app)**

---

## 👥 Anggota Kelompok 11 (Paralel 5)

| No | Nama Lengkap | NIM |
| :---: | :--- | :---: |
| 1 | **Nasya Pavita Kirana** | `M0401251035` |
| 2 | **Muhammad Edo Aditya** | `M0401251075` |
| 3 | **Jovan Darius Gonza** | `M0401251118` |

---

## 📌 Deskripsi Proyek

**Dapur Sugu** merupakan usaha kuliner yang berfokus pada penyediaan layanan katering dalam skala kecil maupun besar dengan mayoritas pelanggan melakukan pemesanan berulang (*repeat order*). Aplikasi web ini dibangun untuk menggantikan pencatatan manual berbasis pesan singkat menjadi **Sistem Manajemen Pemesanan dan Pengiriman Katering Terintegrasi** berbasis basis data relasional PostgreSQL.

### Proses Bisnis Utama yang Diimplementasikan
1. **Manajemen Pelanggan & Member:** Pencatatan identitas pelanggan umum dan member terdaftar beserta kode member, poin loyalitas, serta persentase diskon otomatis.
2. **Pengelolaan Katalog Menu:** Pendataan daftar menu katering, kategori hidangan, dan harga satuan.
3. **Pemesanan Katering (*Order & Detail Pesanan*):** Pencatatan transaksi pesanan multi-item, kalkulasi subtotal dan total harga setelah diskon member, serta pembaruan status pesanan (`Pending`, `Diproses`, `Dikirim`, `Selesai`, `Batal`).
4. **Pengelolaan Pengiriman & Kurir:** Penugasan staf kurir, pencatatan jadwal keberangkatan, serta pemantauan status pengiriman hingga diterima pelanggan.

---

## ⚙️ Fitur CRUD & Pemetaan Tabel Basis Data

Aplikasi ini mengimplementasikan operasi **Create, Read, Update, dan Delete (CRUD)** yang terhubung langsung ke skema relasional `dapur_sugu`:

| Modul / Fitur | Operasi | Tabel Basis Data Terkait | Keterangan Fungsionalitas |
| :--- | :---: | :--- | :--- |
| **Keanggotaan Member** | `CRUD` | `PELANGGAN`, `MEMBER`, `PELANGGAN_UMUM` | Registrasi pelanggan/member baru, melihat daftar member & diskon, memperbarui profil, serta menghapus data. |
| **Katalog Menu** | `CRUD` | `MENU` | Menambah varian menu baru, menampilkan daftar menu & harga, mengubah detail/harga menu, serta menghapus menu. |
| **Pesanan Katering** | `CRUD` | `PESANAN`, `DETAIL_PESANAN` | Membuat pesanan multi-item baru, meninjau rincian item pesanan, memperbarui status pengerjaan, serta membatalkan/menghapus pesanan. |
| **Pengiriman & Kurir** | `CRU` | `PENGIRIMAN` | Mengatur jadwal kirim dan kurir pengantar, memantau daftar pengiriman, serta memperbarui status pengiriman. |

---

## 🛠️ Teknologi yang Digunakan

* **Backend & Frontend:** PHP 8.2 (Native), HTML5, CSS3
* **Basis Data:** PostgreSQL (Normalisasi hingga 3NF dengan integritas *Primary Key*, *Foreign Key*, `UNIQUE`, `CHECK`, dan `DEFAULT`)
* **Deployment & Cloud Hosting:** Railway (Web Service + Managed PostgreSQL)

---

## 🚀 Cara Menjalankan di Lingkungan Lokal (Localhost)

### 1. Prasyarat
* **XAMPP / Laragon** dengan PHP 8.x (pastikan ekstensi `pgsql` dan `pdo_pgsql` aktif di `php.ini`)
* **PostgreSQL** & klien basis data (**pgAdmin** atau **DBeaver**)

### 2. Setup Basis Data
1. Buat basis data baru di PostgreSQL dengan nama `dapur_sugu`:
   ```sql
   CREATE DATABASE dapur_sugu;
   ```
2. Jalankan skrip SQL **`dapur_sugu.sql`** pada basis data `dapur_sugu` melalui DBeaver atau pgAdmin untuk membentuk seluruh tabel, *constraint*, dan data awal.

### 3. Konfigurasi Koneksi (`db.php`)
Sesuaikan kredensial PostgreSQL lokal pada berkas `db.php` (atau gunakan *environment variables*):
```php
<?php
$host     = getenv('PGHOST')     ?: 'localhost';
$port     = getenv('PGPORT')     ?: '5432';
$dbname   = getenv('PGDATABASE') ?: 'dapur_sugu';
$user     = getenv('PGUSER')     ?: 'postgres';
$password = getenv('PGPASSWORD') ?: 'postgres';

$conn = pg_connect("host=$host port=$port dbname=$dbname user=$user password=$password");
if (!$conn) {
    die("Koneksi ke database PostgreSQL gagal: " . pg_last_error());
}
?>
```

### 4. Jalankan Server Web
1. Salin seluruh berkas proyek ke dalam direktori `htdocs/dapur_sugu`.
2. Nyalakan modul **Apache** pada XAMPP Control Panel.
3. Buka peramban dan akses **`http://localhost/dapur_sugu/`**.

---

## 📂 Struktur Direktori Proyek

```text
dapur-sugu/
├── index.php          # Halaman utama dashboard & operasi CRUD terintegrasi
├── db.php             # Konfigurasi koneksi PostgreSQL (mendukung env Railway & localhost)
├── style.css          # Tampilan antarmuka pengguna
├── dapur_sugu.sql     # Skrip DDL & DML basis data PostgreSQL
├── Dockerfile         # Konfigurasi container deployment Railway
└── README.md          # Dokumentasi repositori
```
