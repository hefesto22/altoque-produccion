<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Menú del día — {{ config('app.name') }}</title>
    <script>
        // Antes de pintar: si la pantalla quedó bloqueada, que no se vea la
        // barra ni un fotograma. (Sustituye al x-cloak, que parpadeaba.)
        document.documentElement.classList.toggle(
            'pantalla-bloqueada',
            localStorage.getItem('menu_locked') === '1',
        );
    </script>
    @livewireStyles
    <style>
        * { box-sizing: border-box; }
        [x-cloak] { display: none !important; }
        html, body { margin: 0; padding: 0; height: 100%; background: #fff; color: #111; font-family: 'Segoe UI', system-ui, sans-serif; }

        /* Pantalla VERTICAL (tótem). Una sola columna a todo lo alto. */
        /* --esc: factor de ajuste que calcula el script del pie para que el
           menú SIEMPRE quepa en la pantalla (en una TV nadie hace scroll).
           Vale 1 si el JS no corre, así el diseño queda igual que siempre.
           Vive en <html> A PROPÓSITO: Livewire nunca morfea ese elemento. Cuando
           estaba en .board, cada refresco de 10 s le borraba el estilo, el menú
           saltaba a tamaño 1 por un instante y se veía como un parpadeo. */
        :root { --esc: 1; }
        .board { min-height: 100vh; display: flex; flex-direction: column; padding: 2.5vw 4vw 5vw; }
        .head { text-align: center; border-bottom: 4px solid #1f9d3a; padding-bottom: 1.5vw; margin-bottom: 2vw;
            -webkit-perspective: 900px; perspective: 900px; }
        .head img { max-height: calc(18vw * var(--esc)); max-width: 60%; width: auto; margin-bottom: 1vw; }

        /* Logo tipo MONEDA: descansa de frente y da una vuelta completa sobre
           su eje cada 6s. El giro ocupa el último 30% del ciclo (~1.8s) — se
           lee como el volteo de una moneda y no como un trompo mareador en una
           pantalla encendida todo el día.
           Son DOS copias del logo (cara y reverso, la de atrás pre-rotada
           180°) con backface-visibility: hidden. Sin eso, media vuelta se
           vería el logo en espejo, que parece un error de la pantalla. */
        /* Los navegadores de las TVs (Tizen / webOS / Android TV) son forks
           viejos de WebKit: sin los prefijos -webkit- ignoran el 3D y el
           logo se queda quieto, aunque en la computadora gire perfecto. */
        .moneda { position: relative; display: inline-block;
            -webkit-transform-style: preserve-3d; transform-style: preserve-3d;
            margin-bottom: 1vw;
            -webkit-animation: logo-moneda 6s ease-in-out infinite;
            animation: logo-moneda 6s ease-in-out infinite; }
        /* max-width en vw, NO en %: dentro de un inline-block el porcentaje se
           resuelve contra un ancho que depende de la propia imagen y el logo
           colapsa a 0 (queda invisible). */
        .moneda img { max-height: calc(18vw * var(--esc)); max-width: 60vw; width: auto; margin-bottom: 0;
            -webkit-backface-visibility: hidden; backface-visibility: hidden; display: block; }
        .moneda .reverso { position: absolute; top: 0; left: 0; width: 100%; height: 100%; max-height: none; max-width: none;
            -webkit-transform: rotateY(180deg); transform: rotateY(180deg); }
        @-webkit-keyframes logo-moneda { 0%, 70% { -webkit-transform: rotateY(0deg); } 100% { -webkit-transform: rotateY(360deg); } }
        @keyframes logo-moneda { 0%, 70% { -webkit-transform: rotateY(0deg); transform: rotateY(0deg); } 100% { -webkit-transform: rotateY(360deg); transform: rotateY(360deg); } }
        @media (prefers-reduced-motion: reduce) { .moneda { animation: none; } }
        .head .titulo { font-size: calc(5.5vw * var(--esc)); font-weight: 800; line-height: 1.1; }
        .head .sub { font-size: calc(3vw * var(--esc)); color: #444; margin-top: .5vw; }
        /* Servicio que se está mostrando: sin esto, con la pantalla bloqueada
           no hay manera de saber si es Desayuno, Almuerzo o Cena. */
        .head .sub .servicio { display: inline-block; margin-left: .8vw; padding: .15vw 1.2vw; border-radius: 999px;
            background: #1f9d3a; color: #fff; font-weight: 800; letter-spacing: .03em; }

        .seccion { font-size: calc(4.4vw * var(--esc)); font-weight: 800; margin: calc(2vw * var(--esc)) 0 calc(.8vw * var(--esc)); color: #1f9d3a; }
        .item { display: flex; align-items: flex-start; gap: 1.2vw; font-size: calc(4vw * var(--esc)); line-height: 1.4; }
        .item .ck { color: #1f9d3a; font-weight: 900; }
        .precios { font-size: calc(3.8vw * var(--esc)); font-weight: 800; margin-top: calc(2vw * var(--esc)); background: #fff8e1; padding: 1.5vw 2vw; border-radius: 1.5vw; }
        .combo-h { font-size: calc(4.4vw * var(--esc)); font-weight: 800; margin-top: calc(2vw * var(--esc)); color: #1f9d3a; }
        .combo { font-size: calc(3.7vw * var(--esc)); font-weight: 600; line-height: 1.5; }
        /* Plato del día: tarjeta destacada arriba de todo (debajo de la cinta).
           Todos los tamaños en calc(Xvw * var(--esc)) para no romper el ajuste
           automático al alto — ver el script de bisección más abajo. */
        .plato-dia { margin: calc(1.6vw * var(--esc)) 0 calc(1vw * var(--esc));
            background: #eafaef; border-left: calc(1.2vw * var(--esc)) solid #1f9d3a;
            border-radius: calc(1.5vw * var(--esc));
            padding: calc(1.4vw * var(--esc)) calc(2vw * var(--esc)); }
        .plato-dia .titulo-dia { font-size: calc(3.6vw * var(--esc)); font-weight: 800; color: #1f9d3a; letter-spacing: .02em; }
        .plato-dia .nombre { font-size: calc(4.6vw * var(--esc)); font-weight: 800; line-height: 1.25; }
        .plato-dia .desglose { display: block; font-size: calc(2.9vw * var(--esc)); font-weight: 500; opacity: .75; }
        .plato-dia .nota { display: block; font-size: calc(2.5vw * var(--esc)); font-weight: 500; opacity: .6; }
        .pie-wrap { margin-top: auto; border-top: 3px dashed #ccc; padding-top: 1.5vw; }
        .pie { font-size: calc(3vw * var(--esc)); margin-top: .6vw; line-height: 1.4; }
        /* Aviso de alergias, arriba bajo la cinta. Rojo sólido con letra blanca:
           es lo único rojo del menú, así que salta a la vista. Las animaciones
           usan solo transform y box-shadow, que NO cambian el alto del bloque,
           para no mover el ajuste automático de --esc. */
        .alergias { position: relative; overflow: hidden;
            display: flex; align-items: center; gap: calc(1.8vw * var(--esc));
            background: linear-gradient(90deg, #c62828, #e53935);
            color: #fff; line-height: 1.25;
            border-radius: calc(1.8vw * var(--esc));
            padding: calc(1.4vw * var(--esc)) calc(2.4vw * var(--esc));
            margin-top: calc(2vw * var(--esc));
            animation: alergia-pulso 2s ease-out infinite; }
        .alergias .icono { position: relative; z-index: 1; flex-shrink: 0;
            display: inline-block; font-size: calc(6vw * var(--esc)); line-height: 1;
            transform-origin: 50% 85%;
            animation: alergia-sacudida 2s ease-in-out infinite; }
        .alergias .texto { position: relative; z-index: 1; }
        .alergias .texto strong { display: block; font-size: calc(3.9vw * var(--esc));
            font-weight: 900; letter-spacing: .02em; }
        .alergias .texto span { display: block; font-size: calc(3.2vw * var(--esc)); font-weight: 600; }
        /* Brillo que cruza la franja de izquierda a derecha. */
        .alergias::after { content: ''; position: absolute; top: 0; bottom: 0; left: 0; width: 25%;
            background: linear-gradient(100deg, transparent, rgba(255, 255, 255, .35), transparent);
            transform: translateX(-150%) skewX(-20deg);
            animation: alergia-brillo 3.5s ease-in-out infinite; }
        /* En los keyframes se usa vw sin --esc: box-shadow no ocupa espacio en
           el layout, y así no dependemos de var() dentro de @keyframes. */
        @keyframes alergia-pulso {
            0%   { box-shadow: 0 0 0 0 rgba(229, 57, 53, .65); }
            70%  { box-shadow: 0 0 0 2.2vw rgba(229, 57, 53, 0); }
            100% { box-shadow: 0 0 0 0 rgba(229, 57, 53, 0); }
        }
        @keyframes alergia-sacudida {
            0%, 55%, 100% { transform: rotate(0); }
            62% { transform: rotate(-16deg) scale(1.15); }
            69% { transform: rotate(13deg) scale(1.15); }
            76% { transform: rotate(-9deg) scale(1.1); }
            83% { transform: rotate(5deg); }
            90% { transform: rotate(0); }
        }
        @keyframes alergia-brillo {
            0%       { transform: translateX(-150%) skewX(-20deg); }
            55%, 100% { transform: translateX(450%) skewX(-20deg); }
        }
        @media (prefers-reduced-motion: reduce) {
            .alergias, .alergias .icono, .alergias::after { animation: none; }
        }

        /* ── TEMPORADA NAVIDEÑA (1 nov – 6 ene; la decide MenuPantalla) ──────
           Lo que ocupa lugar dentro de .board mide en calc(Xvw * var(--esc))
           para no romper el ajuste al alto. La nieve es fixed y va FUERA de
           .board. Se anima solo opacity/transform, con prefijo -webkit-: los
           navegadores de las TVs son forks viejos de WebKit. */

        /* Guirnalda de luces sobre el logo: foquitos colgando de un cable,
           inclinados a un lado y al otro, que titilan desfasados. */
        .luces { display: flex; justify-content: space-between; align-items: flex-start;
            margin: 0 -2vw calc(1.2vw * var(--esc)); padding: 0 1vw;
            border-top: calc(.35vw * var(--esc)) solid #2f4a35;
            height: calc(4.4vw * var(--esc)); }
        .luces i { position: relative; display: block;
            width: calc(1.7vw * var(--esc)); height: calc(2.5vw * var(--esc));
            border-radius: 50% 50% 50% 50% / 40% 40% 60% 60%;
            background: #e53935; box-shadow: 0 0 calc(1.6vw * var(--esc)) #e53935;
            -webkit-animation: titilar 1.4s ease-in-out infinite alternate;
            animation: titilar 1.4s ease-in-out infinite alternate; }
        .luces i::before { content: ''; position: absolute; left: 50%; top: calc(-.7vw * var(--esc));
            width: calc(.9vw * var(--esc)); height: calc(.8vw * var(--esc)); margin-left: calc(-.45vw * var(--esc));
            background: #3d4f40; border-radius: calc(.2vw * var(--esc)); }
        .luces i:nth-child(odd) { margin-top: calc(.6vw * var(--esc));
            -webkit-transform: rotate(-12deg); transform: rotate(-12deg); }
        .luces i:nth-child(even) { margin-top: calc(1.5vw * var(--esc));
            -webkit-transform: rotate(12deg); transform: rotate(12deg); }
        .luces i:nth-child(4n+2) { background: #ffca28; box-shadow: 0 0 calc(1.6vw * var(--esc)) #ffca28;
            -webkit-animation-delay: .35s; animation-delay: .35s; }
        .luces i:nth-child(4n+3) { background: #43a047; box-shadow: 0 0 calc(1.6vw * var(--esc)) #43a047;
            -webkit-animation-delay: .7s; animation-delay: .7s; }
        .luces i:nth-child(4n+4) { background: #1e88e5; box-shadow: 0 0 calc(1.6vw * var(--esc)) #1e88e5;
            -webkit-animation-delay: 1.05s; animation-delay: 1.05s; }
        @-webkit-keyframes titilar { from { opacity: 1; } to { opacity: .35; } }
        @keyframes titilar { from { opacity: 1; } to { opacity: .35; } }

        /* "¡Felices Fiestas!" entre el nombre y la fecha. */
        .head .fiestas { font-family: Georgia, 'Times New Roman', serif; font-style: italic; font-weight: 700;
            font-size: calc(3.6vw * var(--esc)); color: #c62828; letter-spacing: .02em;
            margin-top: calc(.4vw * var(--esc)); }

        /* Franja de bastón de caramelo pegada a la cinta verde. */
        .navidad .cinta { margin-bottom: 0; }
        .baston { height: calc(1.1vw * var(--esc)); margin: 0 -4vw calc(2vw * var(--esc));
            background: repeating-linear-gradient(-45deg, #c62828 0, #c62828 1.4vw, #fff 1.4vw, #fff 2.8vw); }

        /* Nieve: capa fija que no recibe toques (el candado y "Hay más menú"
           van por encima, z-index 45-50). Celeste suave: en fondo blanco la
           nieve blanca no se vería. */
        .nieve { position: fixed; top: 0; left: 0; right: 0; bottom: 0; overflow: hidden;
            pointer-events: none; z-index: 40; }
        .nieve span { position: absolute; top: -8vh; color: #9fc5e8; opacity: .75; line-height: 1;
            text-shadow: 0 0 3px rgba(70, 120, 170, .35); will-change: transform;
            -webkit-animation-name: nevar; animation-name: nevar;
            -webkit-animation-timing-function: linear; animation-timing-function: linear;
            -webkit-animation-iteration-count: infinite; animation-iteration-count: infinite; }
        @-webkit-keyframes nevar {
            from { -webkit-transform: translate3d(0, 0, 0) rotate(0deg); }
            to   { -webkit-transform: translate3d(5vw, 116vh, 0) rotate(300deg); }
        }
        @keyframes nevar {
            from { -webkit-transform: translate3d(0, 0, 0) rotate(0deg); transform: translate3d(0, 0, 0) rotate(0deg); }
            to   { -webkit-transform: translate3d(5vw, 116vh, 0) rotate(300deg); transform: translate3d(5vw, 116vh, 0) rotate(300deg); }
        }
        @media (prefers-reduced-motion: reduce) {
            .nieve { display: none; }
            .luces i { -webkit-animation: none; animation: none; }
        }

        /* ── NAVIDAD: adornos del diseño aprobado por Mauricio (2026-12-15) ──
           Todo es adorno en position absolute/fixed sobre huecos que ya había
           (costados del logo, derecha de los complementos, pie): no cambia el
           alto del menú ni el ajuste de --esc. Para los navegadores viejos de
           las TVs: solo se anima opacity/transform con -webkit-, sin `gap` en
           flex, sin `inset` y sin degradados con doble parada por color. */
        @font-face { font-family: 'Mountains of Christmas'; font-style: normal; font-weight: 700;
            src: url('{{ asset('fonts/mountains-of-christmas-700.woff2') }}') format('woff2'),
                 url('{{ asset('fonts/mountains-of-christmas-700.woff') }}') format('woff'); }

        /* Guirnalda de pino gruesa (con agujas y bayas) en vez del cable fino. */
        .navidad .luces { position: relative; border-top: calc(1.1vw * var(--esc)) solid #1b5e20; }
        .navidad .luces::before, .navidad .luces::after { content: ''; position: absolute; left: 0; right: 0; }
        .navidad .luces::before { top: calc(-1vw * var(--esc)); border-top: calc(.7vw * var(--esc)) dashed #43a047; }
        .navidad .luces::after { top: calc(-.85vw * var(--esc)); border-top: calc(.4vw * var(--esc)) dotted #c62828; opacity: .85; }
        .tw { -webkit-animation: titilar 1.6s ease-in-out infinite alternate; animation: titilar 1.6s ease-in-out infinite alternate; }

        /* Esferas que cuelgan de la guirnalda y se mecen a los lados del logo. */
        .navidad .head { position: relative; }
        .esferas { position: absolute; left: 0; right: 0; top: 0; height: 0; pointer-events: none; }
        .esfera { position: absolute; top: calc(-5.8vw * var(--esc)); width: calc(4.7vw * var(--esc));
            -webkit-transform-origin: 50% 0; transform-origin: 50% 0;
            -webkit-animation: mecer 3.4s ease-in-out infinite; animation: mecer 3.4s ease-in-out infinite; }
        .esfera svg { display: block; width: 100%; height: 100%; }
        @-webkit-keyframes mecer { 0%, 100% { -webkit-transform: rotate(-7deg); } 50% { -webkit-transform: rotate(7deg); } }
        @keyframes mecer { 0%, 100% { -webkit-transform: rotate(-7deg); transform: rotate(-7deg); } 50% { -webkit-transform: rotate(7deg); transform: rotate(7deg); } }

        /* Corona quieta y, adentro, la moneda que gira (mismas dos caras). */
        .corona-logo { position: relative; width: calc(20.6vw * var(--esc)); height: calc(20.6vw * var(--esc));
            margin: 0 auto calc(.6vw * var(--esc)); }
        .corona-logo .corona { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
        .moneda.moneda-corona { position: absolute; left: 18.2%; top: 18.2%; width: 63.6%; height: 63.6%;
            display: block; margin: 0; }
        .moneda-corona .cara { position: absolute; top: 0; left: 0; width: 100%; height: 100%; overflow: hidden;
            border-radius: 50%; background: #fff; box-shadow: 0 0 0 calc(.45vw * var(--esc)) #e0b44c;
            -webkit-backface-visibility: hidden; backface-visibility: hidden; }
        .moneda-corona .cara img { position: absolute; left: -19%; top: -18%; width: 138%; height: auto;
            max-width: none; max-height: none; margin: 0; }

        /* ¡Felices Fiestas! en letra navideña (guardada en el servidor). */
        .navidad .head .fiestas { font-family: 'Mountains of Christmas', Georgia, 'Times New Roman', serif;
            font-style: normal; font-size: calc(5vw * var(--esc)); line-height: 1.1; }
        .ico-estrella { display: inline-block; vertical-align: middle; width: calc(2.8vw * var(--esc));
            height: calc(2.8vw * var(--esc)); margin: 0 calc(1.4vw * var(--esc)); }

        /* Separadores de la cinta: estrella y bastón alternados. */
        .sep-navidad { opacity: 1; }
        .sep-navidad svg { display: inline-block; vertical-align: middle;
            width: calc(2.6vw * var(--esc)); height: calc(2.6vw * var(--esc)); }
        .sep-navidad .ico-baston { width: calc(2vw * var(--esc)); height: calc(3.2vw * var(--esc)); }

        /* Porciones individuales como regalo: borde dorado, moño y nieve encima. */
        .rojo { color: #c62828; }
        .precios-navidad { position: relative; border: calc(.3vw * var(--esc)) dashed #e0b44c; }
        .precios-navidad .precios-texto { position: relative; }
        .ico-regalo { display: inline-block; vertical-align: -.12em; width: calc(3.8vw * var(--esc));
            height: calc(3.8vw * var(--esc)); margin-right: calc(1vw * var(--esc)); }
        .nieve-encima { position: absolute; left: calc(-.3vw * var(--esc)); top: calc(-1.5vw * var(--esc));
            width: calc(100% + .6vw * var(--esc)); height: calc(3.4vw * var(--esc)); }
        .mono { position: absolute; right: 3.4%; top: calc(-2.4vw * var(--esc));
            width: calc(8.4vw * var(--esc)); height: calc(5.3vw * var(--esc)); }

        /* ✔ verdes y rojos alternados; títulos con acebo/arbolito y línea de bastón. */
        .item .ck.ck-rojo { color: #d32f2f; }
        .titulo-navidad { display: flex; align-items: center; }
        .ico-titulo { flex: none; width: calc(5vw * var(--esc)); height: calc(4.2vw * var(--esc));
            margin-right: calc(1.2vw * var(--esc)); }
        .linea-navidad { flex: 1; height: calc(.45vw * var(--esc)); margin-left: calc(1.6vw * var(--esc));
            background: repeating-linear-gradient(90deg, #d32f2f 0, #d32f2f 1.8vw, #fff 1.8vw, #fff 2.4vw,
                #1f9d3a 2.4vw, #1f9d3a 4.2vw, #fff 4.2vw, #fff 4.8vw); }

        /* Combos: nombre · puntos guía · precio en rojo. */
        .combo-navidad { display: flex; align-items: baseline; }
        .combo-navidad .guia { flex: 1; min-width: calc(2vw * var(--esc)); margin: 0 calc(1.2vw * var(--esc));
            border-bottom: calc(.45vw * var(--esc)) dotted #e0b44c; }
        .combo-navidad .rojo { font-weight: 900; white-space: nowrap; }

        /* Aviso de alergias: nieve sobre el borde de arriba y filete dorado. */
        .alergias-navidad { padding-top: calc(2.2vw * var(--esc));
            outline: calc(.3vw * var(--esc)) dashed #ffe27a; outline-offset: calc(-.9vw * var(--esc)); }
        .alergias-navidad .nieve-encima { top: calc(-.9vw * var(--esc)); }

        /* Galletita chef junto a los complementos. Si un nombre la alcanza, el
           script del pie pone html.galleta-tapa (en <html>: Livewire no lo toca). */
        .complementos-bloque { position: relative; }
        .galleta { position: absolute; right: 0; top: calc(7.8vw * var(--esc));
            width: calc(29.6vw * var(--esc)); height: calc(37vw * var(--esc)); pointer-events: none; }
        html.galleta-tapa .galleta { display: none; }
        .galleta svg { display: block; position: absolute; }
        .galleta .monticulo { left: 0; bottom: 0; width: 100%; height: 25.2%; }
        .galleta .brinca { position: absolute; left: 15.8%; top: 12.6%; width: 78.9%; height: 79.8%;
            -webkit-animation: brincar 2.6s ease-in-out infinite; animation: brincar 2.6s ease-in-out infinite; }
        .galleta .cuerpo { left: 0; top: -3.2%; width: 100%; height: 103.2%; }
        .galleta .brazo { position: absolute; left: 57.3%; top: 36.8%; width: 37.3%; height: 25.3%;
            -webkit-transform-origin: 10.7% 79.2%; transform-origin: 10.7% 79.2%;
            -webkit-animation: saludar 1.4s ease-in-out infinite; animation: saludar 1.4s ease-in-out infinite; }
        .galleta .brazo svg { position: static; width: 100%; height: 100%; }
        .galleta .parpadeo { opacity: 0; -webkit-animation: parpadear 4.5s linear infinite; animation: parpadear 4.5s linear infinite; }
        @-webkit-keyframes brincar { 0%, 100% { -webkit-transform: translate(0, 0); } 50% { -webkit-transform: translate(0, -3%); } }
        @keyframes brincar { 0%, 100% { -webkit-transform: translate(0, 0); transform: translate(0, 0); } 50% { -webkit-transform: translate(0, -3%); transform: translate(0, -3%); } }
        @-webkit-keyframes saludar { 0%, 100% { -webkit-transform: rotate(8deg); } 50% { -webkit-transform: rotate(-22deg); } }
        @keyframes saludar { 0%, 100% { -webkit-transform: rotate(8deg); transform: rotate(8deg); } 50% { -webkit-transform: rotate(-22deg); transform: rotate(-22deg); } }
        @-webkit-keyframes parpadear { 0%, 92%, 100% { opacity: 0; } 94%, 97% { opacity: 1; } }
        @keyframes parpadear { 0%, 92%, 100% { opacity: 0; } 94%, 97% { opacity: 1; } }

        /* Arbolito con regalos en el pie, a la izquierda del candado de la TV. */
        .navidad .pie-wrap { position: relative; }
        .arbol-pie { position: absolute; right: calc(72px + 1vw); bottom: -4vw;
            width: calc(18.4vw * var(--esc)); height: calc(9.7vw * var(--esc)); pointer-events: none; }

        /* Marco de bastón de caramelo en los bordes (fixed, debajo de la nieve). */
        .marco-baston i { position: fixed; z-index: 39; pointer-events: none;
            background: repeating-linear-gradient(45deg, #c62828 0, #c62828 1vw, #fff 1vw, #fff 2vw); }
        .marco-baston .izq { top: 0; bottom: 0; left: 0; width: 1vw; }
        .marco-baston .der { top: 0; bottom: 0; right: 0; width: 1vw; }
        .marco-baston .abajo { left: 0; right: 0; bottom: 0; height: 1vw; }

        @media (prefers-reduced-motion: reduce) {
            .tw, .esfera, .galleta .brinca, .galleta .brazo, .galleta .parpadeo { -webkit-animation: none; animation: none; }
        }

        /* Barra de control (oculta al bloquear). */
        .bar { position: fixed; top: 0; left: 0; right: 0; background: #111; color: #fff; display: flex; align-items: center; gap: .5rem; padding: .6rem 1rem; flex-wrap: wrap; z-index: 50; }
        .bar .sp { flex: 1; }
        .btn { background: #2b3a59; color: #fff; border: none; border-radius: .5rem; padding: .7rem 1.3rem; font-size: 1.2rem; cursor: pointer; font-weight: 700; }
        .btn.on { background: #f59e0b; color: #111; }
        .btn.lock { background: #dc2626; }
        .unlock { position: fixed; bottom: 16px; right: 16px; z-index: 50; background: rgba(0,0,0,.2); color: #fff; border: none; border-radius: 999px; width: 56px; height: 56px; font-size: 1.6rem; cursor: pointer; }

        /* Pantalla bloqueada: se decide con una clase en <html> y CSS, NO con
           x-show/x-cloak. Livewire re-agregaba x-cloak en cada refresco, así que
           la barra y el candado parpadeaban 10 veces por minuto — y si el toque
           caía justo en ese instante, el candado no respondía. Con la clase en
           <html> el refresco no puede tocarlos. */
        html.pantalla-bloqueada .bar { display: none; }
        html:not(.pantalla-bloqueada) .unlock { display: none; }
        html:not(.pantalla-bloqueada) .board { padding-top: 4rem; }

        /* Aviso de que el menú sigue más abajo. Solo aparece los días de menú
           cargado, cuando achicar más dejaría la letra ilegible y se prefiere
           scroll. Se oculta al llegar al final. */
        /* Abajo a la IZQUIERDA: el botón de desbloquear vive a la derecha y al
           centro taparía el menú. Desaparece apenas el cliente desliza. */
        .mas-abajo { position: fixed; left: 16px; bottom: 16px; z-index: 45; display: none; align-items: center; gap: .4rem;
            padding: .45rem 1rem; border-radius: 999px; border: none; cursor: pointer;
            background: rgba(31,157,58,.95); color: #fff; font-size: .95rem; font-weight: 800;
            box-shadow: 0 6px 18px rgba(0,0,0,.28); animation: rebote 1.8s ease-in-out infinite; }
        body.con-scroll .mas-abajo { display: flex; }
        body.con-scroll.oculta-aviso .mas-abajo { display: none; }
        @keyframes rebote { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(5px); } }

        /* Cinta de bebidas: banda con marquee JUSTO DEBAJO del encabezado —
           ocupa el lugar de la línea verde separadora (la cinta ES la línea).
           Dos copias idénticas del contenido y translateX(-50%) → bucle
           perfecto sin salto, todo en CSS (la TV no gasta en JS). */
        .cinta { background: #1f9d3a; color: #fff; overflow: hidden; padding: 1.1vw 0; margin: 0 -4vw 2vw; }
        .cinta-track { display: inline-flex; align-items: center; white-space: nowrap; will-change: transform; animation: cinta-scroll linear infinite; }
        .cinta-grupo { display: inline-flex; align-items: center; }
        /* Letra un poco más grande (pedido del cliente, 2026-08-04): la cinta
           se lee desde lejos y a 3.2vw quedaba chica frente al resto. */
        .cinta-item { font-size: calc(3.9vw * var(--esc)); font-weight: 800; padding: 0 1.3vw; }
        .cinta-item .precio { color: #ffe27a; margin-left: .6vw; }
        .cinta-sep { font-size: calc(2.9vw * var(--esc)); opacity: .65; }
        @keyframes cinta-scroll { from { transform: translateX(0); } to { transform: translateX(-50%); } }

        /* Con cinta, el encabezado suelta su línea verde: la banda de bebidas
           queda exactamente donde iba esa línea. */
        .head.sin-linea { border-bottom: none; padding-bottom: .8vw; margin-bottom: 0; }
    </style>
</head>
<body>
    {{ $slot }}
    @livewireScripts
    <script>
        // AJUSTE AUTOMÁTICO AL ALTO DE LA PANTALLA. En una TV nadie puede hacer
        // scroll: el menú tiene que caber entero, con 6 platillos o con 30.
        // Se busca (por bisección) el factor --esc más grande con el que el
        // contenido todavía entra; con poco menú crece hasta llenar la pantalla
        // y con mucho se achica hasta que entra todo.
        (() => {
            // Piso LEGIBLE: por debajo de esto no se lee desde la fila, así que
            // en vez de seguir achicando se deja que la pantalla haga scroll
            // (es táctil) y se avisa con el botón "Hay más menú".
            const MIN = 0.72;
            const MAX = 1.25;  // tope para que no se desfigure con poco contenido
            let pendiente = null;
            let ultimaFirma = '';

            // Firma barata de todo lo que puede cambiar el ajuste. Si no cambió,
            // NO se vuelve a medir.
            //
            // Sin esto, los días de menú largo (que no entra ni al mínimo) la
            // salida temprana de abajo nunca se cumplía y la bisección corría
            // ENTERA en cada refresco de 10 s: ~26 reflows forzados sobre un DOM
            // grande. En un tótem con hardware flojo eso congela la pantalla y se
            // come los toques — se sentía como que el candado no respondía.
            const firma = (board) => [
                board.textContent.length,
                board.children.length,
                document.documentElement.className, // bloqueada o no: cambia el alto
                window.innerHeight,
                window.innerWidth,
            ].join('|');

            // Alto natural del contenido: sin el min-height de 100vh, que si no
            // siempre mediría "la pantalla completa" y nunca detectaría el sobrante.
            const medir = (board) => {
                const previo = board.style.minHeight;
                board.style.minHeight = '0';
                const alto = board.scrollHeight;
                board.style.minHeight = previo;
                return alto;
            };

            // Navidad: la galletita va a la derecha de los complementos. Con el
            // tamaño de letra ya decidido, si algún nombre llega hasta ella se
            // esconde (el menú manda sobre el adorno). La clase va en <html>
            // porque Livewire no toca ese elemento y así no parpadea.
            const revisarGalleta = () => {
                const galleta = document.querySelector('.galleta');
                if (! galleta) return;

                const raiz = document.documentElement;
                raiz.classList.remove('galleta-tapa');
                const borde = galleta.getBoundingClientRect().left - 8;
                const nombres = document.querySelectorAll('.complementos-bloque .item > span:last-child');
                const tapa = Array.prototype.some.call(nombres, (s) => s.getBoundingClientRect().right > borde);
                if (tapa) raiz.classList.add('galleta-tapa');
            };

            const ajustar = () => {
                const board = document.querySelector('.board');
                if (! board) return;

                // Nada cambió desde el último ajuste: ni una sola medición.
                const actualFirma = firma(board);
                if (actualFirma === ultimaFirma) return;
                ultimaFirma = actualFirma;

                const disponible = window.innerHeight;
                const actual = medir(board);

                // Ya está bien ajustado (entra y casi no sobra): no recalcular.
                if (actual > 0 && actual <= disponible && actual >= disponible * 0.96) {
                    revisarGalleta();
                    return;
                }

                // 8 pasos: precisión de ~0.2% del rango, de sobra, y un tercio
                // menos de trabajo que 12 en pantallas lentas.
                let bajo = MIN, alto = MAX, mejor = MIN;

                for (let i = 0; i < 8; i++) {
                    const medio = (bajo + alto) / 2;
                    document.documentElement.style.setProperty('--esc', medio);

                    if (medir(board) <= disponible) {
                        mejor = medio;
                        bajo = medio;
                    } else {
                        alto = medio;
                    }
                }

                document.documentElement.style.setProperty('--esc', mejor);
                revisarGalleta();

                // ¿Ni siquiera al tamaño mínimo entra? Entonces hay scroll:
                // preferimos que se lea y se deslice, no letra de hormiga.
                document.body.classList.toggle('con-scroll', medir(board) > disponible + 1);
                actualizarAviso();
            };

            // El aviso solo sirve para quien no sabe que hay más: se va apenas
            // desliza un poco, y también al llegar al final del menú.
            const actualizarAviso = () => {
                const resto = document.documentElement.scrollHeight - window.innerHeight - window.scrollY;
                document.body.classList.toggle('oculta-aviso', window.scrollY > 40 || resto <= 8);
            };

            const programar = () => { clearTimeout(pendiente); pendiente = setTimeout(ajustar, 60); };

            // load (no solo DOMContentLoaded): el logo tiene que estar cargado,
            // si no se mide un alto que todavía no incluye la imagen.
            window.addEventListener('load', programar);
            window.addEventListener('resize', programar);
            window.addEventListener('scroll', actualizarAviso, { passive: true });

            // Bloquear/desbloquear muestra u oculta la barra superior y cambia
            // el alto disponible (lo hace Alpine, sin pasar por el servidor).
            document.addEventListener('click', (e) => {
                if (e.target.closest('.unlock, .bar .btn')) programar();
            });

            document.addEventListener('livewire:init', () => {
                // Tras cada refresco del menú, reajustar por si cambió la cantidad.
                Livewire.hook('commit', ({ succeed }) => succeed(() => programar()));
                programar();
            });
        })();
    </script>
    <script>
        // La TV queda abierta todo el día: cuando un poll de Livewire falla
        // (419 sesión vencida, 500 por deploy nuevo, o red caída), en vez de
        // quedar congelada, reintenta contra el server y se recarga sola en
        // cuanto responde OK. Así el menú de la pantalla siempre es el vigente.
        document.addEventListener('livewire:init', () => {
            let recuperando = false;

            const recuperar = () => {
                if (recuperando) return;
                recuperando = true;

                const intentar = () => fetch(window.location.href, { cache: 'no-store' })
                    .then((r) => r.ok ? window.location.reload() : setTimeout(intentar, 5000))
                    .catch(() => setTimeout(intentar, 5000));

                setTimeout(intentar, 2000);
            };

            Livewire.hook('request', ({ fail }) => {
                fail(({ preventDefault }) => {
                    preventDefault();
                    recuperar();
                });
            });
        });
    </script>
</body>
</html>
