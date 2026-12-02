<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'all_brands')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('all_brands')->default(false)->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'all_brands')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('all_brands');
            });
        }
    }
};
