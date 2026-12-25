<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ubah foreign key cash_shifts.user_id dari ON DELETE CASCADE menjadi RESTRICT
 * agar riwayat shift kasir tidak ikut terhapus apabila akun pengguna dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->replaceUserForeignKey('restrict');
    }

    public function down(): void
    {
        $this->replaceUserForeignKey('cascade');
    }

    private function replaceUserForeignKey(string $onDelete): void
    {
        if (! Schema::hasTable('cash_shifts')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('cash_shifts');
        $matching = array_values(array_filter(
            $foreignKeys,
            fn (array $fk): bool => ($fk['columns'] ?? []) === ['user_id']
        ));

        Schema::table('cash_shifts', function (Blueprint $table) use ($matching, $onDelete): void {
            foreach ($matching as $fk) {
                if (! empty($fk['name'])) {
                    $table->dropForeign($fk['name']);
                }
            }

            $foreign = $table->foreign('user_id')->references('id')->on('users');
            if ($onDelete === 'restrict') {
                $foreign->restrictOnDelete();
            } else {
                $foreign->cascadeOnDelete();
            }
        });
    }
};
