<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_schedules', function (Blueprint $table) {
            $table->foreignId('source_invoice_id')
                ->nullable()
                ->after('id')
                ->constrained('invoices')
                ->nullOnDelete();
            $table->string('template_type')->nullable()->default('retainer_addon')->after('project_id');
            $table->string('currency', 10)->nullable()->default('IDR')->after('template_type');
            $table->text('notes')->nullable()->after('default_items');
        });
    }

    public function down(): void
    {
        Schema::table('recurring_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_invoice_id');
            $table->dropColumn(['template_type', 'currency', 'notes']);
        });
    }
};
