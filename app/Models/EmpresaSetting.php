<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Datos de la empresa (singleton). Una sola fila, accesible vía
 * EmpresaSetting::actual() (cacheada). Se usa en las facturas y en la
 * pantalla pública de menú. Reemplaza los valores hardcodeados de
 * config/empresa.php (que quedan solo como defaults del seed).
 *
 * @property string $razon_social
 * @property string|null $nombre_comercial
 * @property string $rtn
 * @property string|null $giro
 * @property string $direccion
 * @property string|null $telefono
 * @property string|null $telefono2
 * @property string|null $correo
 * @property string|null $correo_cotizaciones
 * @property string|null $sitio_web
 * @property string|null $horario
 * @property string|null $formas_pago_texto
 * @property string|null $menu_porciones_texto
 * @property array<int, array<string, mixed>>|null $menu_porciones
 * @property bool $menu_porciones_siempre
 * @property string $factura_concepto
 * @property bool $factura_detallada
 * @property bool $comanda_en_local
 * @property int $dia_limite_anulacion
 */
class EmpresaSetting extends Model
{
    private const CACHE_KEY = 'empresa_setting:actual';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'factura_detallada'      => 'boolean',
            'menu_porciones'         => 'array',
            'menu_porciones_siempre' => 'boolean',
            'comanda_en_local'       => 'boolean',
            'dia_limite_anulacion'   => 'integer',
        ];
    }

    /** Singleton cacheado; lo crea con defaults de config/empresa si no existe. */
    public static function actual(): self
    {
        return Cache::rememberForever(self::CACHE_KEY, static fn (): self => self::firstOrCreate([], [
            'razon_social'         => config('empresa.nombre', 'Restaurante Al Toque'),
            'rtn'                  => config('empresa.rtn', '08011990123456'),
            'direccion'            => config('empresa.direccion', ''),
            'telefono'             => config('empresa.telefono', ''),
            'correo'               => config('empresa.correo') ?: null,
            'horario'              => config('empresa.horario'),
            'formas_pago_texto'    => config('empresa.formas_pago_texto'),
            'factura_concepto'     => config('empresa.factura_concepto', 'Alimentación'),
            'factura_detallada'    => (bool) config('empresa.factura_detallada', false),
            'dia_limite_anulacion' => (int) config('empresa.dia_limite_anulacion', 10),
        ]));
    }

    protected static function booted(): void
    {
        static::saved(static fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(static fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Correo para los documentos COMERCIALES (la cotización de eventos).
     *
     * `correo` a secas es el fiscal: va en la factura y pertenece al RTN del
     * emisor. En la cotización el cliente tiene que escribirle al negocio, no
     * al correo personal de la titular. Si no se configuró uno comercial, cae
     * al fiscal para no dejar el documento sin contacto.
     */
    public function correoCotizaciones(): ?string
    {
        return $this->correo_cotizaciones ?: $this->correo;
    }

    /** Nombre a mostrar como emisor (comercial si existe, si no la razón social). */
    public function nombreMostrar(): string
    {
        return $this->nombre_comercial ?: $this->razon_social;
    }

    /**
     * ¿Las ventas de local imprimen comanda al cobrar? Default true (lo pidió
     * el negocio). El `?? true` cubre una instancia cacheada anterior a la
     * migración que agregó la columna.
     */
    public function imprimeComandaEnLocal(): bool
    {
        return (bool) ($this->comanda_en_local ?? true);
    }

    /**
     * Línea de PORCIONES INDIVIDUALES fijada en Menú del Día, lista para la
     * pantalla ("RES L.70"), o null si no está en "todos los días": entonces
     * la pantalla la calcula sola con los productos del día. El `?? false`
     * cubre una instancia cacheada anterior a la migración.
     *
     * @return list<string>|null
     */
    public function porcionesFijas(): ?array
    {
        if (! (bool) ($this->menu_porciones_siempre ?? false)) {
            return null;
        }

        $lineas = [];

        foreach ((array) ($this->menu_porciones ?? []) as $renglon) {
            $nombre = mb_strtoupper(trim((string) ($renglon['nombre'] ?? '')));

            if ($nombre === '') {
                continue;
            }

            $precio = $renglon['precio'] ?? null;
            $lineas[] = is_numeric($precio) && (float) $precio > 0
                ? $nombre.' L.'.self::precioCorto((float) $precio)
                : $nombre;
        }

        return $lineas === [] ? null : $lineas;
    }

    /**
     * Guarda los renglones de PORCIONES INDIVIDUALES como los anuncia la
     * pantalla: nombre en mayúsculas, precio a dos decimales, sin renglones
     * vacíos. "Todos los días" sin ningún renglón no tiene sentido: queda
     * apagado y la pantalla vuelve a calcular la línea.
     *
     * @param array<int, mixed> $renglones [['nombre' => 'Res', 'precio' => '70'], ...]
     */
    public function guardarPorciones(array $renglones, bool $siempre): void
    {
        $limpios = [];

        foreach ($renglones as $renglon) {
            if (! is_array($renglon)) {
                continue;
            }

            $nombre = mb_strtoupper(trim((string) ($renglon['nombre'] ?? '')));

            if ($nombre === '') {
                continue;
            }

            $precio = $renglon['precio'] ?? null;
            $limpios[] = [
                'nombre' => $nombre,
                'precio' => is_numeric($precio) ? round((float) $precio, 2) : null,
            ];
        }

        $this->update([
            'menu_porciones'         => $limpios,
            'menu_porciones_siempre' => $siempre && $limpios !== [],
        ]);
    }

    /** 70 → "70", 62.5 → "62.50": en la TV los precios redondos van sin decimales. */
    public static function precioCorto(float $precio): string
    {
        return fmod($precio, 1.0) === 0.0 ? number_format($precio, 0) : number_format($precio, 2);
    }
}
