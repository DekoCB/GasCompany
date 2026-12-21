<?php

namespace App\Modules\CashRegister\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    public const INCOME = 'income';

    public const EXPENSE = 'expense';

    public const ACTIVE = 'active';

    public const ANNULLED = 'annulled';

    protected $fillable = ['type', 'concept', 'amount'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'annulled_at' => 'datetime'];
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }
}
