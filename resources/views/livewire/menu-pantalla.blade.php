{{-- wire:poll: la pantalla se refresca sola cada 15s — al guardar el Menú del Día
     en el admin, la TV lo refleja sin tocar nada (es otro dispositivo, así que un
     evento Livewire no la alcanzaría; el poll es el mismo patrón del listado POS). --}}
{{-- El bloqueo se maneja con una clase en <html> (ver el layout), no con
     x-show: Livewire re-agregaba x-cloak en cada refresco y la barra y el
     candado parpadeaban. --}}
<div wire:poll.10s
    x-data="{
        toggle() {
            const bloqueada = ! document.documentElement.classList.contains('pantalla-bloqueada');
            document.documentElement.classList.toggle('pantalla-bloqueada', bloqueada);
            localStorage.setItem('menu_locked', bloqueada ? '1' : '0');
            window.dispatchEvent(new Event('resize')); // reajustar: cambió el alto útil
        }
    }"
    x-init="$nextTick(() => { let s = localStorage.getItem('menu_servicio'); if (s) $wire.setServicio(parseInt(s)); })">

    {{-- Barra de control (la oculta el CSS cuando la pantalla está bloqueada) --}}
    <div class="bar">
        <span style="font-weight:800;">{{ $empresa['nombre'] }}</span>
        @foreach ($servicios as $s)
            <button class="btn {{ $servicioId === $s['id'] ? 'on' : '' }}"
                wire:click="setServicio({{ $s['id'] }})"
                x-on:click="localStorage.setItem('menu_servicio', {{ $s['id'] }})">
                {{ $s['nombre'] }}
            </button>
        @endforeach
        <span class="sp"></span>
        <button class="btn lock" x-on:click="toggle()">🔒 Bloquear pantalla</button>
    </div>

    {{-- Aviso de que el menú sigue más abajo (solo si no entra completo).
         Lo muestra/oculta el script de ajuste del layout; al tocarlo, baja. --}}
    <button type="button" class="mas-abajo"
        onclick="window.scrollBy({ top: window.innerHeight * 0.8, behavior: 'smooth' })">
        Hay más menú ⌄
    </button>

    {{-- Botón discreto para desbloquear --}}
    <button class="unlock" x-on:click="toggle()" title="Desbloquear">🔓</button>

    {{-- Temporada navideña (1 nov – 6 ene, ver MenuPantalla::esTemporadaNavidad).
         La nieve es fixed y va FUERA de .board: no ocupa lugar ni entra en el
         ajuste al alto. Posiciones y ritmos fijos (sin random) para que cada
         refresco de Livewire no la redibuje. --}}
    @if ($navidad)
        <div class="nieve" aria-hidden="true">
            @foreach (range(0, 27) as $i)
                @php($dur = 11 + ($i * 5) % 9)
                @php($ret = ($i * 13) % 20)
                <span style="left: {{ ($i * 37 + 11) % 100 }}%; font-size: {{ 1.6 + (($i * 7) % 5) * 0.5 }}vw; -webkit-animation-duration: {{ $dur }}s; animation-duration: {{ $dur }}s; -webkit-animation-delay: -{{ $ret }}s; animation-delay: -{{ $ret }}s;">&#10052;&#xFE0E;</span>
            @endforeach
        </div>
        {{-- Marco de bastón de caramelo en los bordes de la pantalla. Fixed y
             fuera de .board: no ocupa lugar ni entra en el ajuste al alto. --}}
        <div class="marco-baston" aria-hidden="true"><i class="izq"></i><i class="der"></i><i class="abajo"></i></div>
    @endif

    {{-- Menú formato flyer, vertical para pantalla tótem (0.70 x 1.90) --}}
    <div class="board {{ $navidad ? 'navidad' : '' }}">
        @if ($navidad)
            {{-- Guirnalda de luces sobre el logo. --}}
            <div class="luces" aria-hidden="true">@for ($i = 0; $i < 16; $i++)<i></i>@endfor</div>
        @endif

        <div class="head {{ $bebidas->isNotEmpty() ? 'sin-linea' : '' }}">
            @if ($navidad)
                @include('livewire.navidad.esferas')
            @endif
            @if ($logoUrl && $navidad)
                {{-- En navidad la moneda gira DENTRO de una corona quieta. Cada cara
                     es un círculo que recorta el emblema redondo del logo. --}}
                <div class="corona-logo">
                    @include('livewire.navidad.corona')
                    <div class="moneda moneda-corona">
                        <div class="cara"><img src="{{ $logoUrl }}" alt="logo"></div>
                        <div class="cara reverso" aria-hidden="true"><img src="{{ $logoUrl }}" alt=""></div>
                    </div>
                </div>
            @elseif ($logoUrl)
                {{-- Dos caras para que el giro de moneda nunca muestre el logo en espejo --}}
                <div class="moneda">
                    <img src="{{ $logoUrl }}" alt="logo">
                    <img src="{{ $logoUrl }}" alt="" class="reverso" aria-hidden="true">
                </div>
            @endif
            <div class="titulo">{{ $empresa['nombre'] }}</div>
            @if ($navidad)
                <div class="fiestas">@include('livewire.navidad.icono', ['icono' => 'estrella'])¡Felices Fiestas!@include('livewire.navidad.icono', ['icono' => 'estrella', 'retraso' => -0.8])</div>
            @endif
            <div class="sub">🟡 Menú {{ ucfirst($fecha) }}@if ($servicioNombre)<span class="servicio">{{ mb_strtoupper($servicioNombre) }}</span>@endif</div>
        </div>

        {{-- Cinta de bebidas en movimiento (marquee). La velocidad escala con la
             cantidad de bebidas para que se lea igual con 5 que con 40. wire:ignore
             NO hace falta: si el menú no cambió, Livewire no toca el DOM y la
             animación sigue corriendo entre polls. --}}
        @if ($bebidas->isNotEmpty())
            <div class="cinta">
                <div class="cinta-track" style="animation-duration: {{ max(18, $bebidas->count() * 3) }}s;">
                    @foreach ([0, 1] as $copia)
                        <span class="cinta-grupo">
                            @foreach ($bebidas as $b)
                                <span class="cinta-item">{{ mb_strtoupper($b->nombre) }}<span class="precio">L.{{ number_format((float) $b->precio, 0) }}</span></span>
                                @if ($navidad)<span class="cinta-sep sep-navidad">@include('livewire.navidad.icono', ['icono' => $loop->even ? 'baston' : 'estrella-cinta'])</span>@else<span class="cinta-sep">●</span>@endif
                            @endforeach
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($navidad)
            {{-- Franja de bastón de caramelo bajo la cinta. --}}
            <div class="baston" aria-hidden="true"></div>
        @endif

        {{-- Porciones individuales: pegado a la cinta de bebidas, arriba de todo
             el menú. Es lo primero que pregunta quien no quiere el combo. --}}
        @if (count($individuales))
            @if ($navidad)
                {{-- Precios en rojo. La línea se escapa ANTES de envolver cada
                     "L.xx" en su span: nunca se imprime texto sin escapar.
                     Va en una sola línea a propósito: en esta vista un bloque
                     php de varias líneas se tragaría los de la nieve de arriba. --}}
                @php($lineaPorciones = preg_replace('/L\.\d+(?:\.\d{1,2})?/u', '<span class="rojo">$0</span>', e(implode(', ', $individuales))))
                <div class="precios precios-navidad">
                    @include('livewire.navidad.nieve-encima')
                    @include('livewire.navidad.mono')
                    <span class="precios-texto">@include('livewire.navidad.icono', ['icono' => 'regalo'])<span class="rojo">PORCIONES INDIVIDUALES:</span> {!! $lineaPorciones !!}</span>
                </div>
            @else
                <div class="precios">⚜️ PORCIONES INDIVIDUALES: {{ implode(', ', $individuales) }}</div>
            @endif
        @endif

        {{-- Plato del día: justo debajo de las porciones individuales.
             Es lo que la cocina quiere empujar hoy, así que se lee antes que
             nada; los platillos permanentes siguen abajo con los combos. --}}
        @php($platosDelDia = $combosEspeciales->where('del_dia', true))
        @php($platillos = $combosEspeciales->where('del_dia', false))

        @if ($platosDelDia->isNotEmpty())
            <div class="plato-dia">
                <div class="titulo-dia">🍽️ PLATO DEL DÍA</div>
                @foreach ($platosDelDia as $ce)
                    {{-- Sin precio: en la TV el plato del día se anuncia, se cobra
                         en caja. Mostrarlo obligaba a mantener dos números iguales
                         y confundía con los precios de los combos de abajo. --}}
                    <div class="nombre">
                        {{ mb_strtoupper($ce['nombre']) }}
                        @if ($ce['desglose'])<span class="desglose">{{ $ce['desglose'] }}</span>@endif
                        @if ($ce['nota'])<span class="nota">{{ $ce['nota'] }}</span>@endif
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Proteínas del día --}}
        @forelse ($proteinas as $p)
            <div class="item"><span class="ck{{ $navidad && $loop->even ? ' ck-rojo' : '' }}">✔</span><span>{{ $p->nombre }}</span></div>
        @empty
            <div class="item"><span>No hay menú cargado para {{ $servicioNombre ? mb_strtoupper($servicioNombre) : 'este servicio' }}.</span></div>
        @endforelse

        {{-- Complementos --}}
        @if ($complementos->isNotEmpty())
            <div class="complementos-bloque">
                @if ($navidad)
                    <div class="seccion titulo-navidad">@include('livewire.navidad.icono', ['icono' => 'acebo'])<span>COMPLEMENTOS</span><span class="linea-navidad"></span></div>
                @else
                    <div class="seccion">📒 COMPLEMENTOS</div>
                @endif
                @foreach ($complementos as $c)
                    <div class="item"><span class="ck{{ $navidad && $loop->even ? ' ck-rojo' : '' }}">✔</span><span>{{ $c->nombre }}</span></div>
                @endforeach
                @if ($galleta)
                    @include('livewire.navidad.galleta')
                @endif
            </div>
        @endif

        {{-- Combos --}}
        @if (count($combos))
            @if ($navidad)
                <div class="combo-h titulo-navidad">@include('livewire.navidad.icono', ['icono' => 'arbol'])<span>PRECIOS EN DESCUENTO</span><span class="linea-navidad"></span></div>
                @foreach ($combos as $combo)
                    {{-- "POLLO Ó CERDO + 2 COMPLEMENTOS L.100.00" → nombre, puntos guía, precio. --}}
                    @php($tienePrecio = str_contains($combo, ' L.'))
                    <div class="combo combo-navidad"><span>{{ $tienePrecio ? \Illuminate\Support\Str::beforeLast($combo, ' L.') : $combo }}</span>@if ($tienePrecio)<span class="guia"></span><span class="rojo">L.{{ \Illuminate\Support\Str::afterLast($combo, ' L.') }}</span>@endif</div>
                @endforeach
            @else
                <div class="combo-h">🟢 PRECIOS EN DESCUENTO</div>
                @foreach ($combos as $combo)
                    <div class="combo">{{ $combo }}</div>
                @endforeach
            @endif
        @endif

        {{-- Aviso de alergias: justo después de PRECIOS EN DESCUENTO (pedido de
             Mauricio, 2026-11-11), donde se termina de decidir el pedido. --}}
        <div class="alergias{{ $navidad ? ' alergias-navidad' : '' }}" role="note">
            @if ($navidad)
                @include('livewire.navidad.nieve-encima')
            @endif
            <span class="icono" aria-hidden="true">⚠️</span>
            <span class="texto">
                <strong>¿ES ALÉRGICO A ALGÚN ALIMENTO?</strong>
                <span>Favor de reportarlo al hacer su pedido.</span>
            </span>
        </div>

        {{-- Platillos completos (con nombre y precio fijo). El plato del día
             ya salió arriba; acá solo van los permanentes. --}}
        @if ($platillos->isNotEmpty())
            @if ($navidad)
                <div class="combo-h titulo-navidad">@include('livewire.navidad.icono', ['icono' => 'regalo-titulo'])<span>PLATILLOS COMPLETOS</span><span class="linea-navidad"></span></div>
            @else
                <div class="combo-h">⭐ PLATILLOS COMPLETOS</div>
            @endif
            @foreach ($platillos as $ce)
                <div class="combo">
                    {{ mb_strtoupper($ce['nombre']) }} L.{{ number_format($ce['precio'], 2) }}
                    @if ($ce['desglose'])<span style="display:block; font-size:calc(2.6vw * var(--esc)); font-weight:500; opacity:.75;">{{ $ce['desglose'] }}</span>@endif
                </div>
            @endforeach
        @endif

        {{-- Contacto al pie --}}

        <div class="pie-wrap">
            @if ($empresa['telefono'])<div class="pie">📲 {{ $empresa['telefono'] }}</div>@endif
            @if ($empresa['formas_pago_texto'])<div class="pie">💳 {{ $empresa['formas_pago_texto'] }}</div>@endif
            @if ($empresa['direccion'])<div class="pie">📍 {{ $empresa['direccion'] }}</div>@endif
            @if ($empresa['horario'])<div class="pie">🕐 {{ $empresa['horario'] }}</div>@endif
            @if ($navidad)
                @include('livewire.navidad.arbol-pie')
            @endif
        </div>
    </div>
</div>
