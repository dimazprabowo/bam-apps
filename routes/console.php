<?php

use App\Models\SystemConfiguration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sapu file upload sementara (temp/*) yang gagal/tidak diproses worker.
Schedule::command('uploads:cleanup-temp')->daily();

// Reminder kalibrasi alat harian (expired + jatuh tempo sesuai threshold dari konfigurasi sistem).
// Jam eksekusi dibaca dari system_config('alat.reminder.schedule_time') — default 08:00.
// Skip otomatis jika alat.reminder.is_active=false (dicek juga di service level).
// Guard try/catch: schedule definition dieksekusi saat boot SEMUA artisan command,
// termasuk saat DB belum ada (test :memory:, migrate pertama, config:cache di CI).
$kalibrasiReminderEnabled = true;
$kalibrasiReminderTime = '08:00';
try {
    if (Schema::hasTable('system_configurations')) {
        $kalibrasiReminderEnabled = (bool) SystemConfiguration::get('alat.reminder.is_active', true);
        $kalibrasiReminderTime = SystemConfiguration::get('alat.reminder.schedule_time', '08:00');
    }
} catch (Throwable) {
}

Schedule::command('alat:send-kalibrasi-reminders')
    ->when(fn () => $kalibrasiReminderEnabled)
    ->dailyAt($kalibrasiReminderTime);
