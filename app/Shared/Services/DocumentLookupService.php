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
 * consulta un servicio externo compatible con apis.net.pe / decolecta (configurable con
 * DOCUMENT_LOOKUP_URL y DOCUMENT_LOOKUP_TOKEN). Sin token, solo valida el número.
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

        $token = (string) config('services.document_lookup.token');
        if ($token === '') {
            return $this->result(false, 'not_configured', 'La consulta automática aún no está activada. Completa los datos manualmente.', $existing);
        }

        try {
            $data = Cache::remember("document-lookup:{$type}:{$number}", now()->addDay(), fn () => $this->fetch($docType, $number, $token));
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
    private function fetch(DocumentType $type, string $number, string $token): ?array
    {
        $base = rtrim((string) config('services.document_lookup.url'), '/');
        $path = $type === DocumentType::Dni ? 'reniec/dni' : 'sunat/ruc';

        $response = Http::withToken($token)->acceptJson()->timeout(8)->retry(1, 300, throw: false)
            ->get("{$base}/{$path}", ['numero' => $number]);

        if (in_array($response->status(), [404, 422], true)) {
            return null;
        }
        $response->throw();
        $json = $response->json() ?? [];

        if ($type === DocumentType::Dni) {
            $name = trim(implode(' ', array_filter([
                $json['nombres'] ?? null,
                $json['apellidoPaterno'] ?? $json['apellido_paterno'] ?? null,
                $json['apellidoMaterno'] ?? $json['apellido_materno'] ?? null,
            ])));
            if ($name === '') {
                $name = trim((string) ($json['nombreCompleto'] ?? $json['full_name'] ?? ''));
            }

            return $name === '' ? null : ['name' => $this->title($name), 'trade_name' => null, 'address' => null, 'status' => null];
        }

        $name = trim((string) ($json['razonSocial'] ?? $json['razon_social'] ?? $json['nombre'] ?? ''));
        if ($name === '') {
            return null;
        }
        $address = trim(implode(', ', array_filter([
            $json['direccion'] ?? null,
            $json['distrito'] ?? null,
            $json['provincia'] ?? null,
            $json['departamento'] ?? null,
        ])));
        $status = trim(implode(' / ', array_filter([$json['estado'] ?? null, $json['condicion'] ?? null])));

        return [
            'name' => $name,
            'trade_name' => ($json['nombreComercial'] ?? $json['nombre_comercial'] ?? null) ?: null,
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
