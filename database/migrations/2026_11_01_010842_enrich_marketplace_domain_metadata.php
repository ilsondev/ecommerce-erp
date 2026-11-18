<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_attributes', function (Blueprint $table) {
            $table->string('code', 100)->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('data_type', 50)->default('string');
            $table->timestamps();
        });
        $codes = DB::table('catalog_values')->distinct()->pluck('attribute')->merge(DB::table('marketplace_attributes')->whereNotNull('catalog_attribute')->distinct()->pluck('catalog_attribute'))->unique();
        foreach ($codes as $code) {
            DB::table('catalog_attributes')->insert(['code' => $code, 'name' => $code, 'data_type' => 'string', 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('catalog_values', fn (Blueprint $table) => $table->foreign('attribute')->references('code')->on('catalog_attributes')->restrictOnDelete());
        Schema::table('marketplace_attributes', function (Blueprint $table) {
            $table->foreign('catalog_attribute')->references('code')->on('catalog_attributes')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('hierarchy', 50)->nullable();
            $table->string('attribute_group_id', 100)->nullable();
            $table->string('attribute_group_name')->nullable();
            $table->unsignedInteger('relevance')->nullable();
            $table->unsignedInteger('value_max_length')->nullable();
            $table->json('allowed_units')->nullable();
            $table->json('raw_payload')->nullable();
        });
        Schema::table('marketplace_attribute_values', function (Blueprint $table) {
            $table->json('raw_payload')->nullable();
        });
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->string('domain_id', 100)->nullable()->index();
            $table->json('raw_payload')->nullable();
            $table->json('technical_specs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_categories', function (Blueprint $table) {
            $table->dropIndex(['domain_id']);
            $table->dropColumn(['domain_id', 'raw_payload', 'technical_specs']);
        });
        Schema::table('marketplace_attribute_values', fn (Blueprint $table) => $table->dropColumn('raw_payload'));
        Schema::table('marketplace_attributes', function (Blueprint $table) {
            $table->dropForeign(['catalog_attribute']);
            $table->dropColumn(['description', 'hierarchy', 'attribute_group_id', 'attribute_group_name', 'relevance', 'value_max_length', 'allowed_units', 'raw_payload']);
        });
        Schema::table('catalog_values', fn (Blueprint $table) => $table->dropForeign(['attribute']));
        Schema::dropIfExists('catalog_attributes');
    }
};
