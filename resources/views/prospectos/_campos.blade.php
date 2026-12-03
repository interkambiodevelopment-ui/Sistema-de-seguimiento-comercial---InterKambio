{{-- Campos del prospecto. Recibe: $p (Prospecto|null), $usuarios, $puedeAsignar, $conSeguimiento (bool) --}}
@php
    $v = fn (string $campo, $defecto = '') => old($campo, $p?->{$campo} instanceof \BackedEnum ? $p->{$campo}->value : ($p?->{$campo} ?? $defecto));
@endphp

@error('general')
    <div class="alert alert-danger">{{ $message }}</div>
@enderror

<div class="row g-3">
    <div class="col-md-6">
        <label for="nombre" class="form-label">Nombre de contacto <span class="text-danger">*</span></label>
        <input type="text" id="nombre" name="nombre" value="{{ $v('nombre') }}" maxlength="255" required
               class="form-control @error('nombre') is-invalid @enderror">
        @error('nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="empresa" class="form-label">Empresa o negocio</label>
        <input type="text" id="empresa" name="empresa" value="{{ $v('empresa') }}" maxlength="255"
               class="form-control @error('empresa') is-invalid @enderror">
        @error('empresa') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="telefono" class="form-label">Teléfono / WhatsApp</label>
        <input type="text" id="telefono" name="telefono" value="{{ $v('telefono') }}" maxlength="40" placeholder="987 654 321"
               class="form-control @error('telefono') is-invalid @enderror">
        @error('telefono') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="email" class="form-label">Correo</label>
        <input type="email" id="email" name="email" value="{{ $v('email') }}" maxlength="255"
               class="form-control @error('email') is-invalid @enderror">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div class="form-text">Indique al menos un teléfono o un correo.</div>
    </div>
    <div class="col-md-4">
        <label for="servicio" class="form-label">Servicio solicitado <span class="text-danger">*</span></label>
        <select id="servicio" name="servicio" required class="form-select @error('servicio') is-invalid @enderror">
            <option value="">Elija un servicio…</option>
            @foreach (App\Enums\Servicio::opciones() as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($v('servicio') === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
        @error('servicio') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="origen" class="form-label">Origen</label>
        <select id="origen" name="origen" class="form-select @error('origen') is-invalid @enderror">
            @foreach (App\Enums\Origen::opciones() as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($v('origen', 'otro') === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
        @error('origen') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="valor_estimado" class="form-label">Valor estimado (S/)</label>
        <input type="number" id="valor_estimado" name="valor_estimado" value="{{ $v('valor_estimado', '0') }}" min="0" step="0.01"
               class="form-control @error('valor_estimado') is-invalid @enderror">
        @error('valor_estimado') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    @if ($conSeguimiento)
        <div class="col-md-4">
            <label for="proximo_seguimiento" class="form-label">Primer seguimiento</label>
            <input type="date" id="proximo_seguimiento" name="proximo_seguimiento" value="{{ old('proximo_seguimiento') }}"
                   min="{{ today()->toDateString() }}"
                   class="form-control @error('proximo_seguimiento') is-invalid @enderror">
            @error('proximo_seguimiento') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">Si lo deja vacío, se programa para mañana.</div>
        </div>
        <div class="col-md-2">
            <label for="hora_seguimiento" class="form-label">Hora <span class="text-muted fw-normal">(opcional)</span></label>
            <input type="time" id="hora_seguimiento" name="hora_seguimiento" value="{{ old('hora_seguimiento') }}"
                   class="form-control @error('hora_seguimiento') is-invalid @enderror">
            @error('hora_seguimiento') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    @endif

    @if ($puedeAsignar)
        <div class="col-md-4">
            <label for="responsable_id" class="form-label">Responsable</label>
            <select id="responsable_id" name="responsable_id" class="form-select @error('responsable_id') is-invalid @enderror">
                <option value="">Sin asignar (visible para todos)</option>
                @foreach ($usuarios as $u)
                    <option value="{{ $u->id }}" @selected((string) $v('responsable_id') === (string) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
            @error('responsable_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">Si lo cambias, se le avisa por correo al nuevo responsable y queda en el historial.</div>
        </div>
    @endif

    <div class="col-12">
        <label for="notas" class="form-label">Notas</label>
        <textarea id="notas" name="notas" rows="3" maxlength="5000"
                  class="form-control @error('notas') is-invalid @enderror">{{ $v('notas') }}</textarea>
        @error('notas') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
