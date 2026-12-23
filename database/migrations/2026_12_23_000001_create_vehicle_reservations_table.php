<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_reservations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('price_entry_id')
                ->constrained('price_entries')
                ->cascadeOnDelete();

            $table->foreignId('brand_id')
                ->constrained('brands')
                ->cascadeOnDelete();

            $table->foreignId('sales_rep_id')
                ->constrained('sales_users')
                ->cascadeOnDelete();

            // Color reference & snapshot fields matching PriceEntry::available_colors items
            $table->string('color_key', 191);
            $table->string('color_name', 191);
            $table->string('color_code', 32)->nullable();
            $table->string('interior_color', 191)->nullable();
            $table->string('roof_color', 191)->nullable();
            $table->decimal('color_additional_price', 15, 2)->default(0);

            // Vehicle identification snapshot
            $table->string('model_name_snapshot', 191)->nullable();
            $table->string('model_sales_code_snapshot', 191)->nullable();
            $table->unsignedSmallInteger('year_snapshot')->nullable();

            // Reservation workflow status
            $table->string('status', 32)->default('on_hold');

            // Immutable commercial & pricing snapshot captured at hold creation
            $table->string('payment_type', 24);
            $table->string('selected_offer_id', 191)->nullable();
            $table->foreignId('offer_template_id')
                ->nullable()
                ->constrained('offer_templates')
                ->nullOnDelete();
            $table->foreignId('bulk_offer_id')
                ->nullable()
                ->constrained('bulk_offers')
                ->nullOnDelete();
            $table->string('selected_offer_title', 255)->nullable();
            $table->decimal('official_price_snapshot', 15, 2)->default(0);
            $table->decimal('execution_price_snapshot', 15, 2)->default(0);
            $table->decimal('final_price_snapshot', 15, 2)->default(0);
            $table->text('notes')->nullable();

            // Booking form upload & approval / release lifecycle metadata
            $table->string('booking_form_path', 500)->nullable();
            $table->string('booking_form_original_name', 255)->nullable();
            $table->timestamp('hold_created_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamp('submitted_for_approval_at')->nullable();

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->foreignId('released_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->text('release_reason')->nullable();

            $table->timestamps();

            $table->index(['status', 'expires_at', 'overdue_notified_at'], 'vr_overdue_lookup_idx');
            $table->index(['brand_id', 'status'], 'vr_brand_status_idx');
            $table->index(['sales_rep_id', 'status'], 'vr_rep_status_idx');
            $table->index(['price_entry_id', 'color_key', 'status'], 'vr_entry_color_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_reservations');
    }
};
