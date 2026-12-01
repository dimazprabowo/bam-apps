# Livewire & Blade Gotchas

> Bagian dari skill `bam-apps`. Baca file ini saat menulis Livewire component/Blade dengan wire:loading, wire:key, wire:model, atau Alpine.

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

