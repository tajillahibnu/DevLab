<?php

namespace Database\Seeders\Queue;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\Hris\Models\Unit;
use Modules\Queue\Models\QueueChannel;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $unitIds = (class_exists(Unit::class) && Schema::hasTable('units'))
            ? Unit::pluck('id', 'code')
            : collect();

        QueueChannel::firstOrCreate(
            ['code' => 'UMUM-ADMISI'],
            [
                'name' => 'Antrian Umum / Loket Pendaftaran',
                'category' => 'general',
                'prefix' => 'U',
                'unit_id' => $unitIds['ADMISI'] ?? null,
                'requires_identity' => false,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'KONSUL-POLI'],
            [
                'name' => 'Antrian Konsultasi Dokter',
                'category' => 'consultation',
                'prefix' => 'A',
                'unit_id' => $unitIds['POLI-UMUM'] ?? null,
                'requires_identity' => true,
                'requires_doctor_schedule' => true,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'FARMASI-OBAT'],
            [
                'name' => 'Antrian Penyerahan Obat Farmasi',
                'category' => 'supporting',
                'prefix' => 'F',
                'unit_id' => $unitIds['FARMASI'] ?? null,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'LAB-SAMPLING'],
            [
                'name' => 'Antrian Laboratorium',
                'category' => 'supporting',
                'prefix' => 'L',
                'unit_id' => $unitIds['LAB'] ?? null,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );
        QueueChannel::firstOrCreate(
            ['code' => 'RAD-PERIKSA'],
            [
                'name' => 'Antrian Radiologi',
                'category' => 'supporting',
                'prefix' => 'R',
                'unit_id' => $unitIds['RADIOLOGI'] ?? null,
                'requires_identity' => true,
                'requires_doctor_schedule' => false,
            ]
        );
    }
}
