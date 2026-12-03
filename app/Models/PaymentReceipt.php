<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $customer_payload
 */
class PaymentReceipt extends Model
{
    /**
     * source_system value for receipts pulled from the municipal Pagos API
     * (predial/property tax payments) via ReceiptLookupController. Their
     * amounts already include IVA, unlike manually-priced items elsewhere.
     */
    public const SOURCE_PAGOS_MUNICIPALES = 'pagos_municipales';

    /** Los recibos de predial de siemg tienen folio PAG-…; se facturan siempre con este concepto. */
    public const PREFIJO_PREDIAL = 'PAG-';

    public const CONCEPTO_PREDIAL = 'PAGO IMPUESTO PREDIAL';

    public static function esPredial(string $folio): bool
    {
        return str_starts_with(mb_strtoupper(trim($folio)), self::PREFIJO_PREDIAL);
    }

    /**
     * El concepto con el que se factura un pago de siemg: PAGO IMPUESTO PREDIAL si el folio empieza
     * con PAG-, y si no, la descripción que trae el pago.
     */
    public static function conceptoDelPago(string $folio, ?string $descripcion): ?string
    {
        return self::esPredial($folio) ? self::CONCEPTO_PREDIAL : $descripcion;
    }

    protected $fillable = [
        'external_id',
        'source_system',
        'customer_payload',
        'amount',
        'currency',
        'concept',
        'payment_method',
        'payment_date',
        'status',
        'invoice_id',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'customer_payload' => 'array',
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
