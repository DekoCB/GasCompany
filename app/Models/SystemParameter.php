<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Parámetro configurable del sistema, con tipo. Lectura con caché:
 *
 *     SystemParameter::value('inventory.allow_negative_stock', false);
 *
 * La caché se invalida automáticamente al guardar o eliminar un parámetro.
 */
class SystemParameter extends Model
{
    public const CACHE_KEY = 'system_parameters.all';

    public const TYPES = ['string', 'integer', 'decimal', 'boolean', 'json'];

    protected $fillable = ['key', 'value', 'type', 'group', 'label', 'description'];

    protected static function booted(): void
    {
        $flush = static fn () => Cache::forget(self::CACHE_KEY);

        static::saved($flush);
        static::deleted($flush);
    }

    /**
     * Valor tipado de un parámetro; $default si no existe.
     */
    public static function value(string $key, mixed $default = null): mixed
    {
        /** @var array<string, array{value: string|null, type: string}> $all */
        $all = Cache::rememberForever(
            self::CACHE_KEY,
            fn () => self::query()->get(['key', 'value', 'type'])
                ->mapWithKeys(fn (self $p) => [$p->key => ['value' => $p->getRawOriginal('value'), 'type' => $p->type]])
                ->all(),
        );

        if (! array_key_exists($key, $all)) {
            return $default;
        }

        return self::cast($all[$key]['value'], $all[$key]['type']);
    }

    /**
     * Convierte el valor almacenado (texto) a su tipo PHP.
     */
    public static function cast(?string $raw, string $type): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($type) {
            'string' => $raw,
            'integer' => (int) $raw,
            'decimal' => $raw, // se mantiene como texto para no perder precisión (usar bcmath)
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($raw, true, flags: JSON_THROW_ON_ERROR),
            default => throw new InvalidArgumentException("Tipo de parámetro desconocido: {$type}"),
        };
    }

    /**
     * Serializa un valor PHP al formato de almacenamiento según su tipo.
     */
    public static function serialize(mixed $value, string $type): string
    {
        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }
}
