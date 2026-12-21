<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at');
            // [ASUMSI] nullable karena proses sinkronisasi bisa masih berjalan atau gagal sebelum selesai.
            $table->timestamp('finished_at')->nullable();
            // [ASUMSI] counter non-negatif dengan nilai default 0.
            $table->unsignedInteger('total_fetched')->default(0);
            $table->unsignedInteger('total_inserted')->default(0);
            $table->unsignedInteger('total_updated')->default(0);
            // [ASUMSI] text nullable untuk menampung pesan error/exception yang dapat panjang.
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
    }
};
