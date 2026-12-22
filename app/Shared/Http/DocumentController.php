<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Modules\Collections\Models\Collection;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Sales\Models\Sale;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Documentos internos imprimibles (PDF). No son comprobantes de pago. */
class DocumentController extends Controller
{
    public function sale(Sale $sale): Response
    {
        $sale->load(['customer', 'warehouse', 'creator', 'items.product.unit', 'installments']);

        return $this->render("venta-{$sale->number}", [
            'title' => 'Nota de venta', 'number' => $sale->number, 'annulled' => $sale->status === 'annulled',
            'info' => [
                'Cliente' => $sale->customer->name,
                'Documento' => strtoupper($sale->customer->document_type).' '.$sale->customer->document_number,
                'Dirección' => $sale->customer->address,
                'Fecha' => $sale->sale_date->format('d/m/Y'),
                'Forma de pago' => $sale->payment_type === 'credit' ? 'Crédito' : 'Contado',
                'Almacén' => $sale->warehouse->name,
                'Atendido por' => $sale->creator?->name,
                'Kilos totales' => number_format((float) $sale->items->sum('kilos'), 2).' kg',
                'Pagado' => $sale->status === 'annulled' ? null : $this->money($sale->payment_type === 'cash' ? $sale->total : $sale->installments->sum('paid_amount')),
                'Saldo' => $sale->status === 'annulled' ? null : $this->money($sale->payment_type === 'cash' ? 0 : bcsub((string) $sale->total, (string) $sale->installments->sum('paid_amount'), 2)),
            ],
            'columns' => ['Código', 'Descripción', 'Cantidad', 'Kilos', 'P. unitario', 'Importe'],
            'rows' => $sale->items->map(fn ($i) => [$i->product->sku, $i->product->name, (float) $i->quantity.' '.$i->product->unit->code, number_format((float) $i->kilos, 2), $this->money($i->unit_price), $this->money($i->line_total)])->all(),
            'total' => $this->money($sale->total),
            'schedule' => $sale->installments->map(fn ($i) => [$i->number, $i->due_date->format('d/m/Y'), $this->money($i->amount), $this->money($i->pending())])->all(),
            'notes' => $sale->notes,
        ]);
    }

    public function purchase(Purchase $purchase): Response
    {
        $purchase->load(['supplier', 'warehouse', 'creator', 'items.product.unit']);

        return $this->render("compra-{$purchase->number}", [
            'title' => 'Orden de compra', 'number' => $purchase->number, 'annulled' => $purchase->status === 'annulled',
            'info' => [
                'Proveedor' => $purchase->supplier->name,
                'Documento' => strtoupper($purchase->supplier->document_type).' '.$purchase->supplier->document_number,
                'Fecha' => $purchase->purchase_date->format('d/m/Y'),
                'Entregar en' => $purchase->warehouse->name,
                'Forma de pago' => $purchase->payment_type === 'credit' ? 'Crédito' : 'Contado',
                'Elaborado por' => $purchase->creator?->name,
            ],
            'columns' => ['Código', 'Descripción', 'Cantidad', 'Costo unit.', 'Importe'],
            'rows' => $purchase->items->map(fn ($i) => [$i->product->sku, $i->product->name, (float) $i->quantity.' '.$i->product->unit->code, $this->money($i->unit_cost), $this->money($i->line_total)])->all(),
            'total' => $this->money($purchase->total),
            'schedule' => [],
            'notes' => $purchase->notes,
        ]);
    }

    public function collection(Collection $collection): Response
    {
        $row = DB::table('collections as co')->join('customers as c', 'c.id', '=', 'co.customer_id')->join('sales as s', 's.id', '=', 'co.sale_id')
            ->where('co.id', $collection->id)->first(['co.*', 'c.name as customer', 'c.document_type', 'c.document_number', 's.number as sale', 's.total as sale_total']);
        $pending = DB::table('installments')->where('sale_id', $row->sale_id)->sum(DB::raw('amount - paid_amount'));

        return $this->render("recibo-{$collection->number}", [
            'title' => 'Recibo de cobranza', 'number' => $collection->number, 'annulled' => $collection->status === 'annulled',
            'info' => [
                'Recibimos de' => $row->customer,
                'Documento' => strtoupper($row->document_type).' '.$row->document_number,
                'Fecha' => date('d/m/Y', strtotime((string) $row->collection_date)),
                'Medio de pago' => Collection::METHODS[$row->method] ?? $row->method,
                'Referencia' => $row->reference,
            ],
            'columns' => ['Concepto', 'Total de la venta', 'Saldo actual', 'Monto recibido'],
            'rows' => [["Abono a la venta {$row->sale}", $this->money($row->sale_total), $this->money($pending), $this->money($row->amount)]],
            'total' => $this->money($row->amount),
            'schedule' => [],
            'notes' => $row->notes,
        ]);
    }

    private function money(mixed $value): string
    {
        return 'S/ '.number_format((float) $value, 2);
    }

    /** @param array<string, mixed> $data */
    private function render(string $filename, array $data): Response
    {
        return Pdf::loadView('documents.document', $data + ['company' => CompanySetting::current()])->setPaper('a4')->stream("{$filename}.pdf");
    }
}
