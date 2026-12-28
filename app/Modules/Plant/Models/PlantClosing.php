<?php

namespace App\Modules\Plant\Models;

use Illuminate\Database\Eloquent\Model;

/** Lecturas de tanques y conteo final del día. */
class PlantClosing extends Model
{
    protected $fillable = ['closing_date', 'tank1_start_pct', 'tank1_end_pct', 'tank2_start_pct', 'tank2_end_pct', 'counted_kg', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['closing_date' => 'date', 'counted_kg' => 'decimal:3'];
    }
}
