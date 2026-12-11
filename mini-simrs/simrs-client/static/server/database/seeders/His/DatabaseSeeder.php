<?php

namespace Database\Seeders\His;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\His\Models\Patient;
use Modules\His\Models\ServiceCatalog;
use Modules\Hris\Models\Unit;
use Modules\Queue\Models\QueueChannel;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Patient::updateOrCreate(
            ['mrn' => 'RM-000001'],
            [
                'nik' => '3174011405900001',
                'bpjs_number' => '0001234567890',
                'name' => 'Siti Aminah',
                'gender' => 'P',
                'birth_date' => '1990-05-14',
                'phone' => '081234567890',
                'address' => 'Jl. Melati No. 8',
            ]
        );

        $unitIds = (class_exists(Unit::class) && Schema::hasTable('units'))
            ? Unit::pluck('id', 'code')
            : collect();

        $channelIds = (class_exists(QueueChannel::class) && Schema::hasTable('queue_channels'))
            ? QueueChannel::pluck('id', 'code')
            : collect();

        ServiceCatalog::firstOrCreate(
            ['code' => 'KONSUL-UMUM'],
            [
                'name' => 'Konsultasi Dokter Umum',
                'category' => 'consultation',
                'unit_id' => $unitIds['POLI-UMUM'] ?? null,
                'facility_fee_idr' => 25000,
                'doctor_fee_idr' => 75000,
                'total_price_idr' => 100000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'TIND-NEBU'],
            [
                'name' => 'Tindakan Nebulizer',
                'category' => 'procedure',
                'unit_id' => $unitIds['POLI-UMUM'] ?? null,
                'facility_fee_idr' => 45000,
                'doctor_fee_idr' => 35000,
                'total_price_idr' => 80000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'LAB-DL'],
            [
                'name' => 'Pemeriksaan Darah Lengkap',
                'category' => 'laboratory',
                'unit_id' => $unitIds['LAB'] ?? null,
                'queue_channel_id' => $channelIds['LAB-SAMPLING'] ?? null,
                'facility_fee_idr' => 95000,
                'doctor_fee_idr' => 25000,
                'total_price_idr' => 120000,
            ]
        );

        ServiceCatalog::firstOrCreate(
            ['code' => 'RAD-THX'],
            [
                'name' => 'Foto Rontgen Thorax PA',
                'category' => 'radiology',
                'unit_id' => $unitIds['RADIOLOGI'] ?? null,
                'queue_channel_id' => $channelIds['RAD-PERIKSA'] ?? null,
                'facility_fee_idr' => 140000,
                'doctor_fee_idr' => 60000,
                'total_price_idr' => 200000,
            ]
        );
    }
}
