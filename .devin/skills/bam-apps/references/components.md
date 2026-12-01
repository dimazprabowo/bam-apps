# Inventaris & Aturan Pakai Komponen

> Bagian dari skill `bam-apps`. Baca file ini SEBELUM membuat komponen baru atau menulis action button.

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

