<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel layanan cuci (contoh: Deep Clean Sepatu, Cuci Helm Full Face).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('category_id')->constrained()->restrictOnDelete(); // kategori tidak bisa dihapus selama masih dipakai
            $table->text('description')->nullable();
            $table->unsignedInteger('price');           // harga (rupiah). 0 = tanya admin
            $table->unsignedInteger('price_max')->nullable(); // diisi kalau harganya rentang, cth 300-500K
            $table->string('unit')->default('pcs');     // pcs | m² | seat
            $table->boolean('is_addon')->default(false); // true = treatment tambahan (Re-Touch, Coloring, dll)
            $table->unsignedTinyInteger('duration_days')->default(3); // estimasi lama pengerjaan
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
