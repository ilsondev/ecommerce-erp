<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_values', function (Blueprint $table) {
            $table->string('scope', 150)->default('');
            $table->unique(['attribute', 'scope', 'normalized_name'], 'catalog_values_scoped_name_unique');
            $table->dropUnique(['attribute', 'normalized_name']);
        });
    }

    public function down(): void
    {
        Schema::table('catalog_values', function (Blueprint $table) {
            $table->unique(['attribute', 'normalized_name']);
            $table->dropUnique('catalog_values_scoped_name_unique');
            $table->dropColumn('scope');
        });
    }
};
