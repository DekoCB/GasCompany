<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Punto único para registrar auditoría. Los registros son inmutables
 * (ver ActivityLog). Nunca almacena contraseñas, tokens ni secretos.
 */
final class AuditLogger
{
    /** Fragmentos de clave que jamás deben persistirse en `properties`. */
    private const SENSITIVE_KEYS = ['password', 'token', 'secret', 'api_key', 'private_key', 'certificate'];

    /**
     * @param  string  $event  Identificador estable, p. ej. "auth.login", "user.created".
     * @param  array<string, mixed>  $properties  Datos de contexto (se sanean).
     */
    public function log(
        string $event,
        string $description,
        ?Model $subject = null,
        array $properties = [],
        ?User $actor = null,
    ): ActivityLog {
        $actor ??= Auth::user();
        $request = app()->bound('request') ? request() : null;

        return ActivityLog::create([
            'user_id' => $actor?->getKey(),
            'event' => $event,
            'description' => $description,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $this->scrub($properties),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitive($key)) {
                $data[$key] = '[protegido]';

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->scrub($value);
            }
        }

        return $data;
    }

    private function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $fragment) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
