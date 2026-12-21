<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Datos de la empresa propietaria del sistema (registro único).
 */
class CompanySetting extends Model
{
    protected $fillable = [
        'ruc',
        'legal_name',
        'trade_name',
        'fiscal_address',
        'phone',
        'email',
        'website',
        'currency',
    ];

    /**
     * Devuelve el registro único de la empresa (lo crea vacío si no existe).
     */
    public static function current(): self
    {
        return self::query()->first() ?? self::create(['legal_name' => 'Empresa sin configurar']);
    }
}
