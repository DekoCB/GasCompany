<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Services;

use App\Models\User;
use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use App\Modules\Collections\Models\Collection;
use App\Modules\Payables\Models\SupplierPayment;
use App\Modules\Sales\Models\Sale;
use App\Shared\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Caja (versión simple de la demo).
 *
 * Supuestos: una sola caja y un turno abierto a la vez. El efectivo esperado
 * es: apertura + ventas al contado + cobranzas en efectivo (vigentes, creadas
 * durante el turno) + ingresos manuales - egresos manuales. Se asume que toda
 * venta "al contado" se cobra en efectivo. Al cerrar se guarda el esperado, lo
 * contado y la diferencia; un turno cerrado no se modifica.
 */
class CashService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function current(): ?CashSession
    {
        return CashSession::query()->where('status', CashSession::OPEN)->first();
    }

    public function open(string $openingAmount, User $actor): CashSession
    {
        return DB::transaction(function () use ($openingAmount, $actor) {
            if (bccomp($openingAmount, '0', 2) < 0) {
                throw new DomainException('El monto de apertura no puede ser negativo.');
            }
            if (CashSession::query()->where('status', CashSession::OPEN)->lockForUpdate()->exists()) {
                throw new DomainException('Ya hay una caja abierta. Ciérrala antes de abrir otra.');
            }

            $session = new CashSession;
            $session->forceFill([
                'opening_amount' => $openingAmount, 'opened_at' => now(), 'opened_by' => $actor->id, 'status' => CashSession::OPEN,
            ])->save();

            $this->audit->log('cash.opened', 'Caja abierta', $session, ['opening' => $openingAmount], $actor);

            return $session;
        });
    }

    /** @param array{type: string, concept: string, amount: string|int|float} $data */
    public function addMovement(CashSession $session, array $data, User $actor): CashMovement
    {
        return DB::transaction(function () use ($session, $data, $actor) {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);
            if ($locked->status !== CashSession::OPEN) {
                throw new DomainException('La caja está cerrada.');
            }
            $amount = (string) $data['amount'];
            if (bccomp($amount, '0', 2) <= 0) {
                throw new DomainException('El monto debe ser mayor que cero.');
            }

            $movement = new CashMovement(['type' => $data['type'], 'concept' => $data['concept'], 'amount' => $amount]);
            $movement->forceFill(['cash_session_id' => $locked->id, 'status' => CashMovement::ACTIVE, 'created_by' => $actor->id])->save();

            $this->audit->log('cash.movement', "Movimiento de caja ({$movement->type})", $movement, ['amount' => $amount, 'concept' => $movement->concept], $actor);

            return $movement;
        });
    }

    public function annulMovement(CashMovement $movement, string $reason, User $actor): CashMovement
    {
        return DB::transaction(function () use ($movement, $reason, $actor) {
            $locked = CashMovement::query()->lockForUpdate()->findOrFail($movement->id);
            $session = CashSession::query()->lockForUpdate()->findOrFail($locked->cash_session_id);

            if ($session->status !== CashSession::OPEN) {
                throw new DomainException('No se puede anular un movimiento de una caja cerrada.');
            }
            if ($locked->status === CashMovement::ANNULLED) {
                throw new DomainException('El movimiento ya está anulado.');
            }

            $locked->forceFill([
                'status' => CashMovement::ANNULLED, 'annulled_by' => $actor->id, 'annulled_at' => now(), 'annul_reason' => $reason,
            ])->save();

            $this->audit->log('cash.movement_annulled', 'Movimiento de caja anulado', $locked, ['reason' => $reason], $actor);

            return $locked;
        });
    }

    public function close(CashSession $session, string $counted, ?string $notes, User $actor): CashSession
    {
        return DB::transaction(function () use ($session, $counted, $notes, $actor) {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);
            if ($locked->status !== CashSession::OPEN) {
                throw new DomainException('La caja ya está cerrada.');
            }
            if (bccomp($counted, '0', 2) < 0) {
                throw new DomainException('El monto contado no puede ser negativo.');
            }

            $summary = $this->summary($locked);
            $expected = $summary['expected'];
            $difference = bcsub($counted, $expected, 2);

            $locked->forceFill([
                'status' => CashSession::CLOSED, 'closed_at' => now(), 'closed_by' => $actor->id,
                'expected_amount' => $expected, 'counted_amount' => $counted, 'difference' => $difference, 'notes' => $notes,
            ])->save();

            $this->audit->log('cash.closed', 'Caja cerrada', $locked, ['expected' => $expected, 'counted' => $counted, 'difference' => $difference], $actor);

            return $locked;
        });
    }

    /**
     * @return array{opening: string, cash_sales: string, cash_collections: string, income: string, expense: string, expected: string}
     */
    public function summary(CashSession $session): array
    {
        $until = $session->closed_at ?? now();

        $sales = (string) Sale::query()->where('payment_type', Sale::CASH)->where('status', Sale::COMPLETED)
            ->whereBetween('created_at', [$session->opened_at, $until])->sum('total');
        $collections = (string) Collection::query()->where('method', 'cash')->where('status', Collection::ACTIVE)
            ->whereBetween('created_at', [$session->opened_at, $until])->sum('amount');
        $income = (string) $session->movements()->where('status', CashMovement::ACTIVE)->where('type', CashMovement::INCOME)->sum('amount');
        $expense = (string) $session->movements()->where('status', CashMovement::ACTIVE)->where('type', CashMovement::EXPENSE)->sum('amount');

        $supplierPayments = (string) SupplierPayment::query()->where('method', 'cash')->where('status', SupplierPayment::ACTIVE)
            ->whereBetween('created_at', [$session->opened_at, $until])->sum('amount');
        $expense = bcadd($expense, $supplierPayments, 2);

        $opening = (string) $session->opening_amount;
        $expected = bcsub(bcadd(bcadd(bcadd($opening, $sales, 2), $collections, 2), $income, 2), $expense, 2);

        return [
            'opening' => bcadd($opening, '0', 2), 'cash_sales' => bcadd($sales, '0', 2), 'cash_collections' => bcadd($collections, '0', 2),
            'income' => bcadd($income, '0', 2), 'expense' => bcadd($expense, '0', 2), 'expected' => $expected,
        ];
    }
}
