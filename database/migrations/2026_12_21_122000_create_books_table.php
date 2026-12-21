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
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            // [ASUMSI] string(255) unik untuk key eksternal (mis. Open Library key "/works/OL...W").
            $table->string('external_id')->unique();
            $table->string('title');
            // [ASUMSI] nullable karena data eksternal tidak selalu menyertakan nama penulis.
            $table->string('author_name')->nullable();
            // [ASUMSI] nullable unsignedSmallInteger (0..65535; pada SQLite disimpan sebagai INTEGER).
            $table->unsignedSmallInteger('first_publish_year')->nullable();
            // [ASUMSI] nullable karena record hasil input manual via CRUD mungkin belum pernah disinkronkan.
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
