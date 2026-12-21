<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

enum MovementReason: string
{
    case Purchase = 'purchase';
    case PurchaseAnnulment = 'purchase_annulment';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Reversal = 'reversal';
    case Sale = 'sale';
    case SaleAnnulment = 'sale_annulment';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Compra',
            self::PurchaseAnnulment => 'Anulación de compra',
            self::AdjustmentIn => 'Ajuste de ingreso',
            self::AdjustmentOut => 'Ajuste de salida',
            self::TransferIn => 'Transferencia (ingreso)',
            self::TransferOut => 'Transferencia (salida)',
            self::Reversal => 'Reversión',
            self::Sale => 'Venta',
            self::SaleAnnulment => 'Anulación de venta',
        };
    }
}
