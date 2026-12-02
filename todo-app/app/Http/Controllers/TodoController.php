<?php

namespace App\Http\Controllers;

use App\Models\Todo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TodoController extends Controller
{
    public function index(Request $request): View
    {
        $todos = $request->user()->todos()->latest()->get();

        return view('todos.index', ['todos' => $todos]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $request->user()->todos()->create($data);

        return redirect()->route('todos.index')->with('status', 'Todo added.');
    }

    public function update(Request $request, Todo $todo): RedirectResponse
    {
        $this->authorizeOwner($request, $todo);

        $todo->update(['done' => ! $todo->done]);

        return redirect()->route('todos.index');
    }

    public function destroy(Request $request, Todo $todo): RedirectResponse
    {
        $this->authorizeOwner($request, $todo);

        $todo->delete();

        return redirect()->route('todos.index')->with('status', 'Todo deleted.');
    }

    /** Users may only change their own todos. */
    private function authorizeOwner(Request $request, Todo $todo): void
    {
        abort_unless((int) $todo->user_id === (int) $request->user()->id, 403);
    }
}
