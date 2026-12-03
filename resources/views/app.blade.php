<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>AquaGestión</title>
    <meta name="description" content="Sistema de gestión para purificadoras de agua.">

    {{--
        Lo que hace que la app se pueda instalar en el celular del
        repartidor. Va aquí porque el documento lo rinde Laravel: un
        plugin que inyecte en un index.html generado no tiene dónde
        escribir.
    --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#0a2232">
    <link rel="icon" href="/icono-192.png" sizes="192x192" type="image/png">
    <link rel="apple-touch-icon" href="/icono-192.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="AquaGestión">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-lienzo font-sans text-agua-950 antialiased">
    <div id="app" class="h-full"></div>
</body>
</html>
