<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Kolom untuk pesanan yang diinput staf di toko, dan penanda stok bahan yang sudah dipakai.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('email')->nullable()->change(); // customer yang datang ke toko tidak selalu punya email
            $table->foreignId('created_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete(); // staf yang menginput
            $table->boolean('items_received')->default(false)->after('on_site'); // barang sudah diterima di toko
            $table->timestamp('stock_used_at')->nullable()->after('estimated_done'); // kapan bahan dipotong dari stok
        });
    }

    public function down(): void
    {
        DB::table('orders')->whereNull('email')->update(['email' => '']);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['items_received', 'stock_used_at']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
