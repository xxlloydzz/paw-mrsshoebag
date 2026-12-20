<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Barang-barang dalam satu pesanan (1 pesanan bisa berisi sepatu + tas + helm).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_name');   // disalin, supaya riwayat aman walau layanan dihapus
            $table->string('item_name');      // contoh: "Nike Air Force 1 putih"
            $table->decimal('qty', 8, 2)->default(1);   // bisa desimal untuk m²
            $table->string('unit')->default('pcs');
            $table->unsignedInteger('price');
            $table->json('addons')->nullable();                 // treatment tambahan: [{id, name, price}]
            $table->unsignedInteger('addons_total')->default(0);
            $table->unsignedInteger('subtotal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
