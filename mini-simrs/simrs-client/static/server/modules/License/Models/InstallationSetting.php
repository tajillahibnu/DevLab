<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'facility_name',
    'facility_address',
    'facility_phone',
    'facility_timezone',
    'receipt_footer',
    'require_initial_assessment_before_soap',
    'stock_allocation_strategy',
    'require_pharmacy_verification',
    'default_embalase_fee_idr',
    'default_racikan_fee_idr',
    'allow_partial_payment',
    'installation_uid',
    'connectivity_mode',
    'monitoring_base_url',
    'api_token_encrypted',
    'public_key_pem',
    'signing_kid',
    'license_status',
    'active_plan_type',
    'local_balance',
    'expires_at',
    'last_applied_sequence_no',
    'last_monotonic_ts',
    'last_signed_payload',
])]
#[Hidden(['api_token_encrypted'])]
class InstallationSetting extends Model
{
    protected function casts(): array
    {
        return [
            'require_initial_assessment_before_soap' => 'boolean',
            'require_pharmacy_verification' => 'boolean',
            'default_embalase_fee_idr' => 'integer',
            'default_racikan_fee_idr' => 'integer',
            'allow_partial_payment' => 'boolean',
            'local_balance' => 'integer',
            'expires_at' => 'datetime',
            'last_applied_sequence_no' => 'integer',
            'last_monotonic_ts' => 'integer',
        ];
    }
}
