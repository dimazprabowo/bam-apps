# Sorting Kolom Tabel & Toast Hasil Filter

> Bagian dari skill `bam-apps`. Baca file ini saat membuat halaman list/index.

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

