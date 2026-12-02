@extends('layouts.app')

@section('titulo', 'Entrar')

@section('contenido')
<div class="ik-login">
    <div style="width:100%; max-width:400px">
        <div class="text-center mb-4">
            <h1 class="d-inline-flex align-items-center gap-2 mb-2 fs-3 fw-bold"><span class="ik-brand-mark">i</span>Interkambio</h1>
            <div class="text-muted">Sistema de seguimiento comercial</div>
        </div>
        <div class="card">
            <div class="card-body p-4">
                @if (session('error'))
                    <div class="alert alert-danger py-2 small">{{ session('error') }}</div>
                @endif
                <form method="POST" action="{{ route('login.store') }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="email" class="form-label">Correo</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                               class="form-control @error('email') is-invalid @enderror" autocomplete="username">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Contraseña</label>
                        <input type="password" id="password" name="password" required
                               class="form-control @error('password') is-invalid @enderror" autocomplete="current-password">
                        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                        <label class="form-check-label" for="remember">Recordarme en este equipo</label>
                    </div>
                    <button class="btn btn-primary w-100">Entrar</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
