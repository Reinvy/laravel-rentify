<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $tenant->name ?? 'Studio' }} · Rentify</title>
<link rel="stylesheet" href="/rentify.css">
</head>
<body>
<header><nav>
<a class="brand" href="/"><b>R</b> Rentify</a>
<div class="row">
@isset($tenant)<a href="/t/{{ $tenant->slug }}">Etalase</a>@endisset
<a href="/studio">Studio</a>
@auth
<form method="post" action="/studio/logout">@csrf<button class="alt">Keluar</button></form>
@endauth
</div>
</nav></header>
<main>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@foreach($errors->all() as $error)<div class="error" role="alert">{{ $error }}</div>@endforeach
@yield('content')
</main></body></html>
