<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_reference_sets', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace', 50);
            $table->string('code', 100);
            $table->string('name');
            $table->json('payload');
            $table->timestamp('synced_at');
            $table->timestamps();
            $table->unique(['marketplace', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_reference_sets');
    }
};
