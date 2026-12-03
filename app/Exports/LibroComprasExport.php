<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Compra;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Libro de Compras SAR: facturas de compra del período con su crédito
 * fiscal (ISV), para la declaración mensual. Los recibos de compra (sin
 * factura del proveedor) NO se listan: no acreditan ISV.
 *
 * @implements FromQuery<Compra>
 * @implements WithMapping<Compra>
 */
class LibroComprasExport extends ReporteFiscalExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    public function __construct(
        private readonly string $desde,
        private readonly string $hasta,
    ) {}

    /** @return Builder<Compra> */
    public function query(): Builder
    {
        // Solo FACTURAS: el Libro de Compras respalda el crédito fiscal, y un
        // recibo de compra no acredita ISV (queda como gasto en el panel).
        return Compra::query()
            ->acreditaIsv()
            ->select(['id', 'fecha', 'numero_factura', 'proveedor_nombre', 'proveedor_rtn', 'exento', 'gravado', 'isv', 'total'])
            ->whereBetween('fecha', [$this->desde, $this->hasta])
            ->orderBy('fecha');
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['Fecha', 'Factura', 'Proveedor', 'RTN', 'Exento', 'Gravado 15%', 'ISV (crédito)', 'Total'];
    }

    /** @return list<string> Exento, Gravado, ISV y Total */
    protected function columnasDeMonto(): array
    {
        return ['E', 'F', 'G', 'H'];
    }

    /** @return list<string> Factura del proveedor y RTN */
    protected function columnasDeTexto(): array
    {
        return ['B', 'D'];
    }

    /**
     * @param Compra $compra
     *
     * @return array<int, string|float>
     */
    public function map($compra): array
    {
        return [
            $compra->fecha->format('d/m/Y'),
            $compra->numero_factura ?? '—',
            $compra->proveedor_nombre,
            $compra->proveedor_rtn ?? '—',
            self::monto($compra->exento),
            self::monto($compra->gravado),
            self::monto($compra->isv),
            self::monto($compra->total),
        ];
    }
}
