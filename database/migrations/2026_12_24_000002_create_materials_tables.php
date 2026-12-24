<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Stok bahan: daftar bahan, takaran bahan per layanan, dan riwayat keluar-masuk stok.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('unit', 10)->default('ml');           // ml | gram | pcs
            $table->decimal('stock', 12, 2)->default(0);         // sisa stok, hanya diubah lewat StockService
            $table->decimal('min_stock', 12, 2)->default(0);     // di angka ini atau kurang = perlu belanja
            $table->timestamps();
        });

        // Takaran: 1 satuan layanan memakai berapa bahan, cth White Shoes = 30 ml cairan whitening.
        Schema::create('material_service', function (Blueprint $table) {
            $table->foreignId('material_id')->constrained()->restrictOnDelete(); // bahan yang masih dipakai tidak bisa dihapus
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->decimal('qty', 10, 2);
            $table->primary(['material_id', 'service_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); // diisi kalau dipakai pesanan
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();  // siapa yang mencatat
            $table->string('type', 20);                          // masuk | keluar | koreksi | pakai | batal
            $table->decimal('amount', 12, 2);                    // plus = bertambah, minus = berkurang
            $table->decimal('stock_after', 12, 2);
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('material_service');
        Schema::dropIfExists('materials');
    }
};
