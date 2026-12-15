PingKita SaaS
Backend Architecture & Testing Strategy — Product Requirements Document (PRD)
Versi: 3.0
Status: Updated (Architecture & Testing Hardened)
Scope: Backend Only (API, Worker, Scheduler, Database, Infrastructure, Automated Testing)
Project Type: SaaS — High-Reliability Website & API Uptime Monitoring
Architecture: Modular Monolith + Event-Driven Asynchronous Workers
1. Project Overview & Non-Functional Requirements (NFR)
1.1 Deskripsi Sistem
PingKita adalah platform SaaS backend-first untuk memantau ketersediaan (uptime) dan latensi website maupun REST API secara otomatis melalui HTTP/HTTPS health checks. Sistem beroperasi secara otonom melalui REST API, penjadwal terdistribusi, dan background queue workers tanpa ketergantungan pada antarmuka frontend.
1.2 Core Objectives
Menyediakan REST API yang konsisten, tervalidasi ketat, dan terdokumentasi otomatis (OpenAPI).
Menjalankan ribuan HTTP health checks secara konkuren tanpa race condition atau duplicate job execution.
Mendeteksi downtime dan recovery secara deterministik menggunakan state machine dan failure threshold.
Mengirimkan notifikasi multi-channel secara asynchronous dengan jaminan idempotency.
Melindungi infrastruktur internal dari serangan SSRF (Server-Side Request Forgery) dan DNS Rebinding.
Memastikan seluruh logika bisnis, konkurensi, dan keamanan terverifikasi oleh automated test suite berbasis MySQL 8.0+ (InnoDB) dan Redis asli.
1.3 Non-Functional Requirements (Target Teknis)
Metrik / Aspek
Target Spesifikasi
Mekanisme Pencapaian
API Latency (p95)
< 150 ms
Indexing MySQL 8.0+, Redis caching, offload I/O berat ke Queue
Scheduler Drift
< 5 detik
Atomic row-level locking (SKIP LOCKED), batch dispatching
Concurrency Safety
Zero duplicate incidents
MySQL 8.0+ functional/generated unique index + pessimistic locking (FOR UPDATE SKIP LOCKED)
Idempotency
100% pada job & alert
Unique execution ID & state timestamp guard
Test Coverage
≥ 85% Domain & Feature
Pest PHP dengan MySQL 8.0+ & Redis container di CI

2. System & Backend Architecture
2.1 Modular Monolith dengan Strict Domain Boundaries
PingKita menggunakan Modular Monolith di atas Laravel (PHP 8.3+) dengan pemisahan batas domain yang tegas agar mudah diuji secara terisolasi dan siap diekstrak menjadi microservice jika skala meningkat.

Setiap modul di dalam app/Modules/ wajib mengikuti lapisan arsitektur berikut:

HTTP Layer (Controllers, Requests, Resources): Hanya menangani parsing HTTP, validasi input, otorisasi (Policy), dan format respons JSON. Dilarang menaruh logika bisnis di controller.
Application Layer (Actions, DTOs): Satu kelas Action merepresentasikan satu use case bisnis spesifik (contoh: CreateMonitorAction, EvaluateCheckResultAction). Komunikasi antar-layer menggunakan readonly Data Transfer Objects (DTO).
Domain Layer (Models, States, Enums, Services, Events): Enkapsulasi aturan bisnis inti, state transitions, dan kalkulasi (seperti perhitungan uptime dan evaluasi status HTTP).
Infrastructure Layer (Jobs, Clients, Listeners): Adaptor untuk komunikasi eksternal (HTTP client anti-SSRF, mailer, webhook dispatcher, queue worker).
2.2 Alur Arsitektur Sistem
API Client (cURL / Bruno / Frontend) -> Nginx Reverse Proxy (Rate Limit & TLS) -> Laravel REST API (PHP-FPM) -> MySQL 8.0+ (Primary Store, InnoDB), Redis Cache & Rate Limiter, serta Redis Queue Broker.
Laravel Scheduler (Atomic Dispatcher) melakukan query FOR UPDATE SKIP LOCKED ke MySQL 8.0+ dan mem-dispatch CheckMonitorJob ke Redis Queue.
Laravel Horizon mengawasi Monitoring Workers (pada Isolated Egress Network) dan Core Workers (Incident & Notification Workers).
Monitoring Workers melakukan DNS Pinning + Egress Filter ke Target Websites/APIs, menyimpan CheckResult ke MySQL 8.0+, lalu mem-dispatch EvaluateIncidentJob ke Redis Queue.
Core Workers melakukan pembaruan state secara transaksional di MySQL 8.0+ dan mem-dispatch notifikasi ke Redis Queue.
2.3 Komponen Arsitektur Kritis
A. Atomic Scheduler & Lease Locking
Scheduler tidak boleh memblokir proses maupun menjadwalkan monitor yang sama dua kali ketika beberapa instance berjalan bersamaan.

Scheduler menjalankan perintah setiap menit/detik menggunakan transaksi database dengan FOR UPDATE SKIP LOCKED.
Saat monitor diklaim, next_check_at langsung digeser maju (atau diberi locked_until lease timestamp) di dalam transaksi yang sama sebelum job dilempar ke Redis. Jika worker crash di tengah jalan, monitor otomatis dapat diklaim kembali setelah masa lease habis.
B. Deterministic State Machine & Out-of-Order Guard
Karena queue workers berjalan secara paralel, hasil pemeriksaan pukul 10:01:05 bisa saja selesai lebih dulu daripada pemeriksaan pukul 10:01:00.

Setiap CheckResult membawa checked_at (waktu eksekusi aktual).
Worker membandingkan checked_at dengan monitors.last_checked_at. Jika hasil yang datang lebih lama (stale), hasil tetap dicatat ke tabel check_results untuk akurasi historis, tetapi tidak boleh menimpa status terkini monitor atau memicu transisi insiden yang salah.
Transisi status mengikuti aturan ketat:
UP -> menerima kegagalan -> consecutive_failures bertambah (1..N-1), status tetap UP (atau DEGRADED).
consecutive_failures >= failure_threshold (default: 3) -> status berubah menjadi DOWN -> memicu pembuatan Incident baru.
DOWN -> menerima pemeriksaan sukses -> consecutive_failures = 0, status berubah menjadi UP -> menyelesaikan (RESOLVE) Incident aktif dan memicu notifikasi pemulihan.
C. Hardened SSRF & DNS Rebinding Protection
Karena sistem melakukan request HTTP ke URL yang diinput pengguna, lapisan jaringan harus diamankan pada level aplikasi dan infrastruktur:

Validasi Skema & Port: Hanya mengizinkan http dan https pada port standar (80, 443) atau port non-sistem yang diizinkan.
IP Blocklist (IPv4 & IPv6): Menolak rentang IP privat dan khusus:
Loopback (127.0.0.0/8, ::1/128)
Private networks (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, fc00::/7)
Link-local & Cloud Metadata (169.254.0.0/16, fe80::/10)
Broadcast, Multicast, dan Reserved (0.0.0.0/8, 224.0.0.0/4)
DNS Pinning (CURLOPT_RESOLVE): Untuk mencegah DNS Rebinding (di mana domain awalnya mengarah ke IP publik saat validasi, lalu berubah ke 169.254.169.254 saat request dieksekusi), worker melakukan resolusi DNS terlebih dahulu, memvalidasi seluruh IP hasil resolusi, lalu mengunci IP valid tersebut langsung ke socket koneksi HTTP client.
Redirect Control: Menonaktifkan auto-follow redirect pada HTTP client, atau memvalidasi ulang setiap hop Location header melalui pipeline validasi DNS pinning yang sama (maksimal 3 hop).
Network Isolation: Container monitor-worker ditempatkan pada jaringan Docker terisolasi dengan aturan firewall egress yang memblokir akses ke subnet internal host, container database, dan Redis.
D. Dedicated Queue Topology (Laravel Horizon)
Memisahkan antrean berdasarkan karakteristik beban kerja (workload isolation) agar lonjakan pengiriman email tidak menghambat jadwal pengecekan uptime:

Nama Queue
Karakteristik
Konfigurasi Worker
Retry & Timeout Policy
monitoring
I/O bound tinggi, sensitif waktu
 Concurrency tinggi, timeout pendek
tries = 1 (gagal = tercatat sebagai check failure), timeout = 15s
incidents
CPU/DB transaction, kritis konsistensi
 Concurrency sedang
tries = 3, exponential backoff (2s, 5s, 10s), timeout = 10s
notifications
Eksternal SMTP/Webhook, rawan lambat
 Concurrency sedang
tries = 5, exponential backoff (10s, 30s, 60s, 300s), timeout = 30s
maintenance
Berat, tidak mendesak (cleanup data)
 Concurrency rendah (1–2 worker)
tries = 2, timeout = 300s

3. Database & Data Integrity Architecture
3.1 Strategi Konsistensi & Pencegahan Duplikasi
Selain struktur tabel inti (users, plans, subscriptions, monitors, check_results, incidents, notifications, status_pages, status_page_monitors) yang menggunakan engine InnoDB, charset utf8mb4_unicode_ci, dan representasi UUID CHAR(36) / BINARY(16), beberapa penguatan skema wajib diterapkan di MySQL 8.0+:

Virtual Generated Column Unique Index pada incidents:
Karena MySQL 8.0+ tidak mendukung sintaks partial index (WHERE clause), pencegahan insiden duplikat dilakukan melalui kolom virtual generated yang dikombinasikan dengan UNIQUE constraint. Nilai NULL diabaikan oleh unique index di MySQL sehingga hanya satu baris berstatus OPEN per monitor_id yang diizinkan:
ALTER TABLE incidents ADD COLUMN active_monitor_id CHAR(36) GENERATED ALWAYS AS (IF(status = 'OPEN', monitor_id, NULL)) VIRTUAL, ADD UNIQUE INDEX incidents_one_open_per_monitor_idx (active_monitor_id);
Execution Idempotency Key:
Setiap job pengecekan menghasilkan execution_uuid (CHAR(36)) sebelum request HTTP dijalankan. Kolom execution_uuid diberi UNIQUE constraint pada tabel check_results sehingga retry dari worker tidak akan pernah menggandakan baris hasil pemeriksaan.
Optimistic & Lease Columns pada monitors:
locked_until (TIMESTAMP NULL): Menandai monitor yang sedang diklaim scheduler/worker.
failure_threshold (SMALLINT DEFAULT 3): Jumlah kegagalan beruntun sebelum status berubah menjadi DOWN.
last_status_changed_at (TIMESTAMP NULL): Mempercepat kalkulasi durasi status terkini tanpa memindai jutaan baris check_results.
3.2 Indexing & Retention Strategy
Composite Index untuk Query Historis: CREATE INDEX idx_check_results_monitor_time ON check_results (monitor_id, checked_at DESC);
Composite Index untuk Scheduler:CREATE INDEX idx_monitors_status_next_check ON monitors (status, next_check_at ASC);
Time-Series Partitioning & Data Retention: Tabel check_results dapat dirancang menggunakan MySQL Range Partitioning (PARTITION BY RANGE (UNIX_TIMESTAMP(checked_at))) per bulan dengan composite unique key (execution_uuid, checked_at) sesuai aturan partisi MySQL, atau pembersihan data retensi lama (7/30/90 hari) dilakukan menggunakan chunked batch delete terindeks (DELETE FROM check_results WHERE checked_at < ? LIMIT 10000) agar tidak memicu InnoDB row-lock contention dan undo log bloat.
4. Backend Folder Structure (Modular)
Struktur direktori proyek:

app/Modules/Auth/ (Actions, Controllers, Requests, Resources)
app/Modules/Monitor/ (Actions, Controllers, DTOs, Enums, Models, Policies, Requests, Resources)
app/Modules/Monitoring/ (Actions: ExecuteHealthCheckAction, ClaimDueMonitorsAction; Clients: SafeHttpClient; DTOs: CheckOutcomeDTO; Jobs: CheckMonitorJob; Validators: UrlSecurityValidator)
app/Modules/Incident/ (Actions: EvaluateMonitorStateAction, ResolveIncidentAction; Jobs: EvaluateIncidentJob; Models)
app/Modules/Notification/ (Channels, Jobs: SendIncidentAlertJob, Models)
app/Modules/Analytics/ (Queries: CalculateUptimeQuery, ResponseTimePercentilesQuery)
app/Modules/StatusPage/
app/Shared/ (Exceptions, Responses: ApiResponse standardizer)
tests/Unit/ (Pure domain logic, state machine, SSRF validator)
tests/Feature/ (REST API endpoints, auth, policies, validation)
tests/Integration/ (MySQL 8.0+ locks (SKIP LOCKED), Redis queue pipeline, HTTP client)
tests/Concurrency/ (Race conditions, out-of-order jobs, duplicate prevention)
tests/Security/ (SSRF vectors, DNS rebinding, IDOR, rate limiting)
5. Comprehensive Backend Testing Strategy & Execution Guide
Strategi pengujian backend PingKita menggunakan Pest PHP dan dirancang untuk menangkap bug pada logika bisnis, race condition antrean, maupun celah keamanan SSRF sebelum kode masuk ke production.
5.1 Aturan Lingkungan Testing (Strict Environment Parity)
Dilarang Menggunakan SQLite In-Memory untuk Integration/Feature Tests: Fitur inti PingKita bergantung pada perilaku spesifik MySQL 8.0+ InnoDB (FOR UPDATE SKIP LOCKED, virtual generated unique index, strict SQL mode, dan perilaku transaction isolation level REPEATABLE READ / READ COMMITTED). Seluruh test database harus berjalan di atas MySQL 8.0+ dan Redis asli (via Docker Compose lokal atau service containers di GitHub Actions).
Zero External Network Dependency: Tidak boleh ada test otomatis yang melakukan HTTP request ke internet publik. Gunakan Http::fake() atau mock local HTTP server untuk mensimulasikan target website.
Database Isolation: Gunakan trait RefreshDatabase (berbasis transaksi database per test) untuk Feature/Unit tests, dan pembersihan eksplisit (DatabaseTruncation) khusus untuk Concurrency Tests yang membutuhkan beberapa koneksi database paralel.
5.2 Cakupan Pengujian Berdasarkan Layer
Layer 1: Unit Tests (tests/Unit/)
UrlSecurityValidator: Memastikan IP publik (8.8.8.8, 1.1.1.1) lolos, sementara IP lokal/privat (127.0.0.1, 10.0.0.5, 172.16.0.1, 192.168.1.1, 169.254.169.254, ::1, 0.0.0.0) ditolak.
UptimeCalculator: Menguji kalkulasi persentase uptime pada berbagai skenario (100% up, 0% up, periode tanpa data pengecekan, serta pemotongan durasi insiden yang melintasi batas awal/akhir rentang waktu query).
StatusEvaluator: Memverifikasi kecocokan kode HTTP (misal ekspektasi 200, namun target mengembalikan 200, 201, 404, atau 503).
Layer 2: Feature & API Contract Tests (tests/Feature/)
Authentication & Token Lifecycle: Register, login sukses/gagal, throttling setelah 5x gagal login (429 Too Many Requests), akses endpoint terproteksi tanpa token (401), dan pencabutan token saat logout.
Authorization & IDOR Prevention: User A membuat monitor/status page -> User B mencoba GET, PATCH, DELETE, pause, atau resume resource milik User A -> wajib menerima 403 Forbidden (atau 404 sesuai kebijakan visibilitas).
Plan Quota Enforcement: User dengan paket Free (limit 3 monitor, interval minimal 300 detik) mencoba membuat monitor ke-4 atau mengatur interval 60 detik -> wajib ditolak dengan 422 Unprocessable Entity / 403 Forbidden.
Response Schema Consistency: Memastikan seluruh respons sukses dan error mematuhi kontrak JSON standar (success, message, data / errors).
Layer 3: Asynchronous Queue & Scheduler Integration Tests (tests/Integration/)
Scheduler Claiming Test:
Buat 3 monitor: Monitor 1 (next_check_at 1 menit lalu, ACTIVE), Monitor 2 (next_check_at 5 menit ke depan, ACTIVE), Monitor 3 (next_check_at 1 menit lalu, PAUSED).
Jalankan command scheduler (artisan monitors:dispatch).
Verifikasi hanya CheckMonitorJob untuk Monitor 1 yang masuk ke queue monitoring, dan next_check_at Monitor 1 bergeser maju sesuai intervalnya.
End-to-End Monitoring Pipeline Test:
Mock target URL mengembalikan 503 Service Unavailable.
Eksekusi CheckMonitorJob sebanyak 3 kali berturut-turut (sesuai failure_threshold = 3).
Verifikasi kegagalan ke-1 & ke-2: consecutive_failures menjadi 1 dan 2, status monitor tetap UP, belum ada baris di tabel incidents.
Verifikasi kegagalan ke-3: consecutive_failures menjadi 3, status monitor berubah menjadi DOWN, terbentuk tepat 1 baris Incident berstatus OPEN, dan SendIncidentAlertJob ter-dispatch ke queue notifications.
Ubah mock target URL menjadi 200 OK, jalankan CheckMonitorJob ke-4: consecutive_failures reset ke 0, status monitor kembali UP, Incident ter-update menjadi RESOLVED dengan duration_seconds terhitung akurat, dan notifikasi recovery ter-dispatch.
Layer 4: Concurrency & Race Condition Tests (tests/Concurrency/)
Duplicate Incident Prevention: Simulasikan dua job EvaluateIncidentJob berjalan bersamaan pada monitor yang sudah melewati batas kegagalan. Verifikasi bahwa virtual generated column unique index MySQL 8.0+ dan transaksi memastikan hanya 1 insiden OPEN yang tercipta tanpa memunculkan unhandled exception yang merusak state.
Out-of-Order Check Result Guard: Kirim hasil pengecekan gagal dengan checked_at = 10:05:00 (monitor menjadi DOWN), lalu kirim hasil pengecekan sukses yang terlambat datang dengan checked_at = 10:04:00. Verifikasi bahwa baris check_results tetap tersimpan, tetapi status monitor tetap DOWN dan insiden tidak tertutup secara keliru.
Job Retry Idempotency: Jalankan CheckMonitorJob dengan execution_uuid yang sama dua kali untuk memastikan tidak terjadi duplikasi CheckResult.
Layer 5: Security & SSRF Penetration Tests (tests/Security/)
Pengujian Payload Berbahaya: Evaluasi ketat pada endpoint POST /api/v1/monitors dan saat eksekusi worker terhadap URL manipulatif: http://localhost:8080/admin, http://127.0.0.1:6379, http://169.254.169.254/latest/meta-data/, http://[::1]/, http://[::ffff:127.0.0.1]/, http://2130706433/, file:///etc/passwd, dan gopher://127.0.0.1:6379/_.
Open Redirect SSRF Test: Target URL publik mengembalikan 302 Found dengan header Location: http://169.254.169.254/latest/meta-data/. Verifikasi worker mendeteksi IP tujuan redirect adalah IP terlarang dan langsung menggagalkan request tanpa menghubungi IP internal.
5.3 Cara Menjalankan & Mengelola Backend Testing
Konfigurasi Environment Testing (.env.testing & phpunit.xml): Gunakan DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT=3306, DB_DATABASE=pingkita_test, CACHE_STORE=redis, QUEUE_CONNECTION=redis (REDIS_DB=15), dan MAIL_MAILER=array.
Perintah Eksekusi di Local Environment (Docker / WSL):
Seluruh test suite paralel: php artisan test --parallel
Test spesifik direktori: php artisan test tests/Unit, tests/Feature, tests/Integration, tests/Concurrency, tests/Security
Filter nama test: php artisan test --filter="prevents SSRF via cloud metadata IP"
Laporan Code Coverage: php artisan test --coverage --min=85
Static Analysis & Formatting: ./vendor/bin/phpstan analyse --memory-limit=512M dan ./vendor/bin/pint --test
Standar Penulisan Pest Test: Wajib mengikuti pola Arrange — Act — Assert dengan Queue::fake() dan Http::fake().
Integrasi Otomatis di CI/CD Pipeline (GitHub Actions): Menggunakan service containers mysql:8.0 (dengan healthcheck mysqladmin ping -h localhost) dan redis:7-alpine, ekstensi PHP pdo_mysql, serta menjalankan Pint, Larastan, dan php artisan test --parallel --coverage --min=85 sebelum build Docker image.
6. Observability, Deployment & Acceptance Criteria
6.1 Observability & Health Endpoints
GET /api/health/live (Liveness Probe): Mengembalikan 200 OK selama proses PHP-FPM responsif (tanpa query database).
GET /api/health/ready (Readiness Probe): Memverifikasi koneksi aktif ke MySQL 8.0+, Redis, dan status aktif Horizon Master Supervisor. Mengembalikan 503 Service Unavailable jika salah satu dependensi terganggu.
Structured JSON Logging: Setiap log eksekusi worker wajib menyertakan konteks monitor_id, execution_uuid, duration_ms, dan status_code.
6.2 Production Acceptance Criteria (Definition of Done)
Arsitektur & Konkurensi: Scheduler menggunakan FOR UPDATE SKIP LOCKED, worker memvalidasi checked_at untuk mencegah out-of-order state corruption, dan MySQL 8.0+ memiliki virtual generated unique index pada tabel incidents.
Keamanan SSRF: Seluruh payload IP privat, loopback, metadata cloud, dan redirect ke jaringan internal gagal di-request dan tercatat aman dalam tests/Security.
Kualitas Kode: Zero error pada PHPStan/Larastan (minimal level 6), lolos formatting Laravel Pint, dan dokumentasi Scramble OpenAPI dapat diakses tanpa error.
Testing: Seluruh test (Unit, Feature, Integration, Concurrency, Security) lulus 100% di atas MySQL 8.0+ dan Redis pada pipeline GitHub Actions dengan code coverage ≥ 85%.
Resiliensi Deployment: Container berjalan sebagai non-root user, worker mendukung graceful shutdown (php artisan horizon:terminate), dan prosedur backup/restore MySQL 8.0+ (menggunakan mysqldump --single-transaction atau Percona XtraBackup) telah diuji.