{{-- Iconos navideños de la pantalla /menu. SVG en línea (nada que descargar)
     y sin emojis: en los navegadores viejos de las TVs un emoji puede salir
     como cuadrito. Tamaños por clase en el layout (calc(Xvw * var(--esc))). --}}
@switch($icono)
    @case('acebo')
        <svg class="ico-titulo" viewBox="0 0 34 28" aria-hidden="true"><ellipse cx="11" cy="17" rx="10" ry="5" transform="rotate(-25 11 17)" fill="#1f6b44"></ellipse><ellipse cx="23" cy="17" rx="10" ry="5" transform="rotate(25 23 17)" fill="#2e8653"></ellipse><circle cx="14" cy="10" r="3.4" fill="#c8202c"></circle><circle cx="20" cy="10" r="3.4" fill="#c8202c"></circle><circle cx="17" cy="5.5" r="3.4" fill="#d42a35"></circle></svg>
        @break
    @case('arbol')
        <svg class="ico-titulo" viewBox="0 0 28 30" aria-hidden="true"><path class="tw" d="M14 1l1.3 2.7 3 .4-2.2 2 .6 3L14 7.7 11.3 9.1l.6-3-2.2-2 3-.4z" fill="#f2b632"></path><polygon points="14,8 6,17 10,17 4,25 24,25 18,17 22,17" fill="#1f9d3a"></polygon><rect x="12" y="25" width="4" height="4" fill="#8a5a2b"></rect></svg>
        @break
    @case('regalo-titulo')
        <svg class="ico-titulo" viewBox="0 0 28 28" aria-hidden="true"><rect x="4" y="12" width="20" height="14" rx="1.5" fill="#d32f2f"></rect><rect x="2.5" y="8" width="23" height="5" rx="1" fill="#e53935"></rect><rect x="12" y="8" width="4" height="18" fill="#ffd54f"></rect><path d="M14 8c-2-4-7-4.5-6.5-1.5S14 8 14 8c2-4 7-4.5 6.5-1.5S14 8 14 8" fill="none" stroke="#ffd54f" stroke-width="2"></path></svg>
        @break
    @case('regalo')
        <svg class="ico-regalo" viewBox="0 0 28 28" fill="none" stroke="#c62828" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="12" width="20" height="13" rx="1.5"></rect><rect x="2.5" y="8" width="23" height="4.5" rx="1"></rect><path d="M14 8v17"></path><path d="M14 8c-2-4-7-4.5-6.5-1.5S14 8 14 8c2-4 7-4.5 6.5-1.5S14 8 14 8"></path></svg>
        @break
    @case('estrella')
        <svg class="ico-estrella tw" viewBox="0 0 24 24" aria-hidden="true" @if (! empty($retraso)) style="-webkit-animation-delay: {{ $retraso }}s; animation-delay: {{ $retraso }}s;" @endif><path d="M12 1l2.6 8.4L23 12l-8.4 2.6L12 23l-2.6-8.4L1 12l8.4-2.6z" fill="#f2b632"></path></svg>
        @break
    @case('estrella-cinta')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 1l2.6 8.4L23 12l-8.4 2.6L12 23l-2.6-8.4L1 12l8.4-2.6z" fill="#ffe27a"></path></svg>
        @break
    @case('baston')
        <svg class="ico-baston" viewBox="0 0 14 22" aria-hidden="true"><path d="M4 21V7a4.5 4.5 0 0 1 9 0v2" fill="none" stroke="#fff" stroke-width="3.4" stroke-linecap="round"></path><path d="M4 21V7a4.5 4.5 0 0 1 9 0v2" fill="none" stroke="#d32f2f" stroke-width="3.4" stroke-dasharray="2.5 2.5"></path></svg>
        @break
@endswitch
