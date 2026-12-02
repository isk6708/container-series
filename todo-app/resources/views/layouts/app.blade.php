<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Todo Lab') · {{ config('app.name') }}</title>
    <style>
        :root { --ink:#10222E; --teal:#0E6E7C; --bg:#F6F7F4; --muted:#5A6872; --line:#DCE3E6; --warn:#B4532A; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background:var(--bg); color:var(--ink); }
        header { background:var(--ink); color:#F6F7F4; padding:14px 24px; display:flex; justify-content:space-between; align-items:center; }
        header a, header button { color:#F6F7F4; }
        header .brand { font-weight:700; letter-spacing:.5px; text-decoration:none; }
        main { max-width:720px; margin:32px auto; padding:0 16px; }
        .card { background:#fff; border:1px solid var(--line); border-radius:12px; padding:24px; box-shadow:0 2px 10px rgba(16,34,46,.06); }
        h1 { margin:0 0 16px; font-size:26px; }
        label { display:block; font-size:14px; color:var(--muted); margin:12px 0 4px; }
        input[type=text], input[type=email], input[type=password] { width:100%; padding:10px 12px; border:1px solid var(--line); border-radius:8px; font-size:16px; }
        .btn { background:var(--teal); color:#fff; border:0; border-radius:8px; padding:10px 16px; font-size:15px; cursor:pointer; }
        .btn.link { background:none; color:inherit; padding:0; text-decoration:underline; }
        .btn.danger { background:none; color:var(--warn); padding:4px 8px; }
        .row { display:flex; gap:8px; align-items:center; }
        .grow { flex:1; }
        .status { background:#E3F3F5; color:#0A4D57; padding:10px 14px; border-radius:8px; margin-bottom:16px; }
        .errors { background:#FBEBDD; color:#7A3B0C; padding:10px 14px; border-radius:8px; margin-bottom:16px; }
        ul.todos { list-style:none; padding:0; margin:16px 0 0; }
        ul.todos li { display:flex; align-items:center; gap:10px; padding:10px 0; border-top:1px solid var(--line); }
        ul.todos li.done .title { text-decoration:line-through; color:var(--muted); }
        footer { text-align:center; color:var(--muted); font-size:13px; margin:24px 0; }
        code { background:#EEF1EF; padding:1px 6px; border-radius:4px; }
    </style>
</head>
<body>
<header>
    <a class="brand" href="{{ url('/') }}">✓ {{ config('app.name') }}</a>
    @auth
        <form method="POST" action="{{ route('logout') }}" class="row">
            @csrf
            <span>{{ auth()->user()->name }}</span>
            <button type="submit" class="btn link">Log out</button>
        </form>
    @else
        <nav class="row">
            <a href="{{ route('login') }}">Log in</a>
            <a href="{{ route('register') }}">Register</a>
        </nav>
    @endauth
</header>

<main>
    @if (session('status'))
        <div class="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="errors">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @yield('content')
</main>

{{-- Shows which pod/container answered and which image version is running:
     handy when you scale to several replicas or roll out a new CI build. --}}
<footer>
    Served by <code>{{ gethostname() }}</code> · DB <code>{{ config('database.default') }}</code> · version <code>{{ config('todo.version') }}</code>
</footer>
</body>
</html>
