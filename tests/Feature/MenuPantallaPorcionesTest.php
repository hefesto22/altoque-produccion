<?php

declare(strict_types=1);

use App\Filament\Pages\MenuDelDia;
use App\Models\EmpresaSetting;
use App\Models\User;
use Database\Seeders\RestauranteAccessSeeder;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * PORCIONES INDIVIDUALES de la pantalla del menú. Desde 2026-12-14 se editan
 * en Menú del Día, renglón por renglón, con "Mostrar todos los días" (antes:
 * un texto libre en Datos de la Empresa).
 */
it('con "todos los días" la pantalla muestra los precios fijados', function () {
    EmpresaSetting::actual()->guardarPorciones([
        ['nombre' => 'Res', 'precio' => '70'],
        ['nombre' => 'Pollo', 'precio' => '60'],
        ['nombre' => 'Cerdo', 'precio' => 70],
        ['nombre' => 'Complementos', 'precio' => '30'],
    ], true);

    // assertSeeText: en temporada navideña los precios van envueltos en
    // <span class="rojo">; lo que importa es el texto que se lee en la TV.
    $this->get('/menu')
        ->assertOk()
        ->assertSeeText('PORCIONES INDIVIDUALES: RES L.70, POLLO L.60, CERDO L.70, COMPLEMENTOS L.30');
});

it('apagado, la pantalla vuelve a calcular la línea con los productos del día', function () {
    EmpresaSetting::actual()->guardarPorciones([['nombre' => 'Res', 'precio' => '70']], false);

    // Sin productos en el menú no hay nada que calcular: la línea no sale.
    $this->get('/menu')
        ->assertOk()
        ->assertDontSee('PORCIONES INDIVIDUALES');
});

it('un precio con centavos sale con sus decimales, uno redondo sin ellos, y los renglones vacíos no salen', function () {
    EmpresaSetting::actual()->guardarPorciones([
        ['nombre' => 'Pescado', 'precio' => '62.5'],
        ['nombre' => 'Res', 'precio' => '70'],
        ['nombre' => '   ', 'precio' => '10'],
    ], true);

    expect(EmpresaSetting::actual()->porcionesFijas())->toBe(['PESCADO L.62.50', 'RES L.70']);
});

it('"todos los días" sin ningún renglón queda apagado', function () {
    EmpresaSetting::actual()->guardarPorciones([], true);

    expect(EmpresaSetting::actual()->menu_porciones_siempre)->toBeFalse()
        ->and(EmpresaSetting::actual()->porcionesFijas())->toBeNull();
});

it('desde Menú del Día se guardan los precios y el "todos los días"', function () {
    Role::firstOrCreate(['name' => 'panel_user', 'guard_name' => 'web']);
    $this->seed(RestauranteAccessSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $admin = User::factory()->create();
    $admin->assignRole('administrador');
    $this->actingAs($admin);

    $deshacerFake = Repeater::fake();

    Livewire::test(MenuDelDia::class)
        ->callAction('editarPorciones', data: [
            'siempre'   => true,
            'porciones' => [
                ['nombre' => 'Res', 'precio' => '75'],
                ['nombre' => 'Pollo', 'precio' => '65'],
            ],
        ])
        ->assertHasNoActionErrors();

    $deshacerFake();

    expect(EmpresaSetting::actual()->porcionesFijas())->toBe(['RES L.75', 'POLLO L.65']);
});
