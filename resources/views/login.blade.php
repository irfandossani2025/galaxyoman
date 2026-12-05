@extends('layout')
@section('title', 'Sign in · Galaxy ERP Pilot')
@section('content')
<div style="max-width:440px;margin:8vh auto"><div class="card"><div class="eyebrow">Secure access</div><h1>Welcome back</h1><p class="muted">Sign in as Galaxy staff or a customer to see the project and asset experience.</p><form method="post" action="/login">@csrf<label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required><button style="width:100%;margin-top:1.2rem">Sign in</button></form></div></div>
@endsection
