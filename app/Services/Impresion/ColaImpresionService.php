<?php

declare(strict_types=1);

namespace App\Services\Impresion;

use App\Models\Comanda;
use App\Models\Factura;
use App\Models\Impresion;
use App\Models\Venta;
use App\Support\Acceso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Cola de impresión: decide DÓNDE sale el papel y lo saca en tandas.
 *
 * Hay una sola térmica y está en la computadora de la caja. Quien tiene el
 * permiso `ImprimirDirecto` (caja) imprime en el acto, igual que siempre; el
 * resto — las tablets del salón — deja el trabajo pendiente y la caja lo saca
 * desde el panel del POS.
 *
 * En hora pico se juntan decenas de pendientes, así que la caja no imprime de
 * a uno: reclama toda la tanda y la manda como UN documento con salto de
 * página entre tickets. Un diálogo, un envío, y la térmica corta entre uno y
 * otro. Las comandas van por su lado y las facturas por el suyo, porque el
 * papel de cada una termina en un lugar distinto: cocina y cliente.
 *
 * REGLA DURA: enviar() NUNCA lanza y NUNCA se llama dentro de la transacción
 * de la venta. Los correlativos SAR salen de secuencias de Postgres, que no
 * son transaccionales: un rollback quema el número y abre un hueco en la
 * serie. La venta queda registrada aunque falle la impresión — ese contrato
 * no se rompe jamás.
 */
final class ColaImpresionService
{
    /** Tope de trabajos por tanda: un rollo interminable no le sirve a nadie. */
    public const MAX_TANDA = 60;

    /**
     * Qué tipos entran en cada botón. El corte de caja no está en ninguno: sale
     * una vez al día y arma sus datos con consultas propias, así que se imprime
     * solo con su botón individual.
     *
     * @var array<string, array<int, string>>
     */
    private const FILTROS = [
        'comanda' => ['comanda'],
        'factura' => ['factura', 'documentos'],
        'todo'    => ['comanda', 'factura', 'documentos'],
    ];

    /**
     * Encola el documento y devuelve la URL si a este usuario le toca sacarlo
     * acá mismo; null si queda esperando a la caja.
     *
     * `etiqueta` y `detalle` son un snapshot: se congelan al encolar, así la
     * pantalla de la caja se lee igual aunque después cambie la venta.
     */
    public function enviar(string $tipo, int $referenciaId, string $etiqueta, ?string $detalle = null): ?string
    {
        $url = (new Impresion(['tipo' => $tipo, 'referencia_id' => $referenciaId]))->url();

        // El documento no existe (p. ej. una venta sin comanda): no se encola
        // basura ni se manda a imprimir un 404.
        if ($url === null) {
            return null;
        }

        $imprimeAca = Acceso::puede('ImprimirDirecto');
        $usuarioId = $this->usuarioId();

        try {
            Impresion::create([
                'tipo'           => $tipo,
                'referencia_id'  => $referenciaId,
                'etiqueta'       => mb_strtoupper(trim($etiqueta)),
                'detalle'        => trim((string) $detalle) !== '' ? trim((string) $detalle) : null,
                'estado'         => $imprimeAca ? 'impreso' : 'pendiente',
                'solicitado_por' => $usuarioId,
                'impreso_por'    => $imprimeAca ? $usuarioId : null,
                'impreso_at'     => $imprimeAca ? now() : null,
            ]);
        } catch (Throwable $e) {
            report($e);

            // Fail-open a propósito: si la cola se cae, el papel sale donde
            // esté el usuario. Un ticket de más se tira; uno perdido, no.
            return $url;
        }

        return $imprimeAca ? $url : null;
    }

    /**
     * Reclama un pendiente para imprimirlo. El UPDATE condicionado al estado
     * es el candado: si dos pestañas le dan al mismo botón, solo una gana y el
     * ticket sale una sola vez.
     */
    public function reclamar(int $id): ?Impresion
    {
        $gano = Impresion::query()
            ->whereKey($id)
            ->where('estado', 'pendiente')
            ->update([
                'estado'      => 'impreso',
                'impreso_por' => $this->usuarioId(),
                'impreso_at'  => now(),
                'updated_at'  => now(),
            ]);

        return $gano === 1 ? Impresion::find($id) : null;
    }

    /**
     * Reclama de un saque todos los pendientes del filtro y devuelve los ids
     * que ESTE usuario ganó (los que se llevó otra caja quedan afuera).
     *
     * @return array<int, int>
     */
    public function reclamarTanda(string $filtro): array
    {
        $ganados = [];

        foreach ($this->pendientesDe($filtro)->take(self::MAX_TANDA) as $pendiente) {
            if ($this->reclamar((int) $pendiente->id) !== null) {
                $ganados[] = (int) $pendiente->id;
            }
        }

        return $ganados;
    }

    /**
     * URL firmada del documento único que junta todos esos trabajos.
     *
     * @param array<int, int> $ids
     */
    public function urlTanda(array $ids): string
    {
        return URL::signedRoute('impresiones.tanda', ['ids' => implode(',', $ids)]);
    }

    /**
     * Reimpresión de varias facturas de un saque, en UNA tanda.
     *
     * Pedido del restaurante (2026-11-19): un cliente fijo —una cooperativa,
     * una empresa— pide copia de todas sus facturas, y reimprimirlas de a una
     * desde Ventas son N diálogos de impresión. Acá se encolan todas y salen
     * en el mismo documento de la tanda de la caja: un diálogo, corte entre
     * factura y factura.
     *
     * Salen en orden de emisión, la más vieja primero, que es como las revisa
     * el cliente. Quien no imprime en el acto (`ImprimirDirecto`) las deja
     * pendientes y la caja las saca con su botón de facturas, igual que la
     * reimpresión de una sola.
     *
     * Todo o nada: se encolan en una transacción para que un error a la mitad
     * no deje media tanda esperando en la caja. Es reimpresión de lo ya
     * emitido; nunca corre dentro de la transacción de una venta.
     *
     * @param array<int, int> $facturaIds
     *
     * @return array{url: string|null, cantidad: int}
     */
    public function enviarFacturas(array $facturaIds): array
    {
        $facturas = Factura::query()
            ->whereIn('id', $facturaIds)
            ->orderBy('emitida_at')
            ->orderBy('id')
            ->limit(self::MAX_TANDA)
            ->get(['id', 'numero', 'nombre_cliente', 'total']);

        if ($facturas->isEmpty()) {
            return ['url' => null, 'cantidad' => 0];
        }

        $imprimeAca = Acceso::puede('ImprimirDirecto');
        $usuarioId = $this->usuarioId();

        try {
            $ids = DB::transaction(function () use ($facturas, $imprimeAca, $usuarioId): array {
                $ids = [];

                foreach ($facturas as $factura) {
                    // detalle es varchar(255): un nombre de cliente largo no
                    // puede tumbar la tanda entera.
                    $detalle = mb_substr(
                        mb_strtoupper(trim((string) $factura->nombre_cliente)).' · L. '.number_format((float) $factura->total, 2),
                        0,
                        255,
                    );

                    $ids[] = (int) Impresion::create([
                        'tipo'           => 'factura',
                        'referencia_id'  => $factura->id,
                        'etiqueta'       => mb_strtoupper('Reimpresión · Factura '.$factura->numero),
                        'detalle'        => $detalle,
                        'estado'         => $imprimeAca ? 'impreso' : 'pendiente',
                        'solicitado_por' => $usuarioId,
                        'impreso_por'    => $imprimeAca ? $usuarioId : null,
                        'impreso_at'     => $imprimeAca ? now() : null,
                    ])->id;
                }

                return $ids;
            });
        } catch (Throwable $e) {
            report($e);

            return ['url' => null, 'cantidad' => 0];
        }

        return [
            'url'      => $imprimeAca ? $this->urlTanda($ids) : null,
            'cantidad' => count($ids),
        ];
    }

    /** Descarta un pendiente sin imprimirlo (pedido anulado, prueba, duplicado). */
    public function cancelar(int $id): bool
    {
        return Impresion::query()
            ->whereKey($id)
            ->where('estado', 'pendiente')
            ->update(['estado' => 'cancelado', 'updated_at' => now()]) === 1;
    }

    /**
     * Descarta lo que quede pendiente de un documento concreto. Se usa cuando
     * el pedido se anula: ese papel ya no tiene para qué salir.
     */
    public function cancelarDe(string $tipo, int $referenciaId): int
    {
        return Impresion::query()
            ->where('tipo', $tipo)
            ->where('referencia_id', $referenciaId)
            ->where('estado', 'pendiente')
            ->update(['estado' => 'cancelado', 'updated_at' => now()]);
    }

    /**
     * Saca de la cola TODO el papel de un documento: lo pendiente Y lo ya
     * impreso.
     *
     * `cancelarDe()` descarta solo pendientes y con eso no alcanza cuando el
     * pedido se ANULA: el trabajo ya impreso seguía ofreciéndose en
     * "Reimprimir… (últimas 2 h)", así que un pedido anulado quedaba a un
     * toque de volver a salir en la térmica y regresar a cocina.
     *
     * Se reusa el estado 'cancelado' en vez de inventar uno nuevo: el CHECK
     * de `impresiones` solo admite pendiente/impreso/cancelado y una
     * migración sobre la tabla en producción no se justifica para esto. Lo
     * que de verdad pasó no se pierde — `impreso_at` e `impreso_por` quedan
     * tal cual estaban.
     */
    public function descartarDe(string $tipo, int $referenciaId): int
    {
        return Impresion::query()
            ->where('tipo', $tipo)
            ->where('referencia_id', $referenciaId)
            ->whereIn('estado', ['pendiente', 'impreso'])
            ->update(['estado' => 'cancelado', 'updated_at' => now()]);
    }

    /**
     * Saca de la cola el papel de una venta anulada, completo: sus comandas,
     * su ticket fiscal, el combinado factura+comanda y la nota de consumo.
     *
     * Se recorren TODAS las comandas (`comandas()`, no `comanda()`): un
     * pedido con ampliación tiene más de una y dejar una viva es dejar media
     * orden anulada ofrecida para reimprimir.
     */
    public function descartarDeVenta(?Venta $venta): int
    {
        if ($venta === null) {
            return 0;
        }

        $n = 0;

        foreach ($venta->comandas()->pluck('id') as $comandaId) {
            $n += $this->descartarDe('comanda', (int) $comandaId);
        }

        $facturaId = $venta->factura?->id;

        if ($facturaId !== null) {
            $n += $this->descartarDe('factura', $facturaId);
            $n += $this->descartarDe('documentos', $facturaId);
        }

        // Comprobante NO fiscal de un consumo contra cuenta prepago: su
        // referencia es la venta, no una factura.
        return $n + $this->descartarDe('nota_consumo', (int) $venta->id);
    }

    /**
     * Limpieza retroactiva: saca de la cola el papel de TODO lo que ya está
     * anulado (`php artisan impresiones:limpiar-anuladas`).
     *
     * Hace falta una sola vez por ambiente, al desplegar `descartarDeVenta()`:
     * lo que se anuló ANTES dejó su trabajo en `impreso` y sigue ofrecido en
     * "Reimprimir…", a un toque de volver a cocina. Es idempotente: correrla
     * dos veces no hace nada la segunda.
     *
     * Va en UPDATEs con subconsulta y no fila por fila a propósito: la tabla
     * guarda dos meses de impresiones (miles de filas al día) y traerlas a
     * memoria para recorrerlas no escala.
     */
    public function limpiarAnuladas(): int
    {
        // Comandas de pedidos anulados.
        $n = Impresion::query()
            ->where('tipo', 'comanda')
            ->whereIn('estado', ['pendiente', 'impreso'])
            ->whereIn('referencia_id', Comanda::query()
                ->whereIn('venta_id', Venta::query()->where('anulada', true)->select('id'))
                ->select('id'))
            ->update(['estado' => 'cancelado', 'updated_at' => now()]);

        // Ticket fiscal y combinado factura+comanda: cae la factura anulada y
        // también la de una venta anulada que igual llegó a facturarse.
        $n += Impresion::query()
            ->whereIn('tipo', ['factura', 'documentos'])
            ->whereIn('estado', ['pendiente', 'impreso'])
            ->whereIn('referencia_id', Factura::query()
                ->where('anulada', true)
                ->orWhereIn('venta_id', Venta::query()->where('anulada', true)->select('id'))
                ->select('id'))
            ->update(['estado' => 'cancelado', 'updated_at' => now()]);

        // Nota de consumo: su referencia es la venta, no una factura.
        return $n + Impresion::query()
            ->where('tipo', 'nota_consumo')
            ->whereIn('estado', ['pendiente', 'impreso'])
            ->whereIn('referencia_id', Venta::query()->where('anulada', true)->select('id'))
            ->update(['estado' => 'cancelado', 'updated_at' => now()]);
    }

    /** @return Collection<int, Impresion> */
    public function pendientes(): Collection
    {
        return Impresion::query()->pendientes()->get();
    }

    /**
     * Pendientes de un botón concreto: 'comanda', 'factura' (incluye el
     * documento factura+comanda) o 'todo'.
     *
     * @return Collection<int, Impresion>
     */
    public function pendientesDe(string $filtro): Collection
    {
        return Impresion::query()
            ->pendientes()
            ->whereIn('tipo', self::FILTROS[$filtro] ?? self::FILTROS['todo'])
            ->get();
    }

    /**
     * Cuántos pendientes hay por botón, para los contadores del panel.
     *
     * @return array{comanda: int, factura: int, todo: int, total: int}
     */
    public function conteoPendientes(): array
    {
        $porTipo = Impresion::query()
            ->where('estado', 'pendiente')
            ->selectRaw('tipo, count(*) as n')
            ->groupBy('tipo')
            ->pluck('n', 'tipo');

        $de = static fn (string $t): int => (int) ($porTipo[$t] ?? 0);

        $comanda = $de('comanda');
        $factura = $de('factura') + $de('documentos');

        return [
            'comanda' => $comanda,
            'factura' => $factura,
            'todo'    => $comanda + $factura,
            // El corte entra en el total (se ve en la lista) pero no en las tandas.
            'total' => (int) $porTipo->sum(),
        ];
    }

    public function contarPendientes(): int
    {
        return Impresion::query()->where('estado', 'pendiente')->count();
    }

    /**
     * Impresos recientes, para reimprimir. No es un lujo: es la única vía de
     * recuperación cuando el papel se atasca, cuando alguien cancela el
     * diálogo a mitad de una tanda, o cuando alguien de caja entra desde una
     * tablet y el trabajo se marca impreso sin que salga nada.
     *
     * @return Collection<int, Impresion>
     */
    public function recientes(int $minutos = 120, int $limite = 20): Collection
    {
        return Impresion::query()
            ->where('estado', 'impreso')
            ->where('impreso_at', '>=', now()->subMinutes($minutos))
            ->orderByDesc('impreso_at')
            ->limit($limite)
            ->get();
    }

    private function usuarioId(): ?int
    {
        $id = Auth::id();

        return is_numeric($id) ? (int) $id : null;
    }
}
