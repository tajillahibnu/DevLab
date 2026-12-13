<?php

namespace Database\Seeders\Queue;

use Illuminate\Database\Seeder;
use Modules\Hris\Models\Unit;
use Modules\Queue\Models\QueueChannel;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tuUnit = Unit::where('code', 'TU')->first();

        QueueChannel::updateOrCreate(['code' => 'LOKET-TU'], ['name' => 'Loket Tata Usaha & Surat', 'category' => 'general', 'prefix' => 'T', 'unit_id' => $tuUnit?->id, 'requires_student_verification' => false]);
        QueueChannel::updateOrCreate(['code' => 'PPDB'], ['name' => 'Penerimaan Siswa Baru (PPDB)', 'category' => 'ppdb', 'prefix' => 'P', 'unit_id' => $tuUnit?->id, 'requires_student_verification' => false]);
        QueueChannel::updateOrCreate(['code' => 'AKADEMIK'], ['name' => 'Layanan Akademik & Rapor', 'category' => 'akademik', 'prefix' => 'A', 'unit_id' => $tuUnit?->id, 'requires_student_verification' => true]);
        QueueChannel::updateOrCreate(['code' => 'KEUANGAN'], ['name' => 'Loket Pembayaran SPP', 'category' => 'keuangan', 'prefix' => 'K', 'unit_id' => $tuUnit?->id, 'requires_student_verification' => true]);
    }
}
