<?php

namespace Database\Seeders;

use App\Models\SystemParameter;
use App\Modules\Customers\Models\Customer;
use App\Modules\Plant\Models\GlpReceipt;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Datos de demostración de planta: precios por kilo, placas, vacíos/préstamos en ventas y compras de GLP. Solo con ALLOW_DEMO_DATA=1. */
class PlantDemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! env('ALLOW_DEMO_DATA')) {
            throw new \RuntimeException('Define ALLOW_DEMO_DATA=1 para cargar datos de demostración.');
        }
        mt_srand(42);

        SystemParameter::query()->where('key', 'glp.opening_kg')->update(['value' => '15000']);

        foreach (Customer::query()->get() as $c) {
            $c->forceFill(['price_per_kg' => mt_rand(397, 550) / 100])->save();
        }

        $plates = ['F6S974', 'C6Y990', 'D4K221', 'B7M118', 'A2R455', 'V9T302'];
        DB::table('sales')->orderBy('id')->each(function ($s) use ($plates) {
            DB::table('sales')->where('id', $s->id)->update(['plate' => $plates[$s->id % count($plates)]]);
            DB::table('sale_items as i')->join('products as p', 'p.id', '=', 'i.product_id')->where('i.sale_id', $s->id)->where('p.weight_kg', '>', 0)
                ->select('i.id', 'i.quantity')->get()->each(function ($i) {
                    $qty = (int) $i->quantity;
                    DB::table('sale_items')->where('id', $i->id)->update(['empties_in' => max($qty - (mt_rand(0, 9) === 0 ? 1 : 0), 0), 'empties_sold' => mt_rand(0, 14) === 0 ? 1 : 0]);
                });
        });
        // Las ventas al contado de la demo se cancelaron en efectivo salvo algunas mixtas.
        DB::table('sales')->where('payment_type', 'cash')->whereRaw('id % 7 = 0')->update([
            'pay_cash' => DB::raw('ROUND(total * 0.6, 2)'), 'pay_bank' => DB::raw('ROUND(total * 0.3, 2)'), 'pay_fise' => DB::raw('total - ROUND(total * 0.6, 2) - ROUND(total * 0.3, 2)'),
        ]);

        $supplier = Supplier::query()->orderBy('id')->first();
        for ($d = 20; $d >= 0; $d -= 2) {
            $kg = mt_rand(220, 245) * 100;
            GlpReceipt::query()->forceCreate([
                'receipt_date' => now()->subDays($d)->toDateString(), 'supplier_id' => $supplier?->id, 'guide_number' => 'T'.mt_rand(220, 230).'-'.mt_rand(30000, 33999),
                'plate' => 'F6S974', 'kilos_bought' => 24000, 'kilos_loaded' => $kg, 'price_per_ton' => mt_rand(9500, 10600) / 10 * 10,
                'amount' => 0, 'status' => 'active',
            ]);
        }
        GlpReceipt::query()->get()->each(fn ($g) => $g->forceFill(['amount' => round($g->kilos_loaded * $g->price_per_ton / 1000, 2)])->save());
    }
}
