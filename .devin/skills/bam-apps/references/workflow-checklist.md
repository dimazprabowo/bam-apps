# UX Detail, Error Handling, Testing, Security, DoD & Larangan

> Bagian dari skill `bam-apps`. Baca file ini SEBELUM menyatakan task selesai.

# UX Detail (wajib, bukan opsional)
- Setiap tabel: empty state (ikon + pesan), loading state, dan pagination.
- Setiap form: validasi realtime (`rules()` + `validationAttributes()` Bahasa Indonesia), disable tombol saat proses.
- Aksi destruktif: SELALU pakai modal konfirmasi (`x-delete-modal`/`x-confirm-modal`).
- Feedback: SELALU notifikasi hasil (sukses/gagal) via HasNotification.
- Upload file: tampilkan status (processing/completed/failed) + progress, tombol download/preview bila selesai.
- Responsive: uji layout mobile (stack) & desktop.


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

