@extends('layouts.app')

@section('title', 'Log in')

@section('content')
<div class="card">
    <h1>Log in</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>

        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>

        <label class="row"><input type="checkbox" name="remember"> Remember me</label>

        <p class="row" style="margin-top:20px; justify-content:space-between">
            <button type="submit" class="btn">Log in</button>
            <a href="{{ route('register') }}">No account? Register</a>
        </p>
    </form>
</div>
@endsection
