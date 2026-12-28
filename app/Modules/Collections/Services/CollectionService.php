<?php

declare(strict_types=1);

namespace App\Modules\Collections\Services;

use App\Models\User;
use App\Modules\Collections\Models\Collection;
use App\Modules\Collections\Models\CollectionAllocation;
use App\Modules\Sales\Models\Installment;
use App\Modules\Sales\Models\Sale;
use App\Shared\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registro y anulación de cobranzas.
 *
 * Supuesto mínimo: el pago se aplica a las cuotas más antiguas primero
 * (por número de cuota); se admiten pagos parciales y no se admite cobrar
 * más que el saldo de la venta. No hay intereses ni moras.
 */
class CollectionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{amount: string|int|float, method: string, collection_date: string, reference?: ?string, notes?: ?string}  $data
     */
    public function register(Sale $sale, array $data, User $actor): Collection
    {
        return DB::transaction(function () use ($sale, $data, $actor) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== Sale::COMPLETED || $locked->payment_type !== Sale::CREDIT) {
                throw new DomainException('Solo se cobran ventas a crédito vigentes.');
            }

            // Reparto del pago: efectivo / banco / vales FISE (un solo comprobante de caja).
            if (isset($data['cash_amount']) || isset($data['bank_amount']) || isset($data['fise_amount'])) {
                $cash = bcadd((string) ($data['cash_amount'] ?? 0), '0', 2);
                $bank = bcadd((string) ($data['bank_amount'] ?? 0), '0', 2);
                $fise = bcadd((string) ($data['fise_amount'] ?? 0), '0', 2);
            } else {
                $cash = ($data['method'] ?? 'cash') === 'cash' ? bcadd((string) $data['amount'], '0', 2) : '0.00';
                $bank = ($data['method'] ?? 'cash') !== 'cash' && ($data['method'] ?? '') !== 'fise' ? bcadd((string) $data['amount'], '0', 2) : '0.00';
                $fise = ($data['method'] ?? '') === 'fise' ? bcadd((string) $data['amount'], '0', 2) : '0.00';
            }
            $amount = bcadd(bcadd($cash, $bank, 2), $fise, 2);
            $parts = count(array_filter([$cash, $bank, $fise], fn ($v) => bccomp($v, '0', 2) > 0));
            $bankMethod = in_array($data['method'] ?? null, ['transfer', 'deposit', 'other'], true) ? $data['method'] : 'transfer';
            $method = $parts > 1 ? 'mixed' : (bccomp($fise, '0', 2) > 0 ? 'fise' : (bccomp($bank, '0', 2) > 0 ? $bankMethod : 'cash'));

            if (bccomp($amount, '0', 2) <= 0) {
                throw new DomainException('El monto debe ser mayor que cero.');
            }

            $installments = Installment::query()->where('sale_id', $locked->id)->orderBy('number')->lockForUpdate()->get();
            $balance = $installments->reduce(fn (string $sum, Installment $i) => bcadd($sum, $i->pending(), 2), '0');

            if (bccomp($amount, $balance, 2) > 0) {
                throw new DomainException(sprintf('El monto excede el saldo pendiente de la venta (S/ %s).', number_format((float) $balance, 2)));
            }

            $collection = new Collection([
                'collection_date' => $data['collection_date'],
                'method' => $method,
                'bank' => $data['bank'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $collection->forceFill([
                'cash_amount' => $cash, 'bank_amount' => $bank, 'fise_amount' => $fise,
                'number' => 'TMP-'.Str::random(12),
                'sale_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'amount' => $amount,
                'status' => Collection::ACTIVE,
                'created_by' => $actor->id,
            ])->save();
            $custom = isset($data['number']) ? trim((string) $data['number']) : '';
            if ($custom !== '' && Collection::query()->where('number', $custom)->where('id', '!=', $collection->id)->exists()) {
                throw new DomainException('Ese número de comprobante de caja ya está en uso.');
            }
            $collection->forceFill(['number' => $custom !== '' ? $custom : sprintf('R-%06d', $collection->id)])->save();

            $remaining = $amount;
            foreach ($installments as $installment) {
                if (bccomp($remaining, '0', 2) <= 0) {
                    break;
                }

                $pending = $installment->pending();
                if (bccomp($pending, '0', 2) <= 0) {
                    continue;
                }

                $applied = bccomp($remaining, $pending, 2) < 0 ? $remaining : $pending;
                $installment->forceFill(['paid_amount' => bcadd((string) $installment->paid_amount, $applied, 2)])->save();
                (new CollectionAllocation(['collection_id' => $collection->id, 'installment_id' => $installment->id, 'amount' => $applied]))->save();
                $remaining = bcsub($remaining, $applied, 2);
            }

            $this->audit->log('collection.created', "Cobranza {$collection->number} registrada", $collection, [
                'sale' => $locked->number, 'amount' => $amount, 'method' => $collection->method,
            ], $actor);

            return $collection;
        });
    }

    /** Anula la cobranza y devuelve el saldo a las cuotas afectadas. */
    public function annul(Collection $collection, string $reason, User $actor): Collection
    {
        return DB::transaction(function () use ($collection, $reason, $actor) {
            $locked = Collection::query()->lockForUpdate()->findOrFail($collection->id);

            if ($locked->status === Collection::ANNULLED) {
                throw new DomainException('La cobranza ya está anulada.');
            }

            // Bloquea la venta para serializar con nuevos cobros sobre las mismas cuotas.
            Sale::query()->lockForUpdate()->findOrFail($locked->sale_id);

            foreach ($locked->allocations()->orderBy('installment_id')->get() as $allocation) {
                $installment = Installment::query()->lockForUpdate()->findOrFail($allocation->installment_id);
                $installment->forceFill(['paid_amount' => bcsub((string) $installment->paid_amount, (string) $allocation->amount, 2)])->save();
            }

            $locked->forceFill([
                'status' => Collection::ANNULLED, 'annulled_by' => $actor->id,
                'annulled_at' => now(), 'annul_reason' => $reason,
            ])->save();

            $this->audit->log('collection.annulled', "Cobranza {$locked->number} anulada", $locked, ['reason' => $reason], $actor);

            return $locked;
        });
    }
}
