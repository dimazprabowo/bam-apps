# Form Strategy & Modal Patterns

> Bagian dari skill `bam-apps`. Baca file ini saat membangun form/modal.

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
