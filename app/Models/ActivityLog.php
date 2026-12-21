<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log aktivitas aplikasi (create/update/delete) lintas kecamatan.
 *
 * Tabel tunggal `activity_logs` dengan kolom `kecamatan_id` — sengaja TIDAK
 * memakai trait TenantAware (tidak disuffix per kecamatan) karena juga
 * menampung operasi level kabupaten/master dan memudahkan audit lintas wilayah.
 */
class ActivityLog extends Model
{
    protected $table = 'activity_logs';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'kecamatan_id' => 'integer',
        'aktor_id' => 'integer',
        'data_lama' => 'array',
        'data_baru' => 'array',
        'kondisi' => 'array',
        'created_at' => 'datetime',
    ];
}
