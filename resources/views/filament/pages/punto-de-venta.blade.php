<x-filament-panels::page>
    {{--
        Colores que dependen del tema (modo día / noche): Filament pone la
        clase .dark en <html>, así la barra de armado y el dropdown de
        clientes se leen bien en ambos modos en vez de quedar fijos en oscuro.
    --}}
    <style>
        .pos-barra-armado {
            display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;
            padding: .7rem .9rem; border: 2px solid var(--pos-marca); border-radius: .7rem;
            background: #ffffff;
            box-shadow: 0 6px 20px rgba(0, 0, 0, .14);
        }
        .dark .pos-barra-armado {
            background: rgba(24, 24, 32, .97);
            box-shadow: 0 6px 20px rgba(0, 0, 0, .35);
        }
        .pos-sugerencias {
            position: absolute; z-index: 60; left: 0; right: 0; margin-top: .25rem;
            border-radius: .5rem; overflow: hidden;
            background: #ffffff; border: 1px solid #cbd5e1;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .14);
        }
        .dark .pos-sugerencias {
            background: #1b2740; border-color: #2b3a59; box-shadow: none;
        }
        .pos-sugerencias button { color: #111827; }
        .dark .pos-sugerencias button { color: #e7ecf3; }

        /*
         * Mosaico del catálogo: botón HTML plano en vez de x-filament::button.
         * Son ~250 por render y cada componente de Filament hay que armarlo en
         * el servidor y escupe medio KB de clases. Con la clase definida UNA
         * vez, la respuesta del POS baja casi a la mitad y cada toque deja de
         * costar 250 componentes Blade. El aspecto queda igual.
         */
        .pos-mosaico {
            display: flex; width: 100%; align-items: center; justify-content: flex-start;
            gap: .5rem; padding: .5rem .75rem; border-radius: .5rem;
            font-size: .875rem; font-weight: 600; line-height: 1.25rem;
            border: 1px solid rgba(128, 128, 128, .28);
            background: rgba(128, 128, 128, .1); color: inherit;
            text-align: left; cursor: pointer;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .06);
            transition: background-color .12s ease;
        }
        .pos-mosaico:hover { background: rgba(128, 128, 128, .2); }
        .pos-mosaico:active { transform: translateY(1px); }
        /* Plato del día y proteína seleccionada: color de marca lleno. */
        .pos-mosaico-marca { background: var(--pos-marca); border-color: transparent; color: #fff; }
        .pos-mosaico-marca:hover { background: color-mix(in srgb, var(--pos-marca) 88%, #000); }
        /* Platillos completos: el mismo color, un poco más suave. */
        .pos-mosaico-combo { background: color-mix(in srgb, var(--pos-marca) 74%, transparent); border-color: transparent; color: #fff; }
        .pos-mosaico-combo:hover { background: color-mix(in srgb, var(--pos-marca) 88%, transparent); }
        .pos-mosaico-texto { display: flex; flex-direction: column; align-items: flex-start; text-align: left; }
        .pos-mosaico-precio { font-size: .7rem; opacity: .8; font-weight: 500; }

        /* Chips de tipo de orden: el estado activo lo pinta Alpine, no el servidor. */
        .pos-chip {
            display: inline-flex; align-items: center; justify-content: center;
            padding: .35rem .75rem; border-radius: .5rem;
            font-size: .8rem; font-weight: 600; line-height: 1.2;
            border: 1px solid rgba(128, 128, 128, .28);
            background: rgba(128, 128, 128, .1); color: inherit;
            cursor: pointer; white-space: nowrap;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .06);
            transition: background-color .12s ease;
        }
        .pos-chip:hover { background: rgba(128, 128, 128, .2); }
        .pos-chip-activo { background: var(--pos-marca); border-color: transparent; color: #fff; }
        .pos-chip:disabled { opacity: .5; cursor: not-allowed; }

        /*
         * Acciones de cada pedido por cobrar. Botón plano por la misma razón
         * que el mosaico: eran 7 x-filament::button por pedido (~1.5 KB cada
         * uno, armados en el servidor) y con 30 pedidos en hora pico sumaban
         * ~300 KB a CADA toque del POS, aunque la lista estuviera cerrada.
         * El bloqueo mientras viaja el request (lo que evita cobrar dos veces
         * con un doble toque) lo da el <fieldset> que los envuelve.
         */
        .pos-acciones { display: flex; flex-wrap: wrap; gap: .3rem; border: 0; margin: 0; padding: 0; min-width: 0; }
        .pos-accion {
            display: inline-flex; align-items: center; justify-content: center; gap: .25rem;
            min-height: 1.85rem; padding: .3rem .7rem; border-radius: .5rem;
            font-size: .75rem; font-weight: 600; line-height: 1; white-space: nowrap;
            border: 1px solid transparent; color: #fff; cursor: pointer;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .08);
            transition: filter .12s ease, background-color .12s ease, opacity .12s ease;
        }
        .pos-accion:hover { filter: brightness(.92); }
        .pos-accion:active { transform: translateY(1px); }
        .pos-accion:focus-visible { outline: 2px solid var(--pos-marca); outline-offset: 2px; }
        .pos-accion:disabled { opacity: .5; cursor: progress; filter: none; transform: none; }
        .pos-accion-marca { background: var(--pos-marca); }
        .pos-accion-exito { background: #16a34a; }
        .pos-accion-info  { background: #2563eb; }
        .pos-accion-aviso { background: #f59e0b; color: #1c1917; }
        /* Con borde: las que no cobran de una, piden un paso más. */
        .pos-accion-borde-marca, .pos-accion-borde-gris, .pos-accion-borde-peligro { background: transparent; box-shadow: none; }
        .pos-accion-borde-marca   { color: var(--pos-marca); border-color: var(--pos-marca); }
        .pos-accion-borde-gris    { color: inherit; border-color: rgba(128, 128, 128, .45); }
        .pos-accion-borde-peligro { color: #dc2626; border-color: #dc2626; }
        .dark .pos-accion-borde-marca   { color: color-mix(in srgb, var(--pos-marca) 60%, #fff); border-color: color-mix(in srgb, var(--pos-marca) 60%, #fff); }
        .dark .pos-accion-borde-peligro { color: #f87171; border-color: #f87171; }
        .pos-accion-borde-marca:hover, .pos-accion-borde-gris:hover, .pos-accion-borde-peligro:hover { filter: none; background: rgba(128, 128, 128, .12); }
    </style>

    {{-- Todo el POS en MAYÚSCULAS para lectura rápida en caja.
         --pos-marca sale del color configurado en Sistema → Configuración: los
         mosaicos se pintan con tonos de ESE color, no con naranjas fijos. --}}
    <div style="text-transform:uppercase; --pos-marca: {{ $this->marcaColor }};">

    {{-- Cola de impresión: lo que se pidió desde las tablets y todavía no
         salió en papel. Componente Livewire aparte, con su propio poll, para
         no arrastrar el re-render del POS entero cada pocos segundos.
         Va FUERA de todo @if: adentro de una rama condicional Livewire lo
         re-montearía y perdería su estado al cambiar la condición. --}}
    @livewire('cola-impresion')

    {{-- Turno de caja --}}
    @if (! $turnoAbierto)
        <div style="display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem; padding:.75rem 1rem; border:1px solid #f59e0b; border-radius:.6rem; background:rgba(245,158,11,.08);">
            <span style="font-weight:700;">⚠ Turno de caja cerrado</span>
            @if ($this->puedeAbrirTurno())
                <span style="opacity:.7; font-size:.85rem;">Abrí el turno para empezar a cobrar.</span>
                <x-filament::button color="success" wire:click="$set('mostrarApertura', true)" style="margin-left:auto;">Abrir turno</x-filament::button>
            @else
                <span style="opacity:.7; font-size:.85rem;">Pedile al encargado que abra tu turno con el fondo de caja.</span>
            @endif
        </div>
    @else
        {{-- Turno abierto: línea fina para no ocupar espacio --}}
        <div style="display:flex; align-items:center; gap:.5rem; margin-bottom:.6rem; font-size:.76rem;">
            <span style="color:#10b981; font-weight:700;">● Turno abierto</span>
            <span style="opacity:.55;">desde {{ $turnoDesde }}@if ($turnoDe) · {{ $turnoDe }}@endif</span>
            @if ($this->puedeCerrarTurno())
                <x-filament::button size="xs" color="danger" outlined wire:click="$set('mostrarCierre', true)" style="margin-left:auto;">Cerrar turno</x-filament::button>
            @endif
        </div>
    @endif

    {{-- UNA sola franja: tipo de orden + nombre del cliente.
         Antes eran dos bloques apilados que se comían dos franjas de la parte
         de arriba, que en caja es la zona más cara de la pantalla. El selector
         de servicio (Desayuno/Almuerzo/Cena) ya no está: el POS muestra TODO
         el catálogo y el cajero filtra con el buscador; el Menú del Día sigue
         mandando en la pantalla /menu de la TV, no acá. --}}
    <div x-data style="display:flex; align-items:center; gap:.9rem; flex-wrap:wrap; margin-bottom:1rem;">
        <div style="display:flex; align-items:center; gap:.4rem; flex-wrap:wrap;">
            <span style="font-size:.78rem; opacity:.6;">Orden:</span>
            @foreach (['local' => 'En el local', 'llevar' => 'Para llevar', 'domicilio' => 'A domicilio'] as $val => $lbl)
                {{-- Agregando a una cuenta: el tipo lo manda la orden original
                     (lo agregado viaja igual que lo que ya salió).

                     UNA sola fuente de verdad: `$wire.tipoServicio` es la
                     propiedad de Livewire leída de forma reactiva desde Alpine.
                     Asignarla repinta el chip en el acto y manda el cambio al
                     servidor. Antes había una copia en Alpine y la copia se
                     desincronizaba: el resaltado quedaba un clic atrasado.

                     La clase estática la sigue poniendo el servidor para que el
                     chip nazca pintado, antes de que Alpine arranque. --}}
                <button type="button"
                    class="pos-chip{{ $tipoServicio === $val ? ' pos-chip-activo' : '' }}"
                    :class="{ 'pos-chip-activo': $wire.tipoServicio === '{{ $val }}' }"
                    @disabled($agregandoAId !== null)
                    x-on:click="$wire.tipoServicio = '{{ $val }}'">{{ $lbl }}</button>
            @endforeach
        </div>

        {{-- Nombre del cliente (local y llevar): al lado de los botones, no
             debajo. La etiqueta larga pasa a ser una ayuda chica a la derecha
             para que la fila no crezca de alto. --}}
        @if (in_array($tipoServicio, ['llevar', 'local'], true))
            <div style="width:1px; height:1.6rem; background:rgba(128,128,128,.3);"></div>
            <div style="display:flex; align-items:center; gap:.5rem; flex:1; min-width:20rem;">
                <x-filament::icon icon="heroicon-o-user" style="width:1.25rem; height:1.25rem; opacity:.65; flex-shrink:0;" />
                <span style="font-size:.78rem; opacity:.6; white-space:nowrap;">Cliente<span x-show="$wire.tipoServicio === 'llevar'"> *</span>:</span>
                <div style="flex:1; max-width:22rem;">
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="domNombre" placeholder="Nombre del cliente" />
                    </x-filament::input.wrapper>
                </div>
                <span style="font-size:.66rem; opacity:.5; line-height:1.2;">
                    <span x-show="$wire.tipoServicio === 'llevar'">Para llamarlo cuando esté listo</span>
                    <span x-show="$wire.tipoServicio !== 'llevar'">Obligatorio al mandar a cocina (sale en la comanda)</span>
                </span>
            </div>
        @endif
    </div>

    @if ($tipoServicio === 'domicilio')
        <div style="margin-bottom:1.25rem;">
            <x-filament::section>
                <x-slot name="heading">Datos del cliente (domicilio — lo lleva un repartidor)</x-slot>
                <div style="display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.75rem;">
                    <div>
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Nombre *</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="domNombre" placeholder="Nombre del cliente" /></x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Teléfono *</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="domTelefono" placeholder="9999-9999" /></x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Identidad / RTN (opcional)</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="domIdentidad" placeholder="0801-1990-12345" /></x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Dirección (opcional)</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="domDireccion" placeholder="Dirección de entrega" /></x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Costo del viaje (repartidor)</label>
                        <x-filament::input.wrapper><x-filament::input type="number" step="0.01" wire:model="costoViaje" placeholder="0.00" /></x-filament::input.wrapper>
                        <span style="font-size:.66rem; opacity:.6;">Control interno — no aparece en la factura.</span>
                    </div>
                </div>
            </x-filament::section>
        </div>
    @endif

    <div style="display:grid; gap:1.5rem; grid-template-columns:minmax(0,1fr) minmax(0,21rem); align-items:start;">

        {{-- ─────────── MENÚ ─────────── --}}
        {{-- El buscador es global: filtra platillos, proteínas, complementos,
             bebidas y extras en el navegador (Alpine), sin pegarle al server.
             El x-data vive en este div plano — nunca sobre un componente de
             Filament, que trae su propio x-data y pisaría el nuestro. --}}
        <div style="display:flex; flex-direction:column; gap:1.5rem;"
            x-data="{
                filtro: '',
                norm(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                ver(n) { return this.filtro === '' || this.norm(n).includes(this.norm(this.filtro)); },
            }">

            {{-- Pedidos pendientes de pago: botón que se despliega, para no ocupar espacio --}}
            {{-- wire:poll: pendientes creados por otra caja o por pedidos online
                 aparecen solos, sin recargar la página (pedido del restaurante). --}}
            {{-- El poll se PAUSA mientras hay un modal abierto: cada refresco
                 re-renderiza el POS entero y, si cae mientras el cajero
                 escribe, se siente como un tirón. --}}
            {{-- Y no re-dibuja a ciegas: revisarPendientes() compara una huella
                 de la lista y, si no cambió, responde sin HTML (skipRender).
                 Antes eran ~250 KB cada 15 s por aparato, todo el día. --}}
            <div @if (! $mostrarFactura && ! $personalizando && ! $mostrarCierre && ! $mostrarApertura && ! $notando) wire:poll.15s="revisarPendientes" @endif>
            @php($pendientes = $this->pedidosPendientes)
            @if (count($pendientes))
                {{-- Abrir y cerrar es puro UI: lo maneja Alpine en el navegador.
                     Cuando era wire:click="$toggle(...)" cada toque se iba al
                     servidor y volvía con el POS entero re-renderizado (~195 KB):
                     un segundo para desplegar una lista que ya estaba armada. --}}
                <div x-data="{ abierto: false }">
                    <x-filament::button color="warning" x-on:click="abierto = ! abierto" style="width:100%; justify-content:space-between;">
                        <span>🧾 Pedidos por cobrar ({{ count($pendientes) }})</span>
                        <span x-text="abierto ? '▲' : '▼'">▼</span>
                    </x-filament::button>
                    <div x-cloak x-show="abierto" style="display:flex; flex-direction:column; gap:.5rem; margin-top:.6rem;">
                        @php($accionesPendiente = 'iniciarAgregar, cancelarAgregar, cobrarPendienteCF, pedirBancoPendiente, pedirMixtoPendiente, facturarPendienteRtn, pedirAnularPendiente')
                        @foreach ($pendientes as $p)
                            @php($enAgregado = $agregandoAId === $p->id)
                            <div style="border:1.5px solid {{ $enAgregado ? '#22c55e' : '#f59e0b' }}; background:{{ $enAgregado ? 'rgba(34,197,94,.10)' : 'transparent' }}; border-radius:.6rem; padding:.6rem .75rem; display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; text-transform:uppercase;">
                                <div style="flex:1 1 12rem; min-width:10rem;">
                                    <span style="font-weight:800; font-size:1.05rem;">{{ $p->numero_orden }}</span>
                                    <span style="font-size:.72rem; opacity:.7;">· {{ $p->tipo_orden }}@if ($p->nombre_cliente) · {{ $p->nombre_cliente }}@endif</span>
                                    <div style="font-size:.72rem; opacity:.7;">{{ collect($p->items)->map(fn ($i) => $i->cantidad.'× '.$i->nombre)->implode(', ') }}</div>
                                    @if ((float) $p->costo_viaje > 0)
                                        <div style="font-size:.7rem; opacity:.7;">Viaje L. {{ number_format((float) $p->costo_viaje, 2) }} (interno)</div>
                                    @endif
                                </div>
                                <span style="font-weight:800;">L. {{ number_format((float) $p->total, 2) }}</span>
                                @if ($cobrandoTransferId === $p->id)
                                    {{-- Selector de banco para cobrar por transferencia --}}
                                    <div style="display:flex; gap:.3rem; align-items:center; flex-wrap:wrap;">
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select wire:model="cobroBanco">
                                                <option value="">— Banco —</option>
                                                @foreach (config('empresa.bancos', []) as $b)
                                                    <option value="{{ $b }}">{{ $b }}</option>
                                                @endforeach
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                        <x-filament::button size="xs" color="success" wire:click="confirmarTransferenciaPendiente">Cobrar</x-filament::button>
                                        <x-filament::button size="xs" color="gray" wire:click="cancelarTransferenciaPendiente">Cancelar</x-filament::button>
                                    </div>
                                @elseif ($anulandoPendienteId === $p->id)
                                    {{-- Anular no es cobrar de menos: es decir que el pedido
                                         no se hizo. Por eso pide confirmación. --}}
                                    <div style="display:flex; gap:.5rem; align-items:center; flex-wrap:wrap;">
                                        <span style="font-size:.8rem; font-weight:700; color:#ef4444;">
                                            ¿Anular este pedido? Deja de aparecer para cobrar.
                                        </span>
                                        <x-filament::button size="xs" color="danger" wire:click="confirmarAnularPendiente">Sí, anular</x-filament::button>
                                        <x-filament::button size="xs" color="gray" wire:click="cancelarAnulacionPendiente">No</x-filament::button>
                                    </div>
                                @elseif ($cobrandoMixtoId === $p->id)
                                    {{-- Reparto del pago entre varios métodos. Los montos usan
                                         los mismos campos del carrito; el banco va aparte. --}}
                                    @php($faltaMixto = round((float) $p->total - $this->mixtoSuma, 2))
                                    <div style="flex:1 1 100%; display:flex; gap:.4rem; align-items:flex-end; flex-wrap:wrap; padding-top:.4rem;">
                                        @foreach (['mixtoEfectivo' => 'Efectivo', 'mixtoTarjeta' => 'Tarjeta', 'mixtoTransfer' => 'Transf.'] as $campo => $lbl)
                                            <div style="width:7.5rem;">
                                                <label style="display:block; font-size:.68rem; opacity:.6; margin-bottom:.15rem;">{{ $lbl }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="number" step="0.01" min="0" wire:model.live.debounce.600ms="{{ $campo }}" placeholder="0.00" />
                                                </x-filament::input.wrapper>
                                            </div>
                                        @endforeach

                                        @if (is_numeric($mixtoTransfer) && (float) $mixtoTransfer > 0)
                                            <div style="width:11rem;">
                                                <label style="display:block; font-size:.68rem; opacity:.6; margin-bottom:.15rem;">Banco</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input.select wire:model="cobroBanco">
                                                        <option value="">— Banco —</option>
                                                        @foreach (config('empresa.bancos', []) as $b)
                                                            <option value="{{ $b }}">{{ $b }}</option>
                                                        @endforeach
                                                    </x-filament::input.select>
                                                </x-filament::input.wrapper>
                                            </div>
                                        @endif

                                        <span style="font-size:.78rem; font-weight:700; padding-bottom:.45rem;
                                                     color: {{ abs($faltaMixto) < 0.01 ? '#16a34a' : ($faltaMixto < 0 ? '#dc2626' : '#d97706') }};">
                                            @if (abs($faltaMixto) < 0.01) ✓ Cuadra
                                            @elseif ($faltaMixto > 0) Faltan L. {{ number_format($faltaMixto, 2) }}
                                            @else Se pasó L. {{ number_format(abs($faltaMixto), 2) }}
                                            @endif
                                        </span>

                                        <div style="display:flex; gap:.3rem; padding-bottom:.35rem;">
                                            <x-filament::button size="xs" color="success" wire:click="confirmarMixtoPendiente">Cobrar</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="cancelarMixtoPendiente">Cancelar</x-filament::button>
                                        </div>
                                    </div>
                                @else
                                    {{-- Botones planos (ver .pos-accion). El <fieldset> se deshabilita
                                         mientras viaja CUALQUIER acción de pendientes, no solo la del
                                         botón tocado: un doble toque, o Efectivo y después Tarjeta
                                         del mismo pedido, no puede cobrarlo dos veces. --}}
                                    <fieldset class="pos-acciones" wire:loading.attr="disabled" wire:target="{{ $accionesPendiente }}">
                                        {{-- Agregar a la cuenta: lo del salón. El cliente pidió otra
                                             bebida o se le olvidó algo — se le suma a ESTA orden y se
                                             cobra todo junto al final, con una sola factura. --}}
                                        @if ($this->puedeAgregarACuenta())
                                            @if ($enAgregado)
                                                <button type="button" class="pos-accion pos-accion-exito" wire:click="cancelarAgregar">✓ Agregando — tocá para salir</button>
                                            @else
                                                <button type="button" class="pos-accion pos-accion-marca" wire:click="iniciarAgregar({{ $p->id }})">+ Agregar</button>
                                            @endif
                                        @endif

                                        @if ($this->puedeCobrar())
                                            <button type="button" class="pos-accion pos-accion-exito" wire:click="cobrarPendienteCF({{ $p->id }}, 'efectivo')">Efectivo</button>
                                            <button type="button" class="pos-accion pos-accion-info" wire:click="cobrarPendienteCF({{ $p->id }}, 'tarjeta')">Tarjeta</button>
                                            <button type="button" class="pos-accion pos-accion-aviso" wire:click="pedirBancoPendiente({{ $p->id }}, 'transferencia')">Transferencia</button>
                                            <button type="button" class="pos-accion pos-accion-borde-marca" wire:click="pedirMixtoPendiente({{ $p->id }})">Mixto</button>
                                            <button type="button" class="pos-accion pos-accion-borde-gris" wire:click="facturarPendienteRtn({{ $p->id }})">Factura RTN</button>
                                            <button type="button" class="pos-accion pos-accion-borde-peligro" wire:click="pedirAnularPendiente({{ $p->id }})">Anular</button>
                                        @endif
                                    </fieldset>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            </div>

            {{-- Buscador global del menú: barra completa, al ancho del menú,
                 con botón para limpiar (solo aparece cuando hay texto). --}}
            <div style="display:flex; align-items:center; gap:.6rem;">
                <div style="flex:1;">
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" style="width:100%;">
                        <x-filament::input type="search" x-model="filtro"
                            placeholder="Buscar en todo el menú — platillos, proteínas, complementos, bebidas…"
                            style="width:100%; font-size:1rem; padding-top:.6rem; padding-bottom:.6rem;" />
                    </x-filament::input.wrapper>
                </div>
                <x-filament::button color="gray" outlined x-show="filtro !== ''" x-on:click="filtro = ''" style="white-space:nowrap;">
                    Limpiar ✕
                </x-filament::button>
            </div>

            {{-- Plato del día: el especial de hoy, primero de la lista. --}}
            @if (count($this->platosDelDia))
                <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->platosDelDia)->pluck('nombre')) }}.some(n => ver(n))">
                    <x-slot name="heading">🍽️ Plato del día</x-slot>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(11rem,1fr)); gap:.5rem;">
                        @foreach ($this->platosDelDia as $plato)
                            <button type="button" class="pos-mosaico pos-mosaico-marca"
                                x-show="ver({{ \Illuminate\Support\Js::from($plato['nombre']) }})"
                                wire:click="personalizarPlatillo({{ $plato['id'] }})">
                                <span class="pos-mosaico-texto">
                                    <span>{{ $plato['nombre'] }}</span>
                                    <span class="pos-mosaico-precio">L. {{ number_format((float) $plato['precio'], 2) }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif

            {{-- Platillos completos: cobro de un toque a precio fijo. --}}
            @if (count($this->combos))
                <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->combos)->pluck('nombre')) }}.some(n => ver(n))">
                    <x-slot name="heading">⭐ Platillos completos</x-slot>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(11rem,1fr)); gap:.5rem;">
                        @foreach ($this->combos as $combo)
                            <button type="button" class="pos-mosaico pos-mosaico-combo"
                                x-show="ver({{ \Illuminate\Support\Js::from($combo['nombre']) }})"
                                wire:click="personalizarPlatillo({{ $combo['id'] }})">
                                <span class="pos-mosaico-texto">
                                    <span>{{ $combo['nombre'] }}</span>
                                    <span class="pos-mosaico-precio">L. {{ number_format((float) $combo['precio'], 2) }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif

            <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->proteinas)->pluck('nombre')) }}.some(n => ver(n))">
                <x-slot name="heading">1 · Proteína</x-slot>
                <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(9.5rem,1fr)); gap:.5rem;">
                    @foreach ($this->proteinas as $p)
                        <button type="button" class="pos-mosaico{{ $proteinaId === $p['id'] ? ' pos-mosaico-marca' : '' }}"
                            x-show="ver({{ \Illuminate\Support\Js::from($p['nombre']) }})"
                            wire:click="seleccionarProteina({{ $p['id'] }})">
                            <span class="pos-mosaico-texto">
                                <span>{{ $p['nombre'] }}</span>
                                <span class="pos-mosaico-precio">L. {{ number_format((float) $p['precio'], 2) }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </x-filament::section>

            {{-- Barra de armado FIJA: aparece al tocar la proteína y queda
                 flotando visible mientras se eligen complementos. El flujo
                 rápido (proteína → Sin/1/2/3) agrega al carrito sin scroll. --}}
            @if ($proteinaId)
                @php($prev = $this->platoPreview)
                <div style="position:sticky; top:.5rem; z-index:30;">
                    <div class="pos-barra-armado">
                        {{-- Plato en construcción: nombre + precio en vivo --}}
                        <div style="flex:1 1 12rem; min-width:11rem;">
                            <div style="font-weight:700;">{{ $prev['nombre'] }}</div>
                            <div style="font-size:.8rem; opacity:.9;">
                                L. {{ number_format($prev['precio'], 2) }}
                                @if ($prev['descuento'] > 0)
                                    · <span style="color:#16a34a; font-weight:600;">ahorro L. {{ number_format($prev['descuento'], 2) }}</span>
                                @endif
                            </div>
                        </div>

                        {{-- Atajo "por cantidad": agrega al carrito al instante --}}
                        <div style="display:flex; align-items:center; gap:.3rem;">
                            <span style="font-size:.72rem; opacity:.6;">Rápido:</span>
                            <button type="button" wire:click="agregarSinComplementos"
                                style="font-size:.78rem; padding:.4rem .6rem; border-radius:.45rem; border:1px solid rgba(128,128,128,.45); background:transparent; color:inherit; cursor:pointer;">Sin compl.</button>
                            @foreach ([1, 2, 3] as $q)
                                <button type="button" wire:click="platoRapido({{ $q }})"
                                    style="width:2.1rem; height:2.1rem; border-radius:.45rem; border:1px solid var(--pos-marca); background:color-mix(in srgb, var(--pos-marca) 14%, transparent); color:inherit; cursor:pointer; font-weight:800; font-size:1rem;">{{ $q }}</button>
                            @endforeach
                        </div>

                        {{-- Cantidad de platos idénticos --}}
                        <div style="display:flex; align-items:center; gap:.3rem;">
                            <span style="font-size:.74rem; opacity:.6;">Cant.:</span>
                            <button type="button" wire:click="cambiarCantidadPlato(-1)"
                                style="width:1.6rem; height:1.6rem; border-radius:.35rem; border:none; cursor:pointer; background:rgba(128,128,128,.2); color:inherit; font-size:1.1rem; line-height:1;">−</button>
                            <span style="min-width:1.4rem; text-align:center; font-weight:800; font-size:1rem;">{{ $cantidadPlato }}</span>
                            <button type="button" wire:click="cambiarCantidadPlato(1)"
                                style="width:1.6rem; height:1.6rem; border-radius:.35rem; border:none; cursor:pointer; background:rgba(128,128,128,.2); color:inherit; font-size:1.1rem; line-height:1;">+</button>
                        </div>

                        <x-filament::button wire:click="agregarPlato" icon="heroicon-o-plus" color="primary">
                            Agregar {{ $cantidadPlato > 1 ? $cantidadPlato.' platos' : 'plato' }}
                        </x-filament::button>
                    </div>
                </div>
            @endif

            <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->complementos)->pluck('nombre')) }}.some(n => ver(n))">
                <x-slot name="heading">2 · Complementos</x-slot>
                <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(9.5rem,1fr)); gap:.5rem;">
                    @foreach ($this->complementos as $c)
                        @php($n = $this->contarComplemento($c['id']))
                        @php($bajo = in_array($c['id'], $productosBajos, true))
                        {{-- TODA la tarjeta agrega el complemento. Los botones internos
                             (⚠, −, + Solo) usan .stop para no disparar el agregado. --}}
                        <div wire:click="agregarComplemento({{ $c['id'] }})"
                            x-show="ver({{ \Illuminate\Support\Js::from($c['nombre']) }})"
                            style="position:relative; border:1.5px solid {{ $n > 0 ? '#f59e0b' : 'rgba(128,128,128,.22)' }}; border-radius:.6rem; padding:.5rem .55rem; background:{{ $n > 0 ? 'rgba(245,158,11,.08)' : 'transparent' }}; cursor:pointer;">
                            <div style="padding-right:1.4rem;">
                                <span style="display:block; font-weight:600; font-size:.88rem;">{{ $c['nombre'] }}</span>
                                <span style="font-size:.72rem; opacity:.65;">L. {{ number_format((float) $c['precio'], 2) }}</span>
                            </div>

                            {{-- Aviso "se está acabando": ícono chico en la esquina (toggle) --}}
                            <button type="button" wire:click.stop="alternarReposicion({{ $c['id'] }})"
                                title="{{ $bajo ? 'Ya se repuso (quitar aviso)' : 'Marcar: se está acabando' }}"
                                style="position:absolute; top:.3rem; right:.3rem; width:1.35rem; height:1.35rem; line-height:1; border-radius:.35rem; border:none; cursor:pointer; font-size:.78rem; background:{{ $bajo ? '#f59e0b' : 'rgba(128,128,128,.16)' }}; color:{{ $bajo ? '#000' : 'inherit' }};">⚠</button>

                            <div style="display:flex; align-items:center; gap:.5rem; margin-top:.4rem;">
                                @if ($n > 0)
                                    <button type="button" wire:click.stop="quitarComplemento({{ $c['id'] }})"
                                        style="width:1.4rem; height:1.4rem; border-radius:.3rem; border:none; cursor:pointer; background:rgba(128,128,128,.2); color:inherit; font-size:1rem; line-height:1;">−</button>
                                    <span style="font-weight:700; font-size:.85rem;">{{ $n }}</span>
                                @endif
                                <button type="button" wire:click.stop="agregarProducto({{ $c['id'] }})" title="Vender este complemento solo"
                                    style="margin-left:auto; font-size:.66rem; padding:.12rem .45rem; border-radius:.3rem; border:1px solid rgba(128,128,128,.4); background:transparent; color:inherit; cursor:pointer;">+ Solo</button>
                            </div>

                            @if ($bajo)
                                <div style="font-size:.62rem; color:#f59e0b; margin-top:.25rem;">Avisado · tocá ⚠ para quitar</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>

            <div style="display:flex; flex-direction:column; gap:1.5rem;">
                <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->bebidas)->pluck('nombre')) }}.some(n => ver(n))">
                    <x-slot name="heading">Bebidas (ISV)</x-slot>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(9rem,1fr)); gap:.5rem;">
                        @forelse ($this->bebidas as $b)
                            <button type="button" class="pos-mosaico"
                                x-show="ver({{ \Illuminate\Support\Js::from($b['nombre']) }})"
                                wire:click="agregarProducto({{ $b['id'] }})">
                                <span class="pos-mosaico-texto">
                                    <span>{{ $b['nombre'] }}</span>
                                    <span class="pos-mosaico-precio">L. {{ number_format((float) $b['precio'], 2) }}</span>
                                </span>
                            </button>
                        @empty
                            <p style="font-size:.8rem; opacity:.6; grid-column:1/-1;">Sin bebidas cargadas.</p>
                        @endforelse
                    </div>
                </x-filament::section>

                <x-filament::section x-show="filtro === '' || {{ \Illuminate\Support\Js::from(collect($this->extras)->pluck('nombre')) }}.some(n => ver(n))">
                    <x-slot name="heading">Extras</x-slot>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(9rem,1fr)); gap:.5rem;">
                        @forelse ($this->extras as $e)
                            <button type="button" class="pos-mosaico"
                                x-show="ver({{ \Illuminate\Support\Js::from($e['nombre']) }})"
                                wire:click="agregarProducto({{ $e['id'] }})">
                                <span class="pos-mosaico-texto">
                                    <span>{{ $e['nombre'] }}</span>
                                    <span class="pos-mosaico-precio">L. {{ number_format((float) $e['precio'], 2) }}</span>
                                </span>
                            </button>
                        @empty
                            <p style="font-size:.8rem; opacity:.6; grid-column:1/-1;">Sin extras cargados.</p>
                        @endforelse
                    </div>
                </x-filament::section>
            </div>
        </div>

        {{-- ─────────── CARRITO ─────────── --}}
        {{-- Pegajoso (sticky): con el catálogo completo la lista de
             productos es larga; sin esto el cajero pierde de vista el total
             y toda la columna derecha queda en blanco al bajar. --}}
        <div style="position:sticky; top:1rem; align-self:start; max-height:calc(100vh - 2rem); overflow-y:auto;">
            <x-filament::section>
                <x-slot name="heading">
                    <div style="display:flex; align-items:center; justify-content:space-between;">
                        <span>{{ $agregandoAId !== null ? 'Agregando a la cuenta' : 'Venta actual' }}</span>
                        @if (count($carrito))
                            <x-filament::button size="xs" color="danger" outlined wire:click="limpiar">Vaciar</x-filament::button>
                        @endif
                    </div>
                </x-slot>

                {{-- Modo AGREGANDO: el carrito no es una venta nueva, es lo que
                     se le suma a una cuenta que ya está abierta en cocina. --}}
                @if ($agregandoAId !== null)
                    <div style="margin-bottom:.7rem; padding:.55rem .7rem; border:1.5px solid #22c55e; background:rgba(34,197,94,.12); border-radius:.6rem; display:flex; align-items:center; justify-content:space-between; gap:.6rem; flex-wrap:wrap;">
                        <div style="line-height:1.25;">
                            <div style="font-size:.66rem; opacity:.75; text-transform:uppercase; letter-spacing:.04em;">Se le suma a la orden</div>
                            <div style="font-weight:800; font-size:1.05rem; text-transform:uppercase;">{{ $agregandoEtiqueta }}</div>
                        </div>
                        <x-filament::button size="xs" color="gray" outlined wire:click="cancelarAgregar">Cancelar</x-filament::button>
                    </div>
                @endif

                <div style="display:flex; flex-direction:column; gap:.5rem; max-height:20rem; overflow-y:auto;">
                    @forelse ($this->carritoAgrupado as $g)
                        @php($p = $g['principal'])
                        @php($grupo = $p['grupo'] ?? $p['key'])
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:.5rem; padding:.5rem; border:1px solid rgba(128,128,128,.2); border-radius:.5rem;">
                            <div style="flex:1;">
                                {{-- Tocar el platillo reabre el modal con todo precargado y REEMPLAZA
                                     esta línea. Sin ícono ni adorno: se toca y se abre. Solo los
                                     platillos armados traen `seleccion`; el resto (productos sueltos o
                                     líneas de "Anular y corregir") no se editan y no reaccionan. --}}
                                <div @if (isset($p['seleccion']) && is_array($p['seleccion'])) wire:click="editarPlatillo('{{ $grupo }}')" style="font-weight:600; cursor:pointer;" title="Tocá para editar este platillo" @else style="font-weight:600;" @endif>{{ $p['nombre'] }}</div>
                                @if (! empty($p['detalle']))
                                    <div @if (isset($p['seleccion']) && is_array($p['seleccion'])) wire:click="editarPlatillo('{{ $grupo }}')" style="font-size:.72rem; opacity:.7; cursor:pointer;" @else style="font-size:.72rem; opacity:.7;" @endif>{{ implode(', ', $p['detalle']) }}</div>
                                @endif
                                {{-- Nota de la línea: cualquier cosa del carrito puede llevar
                                     su indicación para la cocina, no solo el platillo armado.
                                     Con nota puesta se ve la nota (y tocarla la corrige); sin
                                     nota, un "+ Nota" discreto que no compite con el precio. --}}
                                @if (trim((string) ($p['nota'] ?? '')) !== '')
                                    <button type="button" wire:click="abrirNota('{{ $p['key'] }}')" title="Tocá para cambiar la nota"
                                        style="display:inline-flex; align-items:center; gap:.25rem; margin-top:.25rem; padding:.12rem .4rem; border:1px solid rgba(245,158,11,.45); background:rgba(245,158,11,.12); border-radius:.4rem; color:#f59e0b; font-size:.72rem; font-weight:600; cursor:pointer; text-align:left;">
                                        📝 {{ $p['nota'] }}
                                    </button>
                                @else
                                    <button type="button" wire:click="abrirNota('{{ $p['key'] }}')" title="Indicación para la cocina"
                                        style="margin-top:.2rem; padding:0; border:none; background:none; color:#f59e0b; font-size:.72rem; font-weight:600; cursor:pointer; opacity:.8;">
                                        + Nota
                                    </button>
                                @endif
                                {{-- Extras del platillo, anidados debajo (mismo grupo) --}}
                                @foreach ($g['extras'] as $ex)
                                    <div style="display:flex; justify-content:space-between; align-items:center; gap:.4rem; margin-top:.28rem; padding-left:.45rem; border-left:2px solid #f59e0b; font-size:.75rem;">
                                        <span style="opacity:.9;">+ {{ $ex['nombre'] }}</span>
                                        <span style="display:flex; align-items:center; gap:.35rem; white-space:nowrap;">
                                            L. {{ number_format((float) $ex['precio'] * (int) $ex['cantidad'], 2) }}
                                            <button type="button" wire:click="quitarLinea('{{ $ex['key'] }}')" style="border:none; background:none; color:#ef4444; cursor:pointer; font-weight:700;">×</button>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:.35rem; white-space:nowrap;">
                                <span style="font-weight:700;">L. {{ number_format($g['total'], 2) }}</span>
                                <div style="display:flex; align-items:center; gap:.3rem;">
                                    @if (count($g['extras']) === 0)
                                        <button type="button" wire:click="cambiarCantidad('{{ $p['key'] }}', -1)"
                                            style="width:1.4rem; height:1.4rem; border-radius:.3rem; border:none; cursor:pointer; background:rgba(128,128,128,.2); color:inherit; font-size:1rem; line-height:1;">−</button>
                                        <span style="min-width:1.2rem; text-align:center; font-weight:700;">{{ $p['cantidad'] }}</span>
                                        <button type="button" wire:click="cambiarCantidad('{{ $p['key'] }}', 1)"
                                            style="width:1.4rem; height:1.4rem; border-radius:.3rem; border:none; cursor:pointer; background:rgba(128,128,128,.2); color:inherit; font-size:1rem; line-height:1;">+</button>
                                    @endif
                                    <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" wire:click="quitarGrupo('{{ $grupo }}')" label="Quitar" />
                                </div>
                            </div>
                        </div>
                    @empty
                        <p style="text-align:center; padding:1.5rem 0; opacity:.6; font-size:.9rem;">Aún no hay nada en la venta.</p>
                    @endforelse
                </div>

                <div style="margin-top:1rem; padding-top:.75rem; border-top:1px solid rgba(128,128,128,.25); display:flex; flex-direction:column; gap:.25rem; font-size:.9rem;">
                    @if ($this->resumen['descuento'] > 0)
                        <div style="display:flex; justify-content:space-between; opacity:.75;"><span>Precio normal</span><span>L. {{ number_format($this->resumen['subtotal_lista'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between; color:#16a34a; font-weight:600;"><span>Descuento</span><span>− L. {{ number_format($this->resumen['descuento'], 2) }}</span></div>
                    @endif
                    <div style="display:flex; justify-content:space-between; opacity:.75;"><span>Exento</span><span>L. {{ number_format($this->resumen['exento'], 2) }}</span></div>
                    @if (($this->resumen['exonerado'] ?? 0) > 0)
                        {{-- Compra con OCE: lo que normalmente sería gravado va
                             a exonerado y el ISV queda en cero. Se pinta en
                             ámbar (aviso) para que el cajero no lo pase por
                             alto: el total NO es el de siempre. --}}
                        <div style="display:flex; justify-content:space-between; color:#f59e0b; font-weight:700;"><span>Exonerado (OCE)</span><span>L. {{ number_format($this->resumen['exonerado'], 2) }}</span></div>
                    @else
                        <div style="display:flex; justify-content:space-between; opacity:.75;"><span>Gravado</span><span>L. {{ number_format($this->resumen['gravado'], 2) }}</span></div>
                    @endif
                    <div style="display:flex; justify-content:space-between; opacity:.75;"><span>ISV (15%)</span><span>L. {{ number_format($this->resumen['isv'], 2) }}</span></div>
                    <div style="display:flex; justify-content:space-between; font-size:1.15rem; font-weight:700; padding-top:.25rem;"><span>Total</span><span>L. {{ number_format($this->resumen['total'], 2) }}</span></div>
                </div>

                {{-- Todo lo de dinero es de la CAJA. El mesero arma el pedido y lo
                     manda a cocina; el cliente paga al salir. --}}
                @if ($this->puedeCobrar() && $agregandoAId === null)
                <div style="display:flex; align-items:center; gap:.4rem; margin-top:.75rem; flex-wrap:wrap;">
                    <span style="font-size:.78rem; opacity:.6;">Pago:</span>
                    @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transf.', 'mixto' => 'Mixto'] as $fp => $lbl)
                        <x-filament::button size="xs" :color="$formaPago === $fp ? 'primary' : 'gray'" wire:click="$set('formaPago','{{ $fp }}')">{{ $lbl }}</x-filament::button>
                    @endforeach
                </div>

                @if ($formaPago === 'mixto')
                    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:.4rem; margin-top:.5rem;">
                        @foreach (['mixtoEfectivo' => 'Efectivo', 'mixtoTarjeta' => 'Tarjeta', 'mixtoTransfer' => 'Transf.'] as $campo => $lbl)
                            <div>
                                <label style="display:block; font-size:.72rem; opacity:.6; margin-bottom:.15rem;">{{ $lbl }}</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="number" step="0.01" min="0" wire:model.live.debounce.600ms="{{ $campo }}" placeholder="0.00" />
                                </x-filament::input.wrapper>
                            </div>
                        @endforeach
                    </div>
                    @php($restante = $this->mixtoRestante)
                    <div style="margin-top:.35rem; font-size:.8rem; font-weight:600; color: {{ abs($restante) < 0.01 ? '#16a34a' : ($restante < 0 ? '#dc2626' : '#d97706') }};">
                        @if (abs($restante) < 0.01) ✓ Los montos cuadran con el total
                        @elseif ($restante > 0) Falta L. {{ number_format($restante, 2) }}
                        @else Se pasó por L. {{ number_format(abs($restante), 2) }}
                        @endif
                    </div>
                @endif

                @if ($formaPago === 'transferencia' || ($formaPago === 'mixto' && is_numeric($mixtoTransfer) && (float) $mixtoTransfer > 0))
                    <div style="margin-top:.5rem;">
                        <label style="display:block; font-size:.74rem; opacity:.6; margin-bottom:.2rem;">Banco de la transferencia</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model="banco">
                                <option value="">— Elegí el banco —</option>
                                @foreach (config('empresa.bancos', []) as $b)
                                    <option value="{{ $b }}">{{ $b }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                @endif

                @endif

                <div style="display:flex; flex-direction:column; gap:.5rem; margin-top:.75rem;">
                    @if ($agregandoAId !== null)
                        {{-- Una cuenta abierta se cobra de una sola vez: acá no hay
                             cobro ni pedido nuevo, solo sumar y mandar a cocina. --}}
                        <x-filament::button wire:click="agregarACuenta" color="success" size="lg" style="width:100%;">
                            Agregar a la cuenta
                        </x-filament::button>
                        <x-filament::button wire:click="cancelarAgregar" color="gray" outlined size="lg" style="width:100%;">
                            Cancelar — es un pedido aparte
                        </x-filament::button>
                    @else
                        @if ($this->puedeCobrar())
                            <x-filament::button wire:click="facturarConsumidorFinal" color="primary" size="lg" style="width:100%;">Cobrar y Facturar</x-filament::button>
                            <x-filament::button wire:click="abrirFactura" color="gray" outlined size="lg" style="width:100%;">Factura con RTN</x-filament::button>
                        @endif
                        <x-filament::button wire:click="pagarDespues" color="{{ $this->puedeCobrar() ? 'warning' : 'primary' }}" :outlined="$this->puedeCobrar()" size="lg" style="width:100%;">
                            {{ $this->puedeCobrar() ? 'Pagar después (a cocina)' : 'Mandar a cocina' }}
                        </x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        </div>
    </div>

    {{-- La impresión directa vive en el script global (render hook en AppServiceProvider) --}}


    {{-- ─────────── MODAL CIERRE DE TURNO ─────────── --}}
    {{-- ─────────── MODAL PERSONALIZAR PLATILLO ─────────── --}}
    @if ($personalizando)
        @php($prev = $this->platilloResumen)
        {{-- `cerrando` cierra el modal EN EL NAVEGADOR, sin esperar al servidor.
             Confirmar o cancelar sigue siendo un request, y cada respuesta
             re-renderiza el POS entero (~200 KB): ese viaje se sentía como un
             segundo de modal trabado sobre la pantalla. Ahora el modal se va
             en el mismo toque y el servidor termina su parte por detrás. --}}
        {{-- OJO: acá NO va `x-show`. Al mostrar, Alpine hace
             `style.removeProperty('display')` y se lleva puesto el
             `display:flex` del overlay — el modal deja de centrarse y se va a
             la esquina. Con `:style` se dice explícitamente flex o none. --}}
        <div x-data="{ cerrando: false }" :style="{ display: cerrando ? 'none' : 'flex' }"
            style="position:fixed; inset:0; z-index:50; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.5); padding:1rem;">
            <div style="width:100%; max-width:40rem; max-height:90vh; overflow-y:auto;">
                <x-filament::section>
                    <x-slot name="heading">{{ $platilloEditGrupo ? 'Editar' : 'Personalizar' }}: {{ $platilloNombre }}</x-slot>
                    <x-slot name="description">
                        @php($bebTxt = $platilloBase['bebida'] > 0 ? ' · '.$platilloBase['bebida'].' bebida(s)' : '')
                        Base: {{ $platilloBase['carne'] }} carne · {{ $platilloBase['complemento'] }} complementos{{ $bebTxt }} — L. {{ number_format($platilloPrecio, 2) }}. Cambiá lo que quieras; lo que pase de la base se cobra extra.
                    </x-slot>

                    {{-- Selección actual --}}
                    <div style="margin-bottom:.6rem;">
                        <div style="display:flex; justify-content:space-between; align-items:baseline; font-size:.74rem; margin-bottom:.25rem;">
                            <span style="opacity:.6;">Lleva:</span>
                            <span style="opacity:.75;">Carne {{ $prev['carne'] }}/{{ $platilloBase['carne'] }} · Compl. {{ $prev['complemento'] }}/{{ $platilloBase['complemento'] }}{{ $platilloBase['bebida'] > 0 ? ' · Beb. '.$prev['bebida'].'/'.$platilloBase['bebida'] : '' }}</span>
                        </div>
                        <div style="display:flex; flex-wrap:wrap; gap:.35rem;">
                            @forelse ($platilloSel as $i => $s)
                                @php($esExtra = in_array($i, $prev['extra_indices'], true))
                                <span style="display:inline-flex; align-items:center; gap:.3rem; padding:.2rem .5rem; border:1px solid {{ $esExtra ? '#f59e0b' : 'rgba(128,128,128,.35)' }}; background:{{ $esExtra ? 'rgba(245,158,11,.1)' : 'transparent' }}; border-radius:999px; font-size:.82rem;">
                                    {{ $s['nombre'] }}{{ $esExtra ? ' · extra L.'.number_format((float) $s['precio'], 0) : '' }}
                                    <button type="button" wire:click="platilloQuitar({{ $i }})" style="border:none; background:none; color:#ef4444; cursor:pointer; font-weight:700;">×</button>
                                </span>
                            @empty
                                <span style="opacity:.55; font-size:.82rem;">Nada seleccionado.</span>
                            @endforelse
                        </div>
                    </div>

                    {{-- Agregar / cambiar productos. El buscador filtra EN EL
                         NAVEGADOR (mismo patrón que el buscador grande del menú).
                         Antes iba al servidor en cada tecla y cada respuesta
                         re-renderizaba el POS entero (~200 KB): eso se sentía
                         como que la pantalla se traba al escribir. --}}
                    <div x-data="{
                            q: '',
                            norm(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                            ver(n) { return this.q === '' || this.norm(n).includes(this.norm(this.q)); },
                        }">
                        <div style="border-top:1px solid rgba(128,128,128,.2); padding-top:.5rem;">
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" x-model="q" placeholder="🔍 Buscar producto…" />
                            </x-filament::input.wrapper>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:.5rem; margin-top:.4rem; max-height:32vh; overflow-y:auto;">
                            @foreach (['Proteínas' => $this->proteinas, 'Complementos' => $this->complementos, 'Bebidas' => $this->bebidas] as $titulo => $lista)
                                @if (count($lista))
                                    <div x-show="{{ \Illuminate\Support\Js::from(collect($lista)->pluck('nombre')) }}.some(n => ver(n))">
                                        <div style="font-size:.72rem; opacity:.6; margin-bottom:.2rem;">{{ $titulo }}</div>
                                        <div style="display:flex; flex-wrap:wrap; gap:.3rem;">
                                            @foreach ($lista as $prod)
                                                <button type="button" wire:click="platilloAgregar({{ $prod['id'] }})"
                                                    x-show="ver({{ \Illuminate\Support\Js::from($prod['nombre']) }})"
                                                    style="font-size:.76rem; padding:.25rem .5rem; border-radius:.4rem; border:1px solid rgba(128,128,128,.35); background:transparent; color:inherit; cursor:pointer;">
                                                    {{ $prod['nombre'] }} <span style="opacity:.5;">L.{{ number_format((float) $prod['precio'], 0) }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                            <div x-cloak
                                x-show="q !== '' && ! {{ \Illuminate\Support\Js::from(collect($this->proteinas)->merge($this->complementos)->merge($this->bebidas)->pluck('nombre')) }}.some(n => ver(n))"
                                style="opacity:.55; font-size:.82rem; text-align:center; padding:.5rem;">
                                Sin resultados para “<span x-text="q"></span>”.
                            </div>
                        </div>
                    </div>

                    {{-- Nota --}}
                    <div style="margin-top:.6rem;">
                        <label style="display:block; font-size:.78rem; font-weight:600; margin-bottom:.2rem;">Nota para cocina (opcional)</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="platilloNota" placeholder="Ej: sin cebolla, bien cocido" /></x-filament::input.wrapper>
                    </div>

                    {{-- Resumen de precio --}}
                    <div style="margin-top:.7rem; padding-top:.5rem; border-top:1px solid rgba(128,128,128,.25); display:flex; flex-direction:column; gap:.2rem; font-size:.9rem;">
                        <div style="display:flex; justify-content:space-between; opacity:.8;"><span>Precio base</span><span>L. {{ number_format($platilloPrecio, 2) }}</span></div>
                        @if ($prev['extras'] > 0)
                            <div style="display:flex; justify-content:space-between; color:#16a34a;"><span>Extras ({{ $prev['extras'] }})</span><span>+ L. {{ number_format($prev['precio_extras'], 2) }}</span></div>
                        @endif
                        <div style="display:flex; justify-content:space-between; font-weight:800; font-size:1.05rem;"><span>Total</span><span>L. {{ number_format($prev['total'], 2) }}</span></div>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:.8rem;">
                        <x-filament::button color="gray" x-on:click="cerrando = true; $wire.cancelarPlatillo()">Cancelar</x-filament::button>
                        <x-filament::button color="primary" x-on:click="cerrando = true; $wire.confirmarPlatillo()">{{ $platilloEditGrupo ? 'Guardar cambios' : 'Agregar al carrito' }}</x-filament::button>
                    </div>
                </x-filament::section>
            </div>
        </div>
    @endif

    {{-- ─────────── MODAL NOTA DE UNA LÍNEA ─────────── --}}
    {{-- Cualquier línea del carrito (un platillo armado, una baleada suelta,
         una bebida) puede llevar su indicación para la cocina. Se escribe en
         ALPINE y se manda UNA sola vez al guardar: con wire:model.live el POS
         entero se re-renderiza en cada tecla y el servidor termina pisando lo
         que el cajero está escribiendo. --}}
    @if ($notando)
        {{-- `cerrando`: el cuadrito se va en el mismo toque y el servidor
             guarda por detrás (mismo criterio que el modal del platillo). --}}
        <div wire:key="nota-{{ $notaKey }}"
            x-data="{
                t: @js($notaTexto),
                cerrando: false,
                guardar(v) { this.cerrando = true; this.$wire.guardarNota(v) },
                cerrar() { this.cerrando = true; this.$wire.cerrarNota() },
            }"
            :style="{ display: cerrando ? 'none' : 'flex' }"
            x-on:keydown.escape.window="cerrar()"
            style="position:fixed; inset:0; z-index:50; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.5); padding:1rem;">
            <div style="width:100%; max-width:28rem;">
                <x-filament::section>
                    <x-slot name="heading">Nota para cocina</x-slot>
                    <x-slot name="description">{{ $notaNombre }} — sale impresa en la comanda.</x-slot>

                    <x-filament::input.wrapper>
                        <x-filament::input
                            type="text"
                            x-model="t"
                            maxlength="120"
                            x-init="$nextTick(() => $el.focus())"
                            x-on:keydown.enter.prevent="guardar(t)"
                            placeholder="Ej: sin cebolla, bien cocido" />
                    </x-filament::input.wrapper>

                    {{-- Las de todos los días, a un toque: en hora pico nadie teclea. --}}
                    <div style="display:flex; flex-wrap:wrap; gap:.35rem; margin-top:.6rem;">
                        @foreach ($this->notaSugerencias as $s)
                            <button type="button"
                                x-on:click="t = t.trim() === '' ? @js($s) : t.replace(/[\s,]+$/, '') + ', ' + @js(mb_strtolower($s))"
                                style="font-size:.78rem; padding:.25rem .6rem; border-radius:999px; border:1px solid rgba(245,158,11,.45); background:rgba(245,158,11,.08); color:inherit; cursor:pointer;">
                                {{ $s }}
                            </button>
                        @endforeach
                    </div>

                    <div style="display:flex; align-items:center; gap:.5rem; margin-top:.9rem;">
                        @if (trim($notaTexto) !== '')
                            <x-filament::button color="danger" outlined x-on:click="guardar('')">Quitar nota</x-filament::button>
                        @endif
                        <div style="display:flex; gap:.5rem; margin-left:auto;">
                            <x-filament::button color="gray" x-on:click="cerrar()">Cancelar</x-filament::button>
                            <x-filament::button color="primary" x-on:click="guardar(t)">Guardar nota</x-filament::button>
                        </div>
                    </div>
                </x-filament::section>
            </div>
        </div>
    @endif

    {{-- ─────────── MODAL APERTURA DE TURNO ─────────── --}}
    @if ($mostrarApertura && $this->puedeAbrirTurno())
        <div style="position:fixed; inset:0; z-index:50; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.5); padding:1rem;">
            <div style="width:100%; max-width:26rem;">
                <x-filament::section>
                    <x-slot name="heading">Abrir turno de caja</x-slot>
                    <x-slot name="description">Con cuánto arranca la caja al iniciar el POS.</x-slot>

                    <div style="display:flex; flex-direction:column; gap:.8rem;">
                        <div>
                            <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">Efectivo inicial en caja</label>
                            <x-filament::input.wrapper><x-filament::input type="number" step="0.01" wire:model="fondoInicial" placeholder="0.00" /></x-filament::input.wrapper>
                            <span style="font-size:.7rem; opacity:.6;">El efectivo (vuelto) con que arranca la gaveta.</span>
                        </div>
                        <div>
                            <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">Saldo inicial del terminal POS</label>
                            <x-filament::input.wrapper><x-filament::input type="number" step="0.01" wire:model="fondoTerminal" placeholder="0.00" /></x-filament::input.wrapper>
                            <span style="font-size:.7rem; opacity:.6;">Lo que quedó en el terminal de tarjeta/transferencias sin cortar (si aplica).</span>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:1rem;">
                        <x-filament::button color="gray" wire:click="$set('mostrarApertura', false)">Cancelar</x-filament::button>
                        <x-filament::button color="success" wire:click="abrirTurno">Abrir turno</x-filament::button>
                    </div>
                </x-filament::section>
            </div>
        </div>
    @endif

    {{-- ─────────── MODAL CIERRE DE TURNO ─────────── --}}
    @if ($mostrarCierre)
        @php($rt = $this->resumenTurno)
        <div style="position:fixed; inset:0; z-index:50; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.5); padding:1rem;">
            <div style="width:100%; max-width:30rem;">
                <x-filament::section>
                    <x-slot name="heading">Cerrar turno de caja</x-slot>
                    <x-slot name="description">Conciliá el efectivo antes de cerrar.</x-slot>

                    <div style="display:flex; flex-direction:column; gap:.3rem; font-size:.9rem;">
                        <div style="display:flex; justify-content:space-between;"><span>Ventas del turno</span><span>{{ $rt['ventas'] }}</span></div>
                        <div style="display:flex; justify-content:space-between;"><span>Total vendido</span><span>L. {{ number_format($rt['total'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between; opacity:.75;"><span>· Efectivo</span><span>L. {{ number_format($rt['efectivo'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between; opacity:.75;"><span>· Tarjeta</span><span>L. {{ number_format($rt['tarjeta'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between; opacity:.75;"><span>· Transferencia</span><span>L. {{ number_format($rt['transferencia'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between;"><span>Fondo inicial</span><span>L. {{ number_format($rt['fondo'], 2) }}</span></div>
                        <div style="display:flex; justify-content:space-between; font-weight:700; border-top:1px solid rgba(128,128,128,.25); padding-top:.3rem;"><span>Efectivo esperado en caja</span><span>L. {{ number_format($rt['esperado'], 2) }}</span></div>

                        {{-- Terminal POS: desglose explícito, mismo formato que el efectivo --}}
                        <div style="border-top:1px solid rgba(128,128,128,.25); margin-top:.4rem; padding-top:.4rem;">
                            <div style="font-size:.72rem; font-weight:700; opacity:.55; text-transform:uppercase; letter-spacing:.03em; margin-bottom:.2rem;">Terminal POS</div>
                            <div style="display:flex; justify-content:space-between; opacity:.75;"><span>Saldo inicial del terminal</span><span>L. {{ number_format($rt['terminal_inicial'], 2) }}</span></div>
                            <div style="display:flex; justify-content:space-between; opacity:.75;"><span>+ Tarjeta del turno</span><span>L. {{ number_format($rt['tarjeta'], 2) }}</span></div>
                            <div style="display:flex; justify-content:space-between; opacity:.75;"><span>+ Transferencias del turno</span><span>L. {{ number_format($rt['transferencia'], 2) }}</span></div>
                            <div style="display:flex; justify-content:space-between; font-weight:700; border-top:1px dashed rgba(128,128,128,.25); margin-top:.2rem; padding-top:.2rem;"><span>Nuevo saldo en terminal POS</span><span>L. {{ number_format($rt['terminal_final'], 2) }}</span></div>
                        </div>

                        {{-- Gran total del turno (pedido del cliente): efectivo esperado
                             en caja + nuevo saldo del terminal, todo en un solo número. --}}
                        <div style="display:flex; justify-content:space-between; align-items:center; font-weight:800; font-size:1rem; border:1px solid rgba(34,197,94,.4); background:rgba(34,197,94,.07); border-radius:.5rem; margin-top:.5rem; padding:.5rem .6rem;">
                            <span>Total caja + terminal</span>
                            <span style="color:#16a34a;">L. {{ number_format($rt['esperado'] + $rt['terminal_final'], 2) }}</span>
                        </div>

                        @if (count($rt['tarjeta_banco']) || count($rt['transfer_banco']))
                            <div style="border-top:1px dashed rgba(128,128,128,.25); margin-top:.3rem; padding-top:.3rem;">
                                @foreach ($rt['tarjeta_banco'] as $tb)
                                    <div style="display:flex; justify-content:space-between; opacity:.75; font-size:.82rem;"><span>Tarjeta · {{ $tb['banco'] }}</span><span>L. {{ number_format($tb['total'], 2) }}</span></div>
                                @endforeach
                                @foreach ($rt['transfer_banco'] as $tb)
                                    <div style="display:flex; justify-content:space-between; opacity:.75; font-size:.82rem;"><span>Transf. · {{ $tb['banco'] }}</span><span>L. {{ number_format($tb['total'], 2) }}</span></div>
                                @endforeach
                            </div>
                        @endif

                        @if ($rt['dom_viaje_transfer'] > 0)
                            <div style="display:flex; justify-content:space-between; font-weight:700; color:#f59e0b; border-top:1px dashed rgba(245,158,11,.4); margin-top:.3rem; padding-top:.3rem;">
                                <span>🛵 A pagar a repartidores (viajes a domicilio)</span><span>L. {{ number_format($rt['dom_viaje_transfer'], 2) }}</span>
                            </div>
                        @endif
                    </div>

                    <div style="margin-top:1rem;">
                        <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">Efectivo contado *</label>
                        <x-filament::input.wrapper><x-filament::input type="number" step="0.01" wire:model="efectivoContado" placeholder="0.00" /></x-filament::input.wrapper>
                        <label style="display:block; font-size:.8rem; font-weight:600; margin:.6rem 0 .25rem;">Notas (opcional)</label>
                        <x-filament::input.wrapper><x-filament::input type="text" wire:model="notasCierre" placeholder="Observaciones del turno" /></x-filament::input.wrapper>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:1rem;">
                        <x-filament::button color="gray" wire:click="$set('mostrarCierre', false)">Cancelar</x-filament::button>
                        <x-filament::button color="danger" wire:click="confirmarCierre">Cerrar turno</x-filament::button>
                    </div>
                </x-filament::section>
            </div>
        </div>
    @endif

    {{-- ─────────── MODAL FACTURA ─────────── --}}
    @if ($mostrarFactura)
        <div style="position:fixed; inset:0; z-index:50; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.5); padding:1rem;">
            <div style="width:100%; max-width:28rem;">
                <x-filament::section>
                    <x-slot name="heading">Emitir factura SAR</x-slot>
                    <x-slot name="description">Total a facturar: L. {{ number_format($this->totalModal, 2) }}</x-slot>

                    <div style="display:flex; flex-direction:column; gap:.75rem;">
                        {{-- Con orden de compra el cliente paga MENOS: el precio
                             de menú trae el ISV adentro y la OCE dispensa ese
                             impuesto. Se avisa fuerte y arriba porque es plata:
                             el cajero tiene que cobrar el total nuevo. --}}
                        @if ($this->exonerando)
                            @php($isvFuera = $this->isvExonerado)
                            <div style="border:1.5px solid #f59e0b; background:#f59e0b1a; border-radius:.6rem; padding:.55rem .7rem;">
                                <div style="font-size:.7rem; text-transform:uppercase; letter-spacing:.04em; opacity:.75;">Compra exonerada</div>
                                <div style="font-weight:800;">No se cobra ISV</div>
                                @if ($isvFuera > 0)
                                    <div style="font-size:.8rem;">
                                        Se le quitan L. {{ number_format($isvFuera, 2) }} de impuesto ·
                                        cobrá <strong>L. {{ number_format($this->totalModal, 2) }}</strong>
                                    </div>
                                @endif
                                <div style="font-size:.75rem; opacity:.75; margin-top:.2rem;">
                                    Quedate con la orden de compra: es el respaldo de esta factura.
                                </div>
                            </div>
                        @endif

                        <div>
                            <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">RTN del cliente</label>
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model.live.debounce.500ms="rtnInput" maxlength="14" placeholder="08011985012345" />
                            </x-filament::input.wrapper>
                        </div>
                        <div style="position:relative;">
                            <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">Nombre / Razón social</label>
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model.live.debounce.700ms="nombreInput" placeholder="Empezá a escribir el nombre…" style="text-transform:uppercase;" />
                            </x-filament::input.wrapper>

                            @if (count($sugerencias))
                                <div class="pos-sugerencias">
                                    @foreach ($sugerencias as $s)
                                        <button type="button" wire:click="elegirCliente('{{ $s['rtn'] }}', @js($s['nombre']))"
                                            style="display:block; width:100%; text-align:left; padding:.5rem .6rem; background:none; border:none; cursor:pointer; border-bottom:1px solid rgba(128,128,128,.15);">
                                            <span style="font-weight:600;">{{ $s['nombre'] }}</span>
                                            <span style="display:block; font-size:.72rem; opacity:.7;">RTN: {{ $s['rtn'] }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        {{-- Cuenta prepago: se detecta SOLA por el RTN. La caja no
                             tiene que buscarla en ningún lado ni acordarse de que
                             esa empresa dejó dinero adelantado. --}}
                        @php($cuentaSaldo = $this->cuentaSaldo)
                        @if ($cuentaSaldo !== null)
                            {{-- Tres estados: alcanza con el saldo (verde), alcanza
                                 usando el crédito y la cuenta queda en rojo (ámbar, hay
                                 que decírselo al cliente en el momento), o se pasa del
                                 tope y no se puede cargar acá. --}}
                            @php($alcanza = $cuentaSaldo->alcanzaPara($this->totalModal))
                            @php($quedaEn = round((float) $cuentaSaldo->saldo - $this->totalModal, 2))
                            @php($entraAlCredito = $alcanza && $quedaEn < 0)
                            @php($color = ! $alcanza || $entraAlCredito ? '#f59e0b' : '#22c55e')
                            <div style="border:1.5px solid {{ $color }}; background:{{ $color }}1a; border-radius:.6rem; padding:.55rem .7rem;">
                                <div style="font-size:.7rem; text-transform:uppercase; letter-spacing:.04em; opacity:.75;">Cuenta prepago</div>
                                <div style="font-weight:800;">{{ $cuentaSaldo->nombre }}</div>
                                <div style="font-size:.8rem;">
                                    Saldo L. {{ number_format((float) $cuentaSaldo->saldo, 2) }}
                                    @if ($cuentaSaldo->permite_credito)
                                        · Con crédito L. {{ number_format($cuentaSaldo->disponible(), 2) }}
                                    @endif
                                </div>
                                @if ($formaPago === 'saldo')
                                    <div style="font-size:.78rem; font-weight:800; margin-top:.2rem;">
                                        ✓ Se descuenta de esta cuenta · sale NOTA DE CONSUMO, no factura
                                    </div>
                                @endif
                                @if ($entraAlCredito)
                                    <div style="font-size:.78rem; color:#f59e0b; font-weight:700; margin-top:.2rem;">
                                        Usa el crédito y queda en rojo L. {{ number_format(abs($quedaEn), 2) }} — avisale al cliente.
                                    </div>
                                @elseif (! $alcanza)
                                    <div style="font-size:.75rem; color:#f59e0b; font-weight:700; margin-top:.2rem;">
                                        Se pasa del tope de crédito — cobrala de otra forma o registrá un depósito.
                                    </div>
                                @endif
                            </div>
                        @endif

                        {{-- Forma de pago de la factura (efectivo / tarjeta / transferencia) --}}
                        <div>
                            <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">Forma de pago</label>
                            <div style="display:flex; gap:.4rem; flex-wrap:wrap;">
                                @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transf.', 'mixto' => 'Mixto'] as $fp => $lbl)
                                    <x-filament::button size="sm" :color="$formaPago === $fp ? 'primary' : 'gray'" wire:click="$set('formaPago','{{ $fp }}')">{{ $lbl }}</x-filament::button>
                                @endforeach
                                {{-- "Saldo" solo aparece si hay cuenta Y alcanza (con su
                                     crédito): un botón que al tocarlo va a fallar es peor
                                     que no tenerlo.
                                     OJO: "Saldo" no es una forma de pago de esta factura —
                                     es cargar a la cuenta, que ya se facturó al depositar. --}}
                                @if ($cuentaSaldo !== null && $cuentaSaldo->alcanzaPara($this->totalModal))
                                    <x-filament::button size="sm" :color="$formaPago === 'saldo' ? 'success' : 'gray'" wire:click="$set('formaPago','saldo')">
                                        Saldo
                                    </x-filament::button>
                                @endif
                            </div>
                            @if ($formaPago === 'mixto')
                                <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:.4rem; margin-top:.5rem;">
                                    @foreach (['mixtoEfectivo' => 'Efectivo', 'mixtoTarjeta' => 'Tarjeta', 'mixtoTransfer' => 'Transf.'] as $campo => $lbl)
                                        <div>
                                            <label style="display:block; font-size:.72rem; opacity:.6; margin-bottom:.15rem;">{{ $lbl }}</label>
                                            <x-filament::input.wrapper>
                                                <x-filament::input type="number" step="0.01" min="0" wire:model.live.debounce.600ms="{{ $campo }}" placeholder="0.00" />
                                            </x-filament::input.wrapper>
                                        </div>
                                    @endforeach
                                </div>
                                @php($restanteModal = $this->mixtoRestante)
                                <div style="margin-top:.35rem; font-size:.8rem; font-weight:600; color: {{ abs($restanteModal) < 0.01 ? '#16a34a' : ($restanteModal < 0 ? '#dc2626' : '#d97706') }};">
                                    @if (abs($restanteModal) < 0.01) ✓ Los montos cuadran con el total (L. {{ number_format($this->totalModal, 2) }})
                                    @elseif ($restanteModal > 0) Falta L. {{ number_format($restanteModal, 2) }} de L. {{ number_format($this->totalModal, 2) }}
                                    @else Se pasó por L. {{ number_format(abs($restanteModal), 2) }}
                                    @endif
                                </div>
                            @endif
                            @if ($formaPago === 'transferencia' || ($formaPago === 'mixto' && is_numeric($mixtoTransfer) && (float) $mixtoTransfer > 0))
                                <div style="margin-top:.5rem;">
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select wire:model="banco">
                                            <option value="">— Banco de la transferencia —</option>
                                            @foreach (config('empresa.bancos', []) as $b)
                                                <option value="{{ $b }}">{{ $b }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </div>
                            @endif
                        </div>
                        <label style="display:flex; align-items:center; gap:.5rem; cursor:pointer; padding:.5rem; border:1px solid rgba(128,128,128,.25); border-radius:.5rem;">
                            <input type="checkbox" wire:model="facturaDetallada" style="width:1.1rem; height:1.1rem;" />
                            <span style="font-size:.85rem;">Detallar productos en la factura<br><span style="font-size:.72rem; opacity:.65;">Si no, se factura como “Alimentación”</span></span>
                        </label>

                        {{-- ───── Compra exonerada (PAMEH) ─────
                             Solo cuando el cliente llega con su Orden de Compra
                             Exenta en papel (PMA, embajadas, ONGs con convenio).
                             Como es la excepción y no la regla, nace CERRADO: la
                             caja de todos los días no lo ve. Abrir y cerrar es
                             puro navegador — un wire:click acá costaría
                             re-renderizar el POS entero (~200 KB). Si viene
                             precargado desde “Anular y corregir”, nace abierto
                             para que no se pierda de vista.
                             OJO: el div interno NO lleva `display` en el style;
                             x-show al mostrar borra esa propiedad y lo dejaría
                             descolocado (misma trampa del overlay centrado). --}}
                        @php($exoneradaAbierta = $ordenCompraInput !== '' || $constanciaExoneradoInput !== '')
                        <div x-data="{ abierto: {{ $exoneradaAbierta ? 'true' : 'false' }} }"
                             style="border:1px solid rgba(128,128,128,.25); border-radius:.5rem; overflow:hidden;">
                            <button type="button" x-on:click="abierto = ! abierto"
                                    style="width:100%; display:flex; align-items:center; justify-content:space-between; gap:.5rem; padding:.5rem; background:none; border:none; color:inherit; cursor:pointer; text-align:left; font:inherit;">
                                <span style="font-size:.85rem; font-weight:600;">
                                    Compra exonerada
                                    <span style="display:block; font-size:.72rem; font-weight:400; opacity:.65;">Solo si el cliente trae orden de compra exenta</span>
                                </span>
                                <span x-text="abierto ? '−' : '+'" style="font-size:1.15rem; font-weight:700; opacity:.55;">+</span>
                            </button>
                            <div x-show="abierto" style="padding:0 .5rem .5rem;{{ $exoneradaAbierta ? '' : ' display:none;' }}">
                                <label style="display:block; font-size:.8rem; font-weight:600; margin-bottom:.25rem;">N.° de orden de compra exenta</label>
                                <x-filament::input.wrapper>
                                    {{-- .live a propósito: este número ES lo que
                                         exonera, así que al escribirlo tiene que
                                         recalcularse el total del modal. Debounce
                                         alto porque cada request re-renderiza el
                                         POS entero. NUNCA reasignar esta propiedad
                                         desde el servidor (las mayúsculas van por
                                         CSS y se normalizan al guardar). --}}
                                    <x-filament::input type="text" wire:model.live.debounce.700ms="ordenCompraInput" maxlength="40" placeholder="OC2026186452" style="text-transform:uppercase;" />
                                </x-filament::input.wrapper>
                                <label style="display:block; font-size:.8rem; font-weight:600; margin:.6rem 0 .25rem;">N.° de constancia de exonerado</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model="constanciaExoneradoInput" maxlength="40" placeholder="Opcional" style="text-transform:uppercase;" />
                                </x-filament::input.wrapper>
                                <div style="font-size:.72rem; opacity:.65; margin-top:.45rem;">
                                    Se imprimen en la factura. Vacíos, sale “N/A” y se cobra normal.
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:.5rem;">
                            <x-filament::button color="gray" wire:click="cerrarModalFactura">Cancelar</x-filament::button>
                            <x-filament::button color="primary" wire:click="emitirFactura">Emitir factura</x-filament::button>
                        </div>
                    </div>
                </x-filament::section>
            </div>
        </div>
    @endif
    </div>
</x-filament-panels::page>
