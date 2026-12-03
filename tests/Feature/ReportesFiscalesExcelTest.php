<?php

declare(strict_types=1);

use App\Domain\ValueObjects\LineaVenta;
use App\Domain\ValueObjects\RTN;
use App\Exports\LibroComprasExport;
use App\Exports\LibroVentasExport;
use App\Exports\VentasFiscalesExport;
use App\Models\Cai;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\User;
use App\Services\Pos\VentaService;
use Maatwebsite\Excel\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Los reportes fiscales salen con montos NUMÉRICOS y RTN como TEXTO (2026-12-03).
 *
 * Reporte del restaurante: en el Libro de Ventas los montos de L 1,000 para
 * arriba no sumaban. Salían de number_format() como "1,234.79" y Excel los
 * dejaba como texto por la coma de miles. Y un RTN que empieza con 1 Excel lo
 * convertía a número y lo mostraba como 1.6132E+13.
 *
 * Se arma el .xlsx de verdad y se lee celda por celda: lo que se protege es lo
 * que ve el contador cuando abre el archivo, no el array que devuelve map().
 */
function hojaDelReporteFiscal(object $export): Worksheet
{
    $ruta = sys_get_temp_dir().'/reporte-fiscal-'.uniqid().'.xlsx';
    file_put_contents($ruta, $export->raw(Excel::XLSX));

    try {
        return (new Xlsx)->load($ruta)->getActiveSheet();
    } finally {
        unlink($ruta);
    }
}

/** Una factura de L 1,420.00 (gravada) a un cliente con RTN que empieza con 1. */
function facturaDeMilCuatrocientos(string $rtn): void
{
    Cai::factory()->create();
    $producto = Producto::factory()->proteina()->create(['nombre' => 'Servicio de almuerzo', 'precio' => 1420.00]);

    app(VentaService::class)->registrarFactura(
        lineas: [new LineaVenta($producto->id, 'Servicio de almuerzo', 1420.00, 1, gravaIsv: true)],
        cajeroId: User::factory()->create()->id,
        rtn: new RTN($rtn),
        nombre: 'MERCAPLAN',
    );
}

beforeEach(function () {
    $this->desde = now()->startOfMonth()->toDateTimeString();
    $this->hasta = now()->endOfMonth()->toDateTimeString();
    // Empieza con 1: es el que Excel convertía a 1.6132E+13.
    $this->rtn = '16132007003492';
});

it('el libro de ventas saca los montos de mil para arriba como número sin coma y el RTN como texto', function () {
    facturaDeMilCuatrocientos($this->rtn);

    $hoja = hojaDelReporteFiscal(new LibroVentasExport($this->desde, $this->hasta));

    // D Exento · E Gravado · F ISV · G Total · B RTN
    expect($hoja->getCell('G2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and((float) $hoja->getCell('G2')->getValue())->toBe(1420.0)
        ->and($hoja->getStyle('G2')->getNumberFormat()->getFormatCode())->toBe('0.00')
        // Un exento de 0 sale como 0, no como celda vacía (0.0 == null en PHP).
        ->and($hoja->getCell('D2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and((float) $hoja->getCell('D2')->getValue())->toBe(0.0)
        ->and($hoja->getCell('E2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($hoja->getCell('F2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        // Gravado + ISV cuadran con el total al centavo, ya como números.
        ->and(round((float) $hoja->getCell('E2')->getValue() + (float) $hoja->getCell('F2')->getValue(), 2))->toBe(1420.0)
        ->and($hoja->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($hoja->getCell('B2')->getValue())->toBe($this->rtn);
});

it('el reporte del contador saca los montos como número y el RTN como texto', function () {
    facturaDeMilCuatrocientos($this->rtn);

    $hoja = hojaDelReporteFiscal(new VentasFiscalesExport($this->desde, $this->hasta));

    // H Total · D RTN
    expect($hoja->getCell('H2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and((float) $hoja->getCell('H2')->getValue())->toBe(1420.0)
        ->and($hoja->getStyle('H2')->getNumberFormat()->getFormatCode())->toBe('0.00')
        ->and($hoja->getCell('D2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($hoja->getCell('D2')->getValue())->toBe($this->rtn);
});

it('el libro de compras saca los montos como número y el RTN del proveedor como texto', function () {
    Compra::factory()->create([
        'proveedor_rtn' => $this->rtn,
        'exento'        => 0,
        'gravado'       => 1234.78,
        'isv'           => 185.22,
        'total'         => 1420.00,
    ]);

    $hoja = hojaDelReporteFiscal(new LibroComprasExport($this->desde, $this->hasta));

    // H Total · D RTN
    expect($hoja->getCell('H2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and((float) $hoja->getCell('H2')->getValue())->toBe(1420.0)
        ->and($hoja->getStyle('H2')->getNumberFormat()->getFormatCode())->toBe('0.00')
        ->and($hoja->getCell('D2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($hoja->getCell('D2')->getValue())->toBe($this->rtn);
});
