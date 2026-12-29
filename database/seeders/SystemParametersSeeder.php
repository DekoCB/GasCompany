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
                'description' => 'Porcentaje de IGV de referencia; se aplicará al activar la facturación.',
            ],
            [
                'key' => 'glp.opening_kg',
                'group' => 'Planta GLP',
                'type' => 'decimal',
                'value' => '0',
                'label' => 'Existencia inicial de GLP (kg)',
                'description' => 'Kilos de GLP en los tanques antes de la primera compra registrada en el sistema.',
            ],
            [
                'key' => 'glp.merma_g_per_kg',
                'group' => 'Planta GLP',
                'type' => 'decimal',
                'value' => '5',
                'label' => 'Merma de GLP (gramos por kilo vendido)',
                'description' => 'Se descuenta de la existencia de GLP en el reporte diario de planta.',
            ],
            [
                'key' => 'stats.forecast_min_months',
                'group' => 'Estadísticas',
                'type' => 'integer',
                'value' => '12',
                'label' => 'Meses de historia para habilitar proyecciones',
                'description' => 'Las proyecciones y la estacionalidad se activarán cuando haya al menos esta cantidad de meses de ventas.',
            ],
            [
                'key' => 'currency.usd_rate',
                'group' => 'Moneda',
                'type' => 'decimal',
                'value' => '3.75',
                'label' => 'Tipo de cambio (soles por dólar)',
                'description' => 'Se usa para mostrar los precios en dólares cuando se cambia la moneda en la barra superior. Los montos se registran siempre en soles.',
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
                'description' => 'Cantidad máxima de cuotas al vender a crédito.',
            ],
            [
                'key' => 'credit.default_interval_days',
                'group' => 'Créditos',
                'type' => 'integer',
                'value' => '30',
                'label' => 'Días entre cuotas (por defecto)',
                'description' => 'Separación sugerida entre cuotas. Las cuotas son iguales y sin interés.',
            ],
            [
                'key' => 'notifications.due_soon_days',
                'group' => 'Notificaciones',
                'type' => 'integer',
                'value' => '3',
                'label' => 'Avisar cuotas que vencen en (días)',
                'description' => 'Se recuerdan las cuotas vencidas y las que vencen dentro de esta cantidad de días.',
            ],
            [
                'key' => 'notifications.min_days_between',
                'group' => 'Notificaciones',
                'type' => 'integer',
                'value' => '7',
                'label' => 'Días mínimos entre recordatorios al mismo cliente',
                'description' => 'Evita enviar recordatorios repetidos al mismo cliente.',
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
