<?php

declare(strict_types=1);

use App\Domain\ValueObjects\LineaVenta;
use App\Domain\ValueObjects\RTN;
use App\Filament\Resources\Ventas\Pages\ListVentas;
use App\Models\Cai;
use App\Models\Factura;
use App\Models\Impresion;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Caja\CorteCajaService;
use App\Services\Impresion\ColaImpresionService;
use App\Services\Pos\VentaService;
use Database\Seeders\RestauranteAccessSeeder;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reimprimir varias facturas desde Ventas (2026-11-19). Un cliente fijo —una
 * cooperativa, una empresa— pide copia de todas sus facturas: se buscan por
 * su nombre o su RTN, se marcan y salen en UN documento, en orden de emisión.
 */
beforeEach(function () {
    Role::firstOrCreate(['name' => 'panel_user', 'guard_name' => 'web']);
    $this->seed(RestauranteAccessSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function rolVentas(string $rol): User
{
    $user = User::factory()->create();
    $user->assignRole($rol);

    return $user;
}

/** Venta cobrada con su factura, a nombre del cliente indicado. */
function facturaReimprimible(User $cajero, string $nombre, ?string $rtn = null): Factura
{
    if (Cai::query()->count() === 0) {
        Cai::factory()->create();
    }

    app(CorteCajaService::class)->abrir($cajero->id, 0.0); // una sola caja: si ya hay turno, lo reusa

    $producto = Producto::factory()->proteina()->create(['nombre' => 'Alimentación', 'precio' => 250.00]);

    $venta = app(VentaService::class)->registrarPendiente(
        [new LineaVenta($producto->id, 'Alimentación', 250.00, 1, gravaIsv: false)],
        $cajero->id,
        'llevar',
    );

    return app(VentaService::class)->cobrarPendiente(
        $venta,
        $cajero->id,
        $rtn !== null ? new RTN($rtn) : null,
        $nombre,
        'efectivo',
    );
}

/** Pedido todavía sin cobrar: una venta que NO tiene factura. */
function ventaSinFactura(User $cajero): Venta
{
    $producto = Producto::factory()->proteina()->create(['nombre' => 'Pollo', 'precio' => 100.00]);

    return app(VentaService::class)->registrarPendiente(
        [new LineaVenta($producto->id, 'Pollo', 100.00, 1, gravaIsv: false)],
        $cajero->id,
        'llevar',
    );
}

/** Posición del número de la factura en el ENCABEZADO de su ticket. */
function posicionEncabezado(string $html, Factura $factura): int|false
{
    return strpos($html, '>'.$factura->numero.'</div>');
}

/*
 * ── El servicio: una tanda, en orden ─────────────────────────────────────
 */

it('junta varias facturas en una sola tanda, de la más vieja a la más nueva', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $primera = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');
    $segunda = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');

    // Llegan desordenadas a propósito: el orden lo pone la fecha de emisión.
    $envio = app(ColaImpresionService::class)->enviarFacturas([$segunda->id, $primera->id]);

    expect($envio['cantidad'])->toBe(2)
        ->and($envio['url'])->toBeString()
        ->and(Impresion::query()->where('estado', 'impreso')->count())->toBe(2);

    $html = (string) $this->get((string) $envio['url'])->assertOk()->getContent();

    $enPrimera = posicionEncabezado($html, $primera);
    $enSegunda = posicionEncabezado($html, $segunda);

    // Un solo documento: las dos adentro, la vieja primero, un corte en medio.
    expect($enPrimera)->toBeInt()
        ->and($enSegunda)->toBeInt()
        ->and($enPrimera < $enSegunda)->toBeTrue()
        ->and(substr_count($html, 'class="salto"'))->toBe(1);
});

it('quien no imprime en el acto las deja pendientes para la caja', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $a = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia');
    $b = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia');

    // Sin ImprimirDirecto (la tablet del salón): el papel sale en la caja.
    Auth::login(rolVentas('mesero'));

    $envio = app(ColaImpresionService::class)->enviarFacturas([$a->id, $b->id]);

    expect($envio['url'])->toBeNull()
        ->and($envio['cantidad'])->toBe(2)
        ->and(app(ColaImpresionService::class)->conteoPendientes()['factura'])->toBe(2);
});

it('ids que no son facturas no encolan nada', function () {
    Auth::login(rolVentas('cajero'));

    $envio = app(ColaImpresionService::class)->enviarFacturas([999_999]);

    expect($envio)->toBe(['url' => null, 'cantidad' => 0])
        ->and(Impresion::query()->count())->toBe(0);
});

/*
 * ── La pantalla de Ventas ────────────────────────────────────────────────
 */

it('busca las ventas por el RTN del cliente, aunque lo escriban con guiones', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $coop = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');
    $otro = facturaReimprimible($cajero, 'Ferretería El Clavo', '05011990004321');

    Livewire::actingAs($cajero)
        ->test(ListVentas::class)
        ->searchTable('0801-1985-012345')
        ->assertCanSeeTableRecords([$coop->venta])
        ->assertCanNotSeeTableRecords([$otro->venta]);
});

it('busca las ventas por el nombre del cliente, sin importar mayúsculas', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $coop = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');
    $otro = facturaReimprimible($cajero, 'Ferretería El Clavo', '05011990004321');

    Livewire::actingAs($cajero)
        ->test(ListVentas::class)
        ->searchTable('sagrada')
        ->assertCanSeeTableRecords([$coop->venta])
        ->assertCanNotSeeTableRecords([$otro->venta]);
});

it('las ventas marcadas salen juntas en un solo envío a la impresora', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $a = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');
    $b = facturaReimprimible($cajero, 'Cooperativa Sagrada Familia', '08011985012345');

    Livewire::actingAs($cajero)
        ->test(ListVentas::class)
        ->callTableBulkAction('imprimir_facturas', [$a->venta, $b->venta])
        ->assertDispatched('imprimir-factura'); // UN evento para las dos

    expect(Impresion::query()->where('etiqueta', 'like', 'REIMPRESIÓN · FACTURA%')->count())->toBe(2);
});

it('si ninguna venta marcada tiene factura no manda nada a la impresora', function () {
    $cajero = rolVentas('cajero');
    Auth::login($cajero);

    $pendiente = ventaSinFactura($cajero);

    Livewire::actingAs($cajero)
        ->test(ListVentas::class)
        ->callTableBulkAction('imprimir_facturas', [$pendiente])
        ->assertNotDispatched('imprimir-factura');

    expect(Impresion::query()->count())->toBe(0);
});
