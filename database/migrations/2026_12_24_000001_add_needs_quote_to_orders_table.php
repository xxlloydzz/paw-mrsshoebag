<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menandai pesanan yang harganya belum final (layanan berharga rentang / "tanya admin").
// Selama true, customer belum bisa membayar. Admin menandainya final di halaman pesanan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('needs_quote')->default(false)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('needs_quote');
        });
    }
};
