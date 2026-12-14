**PRODUCT REQUIREMENTS\
DOCUMENT**

**Backend Sistem Pemesanan Hotel**

*Spesifikasi produk, kebutuhan fungsional, arsitektur teknis,\
model data, API, keamanan, dan rencana implementasi*

Versi 1.0 \| 14 Desember 2026\
Status: Draft untuk validasi teknis\
Baseline stack: Laravel Go-style backend + MySQL (kompatibilitas driver
wajib divalidasi)

# Kontrol Dokumen

  -----------------------------------------------------------------------
  **Atribut**                         **Detail**
  ----------------------------------- -----------------------------------
  Nama dokumen                        PRD Backend Sistem Pemesanan Hotel

  Versi                               1.0

  Tanggal                             14 Desember 2026

  Status                              Draft

  Target pembaca                      Backend engineer, frontend
                                      engineer, product owner, QA, DevOps

  Asumsi stack                        Laravel Go sebagai kandidat
                                      backend; MySQL sebagai kandidat
                                      database; Redis opsional untuk
                                      cache dan lock
  -----------------------------------------------------------------------

# 1. Ringkasan Produk

Sistem Pemesanan Hotel adalah backend untuk mengelola katalog hotel,
tipe kamar, ketersediaan kamar, harga, pemesanan, pembayaran,
pembatalan, dan operasional admin. Backend menyediakan REST API yang
dapat digunakan oleh aplikasi web, mobile, atau dashboard internal.

Dokumen ini berfokus pada rancangan backend dan kontrak API. Antarmuka
pengguna tidak termasuk implementasi utama, tetapi kebutuhan frontend
dicantumkan sebagai konsumen API.

# 2. Tujuan dan Metrik Keberhasilan

-   Pengguna dapat mencari hotel berdasarkan lokasi, tanggal menginap,
    jumlah tamu, dan tipe kamar.

-   Sistem mencegah double booking pada inventori kamar yang sama.

-   Pengguna dapat membuat, membayar, melihat, dan membatalkan pemesanan
    sesuai kebijakan.

-   Admin dapat mengelola hotel, kamar, tarif, inventori, reservasi, dan
    status pembayaran.

-   Seluruh perubahan penting memiliki audit trail dan dapat ditelusuri.

  -------------------------------------------------------------------------
  **Metrik**              **Target awal MVP**     **Cara ukur**
  ----------------------- ----------------------- -------------------------
  Keberhasilan pencarian  ≥ 99% request valid     Log API dan monitoring
                          menghasilkan respons    

  Pencegahan double       0 pemesanan             Integration/concurrency
  booking                 terkonfirmasi melebihi  test
                          inventori               

  Waktu respons API       P95 ≤ 500 ms untuk      APM/load test
                          endpoint baca, di luar  
                          provider eksternal      

  Keandalan               ≥ 99,5% selama periode  Uptime monitoring
                          evaluasi MVP            

  Konsistensi pembayaran  Webhook diproses        Payment reconciliation
                          idempotent              test
  -------------------------------------------------------------------------

# 3. Ruang Lingkup

## 3.1 In Scope (MVP)

-   Autentikasi dan otorisasi pengguna serta admin.

-   Manajemen hotel, fasilitas, lokasi, foto, tipe kamar, kapasitas, dan
    kebijakan.

-   Pencarian hotel dan pengecekan ketersediaan berdasarkan tanggal.

-   Manajemen tarif dan inventori kamar per tanggal.

-   Pembuatan reservasi dengan batas waktu pembayaran (temporary hold).

-   Integrasi payment gateway melalui adapter/provider interface.

-   Webhook pembayaran, konfirmasi reservasi, pembatalan, dan refund
    dasar.

-   Riwayat pemesanan pengguna dan dashboard operasional admin.

-   Notifikasi email dasar dan audit log.

## 3.2 Out of Scope (MVP)

-   Program loyalitas, kupon kompleks, membership, dan referral.

-   Dynamic pricing berbasis AI atau demand forecasting.

-   Multi-currency dan multi-bahasa penuh.

-   Integrasi channel manager/OTA eksternal.

-   Aplikasi mobile native dan sistem point-of-sale hotel.

-   Split payment, cicilan, dan pembayaran di properti.

# 4. Persona dan Hak Akses

  -----------------------------------------------------------------------
  **Aktor**               **Kebutuhan**           **Hak akses utama**
  ----------------------- ----------------------- -----------------------
  Guest                   Menjelajah hotel dan    Baca katalog,
                          mengecek ketersediaan   pencarian, detail hotel

  Customer                Membuat dan mengelola   Guest + reservasi
                          pemesanan sendiri       sendiri, pembayaran,
                                                  pembatalan

  Hotel Staff             Mengelola operasional   Inventori, reservasi,
                          hotel yang ditugaskan   check-in/out sesuai
                                                  izin

  Admin                   Mengelola seluruh       CRUD katalog, tarif,
                          platform                inventori, pengguna,
                                                  laporan

  System/Payment Provider Mengirim status         Endpoint webhook
                          transaksi               terbatas dan
                                                  tervalidasi
  -----------------------------------------------------------------------

# 5. Alur Bisnis Utama

## 5.1 Alur Pemesanan

1.  Customer mengirim kriteria pencarian: lokasi, check-in, check-out,
    jumlah kamar, dan tamu.

2.  Backend mengembalikan hotel dan tipe kamar yang memiliki inventori
    sesuai tanggal.

3.  Customer memilih tipe kamar dan mengirim permintaan pembuatan
    reservasi.

4.  Backend memvalidasi ulang harga, kebijakan, kapasitas, dan inventori
    di dalam transaksi database.

5.  Backend membuat booking berstatus PENDING_PAYMENT dan menahan
    inventori sampai batas waktu tertentu.

6.  Backend membuat payment intent melalui payment adapter dan
    mengembalikan instruksi pembayaran.

7.  Payment provider mengirim webhook. Backend memverifikasi signature
    dan memproses event secara idempotent.

8.  Jika pembayaran valid, booking menjadi CONFIRMED. Jika gagal atau
    hold kedaluwarsa, inventori dilepas.

9.  Customer menerima notifikasi dan dapat melihat voucher/nomor
    reservasi.

## 5.2 Alur Pembatalan

-   Customer meminta pembatalan; backend memeriksa pemilik booking,
    status, waktu, dan cancellation policy.

-   Jika memenuhi syarat, booking menjadi CANCELLATION_PENDING atau
    CANCELLED sesuai alur refund.

-   Refund diproses melalui provider dan statusnya dicatat terpisah dari
    status booking.

-   Inventori hanya dikembalikan sesuai aturan bisnis dan status
    reservasi yang sah.

# 6. Kebutuhan Fungsional

  -----------------------------------------------------------------------
  **ID**                  **Modul**               **Kebutuhan**
  ----------------------- ----------------------- -----------------------
  FR-01                   Autentikasi             Register, login,
                                                  logout, refresh
                                                  token/session, reset
                                                  password, verifikasi
                                                  email.

  FR-02                   Profil pengguna         Melihat dan memperbarui
                                                  profil serta data
                                                  kontak.

  FR-03                   Katalog hotel           Admin membuat,
                                                  mengubah, mengarsipkan
                                                  hotel, fasilitas, foto,
                                                  dan lokasi.

  FR-04                   Tipe kamar              Admin mengelola
                                                  kapasitas, deskripsi,
                                                  fasilitas, dan jumlah
                                                  unit kamar.

  FR-05                   Tarif                   Admin mengatur harga
                                                  per tipe kamar dan
                                                  tanggal, termasuk
                                                  aturan minimum stay.

  FR-06                   Inventori               Sistem mengelola jumlah
                                                  unit tersedia per tipe
                                                  kamar per tanggal.

  FR-07                   Pencarian               Filter lokasi, tanggal,
                                                  tamu, jumlah kamar,
                                                  rentang harga, rating,
                                                  dan fasilitas.

  FR-08                   Reservasi               Customer membuat
                                                  booking; backend
                                                  membuat snapshot harga
                                                  dan kebijakan.

  FR-09                   Pembayaran              Membuat payment intent,
                                                  menerima webhook, dan
                                                  menyimpan transaksi.

  FR-10                   Pembatalan              Memvalidasi kebijakan
                                                  dan mencatat refund
                                                  bila berlaku.

  FR-11                   Riwayat                 Customer melihat daftar
                                                  dan detail booking
                                                  miliknya.

  FR-12                   Operasional             Staff/admin melihat
                                                  reservasi dan
                                                  memperbarui status
                                                  check-in/check-out.

  FR-13                   Notifikasi              Mengirim email untuk
                                                  booking, pembayaran,
                                                  pembatalan, dan
                                                  perubahan penting.

  FR-14                   Audit                   Mencatat aktor, aksi,
                                                  objek, waktu, dan
                                                  metadata perubahan
                                                  penting.

  FR-15                   Laporan                 Admin melihat ringkasan
                                                  booking, pendapatan
                                                  tercatat, okupansi, dan
                                                  pembatalan.
  -----------------------------------------------------------------------

# 7. Aturan Bisnis Kritis

-   Tanggal check-out harus setelah tanggal check-in. Rentang menginap
    menggunakan konvensi \[check-in, check-out), sehingga malam
    check-out tidak dihitung sebagai malam inap.

-   Semua tanggal menginap disimpan sebagai DATE berdasarkan zona waktu
    properti; timestamp sistem disimpan dalam UTC.

-   Kapasitas kamar tidak boleh dilampaui oleh jumlah tamu.

-   Harga yang ditampilkan saat pencarian bukan jaminan harga final.
    Harga wajib dihitung ulang saat membuat booking.

-   Booking menyimpan price snapshot: harga per malam, pajak, biaya,
    diskon, mata uang, dan total.

-   Inventori harus dikunci atau diperbarui secara atomik agar dua
    request bersamaan tidak menjual unit yang sama.

-   PENDING_PAYMENT memiliki expires_at. Job terjadwal melepas hold yang
    kedaluwarsa.

-   Webhook pembayaran harus idempotent menggunakan provider_event_id
    atau idempotency key.

-   Status pembayaran dan status booking adalah dua state machine
    terpisah.

-   Perubahan tarif tidak boleh mengubah total booking yang sudah
    dibuat.

-   Pembatalan dan refund mengikuti cancellation policy yang disimpan
    sebagai snapshot pada booking.

-   Semua endpoint admin/staff wajib memeriksa role dan cakupan hotel
    yang diizinkan.

# 8. Status dan State Machine

  -----------------------------------------------------------------------
  **Entitas**             **Status yang           **Transisi utama**
                          disarankan**            
  ----------------------- ----------------------- -----------------------
  Booking                 PENDING_PAYMENT,        PENDING_PAYMENT →
                          CONFIRMED, CANCELLED,   CONFIRMED / EXPIRED /
                          EXPIRED, COMPLETED,     CANCELLED; CONFIRMED →
                          NO_SHOW                 CANCELLED / COMPLETED /
                                                  NO_SHOW

  Payment                 INITIATED, PENDING,     INITIATED → PENDING →
                          SUCCEEDED, FAILED,      SUCCEEDED/FAILED;
                          EXPIRED,                SUCCEEDED →
                          REFUND_PENDING,         REFUND_PENDING →
                          REFUNDED,               REFUNDED
                          PARTIALLY_REFUNDED      

  Room inventory hold     HELD, CONSUMED,         HELD → CONSUMED saat
                          RELEASED, EXPIRED       booking confirmed; HELD
                                                  → RELEASED/EXPIRED bila
                                                  gagal
  -----------------------------------------------------------------------

Transisi status harus dilakukan melalui domain service/use case, bukan
update bebas dari controller.

# 9. Arsitektur Backend yang Diusulkan

Gunakan modular monolith untuk MVP: satu aplikasi backend dengan batas
modul/domain yang tegas. Pendekatan ini lebih sederhana untuk
dikembangkan dan di-deploy, tetapi tetap memungkinkan modul dipisah
menjadi service tersendiri jika skala dan kebutuhan operasional sudah
membenarkan kompleksitasnya.

> Client Web/Mobile/Admin\
> \|\
> HTTPS / REST API\
> \|\
> API Router + Middleware (Auth, Rate Limit, Validation)\
> \|\
> Application Layer / Use Cases\
> \|\
> Domain Modules:\
> Identity \| Hotels \| Rooms \| Rates \| Availability \| Bookings\
> Payments \| Notifications \| Admin \| Reporting \| Audit\
> \|\
> Infrastructure Adapters:\
> MySQL \| Redis (optional) \| Queue Worker \| Email \| Payment Gateway\
> \|\
> Observability: Structured Logs \| Metrics \| Tracing \| Error Tracking

## 9.1 Modul dan Tanggung Jawab

  -----------------------------------------------------------------------
  **Modul**                           **Tanggung jawab**
  ----------------------------------- -----------------------------------
  Identity & Access                   User, credential, session/token,
                                      role, permission, staff scope.

  Hotel Catalog                       Hotel, lokasi, fasilitas, foto,
                                      kebijakan properti.

  Room Management                     Tipe kamar, kapasitas, fasilitas
                                      kamar, jumlah unit.

  Rate Management                     Tarif harian, pajak, biaya, minimum
                                      stay, restriction.

  Availability                        Ketersediaan per tanggal, hold,
                                      release, inventory reconciliation.

  Booking                             Pembuatan reservasi, snapshot,
                                      status, pembatalan, voucher.

  Payment                             Payment intent, webhook, transaksi,
                                      refund, rekonsiliasi.

  Notification                        Email dan notifikasi berbasis
                                      event.

  Admin & Reporting                   Operasional, laporan, audit, dan
                                      konfigurasi platform.
  -----------------------------------------------------------------------

## 9.2 Prinsip Implementasi

-   Controller tipis: validasi request, panggil use case, format
    response.

-   Pisahkan domain logic dari database dan provider eksternal.

-   Gunakan repository/interface hanya saat memberi batas yang jelas;
    hindari abstraksi berlebihan.

-   Gunakan event/outbox untuk pekerjaan asynchronous yang harus andal.

-   Gunakan database transaction untuk perubahan booking dan inventori.

-   Jangan mengandalkan cache sebagai sumber kebenaran inventori.

# 10. Desain Database Konseptual

Skema berikut adalah baseline relasional. Tipe data dan sintaks indeks
perlu disesuaikan dengan versi database yang dipilih.

  -----------------------------------------------------------------------
  **Tabel**                           **Kolom inti (ringkasan)**
  ----------------------------------- -----------------------------------
  users                               id, name, email, password_hash,
                                      phone, email_verified_at,
                                      created_at, updated_at

  roles / user_roles                  id, name; user_id, role_id,
                                      hotel_id nullable

  hotels                              id, name, slug, description,
                                      address, city, country, timezone,
                                      status

  hotel_amenities                     hotel_id, amenity_id

  amenities                           id, name, category

  room_types                          id, hotel_id, name, description,
                                      capacity_adults, capacity_children,
                                      total_units, status

  room_amenities                      room_type_id, amenity_id

  rate_plans                          id, room_type_id, name,
                                      cancellation_policy_id, meal_plan,
                                      status

  daily_rates                         id, rate_plan_id, stay_date, price,
                                      currency, min_stay,
                                      closed_to_arrival,
                                      closed_to_departure

  daily_inventory                     id, room_type_id, stay_date,
                                      total_units, reserved_units,
                                      held_units, version

  bookings                            id, booking_code, user_id,
                                      hotel_id, status, check_in,
                                      check_out, guest_count, expires_at,
                                      currency, subtotal, tax_total,
                                      fee_total, grand_total,
                                      policy_snapshot, created_at

  booking_items                       id, booking_id, room_type_id,
                                      rate_plan_id, quantity,
                                      unit_price_snapshot, guest_details

  booking_nightly_prices              id, booking_item_id, stay_date,
                                      unit_price, tax_amount, fee_amount

  inventory_holds                     id, booking_id, room_type_id,
                                      stay_date, quantity, status,
                                      expires_at

  payments                            id, booking_id, provider,
                                      provider_reference, status, amount,
                                      currency, idempotency_key, paid_at

  payment_events                      id, payment_id, provider_event_id,
                                      event_type, payload_hash,
                                      processed_at

  refunds                             id, payment_id,
                                      provider_refund_reference, amount,
                                      status, reason

  cancellation_policies               id, name, rules_json, description

  reviews (future)                    id, booking_id, user_id, hotel_id,
                                      rating, comment, status

  notifications                       id, user_id, type, channel,
                                      payload, status, sent_at

  audit_logs                          id, actor_user_id, action,
                                      entity_type, entity_id, metadata,
                                      created_at
  -----------------------------------------------------------------------

## 10.1 Relasi Penting

-   Hotel memiliki banyak RoomType; RoomType memiliki banyak RatePlan
    dan DailyInventory.

-   Booking dimiliki satu User dan satu Hotel; Booking memiliki satu
    atau lebih BookingItem.

-   BookingItem menyimpan referensi tipe kamar dan rate plan serta
    snapshot harga.

-   InventoryHold menghubungkan booking dengan inventori pada setiap
    tanggal inap.

-   Payment dapat memiliki beberapa PaymentEvent dan Refund.

-   Staff role dapat dibatasi pada hotel tertentu melalui hotel_id pada
    relasi user-role.

## 10.2 Indeks dan Constraint

-   UNIQUE users(email), hotels(slug), bookings(booking_code).

-   UNIQUE daily_rates(rate_plan_id, stay_date).

-   UNIQUE daily_inventory(room_type_id, stay_date).

-   UNIQUE payment_events(provider_event_id) untuk mencegah pemrosesan
    event ganda.

-   INDEX bookings(user_id, created_at), bookings(hotel_id, check_in,
    check_out, status).

-   INDEX daily_inventory(room_type_id, stay_date) dan
    daily_rates(rate_plan_id, stay_date).

-   Foreign key dan CHECK constraint untuk nilai jumlah, harga, dan
    tanggal bila didukung database.

# 11. Strategi Pencegahan Double Booking

Ini adalah bagian paling kritis dari sistem. Jangan melakukan pola
read-then-write tanpa locking, karena dua request paralel bisa sama-sama
membaca inventori tersedia lalu membuat reservasi.

10. Mulai database transaction.

11. Ambil baris daily_inventory untuk seluruh tanggal inap dan room_type
    terkait dengan row-level lock (misalnya SELECT \... FOR UPDATE, jika
    didukung engine).

12. Validasi available = total_units - reserved_units - held_units untuk
    setiap tanggal.

13. Jika semua tanggal cukup, tambah held_units dan buat inventory_holds
    serta booking PENDING_PAYMENT.

14. Commit transaction; jika satu tanggal tidak cukup, rollback seluruh
    transaksi.

15. Saat pembayaran sukses, dalam transaction yang sama ubah hold
    menjadi CONSUMED: held_units turun dan reserved_units naik.

16. Saat gagal/expired, ubah hold menjadi RELEASED/EXPIRED dan kurangi
    held_units.

17. Jalankan reconciliation job untuk mendeteksi selisih inventory
    counters dengan hold/booking aktif.

Catatan: detail locking, isolation level, dan dukungan driver harus
diuji pada database serta runtime yang benar-benar digunakan.

# 12. Desain REST API

Prefix versi: /api/v1. Format payload JSON. Gunakan pagination untuk
daftar dan filter eksplisit untuk pencarian.

  ---------------------------------------------------------------------------------------
  **Method**              **Endpoint**                            **Deskripsi**
  ----------------------- --------------------------------------- -----------------------
  POST                    /auth/register                          Membuat akun

  POST                    /auth/login                             Login

  POST                    /auth/logout                            Logout

  GET                     /me                                     Profil pengguna aktif

  GET                     /hotels                                 Pencarian/list hotel

  GET                     /hotels/{hotelId}                       Detail hotel

  GET                     /hotels/{hotelId}/room-types            Daftar tipe kamar

  GET                     /availability                           Cek ketersediaan dan
                                                                  estimasi harga

  POST                    /bookings/quote                         Validasi ulang harga
                                                                  dan membuat quote
                                                                  sementara

  POST                    /bookings                               Membuat booking dan
                                                                  inventory hold

  GET                     /bookings                               Riwayat booking
                                                                  pengguna

  GET                     /bookings/{bookingId}                   Detail booking

  POST                    /bookings/{bookingId}/cancel            Mengajukan pembatalan

  POST                    /bookings/{bookingId}/payments          Membuat payment intent

  POST                    /webhooks/payments/{provider}           Menerima webhook
                                                                  provider

  GET                     /admin/hotels                           Admin: daftar hotel

  POST                    /admin/hotels                           Admin: membuat hotel

  POST                    /admin/room-types                       Admin: membuat tipe
                                                                  kamar

  PUT                     /admin/inventory                        Admin: memperbarui
                                                                  inventori

  PUT                     /admin/rates                            Admin: memperbarui
                                                                  tarif

  GET                     /admin/bookings                         Admin/staff: pencarian
                                                                  reservasi

  POST                    /staff/bookings/{bookingId}/check-in    Staff: check-in

  POST                    /staff/bookings/{bookingId}/check-out   Staff: check-out
  ---------------------------------------------------------------------------------------

## 12.1 Contoh Request Pencarian

> GET
> /api/v1/availability?city=Bandung&check_in=2027-01-10&check_out=2027-01-12&adults=2&rooms=1

## 12.2 Contoh Request Booking

> POST /api/v1/bookings\
> Idempotency-Key: 8f1c\... (unik per aksi client)\
> \
> {\
> \"hotel_id\": \"hotel_uuid\",\
> \"check_in\": \"2027-01-10\",\
> \"check_out\": \"2027-01-12\",\
> \"items\": \[\
> {\
> \"room_type_id\": \"room_uuid\",\
> \"rate_plan_id\": \"rate_uuid\",\
> \"quantity\": 1,\
> \"guests\": \[{\"name\": \"Guest One\", \"type\": \"adult\"}\]\
> }\
> \]\
> }

## 12.3 Contoh Response

> {\
> \"data\": {\
> \"booking_code\": \"HTL-20270110-AB12CD\",\
> \"status\": \"PENDING_PAYMENT\",\
> \"expires_at\": \"2027-01-10T10:15:00Z\",\
> \"currency\": \"IDR\",\
> \"grand_total\": 1250000\
> },\
> \"meta\": { \"request_id\": \"req\_\...\" }\
> }

## 12.4 Standar API

-   Gunakan HTTP status yang tepat: 200, 201, 204, 400, 401, 403, 404,
    409, 422, 429, 500.

-   Gunakan 409 Conflict untuk inventori tidak tersedia atau idempotency
    conflict.

-   Error response konsisten dengan code, message, details, dan
    request_id.

-   Gunakan cursor atau page pagination dengan batas maksimum page size.

-   Validasi input di boundary dan jangan expose stack trace di
    production.

-   Dokumentasikan endpoint menggunakan OpenAPI.

# 13. Keamanan

-   Password disimpan dengan password hashing yang kuat; jangan pernah
    menyimpan plaintext.

-   Gunakan HTTPS di seluruh environment non-local.

-   Terapkan RBAC dan object-level authorization untuk setiap booking
    dan hotel.

-   Rate limit login, reset password, pencarian berat, dan endpoint
    sensitif.

-   Validasi signature webhook; verifikasi timestamp dan cegah replay
    bila provider mendukung.

-   Simpan secret di environment/secret manager, bukan repository.

-   Jangan log password, token, nomor kartu, CVV, atau data sensitif
    payment.

-   Gunakan payment gateway hosted/tokenized flow; backend tidak
    menyimpan data kartu mentah.

-   Terapkan CSRF protection bila menggunakan cookie session;
    konfigurasi CORS secara ketat.

-   Audit aksi admin, perubahan tarif, inventori, refund, dan status
    booking.

-   Terapkan backup terenkripsi, kebijakan retensi, dan uji pemulihan.

# 14. Non-Functional Requirements

  -----------------------------------------------------------------------
  **Area**                            **Persyaratan**
  ----------------------------------- -----------------------------------
  Performance                         P95 ≤ 500 ms untuk read API
                                      internal pada beban MVP; pencarian
                                      dioptimalkan dengan indeks dan
                                      pagination.

  Scalability                         Stateless API instances; worker
                                      dapat diskalakan terpisah; cache
                                      untuk katalog yang relatif stabil.

  Consistency                         Transaksi database untuk
                                      booking/inventory; idempotency
                                      untuk booking dan payment events.

  Availability                        Health/readiness checks, restart
                                      policy, monitoring, dan backup
                                      rutin.

  Maintainability                     Modul domain jelas, automated
                                      tests, migration terkontrol, dan
                                      API contract.

  Observability                       Structured logs,
                                      request/correlation ID, metrics,
                                      error tracking, dan tracing bila
                                      tersedia.

  Privacy                             Minimasi data pribadi, pembatasan
                                      akses, retensi, dan prosedur
                                      penghapusan sesuai kebijakan.

  Localization                        Simpan currency eksplisit; format
                                      tanggal dan zona waktu mengikuti
                                      properti.
  -----------------------------------------------------------------------

# 15. Background Jobs dan Event

  -----------------------------------------------------------------------
  **Job/Event**           **Pemicu**              **Tindakan**
  ----------------------- ----------------------- -----------------------
  BookingCreated          Booking berhasil dibuat Kirim email instruksi
                                                  pembayaran

  PaymentSucceeded        Webhook valid           Konfirmasi booking,
                                                  consume hold, kirim
                                                  voucher

  PaymentFailed           Webhook valid           Tandai payment gagal;
                                                  booking tetap menunggu
                                                  atau dibatalkan sesuai
                                                  aturan

  ExpireBookingHolds      Scheduler berkala       Lepas hold yang
                                                  melewati expires_at

  SendBookingReminder     Jadwal sebelum check-in Kirim pengingat

  ReconcileInventory      Scheduler harian        Bandingkan counter
                                                  inventori dengan hold
                                                  dan booking aktif

  ReconcilePayments       Scheduler berkala       Cocokkan transaksi
                                                  internal dengan
                                                  provider
  -----------------------------------------------------------------------

Untuk event yang tidak boleh hilang setelah transaksi database commit,
pertimbangkan transactional outbox. Worker harus aman diproses ulang.

# 16. Testing dan Quality Assurance

-   Unit test: kalkulasi harga, pajak, malam inap, kebijakan pembatalan,
    dan transisi status.

-   Integration test: repository, transaksi, locking inventori, queue,
    email adapter, dan payment adapter.

-   Concurrency test: banyak request booking bersamaan untuk inventori
    terbatas; pastikan tidak oversell.

-   Webhook test: signature invalid, duplicate event, event
    out-of-order, retry, dan timeout.

-   Authorization test: customer tidak dapat membaca booking user lain;
    staff hanya dapat mengakses hotel yang ditugaskan.

-   Contract/API test: validasi OpenAPI, response schema, pagination,
    dan error format.

-   Load test: pencarian, availability, dan pembuatan booking pada beban
    target.

-   Security test: dependency scan, secret scan, injection, rate limit,
    dan konfigurasi production.

# 17. Deployment dan Infrastruktur

Topologi MVP yang disarankan:

> Internet\
> -\> Reverse Proxy / TLS (Nginx atau managed ingress)\
> -\> Backend API container(s)\
> -\> MySQL (managed atau instance terkelola)\
> -\> Redis (opsional: cache, queue, distributed lock bila dibutuhkan)\
> -\> Queue Worker container\
> -\> Scheduler process\
> -\> Payment Gateway + Email Provider

-   Pisahkan environment local, staging, dan production.

-   Gunakan Docker untuk konsistensi runtime dan proses deployment.

-   Jalankan migration sebagai langkah deployment terkontrol, bukan
    otomatis dari setiap instance.

-   Sediakan liveness/readiness endpoint dan graceful shutdown.

-   Gunakan TLS, firewall, private network untuk database, dan
    least-privilege credentials.

-   Aktifkan backup otomatis dan lakukan restore drill.

-   CI pipeline: lint/format, unit test, integration test, security
    scan, build image, deploy staging, smoke test.

# 18. Rencana Implementasi

  -----------------------------------------------------------------------
  **Fase**                **Fokus**               **Output**
  ----------------------- ----------------------- -----------------------
  0\. Discovery           Validasi alur hotel,    User flow, glossary,
                          kebijakan tarif,        keputusan bisnis
                          pembayaran, dan aktor   

  1\. Foundation          Project setup, config,  Backend skeleton dan
                          database, logging,      pipeline
                          auth, CI                

  2\. Catalog             Hotel, fasilitas, room  API katalog dan admin
                          type, rate plan         dasar

  3\. Availability        Daily rate, inventory,  Availability API dan
                          pencarian, concurrency  test oversell
                          control                 

  4\. Booking             Quote, booking, hold,   Lifecycle booking
                          expiry, snapshot        end-to-end

  5\. Payment             Provider adapter,       Pembayaran sandbox dan
                          webhook, refund dasar   idempotency

  6\. Operations          Staff workflow,         Alur operasional hotel
                          notifikasi, audit,      
                          laporan dasar           

  7\. Hardening           Load/security test,     Release candidate dan
                          observability, backup,  runbook
                          deployment              
  -----------------------------------------------------------------------

Estimasi durasi perlu ditetapkan setelah scope pembayaran, jumlah
integrasi, dan detail operasional hotel dikonfirmasi. Untuk MVP satu
properti, implementasi bisa lebih ringkas daripada marketplace
multi-hotel.

# 19. Acceptance Criteria MVP

-   Guest dapat mencari hotel dan melihat tipe kamar yang tersedia untuk
    rentang tanggal valid.

-   Customer dapat membuat booking dan menerima kode booking serta batas
    waktu pembayaran.

-   Sistem menolak booking ketika inventori tidak mencukupi.

-   Dua request paralel untuk unit terakhir tidak dapat sama-sama
    memperoleh booking aktif.

-   Webhook pembayaran valid mengonfirmasi booking tepat satu kali
    walaupun dikirim ulang.

-   Booking yang hold-nya kedaluwarsa melepaskan inventori secara
    konsisten.

-   Customer hanya dapat mengakses booking miliknya sendiri.

-   Admin dapat mengelola hotel, tipe kamar, tarif, dan inventori.

-   Perubahan tarif setelah booking tidak mengubah snapshot harga
    booking tersebut.

-   Log dan audit trail tersedia untuk perubahan status serta aksi admin
    penting.

# 20. Risiko dan Mitigasi

  -----------------------------------------------------------------------
  **Risiko**              **Dampak**              **Mitigasi**
  ----------------------- ----------------------- -----------------------
  Double booking          Kerugian finansial dan  Row locking/atomic
                          komplain                update, transaction,
                                                  concurrency test,
                                                  reconciliation

  Webhook                 Status booking tidak    Idempotency, retry,
  terlambat/duplikat      konsisten               event log,
                                                  reconciliation

  Harga berubah saat      Ketidaksesuaian harga   Quote expiry dan price
  checkout                                        snapshot

  Payment provider down   Booking tertahan        Timeout, retry policy,
                                                  expiry hold, provider
                                                  adapter

  Perbedaan zona waktu    Tanggal inap salah      Timezone properti, DATE
                                                  untuk stay dates, UTC
                                                  untuk timestamp

  Scope creep             MVP terlambat           Prioritaskan MVP dan
                                                  catat fitur lanjutan
  -----------------------------------------------------------------------

# 21. Keputusan yang Harus Divalidasi Sebelum Development

-   Model bisnis: satu hotel, jaringan hotel, atau marketplace banyak
    hotel?

-   Apakah inventori dikelola per tipe kamar (jumlah unit) atau per
    nomor kamar fisik?

-   Apakah pembayaran wajib lunas di muka, deposit, atau bayar di hotel?

-   Payment gateway yang akan digunakan dan metode pembayaran yang
    didukung.

-   Aturan pajak, service charge, biaya tambahan, dan mata uang.

-   Kebijakan pembatalan, no-show, perubahan tanggal, dan refund.

-   Apakah staff hotel dapat mengelola properti sendiri atau semua
    perubahan melalui admin pusat?

-   Target traffic, jumlah properti, dan kebutuhan availability SLA.

-   Validasi kompatibilitas Laravel Go dengan MySQL, driver, migration,
    transaction, row locking, dan queue pada versi yang dipakai. Jika
    tidak lengkap, pilih database/runtime yang didukung resmi sebelum
    mengunci desain.

# 22. Rekomendasi Teknis Akhir

Mulai dengan modular monolith dan REST API berversi. Prioritaskan
correctness pada availability, booking, dan payment sebelum menambah
microservices. Gunakan MySQL hanya setelah dukungan runtime/driver dan
fitur transaksi yang dibutuhkan telah diverifikasi. Untuk MVP, satu
database transaksional sebagai source of truth lebih penting daripada
menambah banyak komponen infrastruktur.

Dokumen ini merupakan baseline PRD teknis. Sebelum implementasi, lakukan
validasi kebutuhan bisnis dengan pemilik hotel atau calon operator
karena kebijakan inventori, harga, pembayaran, dan pembatalan akan
menentukan detail akhir desain.

# Lampiran A. Contoh Struktur Modul

> src/\
> Modules/\
> Identity/\
> Application/\
> Domain/\
> Infrastructure/\
> Http/\
> Hotels/\
> Rooms/\
> Rates/\
> Availability/\
> Bookings/\
> Payments/\
> Notifications/\
> Admin/\
> Reporting/\
> Audit/\
> Shared/\
> Database/\
> Events/\
> Queue/\
> Observability/\
> routes/\
> tests/\
> Unit/\
> Integration/\
> Feature/

# Lampiran B. Definition of Done

-   Kebutuhan dan acceptance criteria terpenuhi.

-   Code sudah melalui review dan format/lint.

-   Unit dan integration tests lulus.

-   Authorization dan validasi input diuji.

-   API docs diperbarui.

-   Migration dan rollback plan tersedia.

-   Logging, monitoring, dan error handling tersedia.

-   Tidak ada secret di repository.

-   Deployment staging dan smoke test berhasil.
