<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Contracts\CalculaImpuestos;
use App\Domain\ValueObjects\LineaVenta;
use App\Domain\ValueObjects\RTN;
use App\Models\Cai;
use App\Models\Cliente;
use App\Models\CorteCaja;
use App\Models\Factura;
use App\Models\PeriodoFiscal;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Caja\CorteCajaService;
use App\Services\Pos\VentaService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Factura de una venta que se cobró en efectivo pero no se facturó en su
 * momento, con su fecha y hora reales. Se corre a mano, por SSH, y solo
 * como excepción (primer caso: L.285 de LDC, 09/11/2026 19:43).
 *
 * Sin --confirmar solo muestra lo que haría. Se niega a seguir si:
 *  - ya hay una factura emitida DESPUÉS de esa hora: la nueva toma el
 *    siguiente correlativo y quedaría fuera de orden cronológico;
 *  - el período fiscal de ese mes ya se declaró;
 *  - no hay CAI vigente para esa fecha;
 *  - ningún turno de caja cubre esa hora.
 *
 * La venta pasa por el mismo VentaService del POS, con el reloj puesto en
 * esa fecha: vendida_at, emitida_at y el número de orden salen de ese día.
 * Con --total sale NO detallada (una línea con el concepto de la empresa);
 * con una o más --linea sale DETALLADA, renglón por renglón (segundo caso:
 * Cruz Roja, 12/12/2026, que pidió el detalle). Todo grava ISV 15%, con el
 * impuesto incluido en el precio, como el resto del menú. Entra al turno que
 * estaba abierto a esa hora. Si ese turno ya cerró, se le
 * recalculan los totales: el dinero estuvo en esa gaveta.
 */
class RegistrarFacturaAtrasada extends Command
{
    protected $signature = 'facturas:registrar-atrasada
        {--fecha= : Fecha y hora de la venta, hora de Honduras (ej. "2026-11-09 19:43")}
        {--total= : Total cobrado, con ISV incluido (ej. 285). Factura de una sola línea}
        {--linea=* : Renglón de factura DETALLADA, repetible: "cantidad|descripción|precio unitario con ISV" (ej. "20|Burritas|40")}
        {--rtn= : RTN del cliente, 14 dígitos}
        {--nombre= : Nombre del cliente (si el RTN ya está registrado se usa el nombre guardado)}
        {--cajero= : ID del usuario a quien se le registra (por defecto, el de la última venta de ese turno)}
        {--confirmar : Emite la factura. Sin esta opción solo muestra lo que haría}';

    protected $description = 'Factura en efectivo de una venta ya cobrada, con su fecha y hora reales (solo como excepción)';

    /** Línea interna de la venta. En el papel sale el concepto de la empresa ("Alimentación"). */
    public const PRODUCTO = 'ALIMENTACIÓN (FACTURA MANUAL)';

    public function handle(VentaService $ventas, CorteCajaService $caja, CalculaImpuestos $calculador): int
    {
        // ── Datos de entrada ────────────────────────────────────────────
        $fecha = $this->leerFecha();

        if ($fecha === null) {
            return $this->fallar('--fecha es obligatoria, con formato "AAAA-MM-DD HH:MM" (ej. "2026-11-09 19:43").');
        }

        if ($fecha->greaterThanOrEqualTo(now())) {
            return $this->fallar('La fecha tiene que ser anterior a este momento.');
        }

        $totalTexto = $this->opcion('total');
        $lineasTexto = $this->lineasPedidas();

        if (($totalTexto === null) === ($lineasTexto === [])) {
            return $this->fallar('Pasa --total (factura de una línea) o una o más --linea (factura detallada): una de las dos.');
        }

        if ($lineasTexto !== []) {
            $renglones = $this->leerLineas($lineasTexto);

            if (is_string($renglones)) {
                return $this->fallar($renglones);
            }

            $detallada = true;
        } else {
            if (! is_numeric($totalTexto) || (float) $totalTexto <= 0) {
                return $this->fallar('--total tiene que ser un número mayor que cero (ej. 285).');
            }

            $renglones = [['cantidad' => 1, 'descripcion' => self::PRODUCTO, 'precio' => round((float) $totalTexto, 2)]];
            $detallada = false;
        }

        try {
            $rtn = new RTN((string) $this->opcion('rtn'));
        } catch (Throwable) {
            return $this->fallar('--rtn es obligatorio: 14 dígitos, sin guiones ni espacios.');
        }

        // Si el cliente ya está registrado se respeta su nombre guardado:
        // emitir con otro nombre lo sobrescribiría en el catálogo.
        $guardado = Cliente::query()->where('rtn', (string) $rtn)->value('nombre');
        $pedido = $this->opcion('nombre');
        $nombre = is_string($guardado) && $guardado !== '' ? $guardado : $pedido;

        if ($nombre === null) {
            return $this->fallar('Ese RTN no está registrado como cliente: pasa el nombre con --nombre.');
        }

        if ($pedido !== null && is_string($guardado) && mb_strtoupper($pedido) !== mb_strtoupper($guardado)) {
            $this->warn("El RTN ya está registrado como \"{$guardado}\": se usa ese nombre, no \"{$pedido}\".");
        }

        // ── Reglas fiscales ─────────────────────────────────────────────
        $periodo = PeriodoFiscal::query()->where('anio', $fecha->year)->where('mes', $fecha->month)->first();

        if ($periodo !== null && $periodo->estaDeclarado()) {
            return $this->fallar("El período {$periodo->etiqueta()} ya se declaró al SAR: no se le pueden agregar facturas.");
        }

        // Anuladas incluidas: también gastaron su correlativo en su fecha.
        $posterior = Factura::query()->where('emitida_at', '>', $fecha)->orderBy('emitida_at')->first(['numero', 'emitida_at']);

        if ($posterior !== null) {
            return $this->fallar(
                "Ya hay facturas emitidas después de esa hora (la primera: {$posterior->numero} del "
                .$posterior->emitida_at->format('d/m/Y H:i').'). La nueva quedaría con un correlativo fuera de orden.'
            );
        }

        $anterior = Factura::query()->where('emitida_at', '<=', $fecha)->orderByDesc('emitida_at')->first(['numero', 'emitida_at']);

        $cai = Cai::query()
            ->where('estado', 'activo')
            ->whereDate('fecha_autorizacion', '<=', $fecha)
            ->whereDate('fecha_limite_emision', '>=', $fecha)
            ->first();

        if ($cai === null) {
            return $this->fallar('No hay un CAI activo y vigente para esa fecha.');
        }

        // ── Turno y cajero ──────────────────────────────────────────────
        $corte = CorteCaja::query()
            ->where('abierto_at', '<=', $fecha)
            ->where(static fn ($q) => $q->where('estado', 'abierto')->orWhere('cerrado_at', '>=', $fecha))
            ->orderByDesc('abierto_at')
            ->first();

        if ($corte === null) {
            return $this->fallar('Ningún turno de caja estaba abierto a esa hora.');
        }

        $cajeroTexto = $this->opcion('cajero');
        $ultimoCajero = Venta::query()
            ->where('corte_caja_id', $corte->id)
            ->where('vendida_at', '<=', $fecha)
            ->orderByDesc('vendida_at')
            ->value('cajero_id');
        $cajeroId = $cajeroTexto !== null
            ? (int) $cajeroTexto
            : (is_numeric($ultimoCajero) ? (int) $ultimoCajero : (int) $corte->cajero_id);
        $cajero = User::query()->find($cajeroId);

        if ($cajero === null) {
            return $this->fallar("No existe el usuario #{$cajeroId}.");
        }

        // ── Vista previa (no guarda nada) ───────────────────────────────
        $resumen = $calculador->calcular(array_map(
            static fn (array $r): LineaVenta => new LineaVenta(0, $r['descripcion'], $r['precio'], $r['cantidad'], gravaIsv: true),
            $renglones,
        ));

        $filasDetalle = $detallada
            ? array_map(static fn (array $r): array => [
                'Detalle',
                $r['cantidad'].' × '.$r['descripcion'].' a '.number_format($r['precio'], 2).' = '.number_format($r['cantidad'] * $r['precio'], 2),
            ], $renglones)
            : [];

        $this->table(['', 'Se va a registrar'], [
            ['Fecha y hora', $fecha->format('d/m/Y H:i')],
            ['Cliente', mb_strtoupper($nombre).' · RTN '.$rtn],
            ['Factura', $cai->formatearNumero($cai->siguienteCorrelativo()).' · '.($detallada ? 'detallada' : 'no detallada')],
            ['Factura anterior', $anterior !== null ? $anterior->numero.' · '.$anterior->emitida_at->format('d/m/Y H:i') : '—'],
            ...$filasDetalle,
            ['Gravado', number_format($resumen->gravado, 2)],
            ['ISV', number_format($resumen->isv, 2)],
            ['Total', number_format($resumen->total, 2)],
            ['Pago', 'Efectivo'],
            ['Turno', "#{$corte->id} · abrió ".$corte->abierto_at->format('d/m H:i')
                .($corte->estado === 'cerrado' && $corte->cerrado_at !== null ? ' · cerró '.$corte->cerrado_at->format('d/m H:i').' (se recalcula)' : ' · abierto')],
            ['Cajero', $cajero->name],
        ]);

        if (! $this->option('confirmar')) {
            $this->info('No se guardó nada. Para emitirla, corre el mismo comando con --confirmar.');

            return self::SUCCESS;
        }

        // ── Emisión, con el reloj en la fecha de la venta ──────────────
        $relojAntes = Carbon::getTestNow();
        Carbon::setTestNow($fecha);

        try {
            $factura = DB::transaction(function () use ($ventas, $caja, $corte, $cajero, $rtn, $nombre, $renglones, $detallada, $fecha, $relojAntes): Factura {
                $producto = Producto::query()->firstOrCreate(
                    ['nombre' => self::PRODUCTO, 'es_sistema' => false],
                    ['categoria' => 'extra', 'precio' => 0, 'grava_isv' => true, 'activo' => false],
                );

                // Todos los renglones cuelgan del mismo producto interno (inactivo,
                // fuera del menú); lo que sale en el papel es el nombre de cada
                // renglón, que queda congelado en venta_items.
                $factura = $ventas->registrarFactura(
                    array_map(
                        static fn (array $r): LineaVenta => new LineaVenta($producto->id, $r['descripcion'], $r['precio'], $r['cantidad'], gravaIsv: true),
                        $renglones,
                    ),
                    $cajero->id,
                    $rtn,
                    $nombre,
                    'efectivo',
                    detallada: $detallada,
                );

                // El VentaService la mete al turno abierto AHORA (si hay uno);
                // va al turno que estaba abierto a la hora de la venta.
                Venta::query()->findOrFail($factura->venta_id)->update(['corte_caja_id' => $corte->id]);

                // Solo la venta y la factura son "de ese día". El recálculo del
                // turno y la bitácora llevan la hora real en que se hizo.
                Carbon::setTestNow($relojAntes);
                $caja->recalcularCerrado($corte);

                activity()
                    ->performedOn($factura)
                    ->withProperties(['fecha_venta' => $fecha->toDateTimeString(), 'corte_caja_id' => $corte->id])
                    ->log('factura_atrasada_registrada');

                return $factura;
            });
        } catch (Throwable $e) {
            return $this->fallar('No se emitió nada: '.$e->getMessage());
        } finally {
            Carbon::setTestNow($relojAntes);
        }

        $corte->refresh();

        $this->info("Factura {$factura->numero} emitida con fecha {$fecha->format('d/m/Y H:i')}.");
        $this->line("Turno #{$corte->id}: {$corte->cantidad_ventas} ventas · total L.".number_format((float) $corte->total_ventas, 2)
            .' · efectivo L.'.number_format((float) $corte->total_efectivo, 2)
            .' · diferencia '.($corte->diferencia !== null ? 'L.'.number_format((float) $corte->diferencia, 2) : 'sin conteo'));

        return self::SUCCESS;
    }

    private function leerFecha(): ?Carbon
    {
        $texto = $this->opcion('fecha');

        if ($texto === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i', $texto, (string) config('app.timezone'))?->startOfMinute();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string> los --linea que vinieron, sin vacíos */
    private function lineasPedidas(): array
    {
        $valor = $this->option('linea');

        if (! is_array($valor)) {
            return [];
        }

        $lineas = [];

        foreach ($valor as $linea) {
            if (is_string($linea) && trim($linea) !== '') {
                $lineas[] = trim($linea);
            }
        }

        return $lineas;
    }

    /**
     * "20|Burritas|40" → 20 × BURRITAS a L.40.00 (precio unitario con ISV).
     *
     * @param list<string> $textos
     *
     * @return list<array{cantidad: int, descripcion: string, precio: float}>|string los renglones, o el error del primero que no se entiende
     */
    private function leerLineas(array $textos): array|string
    {
        $renglones = [];

        foreach ($textos as $texto) {
            $partes = array_map('trim', explode('|', $texto));

            if (count($partes) !== 3 || ! ctype_digit($partes[0]) || (int) $partes[0] < 1 || $partes[1] === '' || ! is_numeric($partes[2]) || (float) $partes[2] <= 0) {
                return "Renglón inválido: \"{$texto}\". Formato: \"cantidad|descripción|precio unitario\" (ej. \"20|Burritas|40\").";
            }

            $renglones[] = ['cantidad' => (int) $partes[0], 'descripcion' => mb_strtoupper($partes[1]), 'precio' => round((float) $partes[2], 2)];
        }

        return $renglones;
    }

    private function opcion(string $nombre): ?string
    {
        $valor = $this->option($nombre);

        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }

    private function fallar(string $mensaje): int
    {
        $this->error($mensaje);

        return self::FAILURE;
    }
}
