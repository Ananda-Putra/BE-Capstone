# API Olimpiade Yayasan

Base URL: `/api/v1` · Format JSON, field `snake_case` · Auth: `Authorization: Bearer <token>` · Role: `user`, `admin` (admin event & admin yayasan sama-sama `admin`) · Waktu: ISO 8601 UTC

**Response**
- Sukses: `{ "success": true, "message": "OK", "data": ... }` (list ditambah `meta`: `page`, `limit`, `total`, `total_pages`)
- Gagal: `{ "success": false, "message": "...", "errors": [...] }`
- Kode: `200/201` ok · `400` salah request · `401` belum login · `403` bukan haknya · `404` tidak ada · `409` konflik (kuota penuh, stok kurang, sudah dibayar, dll.) · `422` validasi / aturan bisnis

Akses: umum = guest boleh · login = user atau admin · user = khusus user · admin = khusus admin · webhook = dipanggil Midtrans

## Auth & Profil
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/auth/register` | umum | `name`, `email`, `password`, `phone` → role default `user` |
| POST | `/auth/login` | umum | `email`, `password` → `token`, `user`, `redirect` (admin ke dashboard) |
| POST | `/auth/logout` | login | keluar |
| GET | `/auth/me` | login | data user + `roles` |
| POST | `/auth/verify-email` | umum | `token` → isi `email_verified_at` |
| POST | `/auth/forgot-password` | umum | `email` |
| POST | `/auth/reset-password` | umum | `token`, `password` |
| GET | `/profile` | login | data profil |
| PUT | `/profile` | login | `name`, `phone` |
| PATCH | `/profile/password` | login | `current_password`, `new_password` |

## Alamat
| | Path | Akses | Isi |
|---|---|---|---|
| GET | `/addresses` | login | daftar alamat milik sendiri |
| POST | `/addresses` | login | `recipient_name`, `phone`, `province`, `city`, `district`, `postal_code`, `address_detail`, `courier_destination_code`, opsional `is_default` |
| PUT | `/addresses/:id` | login | ubah alamat |
| PATCH | `/addresses/:id/default` | login | jadikan default (hanya 1 default per user) |
| DELETE | `/addresses/:id` | login | hapus |

## Event
| | Path | Akses | Isi |
|---|---|---|---|
| GET | `/events` | umum | query `q`, `education_level`, `status`, `page`, `limit` (guest hanya lihat `published`/`closed`/`completed`) |
| GET | `/events/:slug` | umum | detail + `remaining_quota`, `is_registration_open` |
| GET | `/events/:slug/winners` | umum | daftar juara (tampil setelah `announcement_date`) |
| POST | `/events` | admin | `name`, `description`, `education_level`, `start_date`, `end_date`, `registration_start`, `registration_end`, `quota`, `registration_fee`, opsional `slug`, `status` |
| PUT | `/events/:id` | admin | ubah data event |
| PATCH | `/events/:id/status` | admin | `status` |
| DELETE | `/events/:id` | admin | hapus (hanya `draft` & belum ada pendaftar) |

Status event: `draft` → `published` → `closed` → `completed`. Bisa `cancelled` dari status mana pun sebelum `completed`.

## Pendaftaran Event
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/events/:id/registrations` | user | `participant_name`, `participant_email`, `participant_phone`, `school_name`, `education_level` → `registration_number`, status `pending_payment` |
| GET | `/registrations` | login | user: miliknya, admin: semua; query `event_id`, `status`, `q`, `page`, `limit` |
| GET | `/registrations/:id` | login | detail + event + pembayaran |
| POST | `/registrations/:id/cancel` | user | batal (hanya `pending_payment`) |
| PATCH | `/registrations/:id/status` | admin | `status` (koreksi manual) |
| GET | `/events/:id/registrations/export` | admin | unduh daftar pendaftar `format=csv` untuk presensi |

Status pendaftaran: `pending_payment` → (dibayar) `confirmed`. Gagal/kedaluwarsa/dibatalkan → `cancelled`.

## Spreadsheet (admin)
| | Path | Akses | Isi |
|---|---|---|---|
| PUT | `/events/:id/spreadsheet` | admin | `spreadsheet_id`, `spreadsheet_url`, `worksheet_name`, `is_active` |
| GET | `/events/:id/spreadsheet` | admin | integrasi event + `spreadsheet_url` untuk redirect |
| GET | `/events/:id/spreadsheet/logs` | admin | log sinkron, query `sync_status`, `page`, `limit` |
| POST | `/registrations/:id/sync` | admin | ulang sinkron 1 pendaftar |

Sinkron: pembayaran valid → pendaftar masuk ke spreadsheet event (1 event = 1 spreadsheet). Status log `pending` → `success` / `failed`, gagal dicoba ulang otomatis.

## Juara & Sertifikat
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/events/:id/winners` | admin | `registration_id`, `rank`, `announcement_date` |
| GET | `/events/:id/winners/manage` | admin | daftar juara untuk pengelolaan |
| PUT | `/winners/:id` | admin | ubah `rank` / `announcement_date` |
| DELETE | `/winners/:id` | admin | hapus juara |
| PUT | `/events/:id/certificate-templates/:type` | admin | upload template PDF (`multipart`, field `file`); `:type` = `participation`/`winner` |
| GET | `/events/:id/certificate-templates` | admin | daftar template event |
| POST | `/events/:id/certificates/issue` | admin | `certificate_type` → buat PDF massal dari template |
| GET | `/certificates` | user | sertifikat milik sendiri |
| GET | `/certificates/:id/download` | user | unduh PDF (hanya pemilik) |

Nama peserta dicetak di tengah, di bawah keterangan juara / ikut serta. Penerbitan massal aman diulang (sertifikat yang sudah ada dilewati).

## Buku
| | Path | Akses | Isi |
|---|---|---|---|
| GET | `/books` | umum | query `q`, `min_price`, `max_price`, `sort`, `page`, `limit` (hanya `is_active`) |
| GET | `/books/:slug` | umum | detail buku |
| GET | `/books/manage` | admin | semua buku termasuk nonaktif |
| POST | `/books` | admin | `title`, `description`, `price`, `weight_grams`, `stock`, opsional `slug`, `image` (`multipart`), `is_active` |
| PUT | `/books/:id` | admin | ubah buku / stok |
| DELETE | `/books/:id` | admin | hapus (jika pernah dipesan → `is_active = false`) |

## Keranjang
| | Path | Akses | Isi |
|---|---|---|---|
| GET | `/cart` | user | item, `subtotal`, `total_weight_grams` |
| POST | `/cart/items` | user | `book_id`, `quantity` |
| PATCH | `/cart/items/:id` | user | `quantity` |
| DELETE | `/cart/items/:id` | user | hapus item |
| DELETE | `/cart` | user | kosongkan keranjang |

## Ongkir (RajaOngkir, berat + tujuan)
| | Path | Akses | Isi |
|---|---|---|---|
| GET | `/shipping/destinations?q=` | user | cari tujuan → `courier_destination_code`, `label` |
| POST | `/shipping/quotes` | user | `address_id`, `couriers` → daftar `courier_code`, `service_code`, `shipping_cost`, `total_weight_grams`, `expires_at`, `id` |

Berat dihitung server dari keranjang, tarif mengikuti kurir asli. Pilihan kurir/layanan bisa disesuaikan nanti.

## Pesanan Buku
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/orders` | user | `address_id`, `shipping_quote_id` → `order_number`, `total_amount`, `expires_at` |
| GET | `/orders` | login | user: miliknya, admin: semua; query `status`, `q`, `from`, `to`, `page`, `limit` |
| GET | `/orders/:id` | login | detail + item + pembayaran + pengiriman |
| POST | `/orders/:id/cancel` | user | batal (hanya `pending_payment`), stok dikembalikan |
| PATCH | `/orders/:id/status` | admin | `status` |

Status pesanan: `pending_payment` → (dibayar) `processing` → `shipped` → `completed`. Gagal/kedaluwarsa/dibatalkan → `cancelled`.

## Pengiriman (admin)
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/orders/:id/shipment` | admin | `courier_code`, `service_code`, `tracking_number` (order harus `processing`) |
| PATCH | `/shipments/:id` | admin | `status` (`pending`/`shipped`/`delivered`/`returned`), `tracking_number` |

`shipped` → `shipped_at` terisi, order `shipped`. `delivered` → `delivered_at` terisi, order `completed`.

## Pembayaran
| | Path | Akses | Isi |
|---|---|---|---|
| POST | `/payments/midtrans` | user | `registration_id` **atau** `order_id` → `amount`, `expires_at`, `snap_token`, `redirect_url` |
| POST | `/payments/midtrans/notification` | webhook | notifikasi Midtrans |
| GET | `/payments/whatsapp-link` | user | query `registration_id` / `order_id` → `whatsapp_url` (pesan terisi otomatis) |
| GET | `/payments/:id` | login | detail (user: miliknya) |
| GET | `/payments` | admin | query `status`, `payment_method`, `from`, `to`, `page`, `limit` |
| POST | `/payments` | admin | buat pembayaran WhatsApp: `registration_id` / `order_id`, `amount` |
| POST | `/payments/:id/confirm` | admin | konfirmasi pembayaran WhatsApp |
| POST | `/payments/:id/cancel` | admin | batalkan |

Status pembayaran: `pending` → `paid` / `expired` / `cancelled` / `failed`.

Webhook Midtrans: `settlement`/`capture` → `paid` · `expire` → `expired` · `cancel` → `cancelled` · `deny` → `failed`.

## Pengguna (admin)
| | Path | Isi |
|---|---|---|
| GET | `/users` | query `q`, `status`, `role`, `page`, `limit` |
| PATCH | `/users/:id/status` | `status` (`active`/`inactive`/`suspended`) |
| PUT | `/users/:id/roles` | `role_ids: [..]` |

## Dashboard (admin)
| | Path | Isi |
|---|---|---|
| GET | `/dashboard` | query `from`, `to`, `event_id` → ringkasan (total pendaftar, pendapatan event, pendapatan buku, pembayaran pending) + data grafik (pendaftar per hari, per event, pendapatan per bulan, buku terlaris) |

## Aturan penting
1. Event **selalu berbayar**. Pendaftar wajib punya akun (login); guest hanya boleh melihat event, buku, dan juara.
2. Pendaftaran hanya bisa saat event `published` dan di antara `registration_start`–`registration_end`; kuota menghitung `pending_payment` + `confirmed`; satu user satu pendaftaran aktif per event.
3. Batas bayar **2 jam** (`expires_at`) untuk semua pembayaran (Midtrans & WhatsApp), lewat itu otomatis `expired` dan pendaftaran/pesanan jadi `cancelled`.
4. Pembayaran WhatsApp dibuat dan dikonfirmasi admin. Biaya transaksi Midtrans ditanggung pembeli (masuk ke `amount`).
5. Satu pembayaran untuk **salah satu** target: `registration_id` atau `order_id`.
6. Stok buku dikurangi saat order dibuat dan dikembalikan jika order batal/kedaluwarsa. Semua perubahan stok dalam transaksi dan tidak boleh negatif.
7. Ongkir dan total **dihitung di server**, angka dari client tidak dipakai. `shipping_quote` harus masih berlaku saat checkout.
8. Order menyimpan snapshot alamat, judul, harga, dan berat buku saat beli.
9. Webhook Midtrans diverifikasi signature-nya dan aman dipanggil berulang.
10. Tidak ada verifikasi dokumen dan tidak ada scan tiket; di lokasi peserta cukup menyebut nama, presensi pakai daftar hasil export.
11. Sertifikat berformat PDF dari template panitia; peserta langsung bisa mengunduh setelah admin menerbitkan.
12. Job terjadwal: expire pembayaran & pesanan, retry sinkron spreadsheet, hapus `shipping_quotes` kedaluwarsa.
