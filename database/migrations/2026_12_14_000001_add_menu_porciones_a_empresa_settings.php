<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PORCIONES INDIVIDUALES de la pantalla del menú, editables desde Menú del Día
 * (pedido del restaurante, 2026-12-14).
 *
 * Antes era un texto libre en Datos de la Empresa (`menu_porciones_texto`).
 * Ahora son renglones nombre + precio y un "mostrar todos los días". Lo que ya
 * estaba escrito se convierte a renglones y queda en "todos los días", así la
 * TV muestra exactamente lo mismo después del deploy.
 *
 * Migración ADITIVA: `menu_porciones_texto` no se borra (queda sin uso; se
 * puede quitar más adelante en una fase de contract).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresa_settings', function (Blueprint $table): void {
            $table->jsonb('menu_porciones')->nullable();
            $table->boolean('menu_porciones_siempre')->default(false);
        });

        // "RES L.70, POLLO L.60" → [{RES, 70}, {POLLO, 60}]. Un pedazo sin
        // precio reconocible se guarda solo con el nombre: no se pierde nada.
        foreach (DB::table('empresa_settings')->whereNotNull('menu_porciones_texto')->get(['id', 'menu_porciones_texto']) as $fila) {
            $renglones = [];

            foreach (explode(',', (string) $fila->menu_porciones_texto) as $parte) {
                $parte = trim($parte);

                if ($parte === '') {
                    continue;
                }

                if (preg_match('/^(.*?)\s*L\.?\s*(\d+(?:\.\d{1,2})?)$/iu', $parte, $m) === 1 && trim($m[1]) !== '') {
                    $renglones[] = ['nombre' => mb_strtoupper(trim($m[1])), 'precio' => (float) $m[2]];
                } else {
                    $renglones[] = ['nombre' => mb_strtoupper($parte), 'precio' => null];
                }
            }

            if ($renglones !== []) {
                DB::table('empresa_settings')->where('id', $fila->id)->update([
                    'menu_porciones'         => json_encode($renglones, JSON_UNESCAPED_UNICODE),
                    'menu_porciones_siempre' => true,
                ]);
            }
        }

        // EmpresaSetting::actual() vive en caché para siempre: sin esto la TV
        // seguiría leyendo la instancia vieja, sin las columnas nuevas.
        Cache::forget('empresa_setting:actual');
    }

    public function down(): void
    {
        Schema::table('empresa_settings', function (Blueprint $table): void {
            $table->dropColumn(['menu_porciones', 'menu_porciones_siempre']);
        });

        Cache::forget('empresa_setting:actual');
    }
};
