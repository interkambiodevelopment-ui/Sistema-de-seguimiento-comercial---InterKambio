<?php

namespace App\Http\Controllers;

use App\Http\Requests\UsuarioRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Gestión de usuarios (solo admin). */
class UsuarioController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', User::class);

        return view('usuarios.index', [
            'usuarios' => User::withCount('prospectos')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('usuarios.form', ['usuario' => new User]);
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $u = User::create($request->validated());

        return redirect()->route('usuarios.index')->with('ok', "Usuario {$u->name} creado.");
    }

    public function edit(User $usuario): View
    {
        $this->authorize('update', $usuario);

        return view('usuarios.form', ['usuario' => $usuario]);
    }

    public function update(UsuarioRequest $request, User $usuario): RedirectResponse
    {
        $datos = $request->validated();
        if (empty($datos['password'])) {
            unset($datos['password']);
        }
        if ($usuario->is($request->user()) && ($datos['rol'] ?? null) !== 'admin') {
            return back()->withInput()->with('error', 'No puede quitarse a sí mismo el rol de administrador.');
        }
        $usuario->update($datos);

        return redirect()->route('usuarios.index')->with('ok', "Usuario {$usuario->name} actualizado.");
    }

    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        if ($usuario->is($request->user())) {
            return back()->with('error', 'No puede eliminar su propio usuario.');
        }
        $this->authorize('delete', $usuario);
        $nombre = $usuario->name;
        $usuario->delete(); // sus prospectos quedan sin responsable (FK nullOnDelete)

        return redirect()->route('usuarios.index')->with('ok', "Usuario {$nombre} eliminado. Sus prospectos quedaron sin responsable.");
    }
}
