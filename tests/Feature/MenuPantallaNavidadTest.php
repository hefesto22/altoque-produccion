<?php

declare(strict_types=1);

use App\Livewire\MenuPantalla;
use Illuminate\Support\Carbon;

/**
 * Adornos navideños de la pantalla /menu (diseño aprobado por Mauricio el
 * 2026-12-15). Solo salen en temporada y nunca cambian el contenido del menú.
 */
it('en temporada la pantalla se viste de navidad', function () {
    $this->travelTo(Carbon::parse('2026-12-15 12:00'));

    $this->get('/menu')
        ->assertOk()
        ->assertSee('class="esferas"', false)
        ->assertSee('class="marco-baston"', false)
        ->assertSee('class="fiestas"', false);
});

it('fuera de temporada no queda ningún adorno', function () {
    $this->travelTo(Carbon::parse('2026-03-10 12:00'));

    $this->get('/menu')
        ->assertOk()
        ->assertDontSee('class="esferas"', false)
        ->assertDontSee('class="marco-baston"', false)
        ->assertDontSee('class="fiestas"', false);
});

it('la galletita solo sale con 7 complementos o más y nombres cortos', function (array $nombres, bool $esperado) {
    expect(MenuPantalla::galletaCabe($nombres))->toBe($esperado);
})->with([
    'siete nombres cortos'       => [['ARROZ IMPERIAL', 'CHISMOL', 'FRIJOLES GUISADOS', 'PURÉ DE PAPAS', 'QUESO FRESCO', 'YUCA FRITA', 'AYOTE COCIDO'], true],
    'seis no alcanzan de alto'   => [['ARROZ IMPERIAL', 'CHISMOL', 'FRIJOLES GUISADOS', 'PURÉ DE PAPAS', 'QUESO FRESCO', 'YUCA FRITA'], false],
    'un nombre largo la taparia' => [['ARROZ IMPERIAL', 'CHISMOL', 'FRIJOLES GUISADOS', 'PURÉ DE PAPAS', 'QUESO FRESCO', 'YUCA FRITA', 'ENSALADA RUSA CON MANZANA Y PASAS'], false],
]);

it('cada adorno compila solo y no depende de los datos del menú', function () {
    // Nombres literales a propósito: Larastan valida que cada vista exista.
    expect(view('livewire.navidad.esferas')->render())->toContain('<svg')
        ->and(view('livewire.navidad.corona')->render())->toContain('<svg')
        ->and(view('livewire.navidad.nieve-encima')->render())->toContain('<svg')
        ->and(view('livewire.navidad.mono')->render())->toContain('<svg')
        ->and(view('livewire.navidad.galleta')->render())->toContain('<svg')
        ->and(view('livewire.navidad.arbol-pie')->render())->toContain('<svg');
});
