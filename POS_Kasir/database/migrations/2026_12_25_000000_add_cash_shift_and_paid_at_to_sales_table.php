<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah waktu pelunasan (paid_at) dan relasi ke shift kasir (cash_shift_id)
 * pada tabel sales untuk kebutuhan Rekap Kas Shift yang akurat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('payment_status');
                $table->index('paid_at');
            }

            if (! Schema::hasColumn('sales', 'cash_shift_id')) {
                $table->foreignId('cash_shift_id')
                    ->nullable()
                    ->after('paid_at')
                    ->constrained('cash_shifts')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales')) {
            return;
        }

        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'cash_shift_id')) {
                $table->dropConstrainedForeignId('cash_shift_id');
            }

            if (Schema::hasColumn('sales', 'paid_at')) {
                $table->dropIndex(['paid_at']);
                $table->dropColumn('paid_at');
            }
        });
    }
};
