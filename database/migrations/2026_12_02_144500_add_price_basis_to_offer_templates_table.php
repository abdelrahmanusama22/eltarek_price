<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('offer_templates', 'price_basis')) {
                $table->string('price_basis', 30)->default('execution')->after('offer_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('offer_templates', function (Blueprint $table) {
            if (Schema::hasColumn('offer_templates', 'price_basis')) {
                $table->dropColumn('price_basis');
            }
        });
    }
};
