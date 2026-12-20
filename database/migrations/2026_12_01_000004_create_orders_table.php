<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel booking. Toko hanya melayani offline: customer mengantar barang ke toko.
// Email & WhatsApp disimpan di sini untuk konfirmasi pesanan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();                    // contoh: MSB-20261201-AB12
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // kosong = booking tanpa login
            $table->string('access_token', 64)->unique();                              // kunci link pesanan untuk tamu
            $table->string('customer_name');
            $table->string('email');                             // untuk konfirmasi via email
            $table->string('whatsapp', 20);                      // untuk konfirmasi via WhatsApp
            $table->text('notes')->nullable();
            $table->boolean('is_express')->default(false); // Express = 2x harga
            $table->boolean('on_site')->default(false);    // Dikerjakan di tempat = +100K
            $table->string('status')->default('menunggu_konfirmasi');
            $table->unsignedInteger('total')->default(0);
            $table->string('payment_status')->default('belum_bayar'); // belum_bayar | menunggu_verifikasi | lunas
            $table->string('payment_method')->default('qris');
            $table->string('payment_proof')->nullable();   // file bukti bayar QRIS
            $table->timestamp('paid_at')->nullable();
            $table->date('estimated_done')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
