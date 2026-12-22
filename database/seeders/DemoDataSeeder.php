<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\CashRegister\Services\CashService;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Collections\Services\CollectionService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Notifications\Services\ReminderService;
use App\Modules\Payables\Services\PayableService;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Models\Unit;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Services\PurchaseService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Suppliers\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Datos FICTICIOS para demostraciones. No forma parte de DatabaseSeeder.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Todo se registra con los mismos servicios que usa la aplicación (stock, cuotas,
 * caja y auditoría quedan cuadrados), simulando los últimos 90 días.
 */
class DemoDataSeeder extends Seeder
{
    protected User $admin;

    /** @var array<string, Product> */
    protected array $products = [];

    public function run(): void
    {
        if (app()->isProduction() && ! env('ALLOW_DEMO_DATA', false)) {
            throw new RuntimeException('Los datos de demostración no se cargan en producción.');
        }
        if (Sale::query()->exists() || Customer::query()->exists()) {
            throw new RuntimeException('Ya hay clientes o ventas: no se mezclan datos de demostración con datos existentes.');
        }

        // Correos a log: los clientes son ficticios.
        config(['mail.default' => 'log']);
        mt_srand(2026);

        $this->admin = User::query()->where('email', env('INITIAL_ADMIN_EMAIL'))->first() ?? User::query()->firstOrFail();
        $today = CarbonImmutable::now();
        $start = $today->subDays(90)->startOfDay();

        try {
            DB::transaction(function () use ($start, $today) {
                Carbon::setTestNow($start->setTime(7, 30));
                CarbonImmutable::setTestNow($start->setTime(7, 30));
                $this->masters();
                $this->history($start, $today);
            });
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    private function masters(): void
    {
        $units = Unit::query()->pluck('id', 'code');
        $categories = [];
        foreach (['Balones de GLP', 'GLP a granel', 'Válvulas y reguladores', 'Mangueras y accesorios', 'Cocinas y equipos', 'Servicios'] as $name) {
            $categories[$name] = ProductCategory::query()->firstOrCreate(['name' => $name])->id;
        }

        // sku, nombre, categoría, unidad, precio, mínimo, inventariable
        $catalog = [
            ['BAL-05', 'Balón de GLP 5 kg', 'Balones de GLP', 'UND', 28.00, 40, true],
            ['BAL-10', 'Balón de GLP 10 kg', 'Balones de GLP', 'UND', 48.00, 120, true],
            ['BAL-10P', 'Balón de GLP 10 kg premium', 'Balones de GLP', 'UND', 54.00, 50, true],
            ['BAL-15', 'Balón de GLP 15 kg', 'Balones de GLP', 'UND', 72.00, 40, true],
            ['BAL-45', 'Cilindro de GLP 45 kg', 'Balones de GLP', 'UND', 215.00, 30, true],
            ['GRA-KG', 'GLP a granel', 'GLP a granel', 'KG', 4.60, 1500, true],
            ['REG-PRE', 'Regulador premium para balón', 'Válvulas y reguladores', 'UND', 45.00, 25, true],
            ['REG-STD', 'Regulador estándar', 'Válvulas y reguladores', 'UND', 28.00, 30, true],
            ['VAL-IND', 'Válvula industrial para cilindro 45 kg', 'Válvulas y reguladores', 'UND', 85.00, 10, true],
            ['MAN-150', 'Manguera para gas 1.5 m', 'Mangueras y accesorios', 'UND', 18.00, 40, true],
            ['ABR-012', 'Abrazadera metálica 1/2"', 'Mangueras y accesorios', 'UND', 2.50, 100, true],
            ['DET-GAS', 'Detector de fuga de gas', 'Mangueras y accesorios', 'UND', 65.00, 12, true],
            ['COC-2H', 'Cocina de mesa 2 hornillas', 'Cocinas y equipos', 'UND', 135.00, 8, true],
            ['COC-IND', 'Cocina industrial 3 hornillas', 'Cocinas y equipos', 'UND', 640.00, 4, true],
            ['SRV-INS', 'Instalación de red de gas', 'Servicios', 'UND', 180.00, 0, false],
            ['SRV-REV', 'Revisión técnica de instalación', 'Servicios', 'UND', 60.00, 0, false],
        ];
        foreach ($catalog as [$sku, $name, $cat, $unit, $price, $min, $inv]) {
            $this->products[$sku] = Product::query()->create([
                'sku' => $sku, 'name' => $name, 'description' => $name.' para uso doméstico y comercial.',
                'category_id' => $categories[$cat], 'unit_id' => $units[$unit], 'sale_price' => $price,
                'min_stock' => $min, 'is_inventoried' => $inv,
                'wholesale_price' => str_starts_with($sku, 'BAL') || $sku === 'GRA-KG' ? round($price * 0.93, 1) : null,
            ]);
        }

        Warehouse::query()->where('code', 'PRINCIPAL')->update(['address' => 'Av. Industrial 1250, Huancayo']);
        Warehouse::query()->firstOrCreate(['code' => 'TIENDA'], ['name' => 'Tienda El Tambo', 'address' => 'Jr. Los Álamos 340, El Tambo']);
        Warehouse::query()->firstOrCreate(['code' => 'CHILCA'], ['name' => 'Depósito Chilca', 'address' => 'Av. Los Próceres 812, Chilca']);

        $suppliers = [
            ['Gases del Centro', 'Carlos Huamán'], ['Envases Metálicos del Pacífico', 'Lucía Paredes'],
            ['Importadora Válvulas Andinas', 'Jorge Salazar'], ['Equipos Térmicos del Valle', 'Milagros Rojas'],
            ['Distribuidora Accesorios Mantaro', 'Pedro Quispe'],
        ];
        foreach ($suppliers as $i => [$name, $contact]) {
            Supplier::query()->create([
                'document_type' => 'ruc', 'document_number' => $this->ruc(600100 + $i * 37),
                'name' => $name.' S.A.C.', 'trade_name' => $name, 'contact_name' => $contact,
                'phone' => '064-2'.str_pad((string) (10000 + $i * 731), 5, '0'), 'email' => 'ventas'.($i + 1).'@example.com',
                'address' => 'Carretera Central km '.(4 + $i * 3).', Junín',
            ]);
        }

        // nombre, tipo, límite de crédito, contacto
        $customers = [
            ['Pollería El Buen Sabor E.I.R.L.', 'ruc', 6000, 'Rosa Meza'],
            ['Panadería San Antonio S.A.C.', 'ruc', 5000, 'Luis Ccori'],
            ['Restaurante La Huanca S.A.C.', 'ruc', 8000, 'Carmen Ríos'],
            ['Distribuidora Gas Express S.R.L.', 'ruc', 25000, 'Miguel Torres'],
            ['Hotel Mirador del Valle S.A.C.', 'ruc', 12000, 'Ana Vilca'],
            ['Lavandería Cristal E.I.R.L.', 'ruc', 3000, 'Julio Ramos'],
            ['Comedor Universitario Andino S.A.C.', 'ruc', 9000, 'Teresa Poma'],
            ['Chifa Dragón Dorado S.R.L.', 'ruc', 4000, 'Kevin Liu'],
            ['Avícola Santa Rosa S.A.C.', 'ruc', 15000, 'Elena Cárdenas'],
            ['Cevichería Puerto Azul E.I.R.L.', 'ruc', 3500, 'Raúl Espinoza'],
            ['Clínica San Gabriel S.A.C.', 'ruc', 10000, 'Patricia Gómez'],
            ['Bodega Doña Julia', 'dni', 1500, 'Julia Inga'],
            ['María Fernanda Quispe Rojas', 'dni', 800, null],
            ['José Luis Huaroc Pérez', 'dni', 0, null],
            ['Sandra Milagros Cóndor Vega', 'dni', 600, null],
            ['Víctor Raúl Aliaga Soto', 'dni', 0, null],
            ['Gloria Esther Baltazar Lazo', 'dni', 500, null],
            ['Edwin Paúl Sulca Mayta', 'dni', 0, null],
        ];
        $streets = ['Jr. Real', 'Av. Giráldez', 'Jr. Puno', 'Av. Ferrocarril', 'Jr. Cusco', 'Av. Huancavelica'];
        foreach ($customers as $i => [$name, $type, $limit, $contact]) {
            Customer::query()->create([
                'document_type' => $type,
                'document_number' => $type === 'ruc' ? $this->ruc(700200 + $i * 91) : (string) (41230000 + $i * 7919),
                'name' => $name, 'contact_name' => $contact, 'credit_limit' => $limit,
                'price_tier' => $limit >= 8000 ? 'wholesale' : 'retail',
                'phone' => '9'.(54100000 + $i * 34567),
                // Algunos sin correo, para mostrar el caso "omitido" en notificaciones.
                'email' => $i % 7 === 5 ? null : 'cliente'.($i + 1).'@example.com',
                'address' => $streets[$i % count($streets)].' '.(120 + $i * 47).', Huancayo',
            ]);
        }
    }

    private function history(CarbonImmutable $start, CarbonImmutable $today): void
    {
        $sales = app(SaleService::class);
        $collections = app(CollectionService::class);
        $cash = app(CashService::class);
        $purchases = app(PurchaseService::class);
        $stock = app(StockService::class);

        $main = Warehouse::query()->where('code', 'PRINCIPAL')->value('id');
        $store = Warehouse::query()->where('code', 'TIENDA')->value('id');
        $chilca = Warehouse::query()->where('code', 'CHILCA')->value('id');

        $at = function (CarbonImmutable $when): void {
            Carbon::setTestNow($when);
            CarbonImmutable::setTestNow($when);
        };

        // Stock inicial mediante compras recibidas.
        $this->buy($purchases, $main, $start, [
            'BAL-05' => [350, 19.5], 'BAL-10' => [1100, 34], 'BAL-10P' => [420, 39], 'BAL-15' => [300, 52],
            'BAL-45' => [190, 162], 'GRA-KG' => [14000, 3.1],
        ], 0);
        $this->buy($purchases, $main, $start, [
            'REG-PRE' => [160, 27], 'REG-STD' => [200, 16], 'VAL-IND' => [50, 58], 'MAN-150' => [260, 9],
            'ABR-012' => [700, 1.1], 'DET-GAS' => [55, 38],
        ], 2);
        $this->buy($purchases, $main, $start, ['COC-2H' => [40, 92], 'COC-IND' => [16, 455]], 3);

        foreach (['BAL-10' => 260, 'BAL-05' => 70, 'REG-STD' => 50, 'MAN-150' => 60, 'COC-2H' => 14] as $sku => $qty) {
            $stock->transfer($main, $store, $this->products[$sku]->id, (string) $qty, 'Reposición de tienda', $this->admin);
        }
        foreach (['BAL-10' => 140, 'BAL-15' => 45] as $sku => $qty) {
            $stock->transfer($main, $chilca, $this->products[$sku]->id, (string) $qty, 'Abastecimiento de depósito', $this->admin);
        }

        $customers = Customer::query()->orderBy('id')->get()->all();
        $business = array_values(array_filter($customers, fn (Customer $c) => (float) $c->credit_limit >= 3000));
        $retail = array_values(array_filter($customers, fn (Customer $c) => $c->document_type === 'dni'));

        for ($day = $start->addDay(); $day <= $today; $day = $day->addDay()) {
            $isToday = $day->isSameDay($today);
            if ($day->isSunday() && ! $isToday) {
                continue;
            }
            // Hoy se registra antes de la hora actual, para que nada quede "en el futuro".
            $base = $isToday ? $today->subHours(3) : $day->setTime(8, 0);
            $minute = 0;
            $next = function () use (&$minute, $base, $at, $isToday): void {
                $minute += mt_rand(4, $isToday ? 12 : 45);
                $at($base->addMinutes($minute));
            };

            $at($base);
            $session = $cash->open('300.00', $this->admin);

            // Reposición quincenal.
            if ($day->dayOfYear % 14 === 0) {
                $next();
                $this->buy($purchases, $main, $day, [
                    'BAL-10' => [mt_rand(220, 320), 34.5], 'BAL-05' => [mt_rand(50, 90), 19.8],
                    'BAL-45' => [mt_rand(20, 40), 164], 'GRA-KG' => [mt_rand(2500, 4000), 3.15],
                ], 0, 30);
            }

            // Ventas: tendencia creciente para que los gráficos se vean vivos.
            $growth = 1 + $start->diffInDays($day) / 140;
            $count = $isToday ? 6 : (int) round(mt_rand(3, 6) * $growth);
            for ($i = 0; $i < $count; $i++) {
                $next();
                $credit = mt_rand(1, 100) <= 30;
                $customer = $credit ? $business[mt_rand(0, count($business) - 1)]
                    : (mt_rand(1, 100) <= 55 ? $retail[mt_rand(0, count($retail) - 1)] : $business[mt_rand(0, count($business) - 1)]);
                $warehouse = $credit || mt_rand(1, 100) <= 60 ? $main : $store;
                $items = $this->basket($customer, $warehouse);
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
                    'installments' => mt_rand(1, 3), 'interval_days' => [15, 30][mt_rand(0, 1)],
                ], $this->admin);
            }

            // Cobranzas sobre ventas a crédito con saldo. Los clientes 6 y 10 pagan poco (cartera vencida).
            $pending = Sale::query()->where('payment_type', 'credit')->where('status', 'completed')
                ->where('sale_date', '<', $day->subDays(7)->toDateString())->orderBy('id')->get()
                ->filter(fn (Sale $s) => ! in_array($s->customer_id, [$customers[5]->id, $customers[9]->id], true));
            foreach ($pending as $sale) {
                if (mt_rand(1, 100) > 7) {
                    continue;
                }
                $balance = (float) DB::table('installments')->where('sale_id', $sale->id)->sum(DB::raw('amount - paid_amount'));
                if ($balance <= 0) {
                    continue;
                }
                $amount = mt_rand(1, 100) <= 65 || $balance < 200 ? $balance : round($balance * mt_rand(35, 70) / 100, -1);
                $method = ['cash', 'cash', 'transfer', 'transfer', 'deposit'][mt_rand(0, 4)];
                $next();
                $collections->register($sale, [
                    'amount' => number_format($amount, 2, '.', ''), 'method' => $method, 'collection_date' => $day->toDateString(),
                    'reference' => $method === 'cash' ? null : 'OP-'.mt_rand(100000, 999999),
                ], $this->admin);
            }

            if (mt_rand(1, 100) <= 45) {
                $next();
                $concepts = [['Combustible del reparto', 80], ['Útiles de limpieza', 35], ['Movilidad de entrega', 25], ['Almuerzo de cuadrilla', 60], ['Mantenimiento menor de local', 120]];
                [$concept, $value] = $concepts[mt_rand(0, count($concepts) - 1)];
                $cash->addMovement($session, ['type' => 'expense', 'concept' => $concept, 'amount' => number_format($value, 2, '.', '')], $this->admin);
            }

            $next();
            $this->dailyEvents((int) $day->diffInDays($today->startOfDay()), $day, $main);

            // El turno de hoy queda abierto para la demostración.
            if (! $isToday) {
                $at($base->setTime(19, 30));
                $expected = (float) $cash->summary($session->refresh())['expected'];
                $diff = mt_rand(1, 100) <= 12 ? [-5, -2, -1, 1, 3][mt_rand(0, 4)] : 0;
                $cash->close($session, number_format($expected + $diff, 2, '.', ''), $diff ? 'Diferencia por vuelto' : null, $this->admin);
            }
        }
    }

    /** Ajustes, anulaciones, borradores y recordatorios para mostrar todos los estados. */
    private function dailyEvents(int $daysAgo, CarbonImmutable $day, int $main): void
    {
        $stock = app(StockService::class);
        $purchases = app(PurchaseService::class);
        $valveSupplier = Supplier::query()->orderBy('id')->skip(2)->value('id');
        $line = fn (string $sku, int $q, float $c) => ['product_id' => $this->products[$sku]->id, 'quantity' => $q, 'unit_cost' => $c];

        // Pagos a proveedores: la mayoría de compras a crédito se paga a las tres semanas.
        if ($day->dayOfWeek === 5) {
            $due = Purchase::query()->where('payment_type', 'credit')->where('status', 'received')->whereColumn('paid_amount', '<', 'total')
                ->where('purchase_date', '<=', $day->subDays(21)->toDateString())->where('supplier_document', '!=', 'F003-00702')->orderBy('id')->get();
            foreach ($due as $i => $purchase) {
                $balance = bcsub((string) $purchase->total, (string) $purchase->paid_amount, 2);
                $amount = $i === 0 && $daysAgo < 14 ? bcdiv($balance, '2', 2) : $balance;
                app(PayableService::class)->pay($purchase, ['amount' => $amount, 'method' => 'transfer', 'payment_date' => $day->toDateString(), 'reference' => 'OP-'.mt_rand(100000, 999999)], $this->admin);
            }
        }

        // Préstamo y devolución de balones a clientes con negocio.
        if ($day->dayOfWeek === 2 || $day->dayOfWeek === 4) {
            $customer = Customer::query()->where('document_type', 'ruc')->orderBy('id')->skip(mt_rand(0, 10))->first();
            $product = $this->products[['BAL-10', 'BAL-15', 'BAL-45'][mt_rand(0, 2)]];
            $balance = ContainerMovement::balance($customer->id, $product->id);
            $isReturn = $balance > 0 && mt_rand(1, 100) <= 40;
            (new ContainerMovement([
                'customer_id' => $customer->id, 'product_id' => $product->id, 'type' => $isReturn ? 'return' : 'loan',
                'quantity' => $isReturn ? mt_rand(1, $balance) : mt_rand(2, 8), 'movement_date' => $day->toDateString(),
            ]))->forceFill(['created_by' => $this->admin->id])->save();
        }

        if ($daysAgo === 9) {
            app(ReminderService::class)->send(null, $this->admin); // correo en modo log
        }

        if ($daysAgo === 40) {
            // Compra a crédito que quedó sin pagar: aparece como vencida.
            $old = $purchases->create(['supplier_id' => $valveSupplier, 'warehouse_id' => $main, 'purchase_date' => $day->toDateString(), 'payment_type' => 'credit', 'due_date' => $day->addDays(30)->toDateString(), 'supplier_document' => 'F003-00702', 'items' => [$line('MAN-150', 100, 9)]], $this->admin);
            $purchases->receive($old, $this->admin);
        }

        if ($daysAgo === 6) {
            foreach ([['DET-GAS', 'out', 2, 'Unidades defectuosas devueltas al proveedor'], ['ABR-012', 'in', 25, 'Diferencia hallada en conteo físico']] as [$sku, $dir, $qty, $note]) {
                $stock->move($main, $this->products[$sku]->id, $dir, $dir === 'in' ? MovementReason::AdjustmentIn : MovementReason::AdjustmentOut, (string) $qty, notes: $note, user: $this->admin);
            }

            // Productos bajo el mínimo (se ven en el dashboard).
            foreach (['VAL-IND', 'COC-IND', 'DET-GAS'] as $sku) {
                $product = $this->products[$sku];
                $excess = (float) StockLevel::query()->where('product_id', $product->id)->sum('quantity') - max(1, (float) $product->min_stock - 2);
                $available = (float) StockLevel::query()->where('product_id', $product->id)->where('warehouse_id', $main)->value('quantity');
                if ($excess > 0 && $available > 0) {
                    $stock->move($main, $product->id, 'out', MovementReason::AdjustmentOut, (string) min($excess, $available), notes: 'Pedido especial para obra', user: $this->admin);
                }
            }
        }

        if ($daysAgo === 2) {
            $sale = Sale::query()->where('payment_type', 'cash')->where('sale_date', $day->toDateString())->first();
            if ($sale) {
                app(SaleService::class)->annul($sale, 'El cliente desistió de la compra', $this->admin);
            }
            $annulled = $purchases->create(['supplier_id' => $valveSupplier, 'warehouse_id' => $main, 'purchase_date' => $day->toDateString(), 'items' => [$line('VAL-IND', 20, 58)]], $this->admin);
            $purchases->annul($annulled, 'Proveedor sin disponibilidad', $this->admin);
        }

        if ($daysAgo === 0) {
            $purchases->create(['supplier_id' => $valveSupplier, 'warehouse_id' => $main, 'purchase_date' => $day->toDateString(), 'supplier_document' => 'F003-00918', 'items' => [$line('VAL-IND', 30, 57.5), $line('DET-GAS', 40, 37)]], $this->admin);
        }
    }

    /** @param array<string, array{0: int, 1: float|int}> $lines */
    protected function buy(PurchaseService $service, int $warehouse, CarbonImmutable $day, array $lines, int $supplierIndex, int $creditDays = 0): void
    {
        $supplier = Supplier::query()->orderBy('id')->skip($supplierIndex)->value('id');
        $purchase = $service->create([
            'supplier_id' => $supplier, 'warehouse_id' => $warehouse, 'purchase_date' => $day->toDateString(),
            'payment_type' => $creditDays ? 'credit' : 'cash', 'due_date' => $creditDays ? $day->addDays($creditDays)->toDateString() : null,
            'supplier_document' => 'F00'.($supplierIndex + 1).'-'.str_pad((string) mt_rand(100, 9999), 5, '0', STR_PAD_LEFT),
            'items' => array_map(fn (string $sku, array $l) => ['product_id' => $this->products[$sku]->id, 'quantity' => $l[0], 'unit_cost' => $l[1]], array_keys($lines), array_values($lines)),
        ], $this->admin);
        $service->receive($purchase, $this->admin);
    }

    /** @return list<array{product_id: int, quantity: int, unit_price: float}> */
    protected function basket(Customer $customer, int $warehouse): array
    {
        $isBusiness = $customer->document_type === 'ruc';
        $pool = $isBusiness
            ? ['BAL-45' => [1, 5], 'BAL-10' => [4, 14], 'BAL-15' => [2, 8], 'GRA-KG' => [60, 240], 'VAL-IND' => [1, 2], 'SRV-REV' => [1, 1], 'SRV-INS' => [1, 1], 'BAL-10P' => [2, 8]]
            : ['BAL-10' => [1, 2], 'BAL-10P' => [1, 1], 'BAL-05' => [1, 2], 'REG-STD' => [1, 1], 'REG-PRE' => [1, 1], 'MAN-150' => [1, 2], 'ABR-012' => [2, 4], 'COC-2H' => [1, 1]];

        $items = [];
        $keys = array_keys($pool);
        for ($n = mt_rand(1, 3); $n > 0; $n--) {
            $sku = $keys[mt_rand(0, count($keys) - 1)];
            $product = $this->products[$sku];
            $quantity = mt_rand(...$pool[$sku]);
            if (isset($items[$sku])) {
                continue;
            }
            if ($product->is_inventoried
                && (float) StockLevel::query()->where('warehouse_id', $warehouse)->where('product_id', $product->id)->value('quantity') < $quantity) {
                continue;
            }
            $price = $customer->price_tier === 'wholesale' && $product->wholesale_price !== null ? $product->wholesale_price : $product->sale_price;
            $items[$sku] = ['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => (float) $price];
        }

        return array_values($items);
    }

    /** RUC ficticio con dígito verificador válido. */
    protected function ruc(int $seed): string
    {
        $base = '20'.str_pad((string) $seed, 8, '6', STR_PAD_LEFT);
        $sum = 0;
        foreach ([5, 4, 3, 2, 7, 6, 5, 4, 3, 2] as $i => $weight) {
            $sum += (int) $base[$i] * $weight;
        }

        return $base.((11 - $sum % 11) % 10);
    }
}
