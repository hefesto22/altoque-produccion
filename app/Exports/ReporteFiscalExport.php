<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Base de los reportes fiscales en Excel (libro de ventas, libro de compras y
 * reporte del contador). Fija tres cosas que salían mal en el archivo:
 *
 * 1. Los montos van como NÚMERO, nunca como texto. Antes salían de
 *    number_format(): "260.87" Excel lo convertía a número, pero "1,234.79"
 *    —con coma de miles— se quedaba como texto y la suma del contador lo
 *    saltaba (reporte del restaurante, 2026-12-03). Ahora van como float con
 *    formato 0.00: dos decimales y sin coma de miles, como lo pidieron.
 *
 * 2. RTN y números de documento van SIEMPRE como texto. Un RTN que empieza con
 *    0 Excel lo dejaba como texto, pero uno que empieza con 1 lo convertía a
 *    número y lo mostraba como 1.6132E+13: el RTN se perdía.
 *
 * 3. Comparación estricta contra null (WithStrictNullComparison). Sin esto,
 *    Maatwebsite compara cada valor con `== null` y como `0.0 == null` es
 *    verdadero en PHP, un exento de 0 se quedaba como celda VACÍA. Con el
 *    texto "0.00" de antes no pasaba; con el monto numérico sí.
 */
abstract class ReporteFiscalExport extends DefaultValueBinder implements WithColumnFormatting, WithCustomValueBinder, WithStrictNullComparison
{
    /** @return list<string> letras de las columnas con montos */
    abstract protected function columnasDeMonto(): array;

    /** @return list<string> letras de las columnas que son identificadores (RTN, número de documento) */
    abstract protected function columnasDeTexto(): array;

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        $formatos = [];

        foreach ($this->columnasDeMonto() as $columna) {
            $formatos[$columna] = NumberFormat::FORMAT_NUMBER_00;
        }

        foreach ($this->columnasDeTexto() as $columna) {
            $formatos[$columna] = NumberFormat::FORMAT_TEXT;
        }

        return $formatos;
    }

    /**
     * Las columnas de identificadores se escriben como texto explícito; el
     * resto sigue la regla normal de Excel (un float queda como número).
     *
     * @param mixed $value
     */
    public function bindValue(Cell $cell, $value): bool
    {
        if ($value !== null && in_array($cell->getColumn(), $this->columnasDeTexto(), true)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** Monto como número de dos decimales. En un export nunca number_format(). */
    protected static function monto(mixed $valor): float
    {
        return round((float) $valor, 2);
    }
}
