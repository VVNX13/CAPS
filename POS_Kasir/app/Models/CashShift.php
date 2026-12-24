<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class CashShift extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'opening_amount',
        'total_cash_sales',
        'closing_amount',
        'expected_amount',
        'discrepancy',
        'status',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:2',
            'total_cash_sales' => 'decimal:2',
            'closing_amount' => 'decimal:2',
            'expected_amount' => 'decimal:2',
            'discrepancy' => 'decimal:2',
            'closed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'cash_shift_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    /**
     * Ringkasan pemasukan tunai lunas (non-canceled) yang terikat ke shift ini.
     * Menggunakan sales.total_amount, bukan cash_received.
     *
     * @return array{total: float, count: int}
     */
    public function cashSalesSummary(): array
    {
        $row = DB::table('sales')
            ->where('cash_shift_id', $this->id)
            ->where('payment_method', 'cash')
            ->where('payment_status', 'paid')
            ->where('order_status', '!=', 'canceled')
            ->selectRaw('COALESCE(SUM(total_amount), 0) AS total, COUNT(*) AS count')
            ->first();

        return [
            'total' => round((float) ($row->total ?? 0), 2),
            'count' => (int) ($row->count ?? 0),
        ];
    }

    /**
     * Hitung ulang dan simpan total_cash_sales untuk shift yang masih berjalan.
     */
    public function syncCashSales(): float
    {
        if ($this->isClosed()) {
            return round((float) $this->total_cash_sales, 2);
        }

        $summary = $this->cashSalesSummary();
        $this->update(['total_cash_sales' => $summary['total']]);

        return $summary['total'];
    }
}
