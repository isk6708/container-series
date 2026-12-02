@extends('layouts.app')

@section('title', 'My todos')

@section('content')
<div class="card">
    <h1>My todos</h1>

    <form method="POST" action="{{ route('todos.store') }}" class="row">
        @csrf
        <input class="grow" type="text" name="title" placeholder="What needs doing?" required maxlength="255" autofocus>
        <button type="submit" class="btn">Add</button>
    </form>

    <ul class="todos">
        @forelse ($todos as $todo)
            <li class="{{ $todo->done ? 'done' : '' }}">
                <form method="POST" action="{{ route('todos.update', $todo) }}">
                    @csrf
                    @method('PATCH')
                    <input type="checkbox" onchange="this.form.submit()" {{ $todo->done ? 'checked' : '' }} aria-label="Mark done">
                </form>
                <span class="title grow">{{ $todo->title }}</span>
                <form method="POST" action="{{ route('todos.destroy', $todo) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn danger" aria-label="Delete">Delete</button>
                </form>
            </li>
        @empty
            <li><span class="grow" style="color:var(--muted)">Nothing yet. Add your first todo above.</span></li>
        @endforelse
    </ul>
</div>
@endsection
