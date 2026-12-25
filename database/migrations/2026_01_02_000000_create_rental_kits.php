<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->string('name');
            $t->unsignedInteger('daily');
            $t->json('components');
            $t->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kits');
    }
};
