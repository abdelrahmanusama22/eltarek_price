<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_entry_backups', function (Blueprint $table) {
            $table->id();
            $table->string('label', 255);
            $table->string('reason', 50)->default('manual')->index();
            $table->json('scope_brand_ids')->nullable();
            $table->unsignedInteger('records_count')->default(0);
            $table->string('checksum', 64);
            $table->longText('payload');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_entry_backups');
    }
};
