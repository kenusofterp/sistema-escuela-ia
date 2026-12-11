<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Portadas</title>
    <style>
        {!! $css !!}
        @page { size: 297mm 210mm; margin: 0; }
        html, body { margin: 0; padding: 0; }
        .pe-pagina { width: 297mm; height: 210mm; overflow: hidden; break-after: page; page-break-after: always; }
        .pe-pagina:last-child { break-after: auto; page-break-after: auto; }
        @if ($pantalla)
            body { background: #e4e4e7; padding: 12px 0; }
            .pe-pagina { margin: 0 auto 12px; box-shadow: 0 1px 6px rgba(0,0,0,.25); }
        @endif
    </style>
    <script>{!! $js !!}</script>
</head>
<body>
    <div id="paginas"></div>
    <script>
        (function () {
            var global = @json($global);
            var paginas = @json($paginas);
            @if ($pantalla)
                function escalar() {
                    var mm = 96 / 25.4;
                    var z = Math.min(1, (window.innerWidth - 24) / (297 * mm));
                    document.body.style.zoom = z;
                }
                escalar();
                window.addEventListener('resize', escalar);
            @endif
            Portadas.renderDocumento(global, paginas);
        })();
    </script>
</body>
</html>
