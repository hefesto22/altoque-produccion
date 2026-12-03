<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Venta;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Reporte que el contador usa para declarar manualmente: todas las
 * ventas del período con su desglose, separando recibo de factura.
 *
 * @implements FromQuery<Venta>
 * @implements WithMapping<Venta>
 */
class VentasFiscalesExport extends ReporteFiscalExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    public function __construct(
        private readonly string $desde,
        private readonly string $hasta,
    ) {}

    /** @return Builder<Venta> */
    public function query(): Builder
    {
        return Venta::query()
            ->computables()   // los consumos de cuenta prepago no son ventas nuevas
            ->select(['id', 'tipo', 'numero_recibo', 'rtn_cliente', 'gravado', 'exento', 'exonerado', 'isv', 'total', 'vendida_at'])
            ->with('factura:id,venta_id,numero') // evita N+1 al mapear el número de factura
            ->whereBetween('vendida_at', [$this->desde, $this->hasta])
            ->orderBy('vendida_at');
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        // 'Exonerado' va al final para no correrle las columnas al contador.
        return ['#', 'Tipo', 'Documento', 'RTN', 'Gravado', 'Exento', 'ISV', 'Total', 'Fecha', 'Exonerado'];
    }

    /** @return list<string> Gravado, Exento, ISV, Total y Exonerado */
    protected function columnasDeMonto(): array
    {
        return ['E', 'F', 'G', 'H', 'J'];
    }

    /** @return list<string> Documento y RTN */
    protected function columnasDeTexto(): array
    {
        return ['C', 'D'];
    }

    /**
     * @param Venta $venta
     *
     * @return array<int, string|float>
     */
    public function map($venta): array
    {
        return [
            (string) $venta->id,
            ucfirst($venta->tipo),
            $venta->tipo === 'factura' ? ($venta->factura?->numero ?? '—') : ($venta->numero_recibo ?? '—'),
            $venta->rtn_cliente ?? '—',
            self::monto($venta->gravado),
            self::monto($venta->exento),
            self::monto($venta->isv),
            self::monto($venta->total),
            $venta->vendida_at->format('d/m/Y H:i'),
            self::monto($venta->exonerado),
        ];
    }
}
