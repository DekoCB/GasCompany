<?php

declare(strict_types=1);

namespace App\Modules\Payables\Services;

use App\Models\User;
use App\Modules\Payables\Models\SupplierPayment;
use App\Modules\Purchases\Models\Purchase;
use App\Shared\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Pagos a proveedores de compras a crédito ya recibidas. */
class PayableService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{amount: string|int|float, method: string, payment_date: string, reference?: ?string} $data */
    public function pay(Purchase $purchase, array $data, User $actor): SupplierPayment
    {
        return DB::transaction(function () use ($purchase, $data, $actor) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== Purchase::RECEIVED || $locked->payment_type !== 'credit') {
                throw new DomainException('Solo se pagan compras a crédito ya recibidas.');
            }

            $amount = (string) $data['amount'];
            $balance = bcsub((string) $locked->total, (string) $locked->paid_amount, 2);

            if (bccomp($amount, '0', 2) <= 0) {
                throw new DomainException('El monto debe ser mayor que cero.');
            }
            if (bccomp($amount, $balance, 2) > 0) {
                throw new DomainException(sprintf('El monto excede el saldo de la compra (S/ %s).', number_format((float) $balance, 2)));
            }

            $payment = new SupplierPayment($data);
            $payment->forceFill(['purchase_id' => $locked->id, 'status' => SupplierPayment::ACTIVE, 'created_by' => $actor->id])->save();
            $locked->forceFill(['paid_amount' => bcadd((string) $locked->paid_amount, $amount, 2)])->save();

            $this->audit->log('payable.paid', "Pago de la compra {$locked->number}", $payment, ['amount' => $amount], $actor);

            return $payment;
        });
    }

    public function annul(SupplierPayment $payment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($payment, $reason, $actor) {
            $locked = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status === SupplierPayment::ANNULLED) {
                throw new DomainException('El pago ya está anulado.');
            }

            $purchase = Purchase::query()->lockForUpdate()->findOrFail($locked->purchase_id);
            $purchase->forceFill(['paid_amount' => bcsub((string) $purchase->paid_amount, (string) $locked->amount, 2)])->save();
            $locked->forceFill(['status' => SupplierPayment::ANNULLED, 'annulled_by' => $actor->id, 'annulled_at' => now(), 'annul_reason' => $reason])->save();

            $this->audit->log('payable.payment_annulled', "Pago anulado de la compra {$purchase->number}", $locked, ['reason' => $reason], $actor);
        });
    }
}
