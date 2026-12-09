# SportSpace – Platform Booking Lapangan Olahraga (Laravel + JWT + File Upload & Storage)

**SportSpace** adalah aplikasi web dan REST API pemesanan lapangan olahraga (Futsal, Badminton, Basket) berbasis **Laravel** yang dilengkapi dengan **autentikasi JWT**, **File Upload**, serta pemisahan **Public Storage** dan **Private File Storage**.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Penerapan Topik Utama](#penerapan-topik-utama)
  - [1. Autentikasi JWT](#1-autentikasi-jwt)
  - [2. File Upload](#2-file-upload)
  - [3. File Storage (Public vs Private)](#3-file-storage-public-vs-private)
- [Daftar Endpoint REST API](#daftar-endpoint-rest-api)
- [Screenshot Tampilan & Penerapan Topik](#screenshot-tampilan--penerapan-topik)
- [Instalasi & Menjalankan Project](#instalasi--menjalankan-project)
- [Pengujian (Testing)](#pengujian-testing)

---

## Fitur Utama

### Customer
- Registrasi, login, refresh token, dan logout (Web Session & API JWT).
- Melihat katalog dan detail lapangan beserta filter jenis olahraga & pencarian nama.
- Memperbarui profil serta mengunggah/mengganti foto avatar (dengan cropper interaktif pada halaman web).
- Membuat pemesanan lapangan dengan validasi jam bentrok, pencegahan lewat tengah malam, dan perhitungan total harga otomatis.
- Mengunggah, melihat, dan mengunduh bukti pembayaran secara aman.

### Admin
- Login khusus admin (validasi `role === 'admin'`).
- Dashboard ringkasan statistik booking (`pending`, `confirmed`, `cancelled`) dan total lapangan.
- CRUD data lapangan olahraga beserta upload/replace/hapus foto lapangan.
- Mengelola status booking customer beserta pengecekan bentrok jadwal saat reaktivasi booking `cancelled`.

---

## Penerapan Topik Utama

### 1. Autentikasi JWT
- Menggunakan package **`php-open-source-saver/jwt-auth`** dengan konfigurasi guard `api` (`driver: jwt`) pada `config/auth.php` dan konfigurasi TTL/blacklist pada `config/jwt.php`.
- Model `App\Models\User` mengimplementasikan `PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject` (`getJWTIdentifier()` dan custom claim `role` di `getJWTCustomClaims()`).
- **`App\Http\Middleware\JwtAuthMiddleware`** (alias `'api.jwt'` di `bootstrap/app.php`) mem-parsing dan memvalidasi Bearer token pada setiap request terproteksi, serta mengembalikan respons JSON konsisten (`401`) ketika token tidak ada, tidak valid, atau kedaluwarsa.
- **`App\Http\Middleware\JwtRoleMiddleware`** (alias `'jwt.role'`) membatasi akses endpoint admin hanya untuk user dengan `role = admin` (`403 Forbidden` jika bukan admin).
- **`App\Http\Controllers\Api\JwtAuthController`** menyediakan `/api/register`, `/api/login`, `/api/admin/login`, `/api/me`, `/api/refresh` (memperbarui token dalam masa `refresh_ttl` dan otomatis mem-blacklist token lama), dan `/api/logout` (mem-blacklist token aktif).

### 2. File Upload
Seluruh endpoint dan form upload menerapkan validasi berlapis sebelum file disimpan:
- **Foto Profil (`avatar`)** — `Api\ProfileController` & `AuthController`:
  - Validasi: `file`, `image`, `mimes:jpg,jpeg,png,webp`, `max:2048` (maksimal 2 MB).
  - Pada halaman web (`resources/views/auth/profile.blade.php` + `resources/views/layout/image-cropper.blade.php`), gambar dapat di-crop langsung di browser sebelum dikirim.
- **Foto Lapangan (`image`)** — `Api\CourtController` & `AdminController`:
  - Validasi: `file`, `image`, `mimes:jpg,jpeg,png,webp`, `max:2048`.
- **Bukti Pembayaran (`payment_proof`)** — `Api\PaymentProofController` & `Api\BookingController`:
  - Validasi: `file`, `mimes:jpg,jpeg,png,pdf`, `mimetypes:image/jpeg,image/png,application/pdf`, `max:2048`.
- Nama file asli dari pengguna tidak pernah digunakan; Laravel men-generate nama file acak (hash) melalui `Storage::putFile()`.

### 3. File Storage (Public vs Private)
Aplikasi memisahkan penyimpanan file berdasarkan tingkat sensitivitasnya (`config/filesystems.php`):

| Jenis File | Disk | Lokasi Penyimpanan | Cara Akses |
| :--- | :--- | :--- | :--- |
| Avatar Profil (`avatars/`) | `public` | `storage/app/public/avatars` | URL publik `/storage/avatars/...` (via `php artisan storage:link`) |
| Foto Lapangan (`courts/`) | `public` | `storage/app/public/courts` | URL publik `/storage/courts/...` (fallback `/images/court.jpg`) |
| Bukti Pembayaran (`payment-proofs/`) | `local` (private) | `storage/app/private/payment-proofs` | **Hanya** lewat endpoint controller ber-JWT (`/api/bookings/{id}/payment-proof`) |

Keamanan dan kebersihan storage yang diterapkan:
- **Proteksi Private Storage**: Bukti pembayaran tidak berada di `storage/app/public`, sehingga tidak dapat diakses langsung lewat URL `/storage/...`. Controller (`PaymentProofController`) memverifikasi JWT, kepemilikan booking (atau `role === 'admin'`), path traversal (`pathAman()`), dan mengirim header `X-Content-Type-Options: nosniff` serta `Cache-Control: private, no-store, max-age=0`.
- **Anti-Orphan & Safe Replacement**:
  - `App\Support\PublicFileStorage` menyimpan file baru terlebih dahulu, memperbarui database, lalu menghapus file lama (atau menghapus file baru jika simpan DB gagal).
  - Pada `Api\BookingController::store()` (dengan transaksi & `lockForUpdate()`) dan `Api\PaymentProofController::upload()`, file dibersihkan otomatis apabila transaksi booking bentrok atau gagal disimpan.
  - Penghapusan lapangan (`Court::hapusBersamaFile()`) ikut menghapus foto lapangan di disk `public` sekaligus seluruh file `payment_proof` di disk `local` milik booking yang ikut terhapus oleh cascade.

---

## Daftar Endpoint REST API

### Public & JWT Auth
| Method | Endpoint | Keterangan | Auth |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/register` | Registrasi customer baru + JWT token | Public |
| `POST` | `/api/login` | Login user + JWT token | Public |
| `POST` | `/api/admin/login` | Login khusus admin + JWT token | Public |
| `POST` | `/api/refresh` | Refresh JWT token (blacklist token lama) | Bearer Token |
| `GET` | `/api/me` | Profil user dari JWT aktif | `api.jwt` |
| `POST` | `/api/logout` | Logout & blacklist JWT token | `api.jwt` |
| `GET` | `/api/courts` | Daftar lapangan (`?sport=&q=`) | Public |
| `GET` | `/api/courts/{id}` | Detail lapangan | Public |

### Profile, Booking & Payment Proof (Customer)
| Method | Endpoint | Keterangan | Auth |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/profile` | Lihat profil & `avatar_url` | `api.jwt` |
| `POST` | `/api/profile` | Update nama & upload/ganti `avatar` (`multipart/form-data`) | `api.jwt` |
| `GET` | `/api/bookings` | Riwayat booking milik user login | `api.jwt` |
| `POST` | `/api/bookings` | Buat booking (opsional `payment_proof`) | `api.jwt` |
| `GET` | `/api/bookings/{id}` | Detail booking milik sendiri | `api.jwt` |
| `POST` | `/api/bookings/{id}/payment-proof` | Upload / ganti `payment_proof` (`jpg/png/pdf`) | `api.jwt` |
| `GET` | `/api/bookings/{id}/payment-proof` | Preview inline bukti pembayaran (owner/admin) | `api.jwt` |
| `GET` | `/api/bookings/{id}/payment-proof/download` | Unduh bukti pembayaran (owner/admin) | `api.jwt` |

### Admin
| Method | Endpoint | Keterangan | Auth |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/admin/dashboard` | Statistik & booking terbaru | `api.jwt`, `jwt.role:admin` |
| `GET` | `/api/admin/bookings` | Daftar semua booking (`?status=`) | `api.jwt`, `jwt.role:admin` |
| `GET` | `/api/admin/bookings/{id}` | Detail booking | `api.jwt`, `jwt.role:admin` |
| `PATCH` | `/api/admin/bookings/{id}/status` | Ubah status (`pending`/`confirmed`/`cancelled`) | `api.jwt`, `jwt.role:admin` |
| `POST` | `/api/admin/courts` | Tambah lapangan + upload `image` | `api.jwt`, `jwt.role:admin` |
| `POST`/`PUT` | `/api/admin/courts/{id}` | Update lapangan + ganti `image` | `api.jwt`, `jwt.role:admin` |
| `DELETE` | `/api/admin/courts/{id}` | Hapus lapangan beserta file terkait | `api.jwt`, `jwt.role:admin` |

---

## Screenshot Tampilan & Penerapan Topik

### A. Tampilan Web Aplikasi

#### 1. Halaman Utama & Katalog Lapangan
![Halaman Utama & Daftar Lapangan](docs/screenshots/web-home.png)

#### 2. Form Pemesanan & Riwayat Booking Customer
![Form Booking & My Booking](docs/screenshots/web-booking.png)

#### 3. Pengaturan Profil & Upload/Crop Avatar (Public Storage)
![Pengaturan Profil & Upload Avatar](docs/screenshots/web-profile-avatar.png)

#### 4. Dashboard & Kelola Lapangan Admin (Upload Foto Lapangan)
![Admin Kelola Lapangan](docs/screenshots/web-admin-courts.png)

#### 5. Kelola Status Booking Admin
![Admin Kelola Booking](docs/screenshots/web-admin-bookings.png)

---

### B. Penerapan Topik (JWT, File Upload & File Storage)

#### 1. Autentikasi JWT (`/api/login`, `/api/me`, `/api/refresh`, `/api/logout`)
![Pengujian JWT Auth](docs/screenshots/api-jwt-auth.png)

#### 2. Upload Avatar / Foto Lapangan ke Public Storage (`/storage/...`)
![Upload Public Storage](docs/screenshots/api-public-upload.png)

#### 3. Upload Bukti Pembayaran ke Private Storage (`/api/bookings/{id}/payment-proof`)
![Upload Bukti Pembayaran Private Storage](docs/screenshots/api-payment-proof-upload.png)

#### 4. Akses Terkontrol Private Storage
- **Berhasil (`200 OK`) — Menggunakan JWT Bearer Token pemilik booking / admin:**

![Akses Private Storage Berhasil](docs/screenshots/api-payment-proof-access.png)

- **Ditolak (`401 Unauthorized`) — Tanpa token JWT (`No Auth`):**

![Akses Private Storage Ditolak Tanpa Token](docs/screenshots/api-payment-proof-access-401.png)

---

## Instalasi & Menjalankan Project

1. **Clone repository & masuk ke direktori project:**
   ```bash
   git clone <url-repository-github-anda>
   cd SportSpace-Laravel
   ```

2. **Install dependency PHP:**
   ```bash
   composer install
   ```

3. **Salin file environment & generate key:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   php artisan jwt:secret
   ```
   Sesuaikan konfigurasi database (`DB_*`) di `.env` (MySQL atau SQLite).

4. **Jalankan migrasi & seeder database:**
   ```bash
   php artisan migrate --seed
   ```
   Akun admin default dari `DatabaseSeeder`:
   - Email: `admin@sportspace.com`
   - Password: `Admin@1234`

5. **Buat symbolic link untuk public storage:**
   ```bash
   php artisan storage:link
   ```

6. **Jalankan server lokal:**
   ```bash
   php artisan serve
   ```
   Aplikasi dapat diakses di `http://127.0.0.1:8000`.

---

## Pengujian (Testing)

Pastikan ekstensi PHP `pdo_sqlite` aktif di `php.ini` (digunakan oleh konfigurasi `phpunit.xml` in-memory SQLite), lalu jalankan:

```bash
php artisan test
```

Suite pengujian mencakup:
- `tests/Feature/AdminApiTest.php` — dashboard admin, kelola booking, validasi status, reaktivasi bentrok, dan proteksi role JWT.
- `tests/Feature/BookingApiTest.php` — pembuatan booking, perhitungan harga, deteksi jadwal bentrok, isolasi data antar customer.
- `tests/Feature/PaymentProofApiTest.php` — upload bukti pembayaran ke private storage, validasi MIME/ukuran, pembersihan file lama & file yatim, akses/unduh ber-JWT, dan pencegahan path traversal.
