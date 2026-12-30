<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('alokasi_laba_desa')) {
            return;
        }

        Schema::create('alokasi_laba_desa', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kd_kec', 20);
            $table->string('kd_desa', 20);
            $table->string('kode_akun', 20);
            $table->integer('tahun');
            $table->double('nominal')->default(0);
            $table->timestamps();

            $table->unique(['kd_kec', 'kd_desa', 'kode_akun', 'tahun'], 'alokasi_laba_desa_periode_unique');
            $table->index(['kd_kec', 'kode_akun', 'tahun'], 'alokasi_laba_desa_periode_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alokasi_laba_desa');
    }
};
