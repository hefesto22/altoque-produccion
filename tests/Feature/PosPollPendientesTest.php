<?php

declare(strict_types=1);

use App\Domain\ValueObjects\LineaVenta;
use App\Filament\Pages\PuntoDeVenta;
use App\Models\Producto;
use App\Models\User;
use App\Services\Pos\VentaService;
use Database\Seeders\RestauranteAccessSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * El poll de 15 s del POS no re-dibuja a ciegas (2026-11-21).
 *
 * Antes cada poll mandaba el POS entero (~250 KB) a cada aparato, todo el
 * día. Ahora compara una huella de "Pedidos por cobrar" y, si la lista no
 * cambió, responde sin HTML. Lo que se protege acá es el otro lado: que un
 * pedido nuevo, anulado o ampliado SÍ aparezca sin recargar la página.
 */
beforeEach(function () {
    Role::firstOrCreate(['name' => 'panel_user', 'guard_name' => 'web']);
    $this->seed(RestauranteAccessSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('administrador');
    $this->actingAs($this->admin);

    $pollo = Producto::factory()->proteina()->create(['nombre' => 'Pollo', 'precio' => 100.00]);
    $this->lineas = [new LineaVenta($pollo->id, 'Pollo', 100.00, 1, gravaIsv: false)];
});

it('si nada cambió, el poll responde sin re-dibujar el POS', function () {
    app(VentaService::class)->registrarPendiente($this->lineas, (int) $this->admin->id, 'local');

    $pos = Livewire::test(PuntoDeVenta::class)->call('revisarPendientes');

    expect($pos->effects)->not->toHaveKey('html');
});

it('un pedido nuevo de otro aparato aparece en el siguiente poll', function () {
    $pos = Livewire::test(PuntoDeVenta::class);

    app(VentaService::class)->registrarPendiente($this->lineas, (int) $this->admin->id, 'local');

    $pos->call('revisarPendientes');

    expect($pos->effects)->toHaveKey('html')
        ->and($pos->html())->toContain('Pedidos por cobrar (1)');
});

it('si a un pedido le agregaron platos, el poll lo re-dibuja', function () {
    $venta = app(VentaService::class)->registrarPendiente($this->lineas, (int) $this->admin->id, 'local');
    $pos = Livewire::test(PuntoDeVenta::class);

    // Misma cantidad de pedidos y, muy probablemente, el mismo segundo de
    // updated_at: lo único que delata el cambio es la suma de los totales.
    $venta->update(['total' => 200.00]);

    $pos->call('revisarPendientes');

    expect($pos->effects)->toHaveKey('html');
});

it('lo que otra acción ya re-dibujó no se vuelve a mandar en el poll', function () {
    $venta = app(VentaService::class)->registrarPendiente($this->lineas, (int) $this->admin->id, 'local');

    $pos = Livewire::test(PuntoDeVenta::class)
        ->call('pedirAnularPendiente', $venta->id)
        ->call('confirmarAnularPendiente');

    expect($pos->html())->not->toContain('Pedidos por cobrar (');

    $pos->call('revisarPendientes');

    expect($pos->effects)->not->toHaveKey('html');
});
