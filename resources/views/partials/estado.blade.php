<span class="ik-chip @if($estado === App\Enums\Estado::Ganado) ik-chip-ganado @elseif($estado === App\Enums\Estado::Perdido) ik-chip-perdido @endif">{{ $estado->label() }}</span>
