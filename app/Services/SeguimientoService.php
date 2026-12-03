<?php

namespace App\Services;

use App\Enums\Estado;
use App\Enums\Medio;
use App\Enums\Origen;
use App\Enums\Servicio;
use App\Exceptions\ReglaNegocioException;
use App\Mail\AvisoAsignacion;
use App\Models\Contacto;
use App\Models\HistorialEstado;
use App\Models\Prospecto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reglas de negocio del seguimiento comercial de Interkambio.
 *
 * Todos los métodos aceptan $hoy (fecha) para poder probarse con fechas fijas;
 * si no se indica, se usa la fecha actual en America/Lima.
 * Los errores de negocio se lanzan como ReglaNegocioException con el mensaje en español.
 */
class SeguimientoService
{
    // ------------------------------------------------------------ utilidades

    /** Normaliza "hoy" a un CarbonImmutable al inicio del día. */
    public function hoy(CarbonInterface|string|null $hoy = null): CarbonImmutable
    {
        return $hoy === null
            ? CarbonImmutable::now()->startOfDay()
            : $this->fecha($hoy, 'fecha de hoy');
    }

    /** Acepta una fecha Carbon o 'AAAA-MM-DD' y devuelve CarbonImmutable al inicio del día. */
    public function fecha(CarbonInterface|string $valor, string $nombre = 'fecha', ?string $campo = null): CarbonImmutable
    {
        if ($valor instanceof CarbonInterface) {
            return CarbonImmutable::instance($valor)->startOfDay();
        }
        $texto = trim($valor);
        try {
            $f = CarbonImmutable::createFromFormat('!Y-m-d', $texto);
        } catch (Throwable) {
            $f = false;
        }
        if (! $f || $f->format('Y-m-d') !== $texto) {
            throw new ReglaNegocioException("La {$nombre} no es válida: '{$valor}' (use AAAA-MM-DD)", $campo);
        }

        return $f;
    }

    /** Últimos 9 dígitos del teléfono (formato Perú): "+51 987 654 321" = "987654321". */
    public static function normalizarTelefono(?string $telefono): string
    {
        return substr(preg_replace('/\D/', '', $telefono ?? ''), -9);
    }

    /** Días enteros desde $desde hasta $hasta (positivo si $hasta es posterior). */
    private function dias(CarbonInterface $desde, CarbonInterface $hasta): int
    {
        return (int) round($desde->copy()->startOfDay()->diffInDays($hasta->copy()->startOfDay(), false));
    }

    private function estado(Estado|string $valor, string $campo = 'estado'): Estado
    {
        if ($valor instanceof Estado) {
            return $valor;
        }

        return Estado::tryFrom($valor) ?? throw new ReglaNegocioException("Estado no válido: '{$valor}'", $campo);
    }

    /**
     * Hora opcional del seguimiento: "HH:MM" (o "HH:MM:SS"); vacía → null.
     * Solo tiene sentido con una fecha elegida a mano: sin fecha no se acepta.
     */
    private function hora(mixed $valor, bool $hayFecha): ?string
    {
        $v = trim((string) ($valor ?? ''));
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $v)) {
            throw new ReglaNegocioException("Hora no válida: '{$v}' (use HH:MM, por ejemplo 15:30)", 'hora_seguimiento');
        }
        if (! $hayFecha) {
            throw new ReglaNegocioException('Indique también la fecha del próximo seguimiento para poner una hora', 'hora_seguimiento');
        }

        return substr($v, 0, 5);
    }

    private function registrarHistorial(Prospecto $p, ?Estado $anterior, Estado $nuevo, ?string $nota, ?User $usuario, CarbonImmutable $fecha): void
    {
        HistorialEstado::create([
            'prospecto_id' => $p->id,
            'user_id' => $usuario?->id,
            'fecha' => $fecha->toDateString(),
            'estado_anterior' => $anterior?->value,
            'estado_nuevo' => $nuevo->value,
            'nota' => $nota !== null && $nota !== '' ? $nota : null,
        ]);
    }

    // ------------------------------------------------------------ 1. registrar

    /**
     * Busca un prospecto con el mismo correo (sin distinguir mayúsculas) o el mismo teléfono
     * (últimos 9 dígitos).
     *
     * @return array{0: Prospecto, 1: 'email'|'telefono'}|null
     */
    public function buscarDuplicado(?string $email, ?string $telefono, ?int $excluirId = null): ?array
    {
        $email = trim((string) $email);
        if ($email !== '') {
            $dup = Prospecto::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->when($excluirId, fn (Builder $q) => $q->where('id', '!=', $excluirId))
                ->first();
            if ($dup) {
                return [$dup, 'email'];
            }
        }
        $tel = self::normalizarTelefono($telefono);
        if ($tel !== '') {
            $candidatos = Prospecto::query()
                ->whereNotNull('telefono')->where('telefono', '!=', '')
                ->when($excluirId, fn (Builder $q) => $q->where('id', '!=', $excluirId))
                ->get();
            foreach ($candidatos as $c) {
                if (self::normalizarTelefono($c->telefono) === $tel) {
                    return [$c, 'telefono'];
                }
            }
        }

        return null;
    }

    /**
     * Valida y normaliza los datos de un prospecto (registro o edición).
     *
     * @return array<string, mixed>
     */
    private function validarDatosProspecto(array $datos, ?int $excluirId = null): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ReglaNegocioException('El nombre es obligatorio', 'nombre');
        }

        $servicioValor = $datos['servicio'] ?? null;
        $servicio = $servicioValor instanceof Servicio ? $servicioValor : Servicio::tryFrom((string) $servicioValor);
        if (! $servicio) {
            throw new ReglaNegocioException("Servicio no válido: '{$servicioValor}'", 'servicio');
        }

        $origenValor = $datos['origen'] ?? null;
        $origen = $origenValor instanceof Origen ? $origenValor
            : (($origenValor === null || $origenValor === '') ? Origen::Otro : Origen::tryFrom((string) $origenValor));
        if (! $origen) {
            throw new ReglaNegocioException("Origen no válido: '{$origenValor}'", 'origen');
        }

        $telefono = trim((string) ($datos['telefono'] ?? ''));
        $email = trim((string) ($datos['email'] ?? ''));
        if ($telefono === '' && $email === '') {
            throw new ReglaNegocioException('Debe indicar al menos un teléfono o un correo', 'telefono');
        }
        if ($email !== '' && ! preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $email)) {
            throw new ReglaNegocioException("Correo inválido: '{$email}'", 'email');
        }

        $valorBruto = $datos['valor_estimado'] ?? 0;
        $valorBruto = is_string($valorBruto) ? trim($valorBruto) : $valorBruto;
        if ($valorBruto === '' || $valorBruto === null) {
            $valorBruto = 0;
        }
        if (! is_numeric($valorBruto)) {
            throw new ReglaNegocioException('El valor estimado debe ser numérico', 'valor_estimado');
        }
        $valor = (float) $valorBruto;
        if ($valor < 0) {
            throw new ReglaNegocioException('El valor estimado no puede ser negativo', 'valor_estimado');
        }

        // Duplicados por correo (sin distinguir mayúsculas) o teléfono (últimos 9 dígitos)
        if ($dup = $this->buscarDuplicado($email, $telefono, $excluirId)) {
            [$existente, $campo] = $dup;
            $texto = $campo === 'email' ? 'correo' : 'teléfono';
            throw new ReglaNegocioException("Ya existe un prospecto con ese {$texto} (#{$existente->id} {$existente->nombre})", $campo);
        }

        return [
            'nombre' => $nombre,
            'empresa' => trim((string) ($datos['empresa'] ?? '')) ?: null,
            'telefono' => $telefono ?: null,
            'email' => $email ?: null,
            'servicio' => $servicio,
            'origen' => $origen,
            'valor_estimado' => $valor,
            'notas' => trim((string) ($datos['notas'] ?? '')) ?: null,
        ];
    }

    /**
     * Registra un prospecto nuevo en estado Nuevo con su primer seguimiento.
     *
     * $datos: nombre, servicio, empresa, telefono, email, origen, valor_estimado, notas,
     *         proximo_seguimiento (AAAA-MM-DD, opcional; por defecto mañana),
     *         hora_seguimiento (HH:MM, opcional; solo con fecha elegida), responsable_id.
     */
    public function crearProspecto(array $datos, ?User $usuario = null, CarbonInterface|string|null $hoy = null): Prospecto
    {
        $hoy = $this->hoy($hoy);
        $limpio = $this->validarDatosProspecto($datos);

        $segValor = $datos['proximo_seguimiento'] ?? null;
        $seg = ($segValor !== null && $segValor !== '')
            ? $this->fecha($segValor, 'fecha de seguimiento', 'proximo_seguimiento')
            : $hoy->addDays((int) config('seguimiento.dias_primer_contacto', 1));
        if ($seg->lt($hoy)) {
            throw new ReglaNegocioException('La fecha de seguimiento no puede ser anterior a hoy', 'proximo_seguimiento');
        }
        $hora = $this->hora($datos['hora_seguimiento'] ?? null, $segValor !== null && $segValor !== '');

        return DB::transaction(function () use ($limpio, $seg, $hora, $datos, $usuario, $hoy) {
            $p = new Prospecto($limpio + [
                'estado' => Estado::Nuevo,
                'proximo_seguimiento' => $seg->toDateString(),
                'hora_seguimiento' => $hora,
                'responsable_id' => ($datos['responsable_id'] ?? null) ?: null,
            ]);
            // La fecha de registro sigue a "hoy" (permite cargar datos de ejemplo con fechas relativas)
            $creado = $hoy->setTimeFrom(CarbonImmutable::now());
            $p->created_at = $creado;
            $p->updated_at = $creado;
            $p->save();

            $this->registrarHistorial($p, null, Estado::Nuevo, 'Prospecto registrado', $usuario, $hoy);

            return $p;
        });
    }

    /**
     * Actualiza los datos de contacto y clasificación de un prospecto (no su estado ni su seguimiento).
     */
    public function actualizarProspecto(Prospecto $p, array $datos, ?User $usuario = null, CarbonInterface|string|null $hoy = null): Prospecto
    {
        $limpio = $this->validarDatosProspecto($datos, $p->id);
        DB::transaction(function () use ($p, $limpio, $datos, $usuario, $hoy) {
            $p->fill($limpio)->save();
            if (array_key_exists('responsable_id', $datos)) {
                $this->asignarResponsable($p, $datos['responsable_id'] ?: null, $usuario, $hoy);
            }
        });

        return $p;
    }

    /**
     * Asigna o cambia el responsable de una oportunidad abierta (también en plena negociación).
     * Una venta ganada o perdida ya finalizó: su responsable no cambia (hay que reabrirla antes).
     * Deja constancia en el historial y avisa por correo al nuevo responsable.
     * Devuelve false si no hubo cambio.
     */
    public function asignarResponsable(Prospecto $p, int|string|null $responsableId, ?User $usuario = null, CarbonInterface|string|null $hoy = null): bool
    {
        $hoy = $this->hoy($hoy);
        $nuevo = null;
        if ($responsableId !== null && $responsableId !== '') {
            $nuevo = User::find((int) $responsableId);
            if (! $nuevo) {
                throw new ReglaNegocioException('El responsable elegido no existe', 'responsable_id');
            }
        }
        $p->loadMissing('responsable');
        $anterior = $p->responsable;
        if ($anterior?->id === $nuevo?->id) {
            return false;
        }
        if ($p->estaCerrado()) {
            throw new ReglaNegocioException(
                "La venta ya finalizó ({$p->estado->label()}): no se puede cambiar el responsable. Si hace falta, reabra la oportunidad.",
                'responsable_id'
            );
        }

        DB::transaction(function () use ($p, $anterior, $nuevo, $usuario, $hoy) {
            $p->responsable_id = $nuevo?->id;
            $p->save();
            $p->setRelation('responsable', $nuevo);
            $this->registrarHistorial($p, $p->estado, $p->estado,
                'Responsable: '.($anterior?->name ?? 'Sin asignar').' → '.($nuevo?->name ?? 'Sin asignar'), $usuario, $hoy);
        });
        $this->avisarAsignacion($p, $anterior?->name, $usuario);

        return true;
    }

    /**
     * Correo al responsable del prospecto avisándole que se le asignó. No se envía si no hay
     * responsable ni si quien asigna es el mismo responsable. Un fallo de correo no interrumpe nada.
     */
    public function avisarAsignacion(Prospecto $p, ?string $anterior = null, ?User $asignadoPor = null): void
    {
        $p->loadMissing('responsable');
        $nuevo = $p->responsable;
        if (! $nuevo || $nuevo->id === $asignadoPor?->id) {
            return;
        }
        try {
            Mail::to($nuevo)->send(new AvisoAsignacion($p, $anterior, $asignadoPor));
        } catch (Throwable $e) {
            Log::warning("No se pudo enviar el aviso de asignación a {$nuevo->email}: {$e->getMessage()}");
        }
    }

    public function eliminarProspecto(Prospecto $p): void
    {
        $p->delete(); // contactos e historial se borran en cascada
    }

    // ------------------------------------------------------------ 2. contactos

    /**
     * Registra un contacto realizado y programa el siguiente seguimiento.
     *
     * $datos: medio, resumen, fecha (opcional, por defecto hoy), proximo_seguimiento (opcional),
     *         hora_seguimiento (opcional, HH:MM; solo junto con una fecha elegida),
     *         nuevo_estado (opcional: cualquier estado abierto o Ganado).
     *
     * @return CarbonImmutable|null fecha del próximo seguimiento (null si quedó Ganado)
     */
    public function registrarContacto(Prospecto $p, array $datos, ?User $usuario = null, CarbonInterface|string|null $hoy = null): ?CarbonImmutable
    {
        $hoy = $this->hoy($hoy);
        $p->refresh();
        if ($p->estaCerrado()) {
            throw new ReglaNegocioException("La oportunidad #{$p->id} ya está cerrada ({$p->estado->label()})");
        }

        $medioValor = $datos['medio'] ?? null;
        $medio = $medioValor instanceof Medio ? $medioValor : Medio::tryFrom((string) $medioValor);
        if (! $medio || $medio->esEntrante()) {   // "Formulario web" solo lo registra la integración
            throw new ReglaNegocioException("Medio no válido: '".($medio?->label() ?? $medioValor)."'", 'medio');
        }
        $resumen = trim((string) ($datos['resumen'] ?? ''));
        if ($resumen === '') {
            throw new ReglaNegocioException('El resumen del contacto es obligatorio', 'resumen');
        }
        $fechaValor = $datos['fecha'] ?? null;
        $fecha = ($fechaValor !== null && $fechaValor !== '') ? $this->fecha($fechaValor, 'fecha del contacto', 'fecha') : $hoy;
        if ($fecha->gt($hoy)) {
            throw new ReglaNegocioException('La fecha del contacto no puede ser futura', 'fecha');
        }

        $anterior = $p->estado;
        $nuevoValor = $datos['nuevo_estado'] ?? null;
        $estado = ($nuevoValor !== null && $nuevoValor !== '') ? $this->estado($nuevoValor, 'nuevo_estado') : $anterior;
        if ($estado === Estado::Nuevo) {            // ya hubo contacto
            $estado = Estado::Contactado;
        }
        if ($estado === Estado::Perdido) {
            throw new ReglaNegocioException('Para marcar como Perdido use "Marcar como perdido" (requiere motivo)', 'nuevo_estado');
        }

        $segValor = $datos['proximo_seguimiento'] ?? null;
        $hora = null;
        if ($estado === Estado::Ganado) {
            $seg = null;                             // Ganado no lleva seguimiento (ni fecha ni hora)
        } elseif ($segValor !== null && $segValor !== '') {
            $seg = $this->fecha($segValor, 'fecha de seguimiento', 'proximo_seguimiento');
            if ($seg->lte($fecha)) {
                throw new ReglaNegocioException('El próximo seguimiento debe ser posterior a la fecha del contacto', 'proximo_seguimiento');
            }
            $hora = $this->hora($datos['hora_seguimiento'] ?? null, true);
        } else {
            $this->hora($datos['hora_seguimiento'] ?? null, false);   // hora sin fecha: se rechaza
            $seg = $fecha->addDays($estado->diasSeguimiento());
        }

        DB::transaction(function () use ($p, $usuario, $fecha, $medio, $resumen, $seg, $hora, $estado, $anterior, $hoy) {
            Contacto::create([
                'prospecto_id' => $p->id,
                'user_id' => $usuario?->id,
                'fecha' => $fecha->toDateString(),
                'medio' => $medio,
                'resumen' => $resumen,
                'proximo_seguimiento' => $seg?->toDateString(),
                'hora_seguimiento' => $hora,
            ]);
            if ($estado !== $anterior) {
                $this->registrarHistorial($p, $anterior, $estado, 'Tras contacto', $usuario, $hoy);
            }
            $p->estado = $estado;
            $p->proximo_seguimiento = $seg?->toDateString();
            $p->hora_seguimiento = $hora;
            $p->save();
        });

        return $seg;
    }

    /**
     * Cambia el estado de una oportunidad. Ganado/Perdido borran el seguimiento; Perdido exige motivo;
     * pasar de cerrado a abierto (reabrir) programa el seguimiento según el estado.
     */
    public function cambiarEstado(Prospecto $p, Estado|string $nuevoEstado, string $motivo = '', ?User $usuario = null, CarbonInterface|string|null $hoy = null): void
    {
        $hoy = $this->hoy($hoy);
        $p->refresh();
        $nuevo = $this->estado($nuevoEstado);
        $anterior = $p->estado;
        if ($nuevo === $anterior) {
            return;
        }
        $motivo = trim($motivo);
        if ($nuevo === Estado::Perdido && $motivo === '') {
            throw new ReglaNegocioException('Indique el motivo de la pérdida', 'motivo');
        }

        $seg = $p->proximo_seguimiento?->toDateString();
        $hora = $p->hora_seguimiento;
        if ($nuevo->esCerrado()) {
            [$seg, $hora] = [null, null];
        } elseif ($anterior->esCerrado()) {          // reabrir
            [$seg, $hora] = [$hoy->addDays($nuevo->diasSeguimiento())->toDateString(), null];
        }

        DB::transaction(function () use ($p, $nuevo, $anterior, $seg, $hora, $motivo, $usuario, $hoy) {
            $p->estado = $nuevo;
            $p->proximo_seguimiento = $seg;
            $p->hora_seguimiento = $hora;
            $p->motivo_perdida = $nuevo === Estado::Perdido ? $motivo : null;
            $p->save();
            $this->registrarHistorial($p, $anterior, $nuevo, $motivo, $usuario, $hoy);
        });
    }

    public function marcarPerdido(Prospecto $p, string $motivo, ?User $usuario = null, CarbonInterface|string|null $hoy = null): void
    {
        $p->refresh();
        if ($p->estaCerrado()) {
            throw new ReglaNegocioException("La oportunidad #{$p->id} ya está cerrada ({$p->estado->label()})");
        }
        $this->cambiarEstado($p, Estado::Perdido, $motivo, $usuario, $hoy);
    }

    /** Reabre una oportunidad cerrada en el estado abierto elegido. */
    public function reabrir(Prospecto $p, Estado|string $estado, ?User $usuario = null, CarbonInterface|string|null $hoy = null): void
    {
        $p->refresh();
        $nuevo = $this->estado($estado);
        if (! $p->estaCerrado()) {
            throw new ReglaNegocioException("La oportunidad #{$p->id} no está cerrada");
        }
        if ($nuevo->esCerrado()) {
            throw new ReglaNegocioException('Para reabrir elija un estado abierto', 'estado');
        }
        $this->cambiarEstado($p, $nuevo, '', $usuario, $hoy);
    }

    /** Cambia la fecha (y la hora opcional) del próximo seguimiento. Sin hora, la hora anterior se borra. */
    public function reprogramar(Prospecto $p, CarbonInterface|string $fecha, CarbonInterface|string|null $hoy = null, ?string $hora = null): void
    {
        $hoy = $this->hoy($hoy);
        $p->refresh();
        if ($p->estaCerrado()) {
            throw new ReglaNegocioException('No se puede reprogramar una oportunidad cerrada');
        }
        $f = $this->fecha($fecha, 'fecha de seguimiento', 'proximo_seguimiento');
        if ($f->lt($hoy)) {
            throw new ReglaNegocioException('La fecha de seguimiento no puede ser anterior a hoy', 'proximo_seguimiento');
        }
        $p->proximo_seguimiento = $f->toDateString();
        $p->hora_seguimiento = $this->hora($hora, true);
        $p->save();
    }

    /**
     * Registra un mensaje que el cliente envió por el formulario web (no es un contacto del equipo):
     * queda en el historial de contactos con medio "Formulario web", no cambia el estado y, si la
     * oportunidad está abierta, adelanta el próximo seguimiento a mañana cuando estaba más lejos
     * (o no tenía fecha). En una oportunidad cerrada solo queda registrado.
     */
    public function registrarMensajeEntrante(Prospecto $p, string $texto, CarbonInterface|string|null $hoy = null): Contacto
    {
        $hoy = $this->hoy($hoy);
        $p->refresh();
        $texto = trim($texto);
        if ($texto === '') {
            throw new ReglaNegocioException('El mensaje está vacío', 'mensaje');
        }

        return DB::transaction(function () use ($p, $texto, $hoy) {
            $c = Contacto::create([
                'prospecto_id' => $p->id,
                'user_id' => null,
                'fecha' => $hoy->toDateString(),
                'medio' => Medio::FormularioWeb,
                'resumen' => $texto,
                'proximo_seguimiento' => null,
            ]);
            if ($p->estado->esAbierto()) {
                $manana = $hoy->addDays((int) config('seguimiento.dias_primer_contacto', 1));
                if (! $p->proximo_seguimiento || $p->proximo_seguimiento->gt($manana)) {
                    $p->proximo_seguimiento = $manana->toDateString();
                    $p->hora_seguimiento = null;
                    $p->save();
                }
            }

            return $c;
        });
    }

    // ------------------------------------------------------------ 3. recordatorios

    /**
     * Acciones pendientes calculadas al momento (no se guardan).
     * Grupos: vencidos, hoy, proximos (hasta hoy + N días), sin_seguimiento y estancados
     * (más de N días sin contacto; si nunca hubo contacto, desde el registro).
     * Orden: por fecha de seguimiento y, a igual fecha, por valor estimado descendente.
     *
     * @param  Builder|null  $consulta  consulta base opcional (p. ej. visibles para un usuario)
     * @return array{vencidos: list<Recordatorio>, hoy: list<Recordatorio>, proximos: list<Recordatorio>, sin_seguimiento: list<Recordatorio>, estancados: list<Recordatorio>}
     */
    public function recordatorios(CarbonInterface|string|null $hoy = null, ?int $diasAdelante = null, ?Builder $consulta = null): array
    {
        $hoy = $this->hoy($hoy);
        $diasAdelante ??= (int) config('seguimiento.dias_proximos', 3);
        $diasEstancado = (int) config('seguimiento.dias_estancado', 7);
        $limite = $hoy->addDays($diasAdelante);
        $out = ['vencidos' => [], 'hoy' => [], 'proximos' => [], 'sin_seguimiento' => [], 'estancados' => []];

        $filas = ($consulta ?? Prospecto::query())
            ->abiertos()
            ->with('responsable')
            ->orderBy('proximo_seguimiento')
            ->orderByRaw('hora_seguimiento IS NULL')
            ->orderBy('hora_seguimiento')
            ->orderByDesc('valor_estimado')
            ->orderBy('id')
            ->get();

        // Último contacto del equipo de cada oportunidad, en una sola consulta
        // (los mensajes entrantes del cliente no cuentan como contacto del equipo)
        $ultimos = Contacto::query()
            ->whereIn('prospecto_id', $filas->pluck('id'))
            ->where('medio', '!=', Medio::FormularioWeb->value)
            ->orderByDesc('fecha')->orderByDesc('id')
            ->get(['prospecto_id', 'fecha', 'resumen'])
            ->unique('prospecto_id')
            ->keyBy('prospecto_id');

        foreach ($filas as $p) {
            $c = $ultimos->get($p->id);
            $ult = $c
                ? CarbonImmutable::instance($c->fecha)->startOfDay()
                : CarbonImmutable::instance($p->created_at)->startOfDay();
            $diasSin = $this->dias($ult, $hoy);
            $resumen = $c?->resumen;

            if (! $p->proximo_seguimiento) {
                $out['sin_seguimiento'][] = new Recordatorio($p, $ult, $diasSin, null, $resumen);

                continue;
            }
            $seg = CarbonImmutable::instance($p->proximo_seguimiento)->startOfDay();
            $r = new Recordatorio($p, $ult, $diasSin, $this->dias($seg, $hoy), $resumen);
            if ($seg->lt($hoy)) {
                $out['vencidos'][] = $r;
            } elseif ($seg->eq($hoy)) {
                $out['hoy'][] = $r;
            } elseif ($seg->lte($limite)) {
                $out['proximos'][] = $r;
            }
            if ($diasSin > $diasEstancado) {
                $out['estancados'][] = $r;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ 4. consultas

    /**
     * Estado e historial de una oportunidad.
     *
     * @return array{prospecto: Prospecto, contactos: \Illuminate\Support\Collection, historial: \Illuminate\Support\Collection, total_contactos: int, ultimo_contacto: CarbonImmutable, dias_sin_contacto: int, dias_en_embudo: int, situacion: string}
     */
    public function consultar(Prospecto $p, CarbonInterface|string|null $hoy = null): array
    {
        $hoy = $this->hoy($hoy);
        $p->refresh();
        $p->load('responsable');
        $contactos = $p->contactos()->with('usuario')->orderByDesc('fecha')->orderByDesc('id')->get();
        $historial = $p->historial()->with('usuario')->orderByDesc('id')->get();
        $creado = CarbonImmutable::instance($p->created_at)->startOfDay();
        // Contactos del equipo (los mensajes entrantes del cliente se listan pero no cuentan)
        $delEquipo = $contactos->reject(fn (Contacto $c) => $c->medio->esEntrante())->values();
        $ult = $delEquipo->isNotEmpty() ? CarbonImmutable::instance($delEquipo->first()->fecha)->startOfDay() : $creado;

        if ($p->estaCerrado()) {
            $situacion = $p->estado->label();
        } elseif (! $p->proximo_seguimiento) {
            $situacion = 'Sin seguimiento programado';
        } else {
            $dif = $this->dias($hoy, $p->proximo_seguimiento);
            $situacion = match (true) {
                $dif < 0 => 'Seguimiento VENCIDO hace '.(-$dif).' día(s)',
                $dif === 0 => 'Seguimiento HOY',
                default => "Próximo seguimiento en {$dif} día(s)",
            };
        }

        return [
            'prospecto' => $p,
            'contactos' => $contactos,
            'historial' => $historial,
            'total_contactos' => $delEquipo->count(),
            'ultimo_contacto' => $ult,
            'dias_sin_contacto' => $this->dias($ult, $hoy),
            'dias_en_embudo' => $this->dias($creado, $hoy),
            'situacion' => $situacion,
        ];
    }

    /** Grupos de prospectos (los del Dashboard). Un prospecto puede estar en más de uno. */
    public const GRUPOS = [
        'por_contactar' => 'Por contactar',
        'contactados' => 'Contactados',
        'en_proceso' => 'En cotización o negociación',
        'vencidos' => 'Seguimiento vencido',
        'ganados' => 'Ganados',
        'perdidos' => 'Perdidos',
    ];

    public const DESCRIPCION_GRUPOS = [
        'por_contactar' => 'Abiertos y sin ningún contacto del equipo',
        'contactados' => 'Con al menos un contacto del equipo',
        'en_proceso' => 'Cotización enviada o negociación',
        'vencidos' => 'Abiertos con la fecha de seguimiento pasada',
        'ganados' => 'Cerrados como ganados',
        'perdidos' => 'Cerrados como perdidos',
    ];

    /**
     * Lista de prospectos con filtros: texto, servicio, estado, responsable (id o 'sin'), origen,
     * desde / hasta (fecha de registro), grupo (ver GRUPOS) y solo_abiertos.
     * Cada fila trae contactos_equipo (cantidad) y ultimo_contacto_equipo (fecha); los mensajes
     * entrantes del formulario web no cuentan como contacto del equipo.
     */
    public function listar(array $filtros = [], ?User $usuario = null, CarbonInterface|string|null $hoy = null): Builder
    {
        $delEquipo = fn ($c) => $c->where('medio', '!=', Medio::FormularioWeb->value);
        $q = Prospecto::query()->with('responsable')
            ->withCount(['contactos as contactos_equipo' => $delEquipo])
            ->withMax(['contactos as ultimo_contacto_equipo' => $delEquipo], 'fecha');
        if ($usuario) {
            $q->visiblesPara($usuario);
        }
        if (! empty($filtros['origen'])) {
            $q->where('origen', $filtros['origen'] instanceof Origen ? $filtros['origen']->value : $filtros['origen']);
        }
        if (! empty($filtros['desde'])) {
            $q->whereDate('created_at', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $q->whereDate('created_at', '<=', $filtros['hasta']);
        }
        if (! empty($filtros['grupo'])) {
            $abiertos = array_map(fn (Estado $e) => $e->value, Estado::abiertos());
            match ($filtros['grupo']) {
                'por_contactar' => $q->whereIn('estado', $abiertos)->whereDoesntHave('contactos', $delEquipo),
                'contactados' => $q->whereHas('contactos', $delEquipo),
                'en_proceso' => $q->whereIn('estado', [Estado::CotizacionEnviada->value, Estado::Negociacion->value]),
                'vencidos' => $q->whereIn('estado', $abiertos)
                    ->whereDate('proximo_seguimiento', '<', $this->hoy($hoy)->toDateString()),
                'ganados' => $q->where('estado', Estado::Ganado->value),
                'perdidos' => $q->where('estado', Estado::Perdido->value),
                default => null,
            };
        }
        if (! empty($filtros['servicio'])) {
            $q->where('servicio', $filtros['servicio'] instanceof Servicio ? $filtros['servicio']->value : $filtros['servicio']);
        }
        if (! empty($filtros['estado'])) {
            $q->where('estado', $filtros['estado'] instanceof Estado ? $filtros['estado']->value : $filtros['estado']);
        }
        if (! empty($filtros['responsable'])) {
            $filtros['responsable'] === 'sin'
                ? $q->whereNull('responsable_id')
                : $q->where('responsable_id', (int) $filtros['responsable']);
        }
        if (! empty($filtros['solo_abiertos'])) {
            $q->abiertos();
        }
        if (! empty($filtros['texto'])) {
            $t = '%'.trim($filtros['texto']).'%';
            $q->where(fn (Builder $w) => $w->where('nombre', 'like', $t)->orWhere('empresa', 'like', $t)
                ->orWhere('email', 'like', $t)->orWhere('telefono', 'like', $t));
        }

        return $q->orderByDesc('id');
    }

    /**
     * Resumen por estado (pantalla Hoy): cantidad y valor por estado, prospectos por servicio y tasa de cierre (%).
     *
     * @return array{por_estado: array<string, array{cantidad: int, valor: float}>, por_servicio: array<string, int>, tasa_cierre: float|null}
     */
    public function resumenEmbudo(?Builder $consulta = null): array
    {
        $base = $consulta ?? Prospecto::query();
        $porEstado = [];
        foreach (Estado::cases() as $e) {
            $porEstado[$e->value] = ['cantidad' => 0, 'valor' => 0.0];
        }
        foreach ((clone $base)->reorder()->toBase()->select('estado', DB::raw('COUNT(*) as c'), DB::raw('COALESCE(SUM(valor_estimado),0) as v'))
            ->groupBy('estado')->get() as $r) {
            $porEstado[$r->estado] = ['cantidad' => (int) $r->c, 'valor' => (float) $r->v];
        }
        $porServicio = array_fill_keys(Servicio::valores(), 0);
        foreach ((clone $base)->reorder()->toBase()->select('servicio', DB::raw('COUNT(*) as c'))->groupBy('servicio')->get() as $r) {
            $porServicio[$r->servicio] = (int) $r->c;
        }
        $g = $porEstado[Estado::Ganado->value]['cantidad'];
        $per = $porEstado[Estado::Perdido->value]['cantidad'];

        return [
            'por_estado' => $porEstado,
            'por_servicio' => $porServicio,
            'tasa_cierre' => ($g + $per) > 0 ? round(100 * $g / ($g + $per), 1) : null,
        ];
    }
}
