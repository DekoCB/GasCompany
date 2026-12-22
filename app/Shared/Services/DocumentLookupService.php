<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Modules\Customers\Models\Customer;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Enums\DocumentType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Consulta de DNI (RENIEC) y RUC (SUNAT).
 *
 * Primero revisa si el documento ya está registrado como cliente o proveedor. Después
 * consulta apis.net.pe: con token usa la API v2 (más cupo) y sin token el servicio público v1
 * (gratuito, con límite de uso), igual que el proyecto Kyrios. Si el token falla, cae al público.
 */
final class DocumentLookupService
{
    /**
     * @return array{ok: bool, code: string, message: string, existing: array<string, mixed>|null, data: array<string, string|null>|null}
     */
    public function lookup(string $type, string $number): array
    {
        $number = trim($number);
        $docType = DocumentType::tryFrom($type);

        if (! in_array($docType, [DocumentType::Dni, DocumentType::Ruc], true)) {
            return $this->result(false, 'unsupported', 'Solo se puede consultar DNI o RUC.');
        }
        if ($error = $docType->validate($number)) {
            return $this->result(false, 'invalid', $error);
        }

        $existing = $this->existing($number);

        $key = "document-lookup:{$type}:{$number}";
        try {
            $data = Cache::get($key);
            if ($data === null) {
                $data = $this->fetch($docType, $number);
                if ($data !== null) {
                    Cache::put($key, $data, now()->addDays(7));
                }
            }
        } catch (RateLimited) {
            return $this->result(false, 'rate_limited', 'Se alcanzó el límite de consultas gratuitas. Espera un momento o completa los datos manualmente.', $existing);
        } catch (Throwable $e) {
            report($e);

            return $this->result(false, 'unavailable', 'No se pudo consultar el servicio en este momento. Completa los datos manualmente.', $existing);
        }

        if ($data === null) {
            return $this->result(false, 'not_found', 'No se encontró información para ese documento.', $existing);
        }

        return $this->result(true, 'found', 'Datos encontrados.', $existing, $data);
    }

    /** @return array<string, mixed>|null */
    private function existing(string $number): ?array
    {
        if ($c = Customer::query()->where('document_number', $number)->first(['id', 'name'])) {
            return ['kind' => 'cliente', 'id' => $c->id, 'name' => $c->name, 'url' => route('customers.show', $c->id)];
        }
        if ($s = Supplier::query()->where('document_number', $number)->first(['id', 'name'])) {
            return ['kind' => 'proveedor', 'id' => $s->id, 'name' => $s->name, 'url' => route('suppliers.show', $s->id)];
        }

        return null;
    }

    /** @return array<string, string|null>|null */
    private function fetch(DocumentType $type, string $number): ?array
    {
        $token = (string) config('services.document_lookup.token');
        $path = $type === DocumentType::Dni ? 'dni' : 'ruc';

        if ($token !== '') {
            $v2 = rtrim((string) config('services.document_lookup.url'), '/').'/'.($type === DocumentType::Dni ? 'reniec/dni' : 'sunat/ruc');
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(8)->get($v2, ['numero' => $number]);
                if ($response->successful()) {
                    return $this->map($type, $response->json() ?? []);
                }
                if ($response->status() === 404) {
                    return null;
                }
            } catch (Throwable) {
                // cae al servicio público
            }
        }

        $public = rtrim((string) config('services.document_lookup.public_url'), '/')."/{$path}";
        $response = Http::acceptJson()->timeout(10)->get($public, ['numero' => $number]);

        if (in_array($response->status(), [404, 422], true)) {
            return null;
        }
        if ($response->status() === 429) {
            throw new RateLimited;
        }
        $response->throw();

        return $this->map($type, $response->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, string|null>|null
     */
    private function map(DocumentType $type, array $json): ?array
    {
        if ($type === DocumentType::Dni) {
            $name = trim(implode(' ', array_filter([
                $json['nombres'] ?? null,
                $json['apellidoPaterno'] ?? $json['apellido_paterno'] ?? null,
                $json['apellidoMaterno'] ?? $json['apellido_materno'] ?? null,
            ])));
            if ($name === '') {
                $name = trim((string) ($json['nombre'] ?? $json['nombreCompleto'] ?? $json['full_name'] ?? ''));
            }

            return $name === '' ? null : ['name' => $this->title($name), 'trade_name' => null, 'address' => null, 'status' => null];
        }

        $name = trim((string) ($json['razonSocial'] ?? $json['razon_social'] ?? $json['nombre'] ?? ''));
        if ($name === '') {
            return null;
        }
        $clean = fn ($v) => is_string($v) && trim($v) !== '' && trim($v) !== '-' ? trim($v) : null;
        $address = implode(', ', array_filter([
            $clean($json['direccion'] ?? null),
            $clean($json['distrito'] ?? null),
            $clean($json['provincia'] ?? null),
            $clean($json['departamento'] ?? null),
        ]));
        $status = implode(' / ', array_filter([$clean($json['estado'] ?? null), $clean($json['condicion'] ?? null)]));

        return [
            'name' => $name,
            'trade_name' => $clean($json['nombreComercial'] ?? $json['nombre_comercial'] ?? null),
            'address' => $address !== '' ? $address : null,
            'status' => $status !== '' ? $status : null,
        ];
    }

    private function title(string $value): string
    {
        return Str::of(mb_strtolower($value))->title()->toString();
    }

    /**
     * @param  array<string, mixed>|null  $existing
     * @param  array<string, string|null>|null  $data
     * @return array{ok: bool, code: string, message: string, existing: array<string, mixed>|null, data: array<string, string|null>|null}
     */
    private function result(bool $ok, string $code, string $message, ?array $existing = null, ?array $data = null): array
    {
        return compact('ok', 'code', 'message', 'existing', 'data');
    }
}

/** El servicio respondió 429: se agotó el cupo gratuito. */
final class RateLimited extends \RuntimeException {}
