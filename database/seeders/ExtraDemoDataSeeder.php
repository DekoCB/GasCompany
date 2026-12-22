<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Collections\Services\CollectionService;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Models\Unit;
use App\Modules\Purchases\Services\PurchaseService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Suppliers\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Más datos FICTICIOS para demostraciones, encima de los de DemoDataSeeder:
 * productos, clientes y proveedores nuevos, reposición de stock y unos 60 días de
 * ventas, cobranzas y préstamos de balones adicionales. Usa los mismos servicios
 * de la aplicación, así que stock, cuotas y auditoría quedan cuadrados.
 *
 *   php artisan db:seed --class=ExtraDemoDataSeeder
 */
class ExtraDemoDataSeeder extends DemoDataSeeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! env('ALLOW_DEMO_DATA', false)) {
            throw new RuntimeException('Los datos de demostración no se cargan en producción.');
        }
        if (Customer::query()->where('email', 'like', 'extra%@example.com')->exists()) {
            throw new RuntimeException('Los datos adicionales ya se cargaron.');
        }

        config(['mail.default' => 'log']);
        mt_srand(4242);
        $this->admin = User::query()->where('email', env('INITIAL_ADMIN_EMAIL'))->first() ?? User::query()->firstOrFail();
        $today = CarbonImmutable::now();
        $start = $today->subDays(60)->startOfDay();

        try {
            DB::transaction(function () use ($start, $today) {
                $this->at($start->setTime(7, 0));
                $this->masters2();
                $this->restock($start);
                $this->activity($start, $today);
            });
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    private function at(CarbonImmutable $when): void
    {
        Carbon::setTestNow($when);
        CarbonImmutable::setTestNow($when);
    }

    private function masters2(): void
    {
        $units = Unit::query()->pluck('id', 'code');
        $category = fn (string $name) => ProductCategory::query()->firstOrCreate(['name' => $name])->id;

        $catalog = [
            ['BAL-03', 'Balón de GLP 3 kg (camping)', 'Balones de GLP', 'UND', 22.00, 30],
            ['BAL-45P', 'Cilindro de GLP 45 kg industrial', 'Balones de GLP', 'UND', 228.00, 20],
            ['REG-INF', 'Regulador de alta presión', 'Válvulas y reguladores', 'UND', 58.00, 15],
            ['LLA-GAS', 'Llave de paso para gas 1/2"', 'Válvulas y reguladores', 'UND', 24.00, 25],
            ['TUB-COB', 'Tubería de cobre para gas (metro)', 'Mangueras y accesorios', 'UND', 19.50, 80],
            ['KIT-INS', 'Kit de instalación doméstica', 'Mangueras y accesorios', 'UND', 38.00, 20],
            ['COC-3H', 'Cocina de mesa 3 hornillas', 'Cocinas y equipos', 'UND', 210.00, 6],
            ['HOR-IND', 'Horno a gas industrial', 'Cocinas y equipos', 'UND', 1150.00, 2],
            ['SRV-MNT', 'Mantenimiento preventivo de red', 'Servicios', 'UND', 95.00, 0],
        ];
        foreach ($catalog as [$sku, $name, $cat, $unit, $price, $min]) {
            $this->products[$sku] = Product::query()->firstOrCreate(['sku' => $sku], [
                'name' => $name, 'description' => $name.' para uso doméstico y comercial.',
                'category_id' => $category($cat), 'unit_id' => $units[$unit], 'sale_price' => $price,
                'min_stock' => $min, 'is_inventoried' => $sku !== 'SRV-MNT',
                'wholesale_price' => in_array($sku, ['BAL-03', 'BAL-45P'], true) ? round($price * 0.93, 1) : null,
            ]);
        }
        foreach (Product::query()->get() as $product) {
            $this->products[$product->sku] ??= $product;
        }

        $suppliers = [['Gas Natural Andino', 'Fiorella Ayala'], ['Metalúrgica Huancayo', 'Hugo Medina'], ['Termoequipos del Centro', 'Silvia Camarena'], ['Ferretería Industrial Junín', 'Óscar Lazo']];
        foreach ($suppliers as $i => [$name, $contact]) {
            Supplier::query()->create([
                'document_type' => 'ruc', 'document_number' => $this->ruc(610000 + $i * 41),
                'name' => $name.' S.A.C.', 'trade_name' => $name, 'contact_name' => $contact,
                'phone' => '064-3'.str_pad((string) (20000 + $i * 613), 5, '0'), 'email' => 'extra-prov'.($i + 1).'@example.com',
                'address' => 'Av. Mariscal Castilla '.(300 + $i * 85).', Huancayo',
            ]);
        }

        $customers = [
            ['Pizzería Don Vittorio S.A.C.', 'ruc', 7000, 'Marco Rinaldi'], ['Colegio Santa Ana E.I.R.L.', 'ruc', 9000, 'Hna. Beatriz'],
            ['Minera Cerro Alto S.A.C.', 'ruc', 30000, 'Ing. Rafael Núñez'], ['Gimnasio PowerFit S.A.C.', 'ruc', 4500, 'Daniela Arce'],
            ['Taller Metálico Los Andes E.I.R.L.', 'ruc', 6500, 'Oswaldo Camayo'], ['Granja Avícola El Rosal S.A.C.', 'ruc', 12000, 'Lidia Mendoza'],
            ['Hostal Plaza Real S.R.L.', 'ruc', 5500, 'Fabián Cueva'], ['Cafetería Aroma Andino E.I.R.L.', 'ruc', 3500, 'Mónica Yauri'],
            ['Sofía Alejandra Pomalaza Ríos', 'dni', 700, null], ['Walter Hugo Navarro Salas', 'dni', 0, null],
            ['Karina Liz Castro Meza', 'dni', 900, null], ['Ernesto Javier Palomino Cruz', 'dni', 0, null],
            ['Rosa Elvira Chávez Tapia', 'dni', 500, null], ['Bruno Alonso Medrano Paz', 'dni', 0, null],
        ];
        foreach ($customers as $i => [$name, $type, $limit, $contact]) {
            Customer::query()->create([
                'document_type' => $type,
                'document_number' => $type === 'ruc' ? $this->ruc(710000 + $i * 113) : (string) (42000000 + $i * 6131),
                'name' => $name, 'contact_name' => $contact, 'credit_limit' => $limit,
                'price_tier' => $limit >= 8000 ? 'wholesale' : 'retail',
                'phone' => '9'.(56200000 + $i * 41231), 'email' => 'extra'.($i + 1).'@example.com',
                'address' => ['Jr. Ancash', 'Av. Mariscal Castilla', 'Jr. Arequipa', 'Av. Los Próceres'][$i % 4].' '.(210 + $i * 53).', Huancayo',
            ]);
        }
    }

    private function restock(CarbonImmutable $day): void
    {
        $purchases = app(PurchaseService::class);
        $main = Warehouse::query()->where('code', 'PRINCIPAL')->value('id');
        $first = (int) Supplier::query()->where('email', 'extra-prov1@example.com')->value('id');
        $skip = fn (int $id) => Supplier::query()->where('id', '<', $id)->count();

        $this->buy($purchases, $main, $day, ['BAL-03' => [120, 14.5], 'BAL-45P' => [60, 170], 'BAL-10' => [500, 34.2], 'BAL-05' => [200, 19.7], 'GRA-KG' => [8000, 3.12]], $skip($first));
        $this->buy($purchases, $main, $day, ['REG-INF' => [60, 38], 'LLA-GAS' => [90, 13.5], 'TUB-COB' => [300, 11], 'KIT-INS' => [80, 22], 'REG-STD' => [120, 16]], $skip($first) + 3, 30);
        $this->buy($purchases, $main, $day, ['COC-3H' => [24, 142], 'HOR-IND' => [8, 800], 'COC-2H' => [30, 92], 'DET-GAS' => [40, 38]], $skip($first) + 2, 45);
    }

    private function activity(CarbonImmutable $start, CarbonImmutable $today): void
    {
        $sales = app(SaleService::class);
        $collections = app(CollectionService::class);
        $main = Warehouse::query()->where('code', 'PRINCIPAL')->value('id');
        $store = Warehouse::query()->where('code', 'TIENDA')->value('id');

        $all = Customer::query()->orderBy('id')->get()->all();
        $newBusiness = Customer::query()->where('email', 'like', 'extra%@example.com')->where('document_type', 'ruc')->get()->all();
        $business = array_values(array_filter($all, fn (Customer $c) => $c->document_type === 'ruc' && (float) $c->credit_limit >= 3000));
        $retail = array_values(array_filter($all, fn (Customer $c) => $c->document_type === 'dni'));
        $newSkus = ['BAL-03', 'BAL-45P', 'REG-INF', 'LLA-GAS', 'TUB-COB', 'KIT-INS', 'COC-3H', 'HOR-IND', 'SRV-MNT'];

        for ($day = $start->addDay(); $day <= $today; $day = $day->addDay()) {
            $isToday = $day->isSameDay($today);
            if ($day->isSunday() && ! $isToday) {
                continue;
            }
            $base = $isToday ? $today->subHours(2) : $day->setTime(9, 15);
            $minute = 0;
            $next = function () use (&$minute, $base, $isToday): void {
                $minute += mt_rand(5, $isToday ? 10 : 40);
                $this->at($base->addMinutes($minute));
            };

            $count = $isToday ? 3 : mt_rand(2, 5);
            for ($i = 0; $i < $count; $i++) {
                $next();
                $credit = mt_rand(1, 100) <= 35;
                $pool = $credit || mt_rand(1, 100) <= 40 ? $business : $retail;
                $customer = mt_rand(1, 100) <= 45 && $newBusiness !== [] && $credit ? $newBusiness[mt_rand(0, count($newBusiness) - 1)] : $pool[mt_rand(0, count($pool) - 1)];
                $warehouse = $credit || mt_rand(1, 100) <= 55 ? $main : $store;

                $items = $this->basket($customer, $warehouse);
                // Productos nuevos mezclados en la canasta.
                if (mt_rand(1, 100) <= 55) {
                    $sku = $newSkus[mt_rand(0, count($newSkus) - 1)];
                    $product = $this->products[$sku];
                    $qty = in_array($sku, ['HOR-IND', 'COC-3H', 'BAL-45P'], true) ? 1 : mt_rand(1, 3);
                    $stock = (float) DB::table('stock_levels')->where('warehouse_id', $warehouse)->where('product_id', $product->id)->value('quantity');
                    if (! $product->is_inventoried || $stock >= $qty) {
                        $price = $customer->price_tier === 'wholesale' && $product->wholesale_price !== null ? $product->wholesale_price : $product->sale_price;
                        $items[] = ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => (float) $price];
                    }
                }
                $items = array_values(array_reduce($items, function (array $carry, array $it) {
                    $carry[$it['product_id']] ??= $it;

                    return $carry;
                }, []));
                if ($items === []) {
                    continue;
                }
                $total = array_sum(array_map(fn (array $it) => $it['quantity'] * $it['unit_price'], $items));
                if ($credit && (float) SaleService::outstandingBalance($customer->id) + $total > (float) $customer->credit_limit) {
                    $credit = false;
                }
                $sales->create([
                    'customer_id' => $customer->id, 'warehouse_id' => $warehouse, 'sale_date' => $day->toDateString(),
                    'payment_type' => $credit ? 'credit' : 'cash', 'items' => $items,
                    'installments' => mt_rand(1, 4), 'interval_days' => [15, 30][mt_rand(0, 1)],
                ], $this->admin);
            }

            // Cobranzas parciales o totales sobre ventas a crédito.
            $pending = Sale::query()->where('payment_type', 'credit')->where('status', 'completed')
                ->where('sale_date', '<', $day->subDays(6)->toDateString())->inRandomOrder()->limit(25)->get();
            foreach ($pending as $sale) {
                if (mt_rand(1, 100) > 9) {
                    continue;
                }
                $balance = (float) DB::table('installments')->where('sale_id', $sale->id)->sum(DB::raw('amount - paid_amount'));
                if ($balance <= 0) {
                    continue;
                }
                $amount = mt_rand(1, 100) <= 60 || $balance < 200 ? $balance : round($balance * mt_rand(30, 65) / 100, -1);
                $method = ['cash', 'transfer', 'transfer', 'deposit'][mt_rand(0, 3)];
                $next();
                $collections->register($sale, [
                    'amount' => number_format($amount, 2, '.', ''), 'method' => $method, 'collection_date' => $day->toDateString(),
                    'reference' => $method === 'cash' ? null : 'OP-'.mt_rand(100000, 999999),
                ], $this->admin);
            }

            // Préstamos y devoluciones de balones.
            if ($day->dayOfWeek === 1 || $day->dayOfWeek === 3 || $day->dayOfWeek === 5) {
                $customer = $business[mt_rand(0, count($business) - 1)];
                $product = $this->products[['BAL-10', 'BAL-15', 'BAL-45', 'BAL-45P'][mt_rand(0, 3)]];
                $balance = ContainerMovement::balance($customer->id, $product->id);
                $isReturn = $balance > 0 && mt_rand(1, 100) <= 45;
                (new ContainerMovement([
                    'customer_id' => $customer->id, 'product_id' => $product->id, 'type' => $isReturn ? 'return' : 'loan',
                    'quantity' => $isReturn ? mt_rand(1, $balance) : mt_rand(2, 6), 'movement_date' => $day->toDateString(),
                ]))->forceFill(['created_by' => $this->admin->id])->save();
            }

            // Reposición semanal de lo que más rota.
            if ($day->dayOfWeek === 1 && ! $isToday) {
                $next();
                $this->buy(app(PurchaseService::class), $main, $day, [
                    'BAL-10' => [mt_rand(150, 260), 34.4], 'BAL-05' => [mt_rand(40, 80), 19.9], 'BAL-45' => [mt_rand(15, 30), 164],
                    'GRA-KG' => [mt_rand(1500, 3000), 3.14],
                ], 0, mt_rand(0, 1) ? 30 : 0);
            }
        }
    }
}
