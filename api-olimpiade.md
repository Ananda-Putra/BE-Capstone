# API Olimpiade & Penjualan Buku

| | |
|---|---|
| **Base URL** | `http://localhost:8000/api` (ganti sesuai domain deploy) |
| **Format** | JSON (`Accept: application/json`). Upload file pakai `multipart/form-data` |
| **Auth** | Laravel Sanctum, header `Authorization: Bearer <token>` (token didapat dari `/register` atau `/login`) |
| **Role** | `guest` (tanpa login), `user`, `admin` (prefix `/admin`, middleware `auth:sanctum` + `role:admin`) |
| **Pagination** | Standar Laravel: `data`, `current_page`, `last_page`, `per_page`, `total`, dst |
| **Error validasi** | `422` standar Laravel: `{ "message": "...", "errors": { "field": ["..."] } }` |

Kode status umum: `401` belum login, `403` bukan pemilik data / bukan admin, `404` tidak ditemukan, `409` konflik, `422` validasi atau aturan bisnis gagal.

---

## 1. Auth & Akun

| Method | Path | Akses | Isi |
|---|---|---|---|
| POST | `/register` | Guest | Body: `name`, `email` (unik), `password` (min 8), `password_confirmation`, `phone` (opsional, max 20). Respons `201`: `{ user, token }`. Role otomatis `user` |
| POST | `/login` | Guest | Body: `email`, `password`. Respons: `{ user, token }`. Gagal: `422` `{ message: "Invalid credentials" }` |
| POST | `/logout` | User | Menghapus token yang sedang dipakai |
| GET | `/me` | User | `{ user: { id, name, email, phone, role } }` |
| PUT | `/me` | User | Body (semua opsional): `name`, `email` (unik, kecuali milik sendiri), `phone` |

## 2. Alamat

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/addresses` | User | Daftar alamat milik sendiri, alamat default di urutan pertama |
| POST | `/addresses` | User | Body: `label`, `penerima`, `no_hp`, `provinsi`, `kota`, `kecamatan`, `kode_pos`, `alamat_lengkap` (semua wajib), `is_default` (opsional, boolean). Alamat pertama otomatis jadi default. Respons `201` |
| PUT/PATCH | `/addresses/{id}` | User | Body sama seperti POST. `403` jika bukan milik sendiri |
| DELETE | `/addresses/{id}` | User | Jika yang dihapus default, alamat terbaru berikutnya jadi default |
| PATCH | `/addresses/{id}/default` | User | Jadikan alamat ini default |

## 3. Event (publik)

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/events` | Guest | Event selain `draft`, urut `tanggal_event` terbaru, 10 per halaman |
| GET | `/events/{slug}` | Guest | Detail event, `404` jika `draft` |

Tambahan field di respons: `poster_url`, `bisa_daftar` (true jika status `buka` dan sekarang berada di antara `pendaftaran_mulai` dan `pendaftaran_selesai`).

## 4. Pendaftaran Event & Pembayaran

| Method | Path | Akses | Isi |
|---|---|---|---|
| POST | `/events/{slug}/register` | User | Body: `nama_lengkap`, `asal_sekolah`, `nama_orang_tua`, `jenjang` (max 50), `no_whatsapp` (format `628xxxxxxxxx`, 7-12 digit setelah `628`). Lihat tabel respons di bawah |
| GET | `/registrations` | User | Riwayat pendaftaran milik sendiri (beserta `event`), 10 per halaman |
| GET | `/registrations/{id}` | User | Detail pendaftaran. `403` jika bukan milik sendiri |
| POST | `/registrations/{id}/pay` | User | Buat/ambil Snap token Midtrans. Respons: `{ snap_token, client_key, midtrans_order_id, expired_at }`. `422` jika tidak `menunggu_bayar` atau sudah kadaluarsa |
| GET | `/registrations/{id}/certificate` | User | Download sertifikat PDF. `404` jika belum tersedia |

Respons `POST /events/{slug}/register`:

| Kondisi | Status |
|---|---|
| Pendaftaran baru | `201` + data pendaftaran (kode `REG-001`, status `menunggu_bayar`) |
| Pernah batal/kadaluarsa, daftar ulang (baris lama dipakai lagi) | `200` |
| Sudah `lunas` di event ini | `409` |
| Masih `menunggu_bayar` dan belum kadaluarsa | `409` + `data` pendaftaran yang ada |
| Event tidak dibuka (status bukan `buka` / di luar periode) | `422` |

## 5. Buku (publik)

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/books` | Guest | Buku aktif, filter `?q=` (judul/penulis), terbaru dulu, 12 per halaman |
| GET | `/books/{slug}` | Guest | Detail buku, `404` jika tidak aktif |

Tambahan field: `cover_url`.

## 6. Keranjang

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/cart` | User | `{ items: [{ id, book_id, judul, slug, cover_url, harga, stok, qty, subtotal }], total }`. Total dihitung saat tampil |
| POST | `/cart` | User | Body: `book_id`, `qty` (min 1). Jika buku sudah ada di keranjang, qty **ditambahkan**. `422` jika melebihi stok. Respons `201` |
| PATCH | `/cart/{id}` | User | Body: `qty` (min 1), **mengganti** qty. `422` jika melebihi stok, `403` jika bukan milik sendiri |
| DELETE | `/cart/{id}` | User | Hapus item |

## 7. Checkout & Pesanan Buku

| Method | Path | Akses | Isi |
|---|---|---|---|
| POST | `/checkout` | User | Body: `address_id` (alamat milik sendiri). Keranjang jadi pesanan (kode `ODR-001`), stok dikurangi, keranjang dikosongkan. Respons `201` + `items.book`. `422` jika keranjang kosong, buku tidak tersedia, atau stok kurang |
| GET | `/orders` | User | Riwayat pesanan, 10 per halaman |
| GET | `/orders/{id}` | User | Detail pesanan + item. `403` jika bukan milik sendiri |
| POST | `/orders/{id}/pay` | User | Sama seperti bayar pendaftaran: `{ snap_token, client_key, midtrans_order_id, expired_at }` |
| POST | `/orders/{id}/cancel` | User | Hanya status `menunggu_bayar`; stok dikembalikan. Selain itu `422` |
| POST | `/orders/{id}/complete` | User | Konfirmasi pesanan diterima. Hanya dari `dikirim` ke `selesai`, selain itu `422` |

## 8. Juara & Webhook

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/juara` | Guest | Peserta yang sertifikatnya sudah digenerate (rank 1-30), filter `?event_id=`. Isi: `event`, `rank`, `nilai`, `nama_lengkap`, `asal_sekolah`, `jenjang` |
| POST | `/midtrans/notification` | Midtrans | Notifikasi pembayaran. Divalidasi lewat `signature_key`. Respons `{ message: "OK" }`, atau `403` jika signature tidak valid |

---

## Admin (prefix `/admin`)

### 9. Dashboard, Event & Peserta

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/admin/dashboard` | Admin | `total_user`, `total_event`, `pendaftar_lunas`, `pesanan_perlu_dikirim`, `pendapatan_event`, `pendapatan_buku` |
| GET | `/admin/events` | Admin | Semua event + `peserta_lunas`, filter `?status=`, 15 per halaman |
| POST | `/admin/events` | Admin | `multipart/form-data`. Wajib: `judul`, `deskripsi`, `harga` (integer min 0), `pendaftaran_mulai`, `pendaftaran_selesai` (setelah mulai), `tanggal_event`, `lokasi`, `status` (`draft`/`buka`/`tutup`/`selesai`). Opsional: `poster` (gambar, max 2 MB). `slug` dibuat otomatis dari judul. Respons `201` |
| GET | `/admin/events/{id}` | Admin | Detail + `peserta_lunas` |
| POST | `/admin/events/{id}` | Admin | **Update**: kirim `_method=PUT`. Semua field opsional |
| DELETE | `/admin/events/{id}` | Admin | `422` jika event sudah punya pendaftar (ubah status saja) |
| GET | `/admin/events/{id}/registrations` | Admin | Peserta per event. Filter `?status=`, `?q=` (nama/sekolah/kode), 20 per halaman |

### 10. Nilai & Ranking

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/admin/events/{id}/nilai` | Admin | Peserta `lunas` urut `paid_at`: `registration_id`, `kode`, `nama_lengkap`, `asal_sekolah`, `jenjang`, `paid_at`, `nilai`, `rank` |
| POST | `/admin/events/{id}/nilai` | Admin | Body: `registration_id`, `nilai` (0-100). Input atau ubah nilai satu peserta. Semua rank di event itu direset ke `null` |
| POST | `/admin/events/{id}/ranking` | Admin | Hitung ranking. `422` + `belum_dinilai` jika masih ada peserta lunas tanpa nilai. Respons: daftar nilai terbaru |

### 11. Sertifikat

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/admin/events/{id}/certificate-template` | Admin | Template event, plus `file_url`. `404` jika belum ada |
| POST | `/admin/events/{id}/certificate-template` | Admin | `multipart/form-data` (upsert, 1 template per event). `file` (jpg/jpeg/png, max 4 MB, wajib saat pertama kali), `name_x`, `name_y` (integer, satuan pt dari kiri atas), `font_family` (huruf/angka/spasi/`-`, max 50), `font_size` (8-200), `font_color` (`#RRGGBB`). `201` baru, `200` diperbarui |
| GET | `/admin/events/{id}/certificates` | Admin | Daftar sertifikat: `id`, `kode`, `nama_lengkap`, `url`, `generated_at` |
| POST | `/admin/events/{id}/certificates/generate` | Admin | Generate PDF untuk rank 1-30. Respons `{ message, jumlah }`. `422` jika template belum dibuat atau ranking belum dihitung |

### 12. Buku & Pesanan (Admin)

| Method | Path | Akses | Isi |
|---|---|---|---|
| GET | `/admin/books` | Admin | Semua buku (termasuk nonaktif), filter `?q=`, 15 per halaman |
| POST | `/admin/books` | Admin | `multipart/form-data`. Wajib: `judul`, `penulis`, `deskripsi`, `harga` (integer min 0), `stok` (integer min 0). Opsional: `cover` (gambar, max 2 MB), `is_active` (boolean). `slug` otomatis. Respons `201` |
| GET | `/admin/books/{id}` | Admin | Detail buku |
| POST | `/admin/books/{id}` | Admin | **Update**: kirim `_method=PUT`. Semua field opsional |
| DELETE | `/admin/books/{id}` | Admin | Soft delete, item buku itu dihapus dari semua keranjang |
| GET | `/admin/orders` | Admin | Filter `?status=`, `?q=` (kode/penerima), 20 per halaman |
| GET | `/admin/orders/{id}` | Admin | Detail pesanan + item + data user |
| PATCH | `/admin/orders/{id}/ship` | Admin | `dibayar` ke `dikirim`. Selain `dibayar` dapat `422` |

---

