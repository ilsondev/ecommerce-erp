<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('marketplace', 50);
            $table->string('external_user_id', 100);
            $table->string('nickname')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('status', 30)->default('connected');
            $table->text('scope')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'marketplace']);
            $table->unique(['marketplace', 'external_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_connections');
    }
};
