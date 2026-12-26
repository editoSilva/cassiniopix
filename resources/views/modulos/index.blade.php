@php
    $custom = \Helper::getCustom();
    $logo = \Helper::getSetting()['software_logo_white'] ?? null;
    $asset = fn ($path) => asset($path) . '?v=' . @filemtime(public_path($path));
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $custom['barra_logo'] ?? '#141416' }}">
    <meta name="robots" content="noindex">
    <title>{{ $modules[$module]['name'] }} | {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/logo_icon.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,400..800;1,800..900&display=swap" rel="stylesheet">
    <style>:root{--primary:{{ $custom['cc_topo_botao'] ?? '#ED2528' }};--bar:{{ $custom['barra_logo'] ?? '#141416' }};--bg:{{ $custom['cor_fundo'] ?? '#0B0B0C' }}}</style>
    <link rel="stylesheet" href="{{ $asset('assets/css/modulos.css') }}">
</head>
<body data-module="{{ $module }}">
<div class="demo-bar"><b>Demonstração</b> Eventos, sorteios e saldo são fictícios. Não vale dinheiro real.</div>
<header>
    <a href="/" class="logo" aria-label="Voltar ao cassino">
        @if($logo)<img src="{{ asset('storage/' . $logo) }}" alt="{{ config('app.name') }}">@else{{ config('app.name') }}@endif
    </a>
    <div class="balance"><small>Saldo demo</small><strong id="balance">...</strong></div>
    <button type="button" id="reset" class="ghost">Reiniciar</button>
</header>
<nav aria-label="Módulos">
    <a href="/">🎰 Cassino</a>
    @foreach($modules as $slug => $item)
        <a href="/modulos/{{ $slug }}" @if($slug === $module) class="on" aria-current="page" @endif>{{ $item['icon'] }} {{ $item['name'] }}</a>
    @endforeach
</nav>
<main>
    <section class="content">
        <h1>{{ $modules[$module]['name'] }}</h1>
        <p class="lead">{{ $modules[$module]['text'] }}</p>
        <div id="app"><p class="empty">Carregando...</p></div>
    </section>
    <aside>
        @if(in_array($module, ['esportes', 'vaquejada']))
            <div class="panel" id="slip"></div>
        @endif
        <div class="panel"><h2>Minhas apostas</h2><div id="bets"></div></div>
    </aside>
</main>
<footer><b>18+</b> Jogue com responsabilidade.</footer>
<div id="toast" role="status" aria-live="polite"></div>
@include('partials.idiomas')
<script src="{{ $asset('assets/js/modulos.js') }}"></script>
</body>
</html>
