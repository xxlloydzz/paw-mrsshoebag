<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('visit_address', 500)->nullable();
            $t->dateTime('visit_at')->nullable();
            $t->string('booking_key', 64)->nullable()->unique();
        });
        Schema::table('users', fn (Blueprint $t) => $t->string('branch', 40)->default('minangkabau'));
        Schema::table('stock_movements', fn (Blueprint $t) => $t->string('branch', 40)->default('minangkabau')->index());
        Schema::create('branch_stocks', function (Blueprint $t) {
            $t->foreignId('material_id')->constrained()->restrictOnDelete();
            $t->string('branch', 40);
            $t->decimal('balance', 16, 2);
            $t->primary(['material_id', 'branch']);
        });
        Schema::create('stock_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('branch', 40);
            $t->string('type');
            $t->decimal('qty', 16, 2);
            $t->decimal('before', 16, 2);
            $t->string('note')->nullable();
            $t->string('status')->default('menunggu');
            $t->foreignId('reviewer')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('actor');
            $t->text('description');
            $t->timestamps();
        });
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('reference')->unique();
            $t->bigInteger('amount');
            $t->string('status')->default('menunggu');
            $t->string('payment_request_id')->nullable();
            $t->string('proof')->nullable();
            $t->foreignId('reviewer')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['refunds', 'order_events', 'stock_requests', 'branch_stocks'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['visit_address', 'visit_at', 'booking_key']));
        foreach (['users', 'stock_movements'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('branch'));
        }
    }
};
