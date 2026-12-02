<?php

namespace App\Services;

use App\Enums\Origen;
use App\Enums\Rol;
use App\Enums\Servicio;
use App\Mail\AvisoFormularioWeb;
use App\Models\Prospecto;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Recibe las solicitudes del formulario de contacto de interkambio.pe.
 *
 * - Persona nueva: crea el prospecto (origen Formulario web, servicio por defecto si no indica uno
 *   válido, asunto y mensaje en las notas) y lo asigna por turnos entre los vendedores.
 * - Persona que ya existe (mismo correo o teléfono): registra un mensaje entrante en su ficha.
 * - En ambos casos avisa por correo al responsable y a los administradores.
 */
class FormularioWebService
{
    public function __construct(private SeguimientoService $svc) {}

    /**
     * @param  array{nombre?: string, email?: string, telefono?: string, empresa?: string, servicio?: string, asunto?: string, mensaje?: string}  $datos
     * @return array{accion: 'creado'|'mensaje_registrado', prospecto: Prospecto}
     */
    public function recibir(array $datos, CarbonInterface|string|null $hoy = null): array
    {
        $email = trim((string) ($datos['email'] ?? ''));
        $telefono = trim((string) ($datos['telefono'] ?? ''));
        $asunto = trim((string) ($datos['asunto'] ?? ''));
        $mensaje = trim((string) ($datos['mensaje'] ?? ''));

        if ($dup = $this->svc->buscarDuplicado($email, $telefono)) {
            $p = $dup[0];
            $this->svc->registrarMensajeEntrante($p, $this->textoMensaje($asunto, $mensaje, true), $hoy);
            $p->refresh();
            $this->avisar($p, 'mensaje_registrado', $asunto, $mensaje);

            return ['accion' => 'mensaje_registrado', 'prospecto' => $p];
        }

        [$servicio, $notaServicio] = $this->resolverServicio($datos['servicio'] ?? null);
        $notas = trim($this->textoMensaje($asunto, $mensaje, false)."\n".$notaServicio);

        $p = $this->svc->crearProspecto([
            'nombre' => $datos['nombre'] ?? '',
            'email' => $email,
            'telefono' => $telefono,
            'empresa' => $datos['empresa'] ?? '',
            'servicio' => $servicio,
            'origen' => Origen::FormularioWeb,
            'notas' => $notas,
            'responsable_id' => $this->siguienteVendedor()?->id,
        ], null, $hoy);

        $this->avisar($p, 'creado', $asunto, $mensaje);

        return ['accion' => 'creado', 'prospecto' => $p];
    }

    private function textoMensaje(string $asunto, string $mensaje, bool $repetido): string
    {
        $partes = [];
        if ($repetido) {
            $partes[] = 'Volvió a escribir por el formulario web.';
        }
        if ($asunto !== '') {
            $partes[] = "Asunto: {$asunto}";
        }
        if ($mensaje !== '') {
            $partes[] = "Mensaje: {$mensaje}";
        }

        return implode("\n", $partes) ?: 'Solicitud recibida por el formulario web (sin mensaje).';
    }

    /**
     * Acepta el valor del enum ("tienda_virtual") o la etiqueta ("Tienda virtual"), sin distinguir
     * mayúsculas ni tildes. Si no coincide, usa el servicio por defecto y deja una nota.
     *
     * @return array{0: Servicio, 1: string}
     */
    public function resolverServicio(?string $texto): array
    {
        $texto = trim((string) $texto);
        $normal = fn (string $s) => Str::of($s)->ascii()->lower()->squish()->toString();
        if ($texto !== '') {
            foreach (Servicio::cases() as $s) {
                if (in_array($normal($texto), [$normal($s->value), $normal($s->label())], true)) {
                    return [$s, ''];
                }
            }
        }
        $defecto = Servicio::tryFrom((string) config('seguimiento.formulario_web.servicio_defecto')) ?? Servicio::DisenoWeb;
        $nota = 'Servicio por confirmar'.($texto !== '' ? " (indicado en la web: {$texto})" : '').'.';

        return [$defecto, $nota];
    }

    /**
     * Reparto por turnos entre los vendedores (por orden de alta): el siguiente al responsable del
     * último prospecto que llegó por el formulario. Null si no hay vendedores.
     */
    public function siguienteVendedor(): ?User
    {
        $vendedores = User::where('rol', Rol::Vendedor->value)->orderBy('id')->get();
        if ($vendedores->isEmpty()) {
            return null;
        }
        $ultimo = Prospecto::where('origen', Origen::FormularioWeb->value)
            ->whereIn('responsable_id', $vendedores->pluck('id'))
            ->orderByDesc('id')
            ->value('responsable_id');

        return $vendedores->first(fn (User $u) => $ultimo !== null && $u->id > $ultimo) ?? $vendedores->first();
    }

    /** Correo inmediato al responsable y a los administradores (un fallo de correo no detiene el registro). */
    private function avisar(Prospecto $p, string $accion, string $asunto, string $mensaje): void
    {
        /** @var Collection<int, User> $destinatarios */
        $destinatarios = User::admins()->get();
        if ($p->responsable) {
            $destinatarios->push($p->responsable);
        }
        foreach ($destinatarios->unique('id') as $u) {
            try {
                Mail::to($u)->send(new AvisoFormularioWeb($p, $accion, $asunto, $mensaje));
            } catch (Throwable $e) {
                Log::warning("No se pudo enviar el aviso del formulario web a {$u->email}: {$e->getMessage()}");
            }
        }
    }
}
