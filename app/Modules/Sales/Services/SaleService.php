<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Models\SystemParameter;
use App\Models\User;
use App\Modules\Collections\Services\CollectionService;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Installment;
use App\Modules\Sales\Models\Sale;
use App\Shared\Services\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registro y anulación de ventas.
 *
 * Supuestos mínimos (editables; ver docs/15):
 *  - La venta se confirma al registrarla y descuenta stock de inmediato.
 *  - A crédito: cuotas iguales, sin interés, cada N días desde la fecha de venta.
 *    La última cuota absorbe el redondeo.
 *  - Límite de crédito: saldo pendiente del cliente + la nueva venta no puede
 *    superarlo. Un límite de 0 significa "sin crédito autorizado". Solo se
 *    excede con autorización expresa (permiso credits.approve y parámetro).
 */
class SaleService
{
    public function __construct(private readonly StockService $stock, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  Datos validados (cabecera + items + condiciones de crédito).
     */
    public function create(array $data, User $actor, bool $overrideLimit = false): Sale
    {
        return DB::transaction(function () use ($data, $actor, $overrideLimit) {
            // Bloquea al cliente: serializa las ventas a crédito y evita superar el límite por concurrencia.
            $customer = Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);
            if (! $customer->is_active) {
                throw new DomainException('El cliente está inactivo.');
            }

            $items = $this->priceItems($data['items']);
            $total = array_reduce($items, fn (string $sum, array $i) => bcadd($sum, $i['line_total'], 2), '0');

            if (bccomp($total, '0', 2) <= 0) {
                throw new DomainException('El total de la venta debe ser mayor que cero.');
            }

            $isCredit = $data['payment_type'] === Sale::CREDIT;
            $overridden = false;

            if ($isCredit) {
                $overridden = $this->checkCreditLimit($customer, $total, $overrideLimit, $actor);
            }

            $sale = new Sale([
                'customer_id' => $customer->id,
                'warehouse_id' => $data['warehouse_id'],
                'sale_date' => $data['sale_date'],
                'payment_type' => $data['payment_type'],
                'notes' => $data['notes'] ?? null,
                'plate' => isset($data['plate']) && trim((string) $data['plate']) !== '' ? strtoupper(trim((string) $data['plate'])) : null,
            ]);
            [$payCash, $payBank, $payFise] = $this->splitPayment($data, $total);
            $number = isset($data['number']) && trim((string) $data['number']) !== '' ? trim((string) $data['number']) : self::nextNumber();
            $sale->forceFill([
                'number' => $number,
                'status' => Sale::COMPLETED,
                'total' => $total,
                'limit_override' => $overridden,
                'created_by' => $actor->id,
                // Al contado, la forma de pago queda en la misma hoja (CI): efectivo, banco y vales FISE.
                'pay_cash' => $isCredit ? 0 : $payCash,
                'pay_bank' => $isCredit ? 0 : $payBank,
                'pay_fise' => $isCredit ? 0 : $payFise,
            ])->save();

            foreach ($items as $item) {
                $sale->items()->create($item);
                // Balones prestados al despachar ("Bal. Falta"): quedan como deuda de envases del cliente.
                if ($item['loaned'] > 0) {
                    (new ContainerMovement([
                        'customer_id' => $customer->id, 'product_id' => $item['product_id'], 'type' => ContainerMovement::LOAN,
                        'quantity' => $item['loaned'], 'movement_date' => $data['sale_date'], 'notes' => "Préstamo en venta {$sale->number}",
                    ]))->forceFill(['sale_id' => $sale->id, 'created_by' => $actor->id])->save();
                }
            }

            // Salida de stock (orden fijo por producto para evitar interbloqueos).
            $inventoried = Product::query()->whereIn('id', array_column($items, 'product_id'))->where('is_inventoried', true)->pluck('id')->all();
            $toMove = collect($items)->filter(fn (array $i) => in_array($i['product_id'], $inventoried, true))->sortBy('product_id');
            foreach ($toMove as $item) {
                $this->stock->move(
                    (int) $data['warehouse_id'], $item['product_id'], 'out', MovementReason::Sale,
                    $item['quantity'], reference: $sale, notes: "Venta {$sale->number}", user: $actor,
                );
            }

            if ($isCredit) {
                $this->createInstallments($sale, $total, (int) $data['installments'], (int) $data['interval_days']);

                // "A cuenta" entregado en el momento: se registra como primera cobranza.
                if (bccomp(bcadd(bcadd($payCash, $payBank, 2), $payFise, 2), '0', 2) > 0) {
                    app(CollectionService::class)->register($sale, [
                        'collection_date' => $data['sale_date'], 'cash_amount' => $payCash, 'bank_amount' => $payBank,
                        'fise_amount' => $payFise, 'bank' => $data['bank'] ?? null, 'notes' => 'A cuenta al despachar',
                    ], $actor);
                }
            }

            $this->audit->log('sale.created', "Venta {$sale->number} registrada", $sale, [
                'total' => $total, 'payment_type' => $sale->payment_type, 'limit_override' => $overridden,
            ], $actor);

            return $sale;
        });
    }

    /**
     * Anula la venta: devuelve el stock con movimientos compensatorios.
     * Si ya tiene cobranzas vigentes debe anularse primero la cobranza.
     */
    public function annul(Sale $sale, string $reason, User $actor): Sale
    {
        return DB::transaction(function () use ($sale, $reason, $actor) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status === Sale::ANNULLED) {
                throw new DomainException('La venta ya está anulada.');
            }

            if ($locked->payment_type === Sale::CREDIT && Installment::query()->where('sale_id', $locked->id)->where('paid_amount', '>', 0)->exists()) {
                throw new DomainException('La venta tiene cobranzas registradas; anula primero las cobranzas.');
            }

            $movements = StockMovement::query()
                ->where('reference_type', $locked->getMorphClass())
                ->where('reference_id', $locked->id)
                ->where('reason', MovementReason::Sale->value)
                ->orderBy('product_id')
                ->get();

            foreach ($movements as $movement) {
                $this->stock->reverse($movement, MovementReason::SaleAnnulment, "Anulación venta {$locked->number}: {$reason}", $actor);
            }

            ContainerMovement::query()->where('sale_id', $locked->id)->delete();

            $locked->forceFill([
                'status' => Sale::ANNULLED, 'annulled_by' => $actor->id,
                'annulled_at' => now(), 'annul_reason' => $reason,
            ])->save();

            $this->audit->log('sale.annulled', "Venta {$locked->number} anulada", $locked, ['reason' => $reason], $actor);

            return $locked;
        });
    }

    /** Siguiente número interno sugerido: V-000001, V-000002… (ignora los números escritos a mano). */
    public static function nextNumber(): string
    {
        $last = (int) DB::table('sales')->whereRaw("number REGEXP '^V-[0-9]+$'")->selectRaw('MAX(CAST(SUBSTRING(number, 3) AS UNSIGNED)) as n')->value('n');

        return sprintf('V-%06d', $last + 1);
    }

    /** Cambia el número interno del comprobante (queda en auditoría). */
    public function renumber(Sale $sale, string $number, User $actor): Sale
    {
        $number = trim($number);
        if ($number === '' || strlen($number) > 20) {
            throw new DomainException('El número de comprobante debe tener entre 1 y 20 caracteres.');
        }
        if (Sale::query()->where('number', $number)->where('id', '!=', $sale->id)->exists()) {
            throw new DomainException("El número {$number} ya está en uso.");
        }

        $old = $sale->number;
        $sale->forceFill(['number' => $number])->save();
        $this->audit->log('sale.renumbered', "Venta {$old} renumerada como {$number}", $sale, ['from' => $old, 'to' => $number], $actor);

        return $sale;
    }

    /** Saldo pendiente de cobro del cliente en ventas a crédito vigentes. */
    public static function outstandingBalance(int $customerId): string
    {
        $row = Installment::query()
            ->join('sales', 'sales.id', '=', 'installments.sale_id')
            ->where('sales.customer_id', $customerId)
            ->where('sales.status', Sale::COMPLETED)
            ->selectRaw('COALESCE(SUM(installments.amount - installments.paid_amount), 0) as pending')
            ->first();

        return bcadd((string) ($row->pending ?? '0'), '0', 2);
    }

    /**
     * @param  list<array{product_id: int|string, quantity: int|float|string, unit_price: int|float|string}>  $items
     * @return list<array{product_id: int, quantity: string, unit_price: string, line_total: string}>
     */
    private function priceItems(array $items): array
    {
        $weights = Product::query()->whereIn('id', array_column($items, 'product_id'))->pluck('weight_kg', 'id');

        return array_map(function (array $item) use ($weights): array {
            $quantity = (string) $item['quantity'];
            $price = (string) $item['unit_price'];

            return [
                'product_id' => (int) $item['product_id'],
                'quantity' => $quantity,
                'kilos' => bcmul($quantity, (string) ($weights[(int) $item['product_id']] ?? '0'), 3),
                'unit_price' => $price,
                'empties_in' => (int) ($item['empties_in'] ?? 0),
                'empties_sold' => (int) ($item['empties_sold'] ?? 0),
                'loaned' => (int) ($item['loaned'] ?? 0),
                // Redondeo comercial (mitad hacia arriba) a 2 decimales.
                'line_total' => bcadd(bcmul($quantity, $price, 6), '0.005', 2),
            ];
        }, array_values($items));
    }

    /**
     * Reparte el pago en efectivo / banco / vales FISE. Al contado, sin datos todo es efectivo
     * y la suma debe ser el total; a crédito es el "a cuenta" opcional y no puede pasar del total.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string, 2: string}
     */
    private function splitPayment(array $data, string $total): array
    {
        $cash = (string) ($data['pay_cash'] ?? 0);
        $bank = (string) ($data['pay_bank'] ?? 0);
        $fise = (string) ($data['pay_fise'] ?? 0);
        $sum = bcadd(bcadd($cash, $bank, 2), $fise, 2);

        if ($data['payment_type'] === Sale::CASH) {
            if (bccomp($sum, '0', 2) === 0) {
                return [$total, '0.00', '0.00'];
            }
            if (bccomp($sum, $total, 2) !== 0) {
                throw new DomainException(sprintf('Efectivo + banco + FISE (S/ %s) debe ser igual al total (S/ %s).', $sum, $total));
            }
        } elseif (bccomp($sum, $total, 2) > 0) {
            throw new DomainException('El pago a cuenta no puede superar el total de la venta.');
        }

        return [bcadd($cash, '0', 2), bcadd($bank, '0', 2), bcadd($fise, '0', 2)];
    }

    /** @return bool true si la venta supera el límite y fue autorizada expresamente. */
    private function checkCreditLimit(Customer $customer, string $saleTotal, bool $overrideRequested, User $actor): bool
    {
        $projected = bcadd(self::outstandingBalance($customer->id), $saleTotal, 2);

        if (bccomp($projected, (string) $customer->credit_limit, 2) <= 0) {
            return false;
        }

        $allowed = (bool) SystemParameter::value('credit.allow_exceed_limit_with_approval', true);

        if ($overrideRequested && $allowed && $actor->can('credits.approve')) {
            return true;
        }

        throw new CreditLimitExceededException(sprintf(
            'La venta supera el límite de crédito del cliente (límite S/ %s, saldo con esta venta S/ %s).%s',
            number_format((float) $customer->credit_limit, 2),
            number_format((float) $projected, 2),
            $allowed ? ' Requiere autorización de un usuario con permiso de aprobación de créditos.' : '',
        ));
    }

    private function createInstallments(Sale $sale, string $total, int $count, int $intervalDays): void
    {
        $max = (int) SystemParameter::value('credit.max_installments', 12);
        if ($count < 1 || $count > $max || $intervalDays < 1 || $intervalDays > 365) {
            throw new DomainException('Condiciones de crédito inválidas.');
        }

        $base = bcdiv($total, (string) $count, 2); // truncado a 2 decimales
        $accumulated = '0';
        $first = CarbonImmutable::parse($sale->sale_date);

        for ($i = 1; $i <= $count; $i++) {
            $amount = $i === $count ? bcsub($total, $accumulated, 2) : $base;
            $accumulated = bcadd($accumulated, $amount, 2);

            $installment = new Installment([
                'sale_id' => $sale->id,
                'number' => $i,
                'due_date' => $first->addDays($intervalDays * $i)->toDateString(),
                'amount' => $amount,
            ]);
            $installment->save();
        }
    }
}
