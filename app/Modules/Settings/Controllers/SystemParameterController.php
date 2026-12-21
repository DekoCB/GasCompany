<?php

declare(strict_types=1);

namespace App\Modules\Settings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SystemParameter;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SystemParameterController extends Controller
{
    /** Tipos editables desde la interfaz (json se administra solo por código/seeders). */
    private const EDITABLE_TYPES = ['string', 'integer', 'decimal', 'boolean'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(): Response
    {
        $parameters = SystemParameter::query()
            ->whereIn('type', self::EDITABLE_TYPES)
            ->orderBy('group')->orderBy('id')
            ->get()
            ->map(fn (SystemParameter $p) => [
                'key' => $p->key,
                'group' => $p->group,
                'label' => $p->label,
                'description' => $p->description,
                'type' => $p->type,
                'value' => SystemParameter::cast($p->value, $p->type),
            ]);

        return Inertia::render('Settings/Parameters', ['parameters' => $parameters]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.configure'), 403);

        $request->validate(['values' => ['required', 'array']]);

        // Las claves llevan puntos ("tax.igv_rate"): se leen del arreglo y NO con
        // input("values.tax.igv_rate"), que interpretaría el punto como anidación.
        /** @var array<string, mixed> $values */
        $values = $request->input('values');

        $params = SystemParameter::query()
            ->whereIn('type', self::EDITABLE_TYPES)
            ->whereIn('key', array_map('strval', array_keys($values)))
            ->get()
            ->keyBy('key');

        $errors = [];
        $changes = [];

        foreach ($params as $key => $param) {
            $raw = $values[$key] ?? null;

            $valid = match ($param->type) {
                'boolean' => is_bool($raw) || in_array($raw, [0, 1, '0', '1', 'true', 'false'], true),
                'integer' => filter_var($raw, FILTER_VALIDATE_INT) !== false,
                'decimal' => is_numeric($raw) && preg_match('/^\d{1,9}(\.\d{1,4})?$/', (string) $raw) === 1,
                default => is_string($raw) && mb_strlen($raw) <= 255,
            };

            if (! $valid) {
                $errors["values.{$key}"] = "Valor no válido para «{$param->label}».";

                continue;
            }

            $new = SystemParameter::serialize(
                $param->type === 'boolean' ? filter_var($raw, FILTER_VALIDATE_BOOLEAN) : $raw,
                $param->type,
            );

            if ($new !== $param->value) {
                $changes[$key] = ['old' => $param->value, 'new' => $new, 'model' => $param];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes, $request): void {
            foreach ($changes as $key => $change) {
                $change['model']->forceFill(['value' => $change['new'], 'updated_by' => $request->user()->id])->save();

                $this->audit->log('settings.parameter_updated', "Cambió el parámetro {$key}", $change['model'], [
                    'key' => $key,
                    'old' => $change['old'],
                    'new' => $change['new'],
                ]);
            }
        });

        return back()->with('success', $changes === [] ? 'No hubo cambios.' : 'Parámetros guardados.');
    }
}
