<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_templates', function (Blueprint $table) {
            $table->boolean('is_published_to_sales')
                ->default(true)
                ->after('is_active')
                ->index('ot_published_sales_idx');
            $table->timestamp('published_at')
                ->nullable()
                ->after('is_published_to_sales');
        });

        Schema::table('bulk_offers', function (Blueprint $table) {
            $table->boolean('is_published_to_sales')
                ->default(true)
                ->after('is_active')
                ->index('bo_published_sales_idx');
            $table->timestamp('published_at')
                ->nullable()
                ->after('is_published_to_sales');
        });

        DB::table('offer_templates')
            ->where('is_published_to_sales', true)
            ->whereNull('published_at')
            ->update(['published_at' => now()]);

        DB::table('bulk_offers')
            ->where('is_published_to_sales', true)
            ->whereNull('published_at')
            ->update(['published_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('offer_templates', function (Blueprint $table) {
            $table->dropIndex('ot_published_sales_idx');
            $table->dropColumn(['is_published_to_sales', 'published_at']);
        });

        Schema::table('bulk_offers', function (Blueprint $table) {
            $table->dropIndex('bo_published_sales_idx');
            $table->dropColumn(['is_published_to_sales', 'published_at']);
        });
    }
};
