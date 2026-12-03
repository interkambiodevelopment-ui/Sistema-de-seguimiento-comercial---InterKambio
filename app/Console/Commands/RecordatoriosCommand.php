<?php

namespace App\Console\Commands;

use App\Exceptions\ReglaNegocioException;
use App\Mail\RecordatoriosDiarios;
use App\Models\User;
use App\Services\Recordatorio;
use App\Services\SeguimientoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reporte diario de recordatorios. Con --enviar manda a cada responsable un correo con
 * sus vencidos, de hoy, próximos y estancados; los prospectos sin responsable van a los admin.
 */
class RecordatoriosCommand extends Command
{
    protected $signature = 'seguimiento:recordatorios
                            {--enviar : Envía por correo a cada responsable sus recordatorios}
                            {--dias= : Días hacia adelante para "próximos" (por defecto config/seguimiento.php)}
                            {--fecha= : Simula otra fecha de hoy (AAAA-MM-DD)}';

    protected $description = 'Muestra los recordatorios de seguimiento del día y, con --enviar, los manda por correo';

    /** Grupos que se envían por correo. */
    public const GRUPOS_CORREO = ['vencidos', 'hoy', 'proximos', 'estancados'];

    public function handle(SeguimientoService $svc): int
    {
        try {
            $hoy = $svc->hoy($this->option('fecha') ?: null);
        } catch (ReglaNegocioException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }
        $dias = $this->option('dias') !== null ? max(0, (int) $this->option('dias')) : (int) config('seguimiento.dias_proximos');
        $grupos = $svc->recordatorios($hoy, $dias);

        $this->imprimirReporte($grupos, $hoy->format('d/m/Y'), $dias);

        if ($this->option('enviar')) {
            return $this->enviar($grupos, $hoy);
        }

        return self::SUCCESS;
    }

    /** @param array<string, list<Recordatorio>> $grupos */
    private function imprimirReporte(array $grupos, string $fecha, int $dias): void
    {
        $this->line("=== RECORDATORIOS DE SEGUIMIENTO · {$fecha} ===");
        $secciones = [
            'vencidos' => 'VENCIDOS',
            'hoy' => 'PARA HOY',
            'proximos' => "PRÓXIMOS {$dias} DÍAS",
            'estancados' => 'ESTANCADOS (más de '.config('seguimiento.dias_estancado').' días sin contacto)',
            'sin_seguimiento' => 'SIN FECHA DE SEGUIMIENTO',
        ];
        foreach ($secciones as $clave => $titulo) {
            $this->newLine();
            $this->line("[{$titulo}] (".count($grupos[$clave]).')');
            foreach ($grupos[$clave] as $r) {
                $extra = match ($clave) {
                    'vencidos' => " — atrasado {$r->diasRetraso} d",
                    'estancados', 'sin_seguimiento' => " — {$r->diasSinContacto} d sin contacto",
                    default => '',
                };
                $hora = $r->prospecto->hora_seguimiento ? substr($r->prospecto->hora_seguimiento, 0, 5) : '     ';
                $this->line('  • '.($r->prospecto->proximo_seguimiento?->toDateString() ?? '----------').' '.$hora.'  '
                    .self::mensaje($r).$extra);
            }
        }
    }

    /** Texto de una línea, listo para pegar (por ejemplo en WhatsApp o un correo interno). */
    public static function mensaje(Recordatorio $r): string
    {
        $p = $r->prospecto;

        return "Seguimiento #{$p->id} · {$p->nombre}".($p->empresa ? " ({$p->empresa})" : '')
            ." — {$p->servicio->label()} [{$p->estado->label()}]"
            .' · Tel: '.($p->telefono ?: '-').' · Correo: '.($p->email ?: '-')
            .' · Resp.: '.($p->responsable?->name ?? 'sin asignar');
    }

    /** @param array<string, list<Recordatorio>> $grupos */
    private function enviar(array $grupos, $hoy): int
    {
        $admins = User::admins()->get();
        $porUsuario = [];   // user_id => ['usuario' => User, 'grupos' => [...]]

        foreach (self::GRUPOS_CORREO as $clave) {
            foreach ($grupos[$clave] as $r) {
                $destinatarios = $r->prospecto->responsable ? [$r->prospecto->responsable] : $admins->all();
                foreach ($destinatarios as $u) {
                    $porUsuario[$u->id] ??= ['usuario' => $u, 'grupos' => array_fill_keys(self::GRUPOS_CORREO, [])];
                    $porUsuario[$u->id]['grupos'][$clave][] = $r;
                }
            }
        }

        $this->newLine();
        if ($porUsuario === []) {
            $this->info('No hay recordatorios que enviar.');

            return self::SUCCESS;
        }

        $fallos = 0;
        foreach ($porUsuario as ['usuario' => $u, 'grupos' => $suyos]) {
            try {
                Mail::to($u)->send(new RecordatoriosDiarios($u, $suyos, $hoy));
                $total = array_sum(array_map('count', $suyos));
                $this->info("Correo enviado a {$u->name} <{$u->email}> ({$total} recordatorio(s)).");
            } catch (Throwable $e) {
                $fallos++;
                $this->error("No se pudo enviar a {$u->email}: {$e->getMessage()}");
                report($e);
            }
        }

        return $fallos ? self::FAILURE : self::SUCCESS;
    }
}
