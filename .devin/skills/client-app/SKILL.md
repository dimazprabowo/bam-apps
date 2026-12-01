---
name: client-app
description: Panduan membangun fitur/aplikasi baru di atas template client-app (Laravel 13 + Livewire 4) secara konsisten, clean, permission-first, dan UI elegan.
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
- **PORTABEL PGSQL & MYSQL (WAJIB):** Semua migration & query HARUS jalan identik di PostgreSQL, MySQL/MariaDB, dan SQLite (test). DB boleh dipakai di salah satu driver — JANGAN tulis kode yang hanya jalan di satu driver.
  - DILARANG `DB::statement()` raw SQL khusus driver di migration: `GENERATED ALWAYS` column, partial index (`WHERE deleted_at IS NULL`), trigger, `ALTER ... USING`, dsb. Pakai API Blueprint Laravel yang portable; logic yang tidak bisa di-Blueprint pindahkan ke Model/Service.
  - `GENERATED ALWAYS` TIDAK boleh mereferensikan kolom `AUTO_INCREMENT` (MySQL error 1901) → hindari generated column sepenuhnya.
  - MySQL tidak support partial index → "unique hanya untuk record aktif" JANGAN pakai `WHERE deleted_at IS NULL`.
  - Pola WAJIB untuk `unique` + `softDeletes` bila nilai boleh dipakai ulang setelah delete — kolom marker biasa + model event (portable di semua driver):
    ```php
    // migration
    $table->string('deleted_{kolom}_marker', 20)->default('0');
    $table->unique(['{kolom}', 'deleted_{kolom}_marker'], '{tabel}_{kolom}_unique');

    // Model::booted() — '0' = aktif, id = terhapus
    static::deleted(fn ($m) => $m->isForceDeleting() ? null
        : $m->newModelQuery()->whereKey($m->getKey())
            ->update(['deleted_{kolom}_marker' => (string) $m->getKey()]));
    static::restoring(fn ($m) => $m->deleted_{kolom}_marker = '0');
    ```
    WAJIB `newModelQuery()` (bukan `newQuery()`) agar bypass SoftDeletingScope; marker tidak masuk `$fillable`/activity log, dan delete harus lewat model event (bukan bulk query-builder). Contoh nyata: kolom `deleted_spk_marker` di template d-bone.
  - Bila nilai TIDAK boleh didaur ulang setelah delete (mis. `companies.code`), `unique()` biasa + `softDeletes` sudah benar — dokumentasikan intent-nya. Perhatikan juga unique komposit + soft-delete manual (mis. `chat_participants (chat_id, user_id)`): bila re-add setelah delete didukung, pakai pola marker atau `withTrashed()->restore()` di Service.
  - Nama index/FK maks 64 karakter (limit MySQL) — beri nama eksplisit bila nama auto-generate terlalu panjang.
  - `$table->after()`: hanya boleh dipakai di `Schema::table` (ALTER TABLE — legal di MySQL, diabaikan driver lain). DILARANG di `Schema::create` — syntax `AFTER` tidak valid dalam `CREATE TABLE` (fatal error MySQL/MariaDB). Urutan kolom di create tidak perlu dikontrol.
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

# Form Strategy: Modal vs Full-Page (WAJIB baca sebelum buat form)
Gunakan FORM MODAL hanya untuk form SEDERHANA (1-3 field, tidak ada nested/repeater, tidak ada upload file).
WAJIB gunakan FULL-PAGE FORM (halaman terpisah, bukan modal) jika MEMENUHI salah satu:
- Form punya > 3 field atau ada section/grup kolom.
- Ada nested data / repeater (mis. work-order items, personels, deliverables).
- Ada upload file dengan status processing.
- Ada relasi many-to-many yang dipilih dari form.

Pola full-page form:
1. Route terpisah: `/create` (Route::view) dan `/{model}/edit` (Route::get dengan route-model-binding).
2. View halaman: `<x-app-layout>` -> `<livewire:{entity}-form :model="$model" />` (edit) atau `<livewire:{entity}-form />` (create).
3. Livewire Form Component: `mount($model = null)`, set `$editMode`, load nested data bila edit.
4. Tombol Save -> `redirect(route(...), navigate: true)` kembali ke index. Tombol Cancel -> sama.
5. Index (list) tetap pakai modal HANYA untuk delete confirmation (`x-delete-modal`).

## Layout Full-Page Form (WAJIB ikuti pola bos-apps, JANGAN deviasi)
- Root container: `<div wire:key="..." class="w-full">` — **JANGAN** pakai `max-w-*` atau `mx-auto` (form mengambil full width).
- Main card: `<div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm"><div class="p-6">...</div></div>`
- Grid form: `grid grid-cols-1 md:grid-cols-2 gap-6` (1 kolom mobile, 2 kolom tablet+).
  - Field full-width: tambahkan `md:col-span-2`.
  - Gunakan `gap-6` (bukan `gap-4`) untuk spacing yang lebih lega.
- Section separator: `<div class="border-t border-gray-200 dark:border-gray-700 pt-6 mt-6">` dengan heading `text-sm font-semibold`.
- Action bar = CARD TERPISAH di luar main card (bukan di dalam card dengan `bg-gray-50`):
  ```html
  <div class="mt-6 flex flex-col sm:flex-row items-center justify-end gap-2 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 px-5 py-4">
      <x-cancel-button wire:click="cancel" target="cancel" wire:key="btn-cancel" variant="secondary" size="lg" class="w-full sm:w-auto" />
      <x-loading-button type="submit" target="save" wire:key="btn-save" variant="primary" size="lg" loadingText="Menyimpan..." class="w-full sm:w-auto">
          {{ $editMode ? 'Update' : 'Simpan' }}
      </x-loading-button>
  </div>
  ```
- Urutan tombol: Cancel di kiri, Save/Submit di kanan (flex-row-reverse TIDAK dipakai di action bar terpisah).
- Breadcrumb di header slot `<x-app-layout>` (WAJIB untuk full-page form).

# UI/UX Konsisten (pakai reusable components yang SUDAH ADA)

## Inventaris Komponen (CEK INI DULU sebelum buat komponen baru)
| Kategori | Komponen | Path |
|----------|----------|------|
| Tombol | `<x-loading-button>` | `components/loading-button.blade.php` (filled + icon-only variant, built-in icons) |
| Tombol | `<x-cancel-button>` | `components/cancel-button.blade.php` |
| Tombol | `<x-primary-button>` | `components/primary-button.blade.php` (legacy, no loading) |
| Tombol | `<x-secondary-button>` | `components/secondary-button.blade.php` (legacy, no loading) |
| Tombol | `<x-danger-button>` | `components/danger-button.blade.php` (legacy, no loading) |
| Toggle | `<x-toggle-switch>` | `components/toggle-switch.blade.php` (active/target/disabled/activeColor) |
| Modal | `<x-modal>` | `components/modal.blade.php` |
| Modal | `<x-delete-modal>` | `components/delete-modal.blade.php` |
| Modal | `<x-confirm-modal>` | `components/confirm-modal.blade.php` |
| Form | `<x-input-label>` | `components/input-label.blade.php` |
| Form | `<x-text-input>` | `components/text-input.blade.php` |
| Form | `<x-input-error>` | `components/input-error.blade.php` |
| Select | `<x-searchable-select>` | `components/searchable-select.blade.php` |
| Select | `<x-multi-searchable-select>` | `components/multi-searchable-select.blade.php` |
| Filter | `<x-filter-popover>` | `components/filter-popover.blade.php` |
| Tabel | `<x-sortable-header>` | `components/sortable-header.blade.php` (th sortable: field/sortField/sortDir/compact) |
| Notif | `<x-toast>` | `components/toast.blade.php` (auto-render di layout) |
| Notif | `<x-action-message>` | `components/action-message.blade.php` |
| Spinner | `<x-loading-spinner>` | `components/loading-spinner.blade.php` |
| Icon | `<x-icon>` | `components/icon.blade.php` |
| Layout | `<x-app-layout>` | `layouts/app.blade.php` (title prop, header slot) |
| Layout | `<x-guest-layout>` | `layouts/guest.blade.php` |

DILARANG buat komponen baru jika fungsi sudah ada di tabel di atas.
Jika butuh variant baru (mis. warna/size berbeda), EXTEND komponen yang ada via props, JANGAN buat file baru.

## Aturan Pakai Komponen
- Tombol aksi: `<x-loading-button>` (WAJIB di SETIAP klik, ada loadingText + target).
  **PENTING:** `target` adalah BLADE PROP, bukan `wire:target` (HTML attribute).
  - BENAR: `<x-loading-button wire:click="save" target="save" ...>`
  - SALAH: `<x-loading-button wire:click="save" wire:target="save" ...>` — spinner TIDAK muncul!
  - `target` prop men-trigger `wire:loading.attr="disabled"` + spinner SVG + text swap di dalam komponen.
  - Jika `target` prop tidak di-set, komponen tidak render spinner sama sekali.
  - `<x-cancel-button>` juga punya prop `target` (sama: gunakan `target=` bukan `wire:target=`).
- `<x-cancel-button>` WAJIB pakai `variant="secondary" size="lg"` di SEMUA form (modal & full-page) agar render border.
  Tanpa `variant="secondary"`, default `variant="modal"` render ghost button TANPA border (hanya `text-gray-600 hover:bg-gray-100`).
  Setiap action button WAJIB punya `wire:key` yang unik untuk mencegah konflik Livewire re-render.
  Contoh: `wire:key="btn-save-{{ $item->id }}"`.
  Untuk tombol di dalam loop tabel (`@forelse`/`@foreach`), WAJIB sertakan ID item di wire:key DAN wire:target.
  Tanpa wire:key, saat item dihapus dari loop, Livewire DOM-diff bisa mencocokkan button item A dengan item B → loading spinner muter di button salah.
  Contoh: `wire:click="edit({{ $item->id }})"` + `target="edit({{ $item->id }})"` + `wire:key="btn-edit-{{ $item->id }}"`.
  Konvensi naming wire:key: `btn-{action}-{id}` (button), `toggle-{action}-{id}` (toggle switch).
- SEMUA action button WAJIB pakai `<x-loading-button>` dengan loading state, TERMASUK navigasi:
  - "Tambah {Entity}" -> `wire:click="createEntity"` + redirect method di Livewire component.
  - "View/Detail" (icon) -> `wire:click="viewEntity({{ $item->id }})"` + redirect method.
  - "Edit" (icon/filled) -> `wire:click="editEntity({{ $item->id }})"` + redirect method.
  - Redirect method: `return $this->redirect(route('entity.show', $model), navigate: true);`
  - DILARANG raw `<a href="...">` dengan styling button untuk action/navigasi (kecuali breadcrumb text link).
  - Hanya breadcrumb dan pure text link yang boleh pakai raw `<a href>`.
  - Contoh redirect method di Livewire:
    ```php
    public function viewEntity($id)
    {
        $model = Model::findOrFail($id);
        $this->authorize('view', $model);
        return $this->redirect(route('entity.show', $model), navigate: true);
    }
    ```
- `<x-loading-button>` variants:
  - Filled: `primary`, `success`, `danger`, `warning`, `secondary` (background berwarna).
  - Icon-only: `icon-blue`, `icon-red`, `icon-green`, `icon-amber`, `icon-gray` (text berwarna + subtle hover bg, padding p-1.5).
  - Built-in `icon` prop (string, pakai outline Heroicons): `edit`, `delete`, `view`, `reset`, `check`, `close`, `external`, `plus`, `send`, `download`, `pdf`, `excel`, `copy`, `arrow-up`, `arrow-down`.
    Contoh: `<x-loading-button wire:click="edit({{ $item->id }})" target="edit({{ $item->id }})" variant="icon-blue" icon="edit" wire:key="btn-edit-{{ $item->id }}" title="Edit" />`.
  - KONVENSI ICON EXPORT (WAJIB konsisten di SEMUA halaman export):
    - Tombol Export Excel -> SELALU pakai `icon="excel"` (document-download style). DILARANG inline `<x-slot:icon>` SVG untuk excel.
    - Tombol Export PDF -> SELALU pakai `icon="pdf"` (document style). DILARANG inline `<x-slot:icon>` SVG untuk pdf.
    - Contoh: `<x-loading-button wire:click="exportExcel" target="exportExcel" variant="success" size="md" loadingText="Exporting..." title="Export Excel" icon="excel">Excel</x-loading-button>`.
    - Single source of truth icon ada di `components/loading-button.blade.php` (`$builtinIcons`). Jangan duplikasi SVG path di view.
  - Custom icon via slot `<x-slot:icon>` HANYA untuk ikon non-builtin (tidak ada di daftar di atas). JANGAN pakai slot untuk icon yang sudah ada built-in prop-nya.
  - Prop `iconClass` untuk override ukuran ikon (default `w-5 h-5` icon-only, `w-4 h-4` filled).
- Toggle switch: `<x-toggle-switch>` (WAJIB untuk status active/inactive toggle).
  Props: `active` (bool), `target` (wire target untuk loading), `disabled` (bool), `title`, `activeColor` (blue/green/red/amber, default blue).
  Contoh: `<x-toggle-switch wire:click="toggleActive({{ $user->id }})" :active="$user->is_active" target="toggleActive({{ $user->id }})" :disabled="$user->id == auth()->id()" title="Aktifkan/Nonaktifkan" />`.
- Batal: `<x-cancel-button>`. Hapus: `<x-delete-modal>`. Konfirmasi: `<x-confirm-modal>`.
- Select: `<x-searchable-select>` / `<x-multi-searchable-select>`. Filter: `<x-filter-popover>`.
- Form field: `<x-input-label>`, `<x-text-input>`, `<x-input-error>`.
  - WAJIB beri `placeholder` di SETIAP `<x-text-input>` (kecuali `type="date"`/`type="hidden"` yang punya native picker).
  - Placeholder berbahasa Indonesia, deskriptif, contoh: `placeholder="Nama lengkap"`, `placeholder="Alamat email"`.
  - Untuk `<x-searchable-select>` WAJIB pakai prop `placeholder` dan `searchPlaceholder`.
  - Field yang WAJIB diisi (required di `rules()`) HARUS pakai `:required="true"` di `<x-input-label>` agar muncul tanda bintang merah `*`.
    Contoh: `<x-input-label for="user_id" value="User" :required="true" />`.
    Jangan tambahkan `*` manual di value — gunakan prop `:required` agar konsisten (render `<span class="text-red-500 ml-0.5">*</span>`).
- WAJIB dukung dark mode (kelas `dark:...`), spacing/typography konsisten dengan menu sejenis.
- String UI berbahasa Indonesia (boleh hardcode, template belum pakai lang files).
- Breadcrumb WAJIB di full-page form (mis. Master Data > Modul > Edit).
- DILARANG menulis raw `<button wire:click>` dengan SVG spinner manual. SELALU pakai `<x-loading-button>` agar DRY.

## Livewire & Blade Gotchas (pelajaran dari bug fix — WAJIB dihindari)
1. **`wire:loading.class` syntax (Livewire v3)**:
   - BENAR: `wire:loading.class="hidden"` (menambah class `hidden` saat loading).
   - SALAH: `wire:loading.class.add="hidden"` — directive `.add` TIDAK ada di Livewire v3, tidak error tapi tidak bekerja → elemen tidak di-hide saat loading.
   - Untuk remove class: `wire:loading.class.remove="inline-block"` (ini valid).
2. **PHP string interpolation TIDAK mendukung expression**:
   - SALAH: `"class=\"{$isDisabled ? 'opacity-50' : ''}\""` → ParseError (unexpected `?`).
   - BENAR: ekstrak ke variabel dulu di blok `@php`: `$disabledClass = $isDisabled ? 'opacity-50' : '';` lalu `"class=\"{$disabledClass}\""`.
   - `{$...}` hanya support simple variable (`$var`, `$arr['key']`, `$obj->prop`), BUKAN ternary/function call.
3. **`wire:loading` + `display: flex` conflict**:
   - `wire:loading` mengeset inline style `display: ''` (string kosong) saat shown. Inline style **meng-override** Tailwind class `flex`.
   - Akibatnya: span dengan `class="flex items-center justify-center"` + `wire:loading` → saat shown jadi `display: inline` (bukan flex) → `items-center justify-center` tidak berfungsi → konten tidak ter-center.
   - SOLUSI: jangan bungkus konten yang perlu flex centering di span dengan `wire:loading`. Taruh `wire:loading` langsung pada elemen konten (SVG), jadikan flex child — di-center oleh parent button's `items-center justify-center`.
4. **Toggle switch positioning pattern (WAJIB ikuti pola ini)**:
   - Button: `relative inline-flex h-6 w-11 items-center justify-center` (center flex children).
   - Knob: `absolute top-1/2 left-0 -translate-y-1/2` + `translate-x-1`/`translate-x-6` (out of flex flow, positioned absolute). Tambah `wire:loading.class="hidden"` untuk hide saat loading.
   - Spinner: flex child langsung dengan `wire:loading` (di-center oleh button). Tidak perlu wrapper span.
   - Spinner color dinamis: `text-white` saat active (bg berwarna), `text-gray-600 dark:text-gray-300` saat inactive (bg abu).
5. **Component slot vs prop conflict**:
   - Prop `icon` dan slot `<x-slot:icon>` mengisi variabel `$icon` yang SAMA di Blade component, tapi dengan tipe berbeda (string vs `ComponentSlot` object).
   - Deteksi dengan: `$hasIconProp = is_string($icon) && filled($icon);` dan `$hasIconSlot = $icon instanceof \Illuminate\View\ComponentSlot && !$icon->isEmpty();`.
   - JANGAN pakai `isset($iconSlot)` — variabel `$iconSlot` TIDAK ADA (Livewire/Blade tidak membuat `{slotName}Slot`).
   - JANGAN pakai `filled($icon)` saja — `ComponentSlot` juga filled, bisa salah terdeteksi sebagai prop string → `isset($builtinIcons[$icon])` error karena object sebagai array key.
6. **`wire:key` WAJIB untuk semua action button di loop**:
   - Tanpa `wire:key`, saat item dihapus dari loop, Livewire DOM-diff mencocokkan button berdasarkan urutan → button posisi ke-3 (sebelumnya item C) sekarang jadi item D, tapi Livewire mengira masih item C → loading spinner muter di button salah.
   - Konvensi: `wire:key="btn-{action}-{id}"` (button), `wire:key="toggle-{action}-{id}"` (toggle switch).
   - Parent loop (`<tr>`, `<div>`) juga WAJIB punya `wire:key="row-{id}"` / `wire:key="item-{id}"`.
   - Button di luar loop (header action: export, create, save) TIDAK perlu `wire:key` (hanya 1 instance, tidak ada risk mismatch).
7. **Stale input value antar-entitas pada nested/tab form (morph carryover)**:
   - `<input wire:model="...">` TIDAK punya `value` attribute di HTML hasil render — nilai di-set client-side. Saat morph, jika node input dipakai ulang (`wire:key` sama) tapi path `wire:model` berubah ke entitas lain (mis. pindah tab), Livewire **mempertahankan nilai DOM lama** → nilai entitas A "bocor" tampil di input entitas B.
   - SOLUSI: tambahkan `row_key` stabil per baris di data array — `uuid` untuk baris baru (`(string) Str::uuid()`), `'{prefix}-{id}'` untuk persisted (mis. `'cat-'.$cat->id`). Pakai di `wire:key` semua wrapper (`tab-{row_key}`, `sub-{row_key}`, dst).
   - Untuk layout tab (hanya tab aktif di-render), WAJIB bungkus panel konten dengan `wire:key="cat-panel-{row_key}"` agar saat ganti tab seluruh subtree di-replace (node input dibuat ulang fresh), bukan di-morph dengan nilai DOM lama.
   - Extra key `row_key` di array aman — service save hanya membaca key eksplisit.
8. **Stale `wire:model` binding saat baris di-REORDER (arrow up/down/left/right)**:
   - Di Livewire 4, `wire:model` diimplementasikan sebagai closure `x-model` yang meng-capture **expression string** (mis. `items.0.name`) saat directive init — BUKAN dievaluasi ulang dari atribut.
   - Saat keyed row dipindah (swap posisi), morph memindahkan node & update atribut `wire:model` ke index baru, TAPI directive tidak re-init → input tetap terikat path index LAMA → menampilkan & menulis data item yang salah (terlihat "nama terduplikasi"/tidak berpindah).
   - SOLUSI: sertakan **index posisi** di `wire:key` wrapper yang berisi input `wire:model`, mis. `wire:key="item-{row_key}-{itemIndex}"`. Saat posisi berubah, key berubah → node di-render ulang fresh → directive init dengan expression baru yang benar.
   - Key gabungan `{row_key}-{index}` (bukan hanya `{index}`) tetap mempertahankan identitas entitas untuk baris yang TIDAK berpindah (pending value aman).
   - Alternatif pola aman: input tanpa `wire:model` — pakai `value="{{ ... }}"` + `wire:blur="updateX(...idx, $event.target.value)"`.
9. **Options `x-searchable-select`/`x-multi-searchable-select` yang dinamis bisa stale**:
   - `options: @js($options)` di `x-data` hanya dibaca SEKALI saat Alpine init; root `wire:ignore.self` membuat node tidak di-render ulang → opsi baru server-side (mis. record baru dibuat) tidak pernah masuk dropdown.
   - SOLUSI (sudah di komponen): opsi juga di-render ke `<div x-ref="optionsData" class="hidden">{!! json_encode($options) !!}</div>` — child TETAP ikut morph tiap render (`.self` hanya mengabaikan root). Saat dropdown dibuka, `refreshOptions()` membaca ulang elemen itu → selalu fresh.
   - Node yang 100% diisi Alpine (teks display, chevron, panel dropdown berisi x-for/x-if) juga WAJIB `wire:ignore` — tanpa itu morph Livewire menghapus konten tiap re-render dan Alpine tidak menulis ulang.
   - `componentId` deterministik: `md5($wireModel.'|'.$placeholder)` — JANGAN `uniqid()` (berubah tiap render).
   - JANGAN andalkan `wire:key` signature di root `wire:ignore.self` untuk refresh opsi — key berubah = node beda, risiko node ganda saat morph.
10. **Root literal WAJIB di Livewire view — jangan mulai dengan `@if`/`@include`**:
    - View Livewire yang root-nya `@if` + `@include` menempatkan morph marker SEBELUM root partial; Livewire menempelkan `wire:id` ke elemen dalam pertama (mis. banner), menyebabkan konten terduplikasi & kontrol kosong setelah update.
    - SOLUSI: selalu bungkus seluruh konten dalam SATU root HTML literal (`<div>...</div>`); kondisional/include ditaruh DI DALAM root tersebut.
11. **Signed URL + `HasEncryptedRouteKey` — WAJIB pass `$model->getRouteKey()`, BUKAN model**:
    - `URL::temporarySignedRoute` memanggil `route()` DUA kali internal (signature + URL final). Melempar model yang `getRouteKey()`-nya mengembalikan ciphertext baru tiap panggil (`Crypt::encryptString` IV acak) menghasilkan signature atas ciphertext A tapi URL berisi ciphertext B → selalu `InvalidSignatureException`.
    - SOLUSI: `URL::temporarySignedRoute('route.name', $expiry, ['param' => $model->getRouteKey()])` — dievaluasi sekali.

# File Storage (pola WAJIB)
Alur async via worker (JANGAN simpan file langsung di request):
1. Di Livewire Component: `use WithFileUploads`, simpan sementara via `FileStorageService::storeTemp($file, '{fitur}')` -> return `['path' => ..., 'original_name' => ...]`. Pass payload ke Service.
2. Di Service: bungkus `DB::transaction()`, set kolom `file_status = 'processing'`, simpan record, lalu `dispatch(ProcessXxx::class, $record->id, $tempPath, $originalName)` DI DALAM transaction.
3. Di Job (implements ShouldQueue, $tries=3, $timeout=120, ada method failed()):
   - Verifikasi temp file exists di disk 'local'.
   - Panggil `FileStorageService::moveFromTemp($tempPath, $originalName, '{fitur}', [$slug])` -> return `['path', 'name', 'size']`.
     Path final mengikuti konvensi `{app_env}/{fitur}/{segments}/{slug}_{YmdHis}.{ext}` via `buildPath()` — JANGAN copy-paste path builder di tiap Job.
   - Update record: `file_status = 'completed'` + `file_path/file_name/file_size/file_processed_at`, `file_error = null`.
   - Bila gagal: `file_status = 'failed'` + `file_error`, throw exception (untuk retry).
4. Download/preview/stream & delete: SELALU lewat `FileStorageService::download()` / `::stream()` (inline playback audio/video) / `::delete()` / `::exists()`. JANGAN pakai `Storage::disk()` langsung di route/component.
5. Disk pakai helper `file_disk()`; validasi upload pakai `config/file_upload.php` + helper `file_upload_validation_rule()`.
6. Cleanup temp orphan: scheduled command `uploads:cleanup-temp` (daily, hapus temp > 24 jam).

# Protokol Kerja AI (WAJIB DIIKUTI URUT)
FASE 1 - ANALISIS (tampilkan dulu, sebelum menulis kode):
- Ringkas dampak: file/model/migration/permission/menu apa yang tersentuh.
- Cek duplikasi: apakah sudah ada Service/Trait/Component/Enum serupa? Pakai ulang, jangan bikin baru.
- Cek relasi & efek samping (cascade delete, pivot, file terkait).
- Rencana permission + Policy + grouping + menu.

FASE 2 - RENCANA: daftar langkah bernomor + daftar file yang akan dibuat/diubah.

FASE 3 - EKSEKUSI: implementasi sesuai pola template.

FASE 4 - VERIFIKASI: jalankan/ajukan `php artisan migrate:fresh --seed`, cek tidak ada error, dan lampirkan CHECKLIST "Definition of Done".

Jika ada ambiguitas yang berdampak besar -> TANYA dulu, jangan berasumsi.

# Audit Log (spatie/laravel-activitylog)
- Model penting WAJIB pakai trait `LogsActivity` dengan `getActivitylogOptions()`: logOnly kolom relevan, `logOnlyDirty()`, `dontSubmitEmptyLogs()`.
- Beri `useLogName('{entity}')` konsisten agar mudah difilter.
- Aksi sensitif (delete, toggle status, impersonate, kirim notifikasi) HARUS terekam.

# Data Integrity & Transaksi
- Operasi multi-tabel (create/update dengan relasi, pivot, file) WAJIB dibungkus `DB::transaction()`.
- Cek dependency sebelum delete (mis. "tidak bisa dihapus karena masih punya relasi terkait") dan beri pesan jelas via HasNotification.
- Gunakan `findOrFail` + authorize di SETIAP aksi berbasis id.
- Normalisasi input konsisten (mis. `strtoupper` untuk kode) di Service, bukan di Component.

# Performa & Scalability
- WAJIB eager loading (`with`/`withCount`) untuk cegah N+1. Dilarang query di dalam loop Blade.
- Selalu paginate list (default 10-15/hal), jangan `->get()` untuk data tabel.
- Cache per-request untuk data yang dipakai berulang (pola `static $cache` seperti HasMenuItems).
- Filter/search server-side via Service + HasDynamicLike, gunakan `wire:model.live.debounce.300ms`.
- Query berat/eksport besar -> pertimbangkan queue/chunk.

# Real-Time (laravel/reverb)
- Untuk notifikasi/chat/data live: broadcast Event + listen via Livewire (`#[On('echo:...')]`).
- Broadcast harus ShouldBroadcast, kanal privat di-authorize di `routes/channels.php`.
- Jangan polling jika bisa broadcast.
- `resources/js/echo.js` adalah konfigurasi Echo kanonik — JANGAN ubah/duplikat konfigurasinya. Versi baku:
  ```js
  window.Echo = new Echo({
      broadcaster: 'reverb',
      key: import.meta.env.VITE_REVERB_APP_KEY,
      wsHost: import.meta.env.VITE_REVERB_HOST,
      wsPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
      wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
      forceTLS: (import.meta.env.VITE_REVERB_SCHEME || 'https') === 'https',
      enabledTransports: ['ws', 'wss'],
  });
  ```

## Menu Badge Realtime (pola Chat — sudah diterapkan)
- Item menu boleh punya key `'badge'` (angka unread) di `HasMenuItems::getMenuItems()`: sidebar menampilkan pill gradient (cap `99+`) saat expanded & dot `animate-ping` saat collapsed; navbar menampilkan pill yang sama. Render badge sudah ada di `sidebar.blade.php`/`navigation.blade.php` — cukup ISI key-nya.
- Hitung via 1 query, BUKAN loop: contoh `Chat::totalUnreadCountForUser($userId)` (join `chat_participants` + `chat_messages`, hormati `last_read_at` & `deleted_at` pivot per-user).
- Listener realtime ada di `HasMenuItems::getListeners()` (diwarisi Sidebar & Navigation): `echo-private:user.{id},NewChatMessage` + event lokal `chat-unread-changed` → handler no-op yang memicu re-render (`getMenuItems()` rehitung badge; cache-nya per-request).
- Setiap titik "dibaca" WAJIB dispatch `chat-unread-changed` agar badge turun tanpa reload (di `ChatIndex::markChatAsRead()` & `deleteChat()`).
- Menu lain yang butuh badge realtime: isi `'badge'` di item menu + listen event broadcast/event Livewire yang relevan via `getListeners()` trait yang sama — JANGAN bikin mekanisme badge baru.

# UX Detail (wajib, bukan opsional)
- Setiap tabel: empty state (ikon + pesan), loading state, dan pagination.
- Setiap form: validasi realtime (`rules()` + `validationAttributes()` Bahasa Indonesia), disable tombol saat proses.
- Aksi destruktif: SELALU pakai modal konfirmasi (`x-delete-modal`/`x-confirm-modal`).
- Feedback: SELALU notifikasi hasil (sukses/gagal) via HasNotification.
- Upload file: tampilkan status (processing/completed/failed) + progress, tombol download/preview bila selesai.
- Responsive: uji layout mobile (stack) & desktop.

## Toast Hasil Filter/Search (WAJIB di SEMUA halaman list)
Setiap perubahan search/filter WAJIB menampilkan toast jumlah hasil — pola `filterChanged`:

1. Properti: `public bool $filterChanged = false;`
2. Set flag di SEMUA hook `updating*` (search + setiap filter) dan `resetFilters()`:
   ```php
   public function updatingSearch()
   {
       $this->resetPage();
       $this->filterChanged = true;
   }

   public function resetFilters()
   {
       $this->statusFilter = '';
       $this->resetPage();
       $this->filterChanged = true;
       $this->notifySuccess('Filter berhasil direset.');
   }
   ```
3. Konsumsi flag di `render()` SETELAH query paginator (pakai `->total()`, akurat lintas halaman):
   ```php
   if ($this->filterChanged) {
       $this->notifySuccess("Ditemukan {$items->total()} data {entity}.");
       $this->filterChanged = false;
   }
   ```
   PENTING: `resetFilters()` sudah panggil notifySuccess sendiri — toast "Ditemukan N" tetap muncul setelahnya (dua toast berurutan, ini perilaku yang diinginkan).
- JANGAN panggil notifySuccess di hook `updating*` — hasil belum dihitung saat itu; selalu di `render()` setelah query.
- Bila halaman punya konteks tambahan (mis. kategori/grup terpilih), ekstrak penyusunan pesan ke method `searchResultMessage()` di component — jangan tulis logic pesan di Blade.

## Sorting Kolom Tabel (WAJIB di SEMUA tabel index)
Setiap tabel index WAJIB punya sorting kolom via 3 lapisan yang sudah disediakan — JANGAN tulis ulang logic-nya:

1. **Component** — pakai trait `App\Livewire\Traits\HasTableSorting`, set default kolom di `mount()`, teruskan ke Service di `render()`:
   ```php
   use AuthorizesRequests, HasNotification, HasTableSorting, WithPagination;

   public function mount()
   {
       $this->authorize('viewAny', Company::class);
       $this->sortField = 'name'; // kolom default
   }

   public function render(CompanyService $service)
   {
       $items = $service->getFiltered($this->search, sortField: $this->sortField, sortDir: $this->sortDir);
   }
   ```
   `sortBy($field)` sudah ada di trait: klik kolom sama = balik arah, kolom baru = asc, otomatis `resetPage()`.
2. **Service** — pakai trait `App\Traits\SortsQuery` (`use HasDynamicLike, SortsQuery;`), tambah parameter `?string $sortField = null, string $sortDir = 'asc'` di `getFiltered`, lalu:
   ```php
   $sortable = [ // WHITELIST WAJIB — key = nama field dari UI, value = kolom/ekspresi SQL
       'name' => 'companies.name',
       'users_count' => '(SELECT COUNT(*) FROM users WHERE users.company_id = companies.id)', // JANGAN alias withCount ('users_count') — Postgres tidak resolve alias di dalam ekspresi ORDER BY ... IS NULL
       'company' => '('.Company::select('name')           // relasi belongsTo -> subquery tanpa binding
           ->whereColumn('companies.id', 'users.company_id')->limit(1)->toSql().')',
       'status' => 'CASE users.approval_status '          // enum workflow -> CASE urutan enum, bukan alfabet
           .collect(UserApprovalStatus::cases())->map(fn ($s, $i) => "WHEN '{$s->value}' THEN {$i}")->implode(' ')
           .' ELSE '.count(UserApprovalStatus::cases()).' END',
   ];
   $this->applySorting($query, $sortable, $sortField, $sortDir, 'name', 'asc', 'companies.id');
   ```
   `applySorting()` menangani: NULL dianggap terkecil (atas saat asc, bawah saat desc), field tidak dikenal -> fallback default, dan tie-break stabil via kolom terakhir (default `id desc`; boleh diganti mis. `key asc`).
   Kolom many-to-many (mis. Role) JANGAN dibuat sortable — urutan "role pertama" ambigu & subquery morph-type rapuh lintas DB.
3. **Blade** — ganti `<th>` kolom sortable dengan `<x-sortable-header>` (kolom non-sortable seperti Aksi tetap `<th>` biasa):
   ```blade
   <x-sortable-header field="name" :sortField="$sortField" :sortDir="$sortDir">Nama</x-sortable-header>
   <x-sortable-header field="name" :sortField="$sortField" :sortDir="$sortDir" :compact="true">User</x-sortable-header> {{-- tabel px-4 py-2 --}}
   <th class="px-6 py-3 text-right ...">Aksi</th>
   ```
   Komponen sudah mengurus indikator arah (chevron), spinner saat `wire:target="sortBy('field')"`, dan warna kolom aktif.

# Design System & Responsive (WAJIB, bukan opsional)

## Prinsip Desain
- KONSISTENSI adalah prioritas #1. Ikuti pola visual yang sudah ada di template.
- Gunakan sistem spacing Tailwind: `px-4 sm:px-6 lg:px-8` untuk content padding (sudah ada di layout).
- Card/panel: `bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700`.
- Page header: judul `text-2xl font-bold text-gray-900 dark:text-white` + subjudul `text-sm text-gray-500 dark:text-gray-400`.
- Section header di form: `text-lg font-semibold text-gray-900 dark:text-white border-b border-gray-200 dark:border-gray-700 pb-2 mb-4`.
- Table header: `bg-gray-50 dark:bg-gray-700/50 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider`.
- Table row: `hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors`.
- Badge status: pakai method `badgeClass()` dari Enum, JANGAN hardcode warna di Blade.

## Field Height Consistency (WAJIB)
`<x-text-input>`, `<x-searchable-select>`, dan `<x-multi-searchable-select>` WAJIB punya tinggi & style yang sama saat berdampingan di form.
- `<x-text-input>` component sudah include `border text-sm px-3 py-2.5 rounded-lg` di merge class.
- `<x-searchable-select>` & `<x-multi-searchable-select>` trigger sudah pakai `border text-sm py-2.5 pl-4 pr-10 rounded-lg`.
- **PENTING:** `border` class WAJIB (untuk border-width 1px). `border-gray-300` saja hanya set warna, tidak set width → border tidak tampil.
- Textarea WAJIB pakai `border px-3 py-2 text-sm rounded-lg` (jangan tanpa padding/border, akan terlalu pendek & borderless).
- JANGAN override padding/border text-input dari usage (`class="mt-1 block w-full"` saja, tanpa `py-*`/`px-*`/`border-*`).
- JANGAN pakai `rounded-xl` atau `focus:ring-blue-500/40` di select component — WAJIB `rounded-lg` dan `focus:ring-blue-500` untuk konsistensi.
- **Margin-top (gap label-ke-field) WAJIB konsisten.** `<x-searchable-select>` & `<x-multi-searchable-select>` sudah include `mt-1` di outer `<div>` (hardcoded, tidak bergantung pada caller). `<x-text-input>` mengandalkan caller menambahkan `class="mt-1 block w-full"`.
  Jika field select & text-input diletakkan berdampingan dalam 1 grid row (mis. Cabang + Lokasi), TANPA `mt-1` yang konsisten pada select, box select akan terlihat lebih tinggi/rapat ke label dibanding text-input di sebelahnya — cek visual ini SETIAP kali menambah field baru berdampingan.

## Missing Computed Property (WAJIB dicek sebelum selesai)
Setiap `$this->xxxOptions` yang dipanggil di Blade (biasanya untuk `<x-searchable-select :options="$this->xxxOptions">`)
WAJIB punya method `getXxxOptionsProperty()` yang match di Livewire component-nya. Kesalahan umum: menambah field baru
di Blade modal (mis. modal "Kembalikan Alat" di halaman index) tapi lupa menambahkan computed property-nya di component
index (karena computed property yang sama sudah ada di component form terpisah, developer asumsi sudah ada).
Ini menyebabkan `Livewire\Exceptions\PropertyNotFoundException` runtime (baru ketahuan saat modal dibuka, tidak ketahuan saat static review Blade).
Sebelum menganggap task selesai, WAJIB grep `this->\w+Options` di semua Blade dan cross-check ke `function get\w+OptionsProperty` di component terkait.

## Policy untuk Aksi Transisi Status (WAJIB konsisten dgn permission di Blade)
Untuk aksi yang mengubah status entity (approve/reject/return/startBorrowing/dll), method Policy WAJIB:
1. Cek permission YANG SAMA dengan yang dipakai `@can(...)` di Blade untuk menampilkan tombolnya.
2. Cek status saat ini valid untuk transisi tersebut (mis. `startBorrowing` hanya valid dari status `Approved`).
JANGAN pakai `$this->authorize('update', $model)` (permission generic) untuk aksi transisi khusus — akan membuat
tombol yang terlihat di UI (di-gate permission spesifik seperti `logbook_approve`) gagal saat diklik oleh user yang
punya permission tersebut tapi tidak punya `update`, atau sebaliknya membuka celah user dengan `update` saja bisa
memicu transisi status yang seharusnya butuh permission khusus.

## Required Field Asterisk (WAJIB)
Field yang required WAJIB pakai `:required="true"` prop di `<x-input-label>`:
```blade
<x-input-label for="code" value="Kode Alat" :required="true" />
```
Akan render: `Kode Alat *` (asterisk merah).
Cek `rules()` di Livewire component untuk menentukan field mana yang required (`required` validation rule).

## Dark Mode Color Palette (WAJIB konsisten)
Semua input field di dark mode WAJIB pakai `dark:bg-gray-700` (abu-abu), BUKAN `dark:bg-gray-900` (hitam).
Ini untuk konsistensi visual dengan `<x-searchable-select>` dan `<textarea>` yang sudah pakai `gray-700`.

| Element | Light | Dark | Catatan |
|---------|-------|------|---------|
| Input text (`<x-text-input>`) | `bg-white` | `dark:bg-gray-700` | Update component jika masih `gray-900` |
| Textarea (raw) | `bg-white` | `dark:bg-gray-700` | Border: `dark:border-gray-600` |
| Searchable select trigger | `bg-white` | `dark:bg-gray-700` | Border: `dark:border-gray-600` |
| Card/panel | `bg-white` | `dark:bg-gray-800` | |
| Table header | `bg-gray-50` | `dark:bg-gray-700/50` | |
| Page background | `bg-gray-100` | `dark:bg-gray-900` | Hanya background utama, BUKAN input |
| Border | `border-gray-200` | `dark:border-gray-700` | Card/section |
| Border input | `border-gray-300` | `dark:border-gray-600` | Input field |
| Text primary | `text-gray-900` | `dark:text-white` | |
| Text secondary | `text-gray-500` | `dark:text-gray-400` | |
| Focus ring | `focus:ring-blue-500` | `dark:focus:ring-blue-400` | |

## Custom Scrollbar (WAJIB — sudah tersedia di `resources/css/app.css`)
- `.custom-scrollbar` WAJIB dipasang di SEMUA container scrollable (`overflow-x-auto`/`overflow-y-auto`): wrapper tabel, sidebar nav, panel chat, dropdown select, list di modal, dll. Sudah dark-mode aware via `.dark` variant — jangan tulis variant sendiri.
- Scrollbar halaman (elemen `html`) sudah distyle global di app.css — JANGAN override.
- `.navbar-scroll` = scrollbar disembunyikan total; HANYA untuk nav horizontal yang scroll-nya tidak perlu terlihat.
- DILARANG menulis CSS scrollbar baru (`::-webkit-scrollbar`, `scrollbar-width`, dll) di file lain atau inline style — extend/pakai `.custom-scrollbar` agar konsisten.

## Responsive WAJIB (cek di setiap halaman)
- Mobile-first: tulis class mobile dulu, lalu `sm:`, `md:`, `lg:` untuk breakpoint ke atas.
- Tabel: gunakan `overflow-x-auto` wrapper di luar `<table>` untuk horizontal scroll di mobile.
- Grid form: `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4` (1 kolom mobile, 2 tablet, 3 desktop).
- Action bar: tombol `w-full sm:w-auto` (full-width mobile, auto desktop).
- Floating/sticky action bar (card berisi tombol aksi yang menempel di tepi viewport): JANGAN mepet tepi (`bottom-0`/`top-0`). Selalu beri offset `sticky bottom-3 sm:bottom-4` (atau `top-3`/`top-4` untuk bar atas) + `rounded-lg` + `shadow-lg` — terlihat mengambang, tidak tertutup browser chrome/toolbar mobile, dan tidak mengganjal konten saat scroll.
- Filter & search: stack vertical di mobile (`flex flex-col sm:flex-row gap-3`), horizontal di desktop.
- Modal: `max-w-2xl` default, content `px-4 py-4 sm:p-6` (padding lebih kecil di mobile).
- Sidebar: sudah auto-collapse di mobile via Alpine store (jangan override).
- Pagination: `hidden sm:flex` untuk prev/next text, cukup ikon di mobile.
- Empty state: centered, `py-12 text-center`, ikon `h-12 w-12 mx-auto text-gray-400`.
- Font size: `text-sm` untuk tabel/form (compact), `text-base` untuk page header, `text-xs` untuk meta/badge.
- Bar aksi/header dengan beberapa tombol (export, filter, tambah): WAJIB `flex-wrap` — banyak tombol wrap ke baris baru di mobile, bukan overflow horizontal.
- Header list (search + filter + action bar) dengan > 3 tombol aksi: baris horizontal mulai `lg:flex-row`, BUKAN `sm:flex-row` — di tablet/medium (sm–lg) tombol banyak masih melebihi lebar layar dan terdorong keluar ("offside"). Pola: `flex-col lg:flex-row lg:items-center gap-3`, baris tombol `flex flex-wrap items-center gap-2 w-full lg:w-auto lg:justify-end`. Header dengan <= 3 tombol tetap boleh `sm:flex-row`.
- Pola action bar > 3 tombol: pisah 2 grup.
  - GRUP UTAMA di baris atas, urutan WAJIB `Excel -> PDF -> Tambah`. Tombol "Tambah" pakai `flex-1 lg:flex-none` agar mengisi sisa baris di mobile.
  - GRUP SEKUNDER (import, folder, bulk action, dst) dibungkus div sendiri `flex flex-wrap items-center gap-2 w-full lg:w-auto lg:order-3` — di mobile turun ke baris baru, tiap tombolnya `flex-1 lg:flex-none` agar mengisi lebar secara rata (profesional, tidak ada celah kosong).
  - Di `lg:`, pertahankan urutan desktop dengan `lg:order-*`: Excel `lg:order-1`, PDF `lg:order-2`, grup sekunder `lg:order-3`, Tambah `lg:order-4` — Tambah tetap paling kanan (primary CTA). Di mobile tidak ada class order → mengikuti urutan DOM.
  - Guard container sekunder dengan `@if` gabungan permission agar div kosong tidak menghasilkan gap/baris kosong.
- Header card `justify-between` (judul + kontrol kanan seperti toggle/badge): WAJIB `flex-wrap` + `gap-y-*`, atau `flex-col sm:flex-row`. Jangan biarkan kontrol menekan judul di layar sempit.
- `flex-1` di dalam `flex items-center` yang berisi input/teks: WAJIB `min-w-0` — tanpa itu `min-width:auto` membuat anak tidak bisa menyusut di bawah intrinsic width → overflow di mobile.
- Teks panjang di breadcrumb/chip/badge bar (mis. nama kategori): parent `min-w-0`, ikon `shrink-0`, teks `truncate` + `title` attr untuk full text.

## Aksesibilitas Dasar
- Setiap input WAJIB punya `<x-input-label>` dengan `for` attribute.
- Tombol icon-only WAJIB punya `title` atau `aria-label`.
- Kontras warna: gunakan palet Tailwind (gray-900/white untuk teks utama, gray-500/400 untuk sekunder).
- Focus ring: `focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800`.
- `x-cloak` pada elemen Alpine yang ada `x-show` untuk mencegah flash sebelum init.

# Error Handling (pola seragam)
Bungkus aksi Service call dengan try/catch:
- catch AuthorizationException -> notifyError("Anda tidak memiliki izin...")
- catch ValidationException -> notifyValidationError($e) lalu rethrow
- catch \Exception -> log error + notifyError("Terjadi kesalahan sistem. Silakan coba lagi.")

JANGAN bocorkan pesan exception mentah ke user.

# Testing & Quality Gate
- Sertakan minimal Feature test (PHPUnit ^12, attribute `#[DataProvider]`) untuk: authorize gagal/berhasil, CRUD, dan permission gate.
- Test yang menguji izin WAJIB memakai user dengan permission eksplisit (`givePermissionTo(...)`), BUKAN super admin — `Gate::before` super admin melewati semua Policy sehingga test tidak membuktikan apa-apa.
- Setiap export Excel/PDF baru WAJIB ditambahkan ke data provider `tests/Feature/ExportTest.php` (file benar-benar digenerate + ditolak tanpa izin export).
- Perilaku cache yang men-serialize: uji dengan `config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false])` + `Cache::forgetDriver('array')` (lihat `SystemConfigurationCacheTest`) — store `array` default di test TIDAK men-serialize sehingga bug objek di cache tidak tertangkap.
- Verifikasi: `php artisan test`, `php artisan migrate:fresh --seed`, `php artisan view:cache`, `./vendor/bin/pint <file yang diubah>`.
- Factory & Seeder idempotent; daftarkan seeder baru di DatabaseSeeder dengan urutan benar (Permission -> Role -> data master -> dst).

# Integrasi SSO (kontrak dengan sso-server — JANGAN ubah sepihak)
- Login: OAuth2 Authorization Code ke sso-server (`config('services.sso.*')`, aktif bila `IS_USING_SSO=true`); callback di `App\Http\Controllers\Auth\SsoAuthController` (validasi `state` di session).
- Endpoint sinkronisasi dari sso-server di `routes/api.php` prefix `/api/sso` (`ping`, `users`, `users/sync`, `users/remove`, `users/sync-roles`, `roles`, `roles/sync`, `roles/delete`, `permissions`), dilindungi `throttle:60,1` + middleware `sso.secret` (header `X-SSO-Secret`, dibandingkan dengan `hash_equals` terhadap `SSO_API_SECRET`).
- Mengubah path/payload endpoint ini WAJIB diikuti perubahan `AppSyncService`/`RemoteAppService` di sso-server (dan sebaliknya).

# Security-Aware (WAJIB, bukan opsional)
- Semua endpoint/aksi ter-authorize (Policy). Tidak ada aksi tanpa permission.
- Validasi & sanitasi semua input; mass-assignment aman (`$fillable` eksplisit).
- File: validasi mime & size via config/file_upload.php; jangan percaya nama file dari client.
- Jangan hardcode secret; pakai .env. Hormati fitur SSO/impersonate yang sudah ada.

# Encrypted Route Model Binding (WAJIB untuk semua model yang tampil di URL)
- Setiap Model yang dipakai di route parameter WAJIB pakai trait `App\Traits\HasEncryptedRouteKey`.
  Tujuan: ID di URL berupa ciphertext, tidak bisa ditebak/di-enumerate (cegah IDOR).
- Route tetap ditulis normal: `Route::get('/{module}/edit', fn (Module $module) => ...)`.
  Laravel otomatis memanggil `getRouteKey()` saat generate URL dan `resolveRouteBinding()` saat resolve.
- Saat membuat link: `route('master-data.modules.edit', $module)` -> URL berisi ID terenkripsi otomatis.
- Saat menerima ID di Livewire method (mis. `edit($id)`): DEKRIPSI dulu dengan
  `Crypt::decryptString($id)` atau gunakan route-model-binding di route, JANGAN pakai ID mentah.
- CATATAN: enkripsi ID BUKAN pengganti otorisasi. Tetap WAJIB `$this->authorize(...)` / Policy.
- Jangan apply ke model yang TIDAK muncul di URL (mis. pivot table, log).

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

# Dilarang
- Menyisakan field mati / logic di Blade / hardcode role-permission di view
- Membuat duplicate component/service/trait
- Membuat fitur tanpa permission + Policy
- Menyimpan file secara sinkron di request (harus lewat Job/worker)
- Membuat migration `add_*` baru untuk tabel yang schema-nya masih boleh diubah
- Membuat migration dengan timestamp yang SAMA dengan migration lain (konflik di tabel `migrations` Laravel → salah satu migration bisa ter-skip & tabel tidak dibuat). WAJIB gunakan timestamp unik (increment detik/menit jika perlu).
- `DB::statement()` / raw SQL khusus satu driver di migration (generated column, partial index `WHERE`, trigger) — WAJIB API Blueprint portable atau logic di Model; `unique` + `softDeletes` yang boleh dipakai ulang WAJIB pola kolom marker + model event (lihat aturan PORTABEL)
- Menggunakan ID mentah (angka) di URL untuk model yang punya HasEncryptedRouteKey
- Membuat action button tanpa wire:key dan loading state
- Memakai modal untuk form kompleks (nested/repeater/upload file) -- gunakan full-page form
- Membuat komponen Blade baru jika fungsi sudah ada di inventaris komponen
- Hardcode spacing/warna/typography yang inkonsisten dengan design system template
- Membuat tabel tanpa overflow-x-auto (horizontal scroll di mobile)
- Membuat form grid tanpa breakpoint responsif (harus adaptif 1/2/3 kolom)
- Membuat full-page form dengan `max-w-*` atau `mx-auto` — gunakan `w-full` (form full-width)
- Membuat action bar di dalam main card dengan `bg-gray-50` — gunakan card terpisah dengan `border`
- Menggunakan `dark:bg-gray-900` untuk input field — WAJIB `dark:bg-gray-700` (konsisten dengan searchable-select & textarea)
- Menggunakan `wire:target=` pada `<x-loading-button>`/`<x-cancel-button>` — gunakan `target=` (Blade prop). `wire:target=` hanya untuk plain `<button>`.
- `orderBy` manual/hardcode di Livewire component atau inline `<th>` sortable -- WAJIB `SortsQuery` di Service + `<x-sortable-header>` di blade
- Sorting tanpa whitelist `$sortable` di Service (field bebas = celah SQL injection di orderByRaw)
- Membuat kolom relasi many-to-many (mis. Role) sortable -- urutan ambigu dan rapuh lintas DB
- Menulis CSS scrollbar baru/inline (`::-webkit-scrollbar`, `scrollbar-width`) -- WAJIB pakai `.custom-scrollbar` dari `app.css`
- Membuat action/navigasi button dengan raw `<a href>` (kecuali breadcrumb text link) -- WAJIB pakai `<x-loading-button>` dengan redirect method
- Membuat action button tanpa wire:key dan loading state
- Membuat `<x-text-input>` tanpa `placeholder` (kecuali type="date"/"hidden") -- WAJIB placeholder deskriptif bahasa Indonesia
- Membuat field required tanpa `:required="true"` di `<x-input-label>` -- WAJIB tanda bintang merah `*` untuk field wajib
- Membuat sticky action bar mepet tepi (`bottom-0`/`top-0`) -- WAJIB offset `bottom-3 sm:bottom-4`/`top-3`/`top-4`
- Membuat bar aksi/header `justify-between` tanpa `flex-wrap` -- tombol/kontrol overflow di mobile
- Memakai `sm:flex-row` pada header list dengan > 3 tombol aksi -- tombol terdorong keluar layar di tablet; gunakan `lg:flex-row`
- Mencampur tombol sekunder (import/folder/bulk) sebaris dengan trio utama Excel/PDF/Tambah -- pisah jadi baris sendiri dengan pola grup utama/sekunder
- `flex-1` tanpa `min-w-0` di dalam flex row -- anak tidak bisa menyusut, overflow di layar sempit
- Membuat halaman list tanpa toast "Ditemukan N data" saat search/filter berubah -- WAJIB pola `filterChanged` + notify di `render()`
- Memanggil notify di hook `updating*` untuk hasil filter -- hasil belum dihitung; notify HANYA di `render()` setelah query paginator
- Membuat mekanisme badge menu baru -- WAJIB pakai key `'badge'` di `HasMenuItems` + listener yang sudah ada

# Modal Form Pattern (WAJIB ikuti pola bos-apps)
Untuk modal form (tambah/edit data), JANGAN pakai `<x-modal>` component (yang punya `x-transition`).
Gunakan pola `@if($showModal)` + `@entangle` + custom HTML seperti bos-apps:

```blade
@if($showModal)
    <div class="fixed inset-0 z-50 overflow-y-auto" x-data="{ show: @entangle('showModal') }">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75 dark:bg-gray-900 dark:bg-opacity-75" @click="$wire.closeModal()"></div>
            <div class="inline-block align-bottom w-full bg-white dark:bg-gray-800 rounded-lg text-left shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
                <form wire:submit="save">
                    <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
                            {{ $editMode ? 'Edit' : 'Tambah' }}
                        </h3>
                        {{-- form fields --}}
                    </div>
                    <div class="bg-gray-50 dark:bg-gray-900 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                        <x-loading-button type="submit" target="save" variant="primary" size="lg" loadingText="Menyimpan..." class="w-full sm:w-auto">
                            {{ $editMode ? 'Update' : 'Simpan' }}
                        </x-loading-button>
                        <x-cancel-button wire:click="closeModal" target="closeModal" variant="secondary" size="lg" class="mt-3 sm:mt-0 w-full sm:w-auto" />
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
```

Alasan:
- `@if($showModal)` = modal unload **instant** saat `showModal=false` (di re-render yang sama dengan server response). Spinner & modal hilang bersamaan — tidak ada delay transition.
- `<x-modal>` component pakai `x-transition` (200ms fade) → spinner hilang duluan sebelum modal tertutup (UX inconsistency).
- Action bar di dalam modal card dengan `bg-gray-50 dark:bg-gray-900` + `sm:flex-row-reverse` (Submit kanan, Cancel kiri).
- Backdrop click → `$wire.closeModal()` (Livewire method, bukan Alpine state).

Untuk confirmation modal (delete): pakai `<x-delete-modal>` dengan `confirmMethod` prop (TIDAK perlu custom slot).
```blade
<x-delete-modal wire:model="showDeleteModal" title="Hapus Data" message="Yakin ingin menghapus?" confirmMethod="delete" />
```
Button confirm di dalam `<x-delete-modal>` sudah pakai plain `<button>` dengan `wire:loading` spinner (pola bos-apps).

# Action Modal Pattern (approve/reject/return dll) — WAJIB pakai plain `<button>`, BUKAN `<x-loading-button>`
Untuk modal yang berisi konfirmasi aksi (approve, reject, return, close, dll), JANGAN pakai `<x-loading-button>` component.
Gunakan **plain `<button>`** dengan `wire:loading` directive langsung pada spinner SVG (pola bos-apps `<x-action-modal>`).

Alasan: `<x-loading-button>` pakai `wire:loading.class.remove="hidden"` + `wire:loading.class.add="inline-flex"` yang TIDAK reliable
di Livewire v3 untuk elemen di dalam `@if` block. Plain `<button>` dengan `wire:loading` (default hide/show) lebih simple & reliable.

## Aturan WAJIB untuk Action Modal (approve/reject/return):
1. **JANGAN pakai `x-data` atau `@entangle`** di modal div. Pakai plain `<div class="fixed inset-0...">` saja.
   `@entangle` mengganggu `wire:loading` karena trigger Alpine reactivity saat property change.
2. **Backdrop click**: pakai `@click="$wire.set('showXxxModal', false)"` (bukan `$wire.showXxxModal = false`).
3. **Cancel button WAJIB punya `target` prop**: `<x-cancel-button ... target="closeXxxModal" ... />`.
   Tanpa `target`, cancel-button render plain button tanpa loading state.
4. **Action button**: plain `<button>` dengan `wire:loading` (bukan `<x-loading-button>`).

Pattern lengkap (copy-paste, ganti method name & warna):
```html
@if($showApproveModal)
    <div class="fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 transition-opacity bg-gray-500 bg-opacity-75 dark:bg-gray-900 dark:bg-opacity-75" @click="$wire.set('showApproveModal', false)"></div>
            <div class="inline-block align-bottom w-full bg-white dark:bg-gray-800 rounded-lg text-left shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    {{-- modal content --}}
                </div>
                <div class="bg-gray-50 dark:bg-gray-900 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse gap-2">
                    <button wire:click="approveReview"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-base font-medium rounded-lg shadow-sm transition-all w-full sm:w-auto disabled:opacity-70 disabled:cursor-not-allowed"
                        wire:loading.attr="disabled"
                        wire:loading.class="opacity-70 cursor-not-allowed"
                        wire:target="approveReview">
                        <svg wire:loading wire:target="approveReview" class="animate-spin h-5 w-5" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        Setujui
                    </button>
                    <x-cancel-button wire:click="$set('showApproveModal', false)" target="closeApproveModal" wire:key="btn-approve-cancel" variant="secondary" size="lg" class="mt-3 sm:mt-0 w-full sm:w-auto" />
                </div>
            </div>
        </div>
    </div>
@endif
```

Untuk form submit (reject dengan alasan wajib): bungkus dalam `<form wire:submit="rejectReview">` dan pakai `type="submit"` di button.
Warna button: `bg-emerald-600` (approve/success), `bg-red-600` (reject/danger), `bg-blue-600` (info/primary).
