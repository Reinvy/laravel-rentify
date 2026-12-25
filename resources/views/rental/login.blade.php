@extends('rental.base')
@section('content')
<div class="narrow">
<h1>Masuk ke Studio</h1>
<form class="panel" method="post">@csrf
<label>Email<input type="email" name="email" autocomplete="username" required></label>
<label>Kata sandi<input name="password" type="password" autocomplete="current-password" required></label>
<button>Masuk</button></form></div>
@endsection
