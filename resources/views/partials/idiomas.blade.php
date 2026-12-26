@php
    $lang = \App\Support\SiteLanguage::current(request());
    $version = fn ($path) => asset($path) . '?v=' . @filemtime(public_path($path));
    $siteLanguages = [
        'current' => $lang,
        'all' => array_map(fn ($item) => ['name' => $item['name'], 'flag' => asset("assets/images/flags/{$item['flag']}.svg")], \App\Support\SiteLanguage::ALL),
    ];
@endphp
<script>window.SBB_LANG = @json($siteLanguages);</script>
@if($lang !== \App\Support\SiteLanguage::DEFAULT)
<script src="{{ $version("assets/lang/$lang.js") }}"></script>
@endif
<link rel="stylesheet" href="{{ $version('assets/css/idiomas.css') }}">
<script src="{{ $version('assets/js/idiomas.js') }}"></script>
