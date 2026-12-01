# Aturan Migration Portabel & Naming Tabel

> Bagian dari skill `bam-apps`. Baca file ini SEBELUM menulis/mengubah migration.

- **PERHATIKAN NAMA TABEL:** Laravel auto-pluralize nama model ke nama tabel via inflector.
  Untuk kata non-English atau kata yang inflector salah (mis. `evidence` dianggap uncountable → `alat_evidence` bukan `alat_evidences`), WAJIB set `protected $table` di Model JIKA migration create tabel dengan nama yang berbeda dari konvensi.
  Cara aman: gunakan `Schema::create("nama_tabel_sesuai_konvensi", ...)` di migration, dan pastikan Model cocok (either ikut konvensi inflector atau set `$table` eksplisit).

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
