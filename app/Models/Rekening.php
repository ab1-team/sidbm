<?php

namespace App\Models;

use App\Traits\TenantAware;
use Illuminate\Database\Eloquent\Model;
use \Awobaz\Compoships\Compoships;
use Session;

class Rekening extends Model
{
    use TenantAware, Compoships;

    protected $baseTable = 'rekening';
    public $timestamps = false;

    protected $guarded = ['id'];

    public function trx_debit()
    {
        return $this->hasMany(Transaksi::class, 'rekening_debit', 'kode_akun');
    }

    public function trx_kredit()
    {
        return $this->hasMany(Transaksi::class, 'rekening_kredit', 'kode_akun');
    }

    public function inventaris()
    {
        return $this->hasMany(Inventaris::class, 'kategori', 'lev4');
    }

    public function saldo()
    {
        return $this->hasOne(Saldo::class, 'kode_akun', 'kode_akun');
    }

    public function kom_saldo()
    {
        return $this->hasMany(Saldo::class, 'kode_akun', 'kode_akun');
    }

    public function kom_eb()
    {
        return $this->hasMany(Ebudgeting::class, 'kode_akun', 'kode_akun');
    }

    public function eb()
    {
        return $this->hasOne(Ebudgeting::class, 'kode_akun', 'kode_akun');
    }

    public function getRouteKeyName()
    {
        return 'kode_akun';
    }

    /**
     * Akun Utang Laba Bagian Desa dikenali dari nama_akun di COA, bukan dari kode akun.
     */
    public function isUtangLabaBagianDesa(): bool
    {
        $nama = strtolower(preg_replace('/\s+/', ' ', trim((string) $this->nama_akun)));

        return str_contains($nama, 'laba')
            && str_contains($nama, 'bagian')
            && str_contains($nama, 'desa');
    }
}
