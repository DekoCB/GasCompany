<?php

namespace Database\Seeders;

use App\Models\SystemParameter;
use Illuminate\Database\Seeder;

/**
 * Parámetros de negocio con valores PROVISIONALES. Se crean solo si no
 * existen, de modo que re-ejecutar el seeder nunca pisa un valor ya ajustado.
 * Todos los valores marcados como provisionales deben validarse con la
 * empresa (docs/15-pendientes-y-decisiones.md).
 */
class SystemParametersSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            [
                'key' => 'tax.igv_rate',
                'group' => 'Impuestos',
                'type' => 'decimal',
                'value' => '18.00',
                'label' => 'Tasa de IGV (%)',
                'description' => 'PROVISIONAL: porcentaje aplicado en compras y ventas. Confirmar con el contador de la empresa.',
            ],
            [
                'key' => 'inventory.allow_negative_stock',
                'group' => 'Inventario',
                'type' => 'boolean',
                'value' => '0',
                'label' => 'Permitir stock negativo',
                'description' => 'Si está desactivado, ninguna salida puede dejar el stock por debajo de cero.',
            ],
            [
                'key' => 'credit.allow_exceed_limit_with_approval',
                'group' => 'Créditos',
                'type' => 'boolean',
                'value' => '1',
                'label' => 'Permitir superar el límite de crédito con autorización',
                'description' => 'Si está activo, un usuario con permiso de aprobación puede autorizar una venta que exceda el límite del cliente (queda registrado).',
            ],
            [
                'key' => 'credit.max_installments',
                'group' => 'Créditos',
                'type' => 'integer',
                'value' => '12',
                'label' => 'Máximo de cuotas por crédito',
                'description' => 'PROVISIONAL: cantidad máxima de cuotas al vender a crédito.',
            ],
            [
                'key' => 'credit.default_interval_days',
                'group' => 'Créditos',
                'type' => 'integer',
                'value' => '30',
                'label' => 'Días entre cuotas (por defecto)',
                'description' => 'PROVISIONAL: separación sugerida entre cuotas. Las cuotas son iguales y sin interés hasta definir las condiciones comerciales.',
            ],
            [
                'key' => 'notifications.due_soon_days',
                'group' => 'Notificaciones',
                'type' => 'integer',
                'value' => '3',
                'label' => 'Avisar cuotas que vencen en (días)',
                'description' => 'PROVISIONAL: se recuerdan las cuotas vencidas y las que vencen dentro de esta cantidad de días.',
            ],
            [
                'key' => 'notifications.min_days_between',
                'group' => 'Notificaciones',
                'type' => 'integer',
                'value' => '7',
                'label' => 'Días mínimos entre recordatorios al mismo cliente',
                'description' => 'PROVISIONAL: evita enviar recordatorios repetidos al mismo cliente.',
            ],
            [
                'key' => 'notifications.auto_enabled',
                'group' => 'Notificaciones',
                'type' => 'boolean',
                'value' => '0',
                'label' => 'Enviar recordatorios automáticamente cada día',
                'description' => 'Desactivado por defecto: los envíos son manuales desde Notificaciones. Requiere el programador de tareas del servidor (php artisan schedule:run).',
            ],
        ];

        foreach ($definitions as $definition) {
            SystemParameter::firstOrCreate(['key' => $definition['key']], $definition);
        }
    }
}
