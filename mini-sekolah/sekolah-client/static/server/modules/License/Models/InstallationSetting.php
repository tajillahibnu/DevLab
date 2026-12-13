<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Model;

class InstallationSetting extends Model
{
    protected $fillable = [
        'school_name',
        'npsn',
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
        'allow_partial_payment',
        'require_counseling_clearance_for_rapor',
    ];

    protected $hidden = ['api_token_encrypted'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'allow_partial_payment' => 'boolean',
            'require_counseling_clearance_for_rapor' => 'boolean',
        ];
    }
}
