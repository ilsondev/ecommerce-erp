<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('catalog_categories')->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('catalog_values', function (Blueprint $table) {
            $table->id();
            $table->string('attribute', 50);
            $table->string('name');
            $table->string('normalized_name', 64);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['attribute', 'normalized_name']);
        });
        Schema::create('marketplace_categories', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace', 50);
            $table->string('external_id', 100);
            $table->string('parent_external_id', 100)->nullable();
            $table->foreignId('catalog_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->boolean('is_leaf')->default(false);
            $table->json('settings')->nullable();
            $table->string('sync_status', 30)->default('pending');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['marketplace', 'external_id']);
        });
        Schema::create('marketplace_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_category_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 100);
            $table->string('name');
            $table->string('value_type', 50);
            $table->string('catalog_attribute', 100)->nullable();
            $table->json('tags');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['marketplace_category_id', 'external_id'], 'marketplace_attributes_category_external_unique');
        });
        Schema::create('marketplace_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_attribute_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 100);
            $table->string('name');
            $table->foreignId('catalog_value_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['marketplace_attribute_id', 'external_id'], 'marketplace_attribute_values_attribute_external_unique');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('catalog_category_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreignId('color_value_id')->nullable()->constrained('catalog_values')->restrictOnDelete();
            $table->foreignId('size_value_id')->nullable()->constrained('catalog_values')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('color_value_id');
            $table->dropConstrainedForeignId('size_value_id');
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('catalog_category_id'));
        Schema::dropIfExists('marketplace_attribute_values');
        Schema::dropIfExists('marketplace_attributes');
        Schema::dropIfExists('marketplace_categories');
        Schema::dropIfExists('catalog_values');
        Schema::dropIfExists('catalog_categories');
    }
};
