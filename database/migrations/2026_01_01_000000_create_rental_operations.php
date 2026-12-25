<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->json('quote')->nullable();
        });
        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('plan')->default('pilot');
            $t->timestamps();
        });
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->string('name');
            $t->string('timezone')->default('Asia/Jakarta');
            $t->boolean('open')->default(true);
            $t->unsignedInteger('buffer_days')->default(0);
            $t->unsignedInteger('delivery_fee')->default(0);
            $t->unsignedInteger('tax_bps')->default(0);
            $t->text('terms')->nullable();
            $t->text('payment_info')->nullable();
            $t->unique(['tenant_id', 'name']);
            $t->unique(['tenant_id', 'id']);
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->nullable();
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches');
            $t->string('role');
            $t->unique(['tenant_id', 'user_id']);
        });
        foreach (['assets', 'rentals'] as $name) {
            Schema::create($name, function (Blueprint $t) use ($name) {
                $t->id();
                $t->foreignId('tenant_id');
                $t->foreignId('branch_id');
                $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches');
                $t->unique(['branch_id', 'id']);
                $t->timestamps();
                if ($name === 'assets') {
                    $t->string('code');
                    $t->unique(['tenant_id', 'code']);
                    $t->string('name');
                    $t->string('category');
                    $t->string('spec')->nullable();
                    $t->string('image')->nullable();
                    $t->string('identifier')->nullable();
                    $t->unique(['tenant_id', 'identifier']);
                    $t->unsignedInteger('daily');
                    $t->unsignedInteger('deposit');
                    $t->string('state')->default('ready');
                    $t->date('valid_until')->nullable();
                    $t->date('service_on')->nullable();
                    $t->json('details');
                } else {
                    $t->uuid('reference')->unique();
                    $t->string('customer');
                    $t->string('phone');
                    $t->string('address')->nullable();
                    $t->string('status');
                    $t->date('start');
                    $t->date('end');
                    $t->date('blocked_until');
                    $t->dateTime('expires')->nullable();
                    $t->json('quote');
                    $t->string('proof')->nullable();
                    $t->date('licence_until')->nullable();
                    $t->string('licence_class')->nullable();
                    $t->index(['branch_id', 'status', 'start', 'blocked_until']);
                }
            });
        }
        Schema::create('rental_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id');
            $t->foreignId('rental_id');
            $t->foreignId('asset_id');
            $t->foreign(['branch_id', 'rental_id'])->references(['branch_id', 'id'])->on('rentals');
            $t->foreign(['branch_id', 'asset_id'])->references(['branch_id', 'id'])->on('assets');
            $t->unique(['rental_id', 'asset_id']);
            $t->index('asset_id');
            $t->json('outgoing')->nullable();
            $t->json('incoming')->nullable();
            $t->dateTime('returned_at')->nullable();
        });
        Schema::create('rental_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->foreignId('branch_id');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches');
            $t->foreignId('rental_id')->nullable();
            $t->foreign(['branch_id', 'rental_id'])->references(['branch_id', 'id'])->on('rentals');
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action');
            $t->string('payment_ref')->nullable();
            $t->unique(['tenant_id', 'payment_ref']);
            $t->bigInteger('amount')->default(0);
            $t->text('note')->nullable();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['rental_events', 'rental_items', 'rentals', 'assets', 'memberships', 'branches', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('transactions', fn (Blueprint $t) => $t->dropColumn('quote'));
    }
};
