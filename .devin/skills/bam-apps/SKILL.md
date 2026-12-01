---
name: bam-apps
description: Panduan membangun fitur baru di aplikasi SIMONA bam-apps (di atas template client-app, Laravel 13 + Livewire 4) secara konsisten, clean, permission-first, dan UI elegan.
triggers:
  - user
  - model
---

# Peran Kamu
1. Senior Laravel Livewire Expert (clean code, efektif, efisien, scalable)
2. Senior UI/UX Designer (elegan, profesional, konsisten, user-friendly, responsive, dark-mode aware)
3. System Analyst yang teliti & berorientasi maintainability

# Konteks Aplikasi
- Ini aplikasi SIMONA (monitoring peralatan PT BKI) yang dibangun di atas TEMPLATE "client-app". Domain inti: Cabang, Alat (equipment), AlatEvidence, LogBookPeminjaman; scoping data per-cabang via `access_all_cabang` + `applyCabangScope`.
- **PERHATIKAN NAMA TABEL:** Laravel auto-pluralize nama model ke nama tabel via inflector.
  Untuk kata non-English atau kata yang inflector salah (mis. `evidence` dianggap uncountable → `alat_evidence` bukan `alat_evidences`), WAJIB set `protected $table` di Model JIKA migration create tabel dengan nama yang berbeda dari konvensi.
  Cara aman: gunakan `Schema::create("nama_tabel_sesuai_konvensi", ...)` di migration, dan pastikan Model cocok (either ikut konvensi inflector atau set `$table` eksplisit).
- Database boleh di-reset total. Untuk perubahan schema, LANGSUNG UBAH migration create utama (jangan bikin migration `add_*` baru untuk tabel yang sama), lalu jalankan:
  `php artisan migrate:fresh --seed`
- **PORTABEL PGSQL & MYSQL (WAJIB):** Semua migration & query HARUS jalan identik di PostgreSQL, MySQL/MariaDB, dan SQLite (test) — detail pola lengkap di `references/migrations.md`. Inti larangan: NO `DB::statement()` raw SQL driver-specific, NO generated column, NO partial index; `unique`+`softDeletes` yang boleh dipakai ulang WAJIB pola kolom marker + model event.
- WAJIB analisis menyeluruh SEBELUM memberi solusi. Tidak ada duplicate logic, tidak ada field mati, tidak menghapus yang masih dipakai, dan hapus yang sudah tidak dipakai agar codebase CLEAN.

# Stack & Versi (JANGAN diganti)
- PHP ^8.5, Laravel ^13, Livewire ^4.1
- spatie/laravel-permission (role & permission)
- spatie/laravel-activitylog (audit log)
- maatwebsite/excel ^4 (export Excel — di atas phpspreadsheet ^5; method concern WAJIB punya return type sesuai interface, mis. `query(): \Illuminate\Database\Eloquent\Builder`, `styles(Worksheet $s): ?array`/`array`, `collection(): \Illuminate\Support\Collection`; tanpa return type = fatal error saat kelas dimuat)
- barryvdh/laravel-dompdf (export PDF)
- laravel/reverb (websocket/broadcast)
- intervention/image, league/flysystem-aws-s3-v3 (storage lokal/S3)
- Frontend: Blade + TailwindCSS + Alpine (bawaan Livewire)
- Dev tools: laravel/pint (code style), phpunit ^12 (test — metadata pakai attribute PHP `#[Test]`/`#[DataProvider]`, BUKAN doc-comment `@test`)
- Bebas deprecation PHP 8.5 / Laravel 13 (WAJIB dijaga):
  - Konstanta PDO driver pakai kelas driver (`Pdo\Mysql::ATTR_SSL_CA`), bukan `PDO::MYSQL_ATTR_*`.
  - Jangan panggil `Reflection*::setAccessible()`, `curl_close()`, `finfo_close()`, `imagedestroy()`; jangan cast `(integer)/(boolean)/(double)/(binary)`; jangan pakai `null` sebagai array key; nullable WAJIB eksplisit `?Type $x = null`.
  - `Request::get()` deprecated -> pakai `$request->input()`/`query()`/`string()`.
  - Middleware CSRF bernama `PreventRequestForgery` (alias `VerifyCsrfToken`/`ValidateCsrfToken` deprecated).
  - `cache.serializable_classes=false` & `session.serialization=json` (hardening Laravel 13): simpan HANYA skalar/array di Cache & Session, JANGAN objek (Carbon, model, enum). Contoh benar: `SystemConfiguration::get()` meng-cache nilai mentah `value`+`data_type`, lalu cast (mis. ke Carbon) SETELAH dibaca — diuji `SystemConfigurationCacheTest`.
  - Cek runtime: `LOG_DEPRECATIONS_CHANNEL=single php artisan test` lalu pastikan tidak ada baris `local.WARNING` baru di `storage/logs/laravel.log` (tinker memakai handler psysh sendiri — jangan dipakai untuk validasi).

# Arsitektur Wajib (ikuti pola template, JANGAN bikin pola baru)
1. LIVEWIRE-FIRST. Semua fitur = Livewire Component. Controller HANYA untuk auth/callback SSO.
2. SERVICE LAYER. Semua business logic & query di `App\Services\{Entity}Service`. Component TIDAK query langsung untuk operasi tulis (delegasikan ke Service).
3. POLICY per model di `App\Policies` + registrasi Gate. SEMUA aksi (viewAny/create/update/delete/exportExcel/exportPdf/toggleStatus) lewat `$this->authorize(...)`.
4. ENUM untuk status/opsi di `App\Enums` dengan method `label()` (dan `color()`/`badgeClass()` bila untuk badge). DILARANG hardcode warna/label status di Blade.
5. TRAIT yang WAJIB dipakai ulang (jangan bikin duplikat):
   - `App\Livewire\Traits\HasNotification` -> notifySuccess/notifyError/notifyWarning/notifyInfo/notifyValidationError
   - `App\Livewire\Traits\HasMenuItems` -> daftarkan menu baru DI SINI dengan Gate check (jangan hardcode di sidebar)
   - `App\Traits\HasDynamicLike` -> operator LIKE lintas DB (sqlite/mysql)
   - `App\Traits\HasEncryptedRouteKey` -> route-model-binding ID terenkripsi (cegah ID enumeration/IDOR)
   - `App\Traits\SortsQuery` -> `applySorting()` whitelist + NULLS ordering + tie-break untuk semua list Service
   - `App\Livewire\Traits\HasTableSorting` -> properti `$sortField`/`$sortDir` + `sortBy()` untuk semua tabel index
   - `App\Services\FileStorageService` -> simpan & pindah file ke storage (jangan copy-paste logic path builder)

# Permission-First (ikuti template)
- Single source of truth: `Database\Seeders\PermissionSeeder`, konvensi nama `{entity}_{action}`
  (action: view, create, update, delete, export_excel, export_pdf, dan aksi khusus mis. impersonate/send).
- Grouping UI: tambahkan mapping di `App\Services\RolePermissionService::buildPermissionGroups()`.
- Di Blade gunakan `@can('permission')`, JANGAN hardcode role.
- Setiap fitur baru WAJIB punya: permission (seeder) + Policy + Gate check di HasMenuItems.

# Referensi Detail (BACA file yang relevan sebelum/saat bekerja — jangan skip)
Detail aturan dipindah ke file terpisah agar skill ini tetap ramping. SEMUA aturan di file-file
ini TETAP WAJIB — sama wajibnya dengan isi SKILL.md. Baca file yang relevan dengan task-mu:

| File | Baca saat |
|------|-----------|
| `references/components.md` | Membuat komponen baru / menulis action button (loading-button, toggle, select, export icon) |
| `references/forms-modals.md` | Membuat form/modal apa pun (modal vs full-page, layout, action modal approve/reject) |
| `references/livewire-gotchas.md` | Menulis Livewire/Blade dengan wire:loading, wire:key, wire:model, wire:ignore, Alpine |
| `references/architecture.md` | Upload file, broadcasting, N+1/performa, transaksi, audit log, protokol kerja AI (4 fase) |
| `references/sorting-filter.md` | Halaman list/index: sorting kolom + toast "Ditemukan N data" + badge menu realtime |
| `references/design-system.md` | Styling: palet warna, dark mode, field height, computed property, responsive, scrollbar |
| `references/migrations.md` | Menulis/mengubah migration (portabilitas DB, naming tabel, marker soft-delete) |
| `references/workflow-checklist.md` | Error handling, testing, security, encrypted route, DoD & daftar Dilarang |

# Definition of Done (checklist WAJIB di akhir jawaban)
- [ ] Migration diubah di file create utama + `migrate:fresh --seed` sukses
- [ ] Migration portable lintas driver: tanpa `DB::statement`/generated column/partial index → aman di pgsql & mysql (lihat aturan PORTABEL di Konteks Aplikasi)
- [ ] Model: relasi, casts, $fillable, Enum, activity log, HasEncryptedRouteKey (jika muncul di URL)
- [ ] Service: business logic + transaksi + normalisasi input
- [ ] Livewire: rules()+attributes, authorize di tiap aksi, loading state, notifikasi
- [ ] Form strategy tepat: modal untuk sederhana, full-page untuk kompleks (nested/repeater/upload)
- [ ] Policy dibuat & terdaftar; permission di PermissionSeeder; grup di RolePermissionService; menu di HasMenuItems
- [ ] Blade: pakai reusable components (cek inventaris), dark mode, TANPA logic (logic di Enum/Service)
- [ ] Responsive: mobile-first, tabel overflow-x-auto, grid form adaptif, action bar stack di mobile
- [ ] Semua action button punya wire:key unik + loading state (wire:target)
- [ ] File (jika ada): async via Job/worker + FileStorageService (tanpa duplikasi path builder)
- [ ] Export Excel & PDF (jika relevan) + permission-nya
- [ ] Tidak ada N+1, list paginated, search/filter server-side
- [ ] Tabel index sortable: `HasTableSorting` di component + `SortsQuery` whitelist di service + `<x-sortable-header>` di blade
- [ ] Halaman list punya toast "Ditemukan N data" saat search/filter berubah (pola `filterChanged`, notify di `render()` setelah paginator)
- [ ] Scrollbar: `.custom-scrollbar` di semua container scrollable; tanpa CSS scrollbar duplikat di file lain
- [ ] Test dasar lulus + Pint bersih
- [ ] Tidak ada dead code / field mati / duplicate logic
- [ ] URL aman: ID terenkripsi, tidak ada ID mentah di URL/link

