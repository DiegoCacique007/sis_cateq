<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\Comunidad;
use App\Models\Secretaria\Inscripcion;
use App\Models\Secretaria\Periodo;
use App\Models\User;
use App\Models\UserStatusChange;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleAsignaciones;
use App\Queries\AccessibleCatequistas;
use App\Queries\AccessibleInscripciones;
use App\Services\Authorization\AccessContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard de Secretaría. Todas las cifras salen de consultas: las de alumnos, inscripciones, grupos y
 * catequistas pasan por la capa Accessible* (sin modificarla); las de cuentas (actividad y solicitudes)
 * no tienen capa y son las mismas que usa Gestión de usuarios.
 */
class DashboardController extends Controller
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const ACTIVIDAD_MAXIMA = 8;

    public function index(Request $request)
    {
        $context = app(CatequesisHttp::class)->context($request, C::ViewStudents);
        $alumnos = app(AccessibleAlumnos::class);
        $inscripciones = app(AccessibleInscripciones::class);
        $asignaciones = app(AccessibleAsignaciones::class);
        $catequistas = app(AccessibleCatequistas::class);
        $hoy = now()->startOfDay();

        $anterior = $this->periodoAnterior($context->activePeriodId);
        // Mismo contexto con el periodo anterior: permite comparar a través de la capa sin modificarla.
        $contextoAnterior = $anterior
            ? new AccessContext($context->userId, $context->role, $context->status, $context->communityId, $anterior->id)
            : null;
        $nombreAnterior = $anterior ? Periodo::nombreLegible($anterior->fecha_inicio, $anterior->fecha_fin) : null;
        $comparar = fn (callable $contar) => $this->comparacion($contar($context), $contextoAnterior ? $contar($contextoAnterior) : null, $nombreAnterior);

        $totalInscripciones = $inscripciones->forStudentReport($context)->count();
        $tarjetas = [
            [
                'clave' => 'alumnos', 'titulo' => 'Alumnos registrados', 'icono' => 'bi-people',
                'valor' => $alumnos->for($context)->count(), 'comparacion' => null,
                'detalle' => $alumnos->for($context)->where('alumnos.created_at', '>=', $hoy->copy()->subDays(29))->count().' dados de alta en los últimos 30 días',
            ],
            ['clave' => 'inscripciones', 'titulo' => 'Inscripciones del periodo', 'icono' => 'bi-card-checklist', 'detalle' => null]
                + $comparar(fn (AccessContext $c) => $inscripciones->forStudentReport($c)->count()),
            ['clave' => 'grupos', 'titulo' => 'Grupos asignados en el periodo', 'icono' => 'bi-diagram-3', 'detalle' => null]
                + $comparar(fn (AccessContext $c) => $asignaciones->for($c)->count()),
            [
                'clave' => 'catequistas', 'titulo' => 'Catequistas con grupo en el periodo', 'icono' => 'bi-person-badge',
                'detalle' => User::where('role', UserRole::Catequista->value)->where('status', 'aprobado')->count().' cuentas de catequista aprobadas',
            ] + $comparar(fn (AccessContext $c) => $catequistas->for($c)->count()),
        ];

        $conGrupo = $inscripciones->forStudentReport($context)->whereNotNull('inscripciones.grupo_id')->count();
        $datos = [
            'inscripcionesPorFecha' => $this->inscripcionesPorFecha($alumnos->for($context), $hoy),
            'altas7Dias' => $this->altasUltimos7Dias($alumnos->for($context), $hoy),
            'alumnosPorComunidad' => $this->alumnosPorComunidad($alumnos->for($context)),
            'inscripcionesConGrupo' => [
                'conGrupo' => $conGrupo,
                'total' => $totalInscripciones,
                'porcentaje' => $totalInscripciones > 0 ? round($conGrupo * 100 / $totalInscripciones, 1) : null,
            ],
        ];

        $ultimasInscripciones = $inscripciones->forStudentReport($context)->with(['alumno.comunidad', 'grupo'])
            ->orderByDesc('inscripciones.created_at')->orderByDesc('inscripciones.id')
            ->limit(8)->get();
        $actividad = $this->actividadReciente();
        $solicitudesPendientes = User::where('status', 'pendiente')->count();

        return view('secretaria.dashboard', compact('tarjetas', 'datos', 'ultimasInscripciones', 'actividad', 'solicitudesPendientes'));
    }

    /** Periodo no eliminado con la fecha de inicio más alta anterior a la del periodo activo. */
    private function periodoAnterior(?int $periodoActivoId): ?Periodo
    {
        $activo = $periodoActivoId ? Periodo::find($periodoActivoId) : null;
        if (! $activo?->fecha_inicio) {
            return null;
        }

        return Periodo::query()->whereKeyNot($activo->getKey())->whereNotNull('fecha_inicio')
            ->whereDate('fecha_inicio', '<', Carbon::parse($activo->fecha_inicio)->toDateString())
            ->orderByDesc('fecha_inicio')->first();
    }

    /** Valor actual y variación porcentual contra el periodo anterior, solo cuando se puede calcular. */
    private function comparacion(int $actual, ?int $previo, ?string $nombreAnterior): array
    {
        if ($previo === null) {
            return ['valor' => $actual, 'comparacion' => ['nota' => 'Sin periodo anterior para comparar']];
        }
        if ($previo === 0) {
            return ['valor' => $actual, 'comparacion' => ['nota' => 'Sin datos en el periodo anterior']];
        }
        $variacion = round(($actual - $previo) * 100 / $previo, 1);

        return ['valor' => $actual, 'comparacion' => [
            'variacion' => $variacion,
            'texto' => ($variacion > 0 ? '+' : '').number_format($variacion, 1, ',', '.').' % vs. '.$nombreAnterior,
        ]];
    }

    /** Conteos por día de creación, indexados por 'Y-m-d'. */
    private function conteoPorDia($query, string $columna, Carbon $desde): Collection
    {
        return $query->where($columna, '>=', $desde)
            ->selectRaw("date({$columna}) as dia, count(*) as total")
            ->groupBy('dia')->toBase()->pluck('total', 'dia')->map(fn ($total) => (int) $total);
    }

    /** Inscripciones de todos los periodos según created_at, de alumnos accesibles: 7 y 30 días, 13 semanas y 12 meses. */
    private function inscripcionesPorFecha($alumnosAccesibles, Carbon $hoy): array
    {
        $inicioMeses = $hoy->copy()->startOfMonth()->subMonths(11);
        $porDia = $this->conteoPorDia(
            Inscripcion::query()->whereIn('inscripciones.alumno_id', $alumnosAccesibles->select('alumnos.id')),
            'inscripciones.created_at', $inicioMeses->copy()->min($hoy->copy()->subDays(90)),
        );
        $dia = fn (Carbon $fecha) => $porDia->get($fecha->format('Y-m-d'), 0);
        $dias = fn (int $n) => [
            'labels' => collect(range($n - 1, 0))->map(fn ($i) => $hoy->copy()->subDays($i)->format('d/m'))->all(),
            'values' => collect(range($n - 1, 0))->map(fn ($i) => $dia($hoy->copy()->subDays($i)))->all(),
        ];

        $inicioSemanas = $hoy->copy()->subDays(90);
        $semanas = collect(range(0, 12))->map(fn ($s) => $inicioSemanas->copy()->addDays($s * 7));
        $meses = collect(range(0, 11))->map(fn ($m) => $inicioMeses->copy()->addMonths($m));

        return [
            '7d' => $dias(7),
            '30d' => $dias(30),
            '90d' => [
                'labels' => $semanas->map(fn (Carbon $inicio) => $inicio->format('d/m'))->all(),
                'values' => $semanas->map(fn (Carbon $inicio) => collect(range(0, 6))->sum(fn ($d) => $dia($inicio->copy()->addDays($d))))->all(),
            ],
            '1y' => [
                'labels' => $meses->map(fn (Carbon $mes) => self::MESES[$mes->month - 1].' '.$mes->year)->all(),
                'values' => $meses->map(fn (Carbon $mes) => $porDia->filter(fn ($total, $fecha) => str_starts_with($fecha, $mes->format('Y-m')))->sum())->all(),
            ],
        ];
    }

    private function altasUltimos7Dias($alumnosAccesibles, Carbon $hoy): array
    {
        $porDia = $this->conteoPorDia($alumnosAccesibles, 'alumnos.created_at', $hoy->copy()->subDays(6));
        $fechas = collect(range(6, 0))->map(fn ($i) => $hoy->copy()->subDays($i));

        return [
            'labels' => $fechas->map(fn (Carbon $f) => $f->format('d/m'))->all(),
            'values' => $fechas->map(fn (Carbon $f) => $porDia->get($f->format('Y-m-d'), 0))->all(),
        ];
    }

    /** Las 5 comunidades con más alumnos y «Otras»; el total coincide con la tarjeta de alumnos. */
    private function alumnosPorComunidad($alumnosAccesibles): array
    {
        $filas = $alumnosAccesibles->join('comunidades', 'comunidades.id', '=', 'alumnos.comunidad_id')
            ->groupBy('comunidades.id', 'comunidades.comunidad')
            ->selectRaw('comunidades.comunidad as nombre, count(*) as total')
            ->orderByDesc('total')->orderBy('comunidades.comunidad')
            ->toBase()->get()->map(fn ($fila) => ['nombre' => (string) $fila->nombre, 'total' => (int) $fila->total]);
        $principales = $filas->take(5);
        $otras = $filas->slice(5)->sum('total');

        return [
            'labels' => $principales->pluck('nombre')->when($otras > 0, fn ($c) => $c->push('Otras'))->values()->all(),
            'values' => $principales->pluck('total')->when($otras > 0, fn ($c) => $c->push($otras))->values()->all(),
            'total' => $filas->sum('total'),
        ];
    }

    /** Últimos eventos de cuentas: solicitudes, aprobaciones y cambios registrados en user_status_changes. Sin correos. */
    private function actividadReciente(): Collection
    {
        $hace = fn ($fecha) => Carbon::parse($fecha)->locale(app()->getLocale())->diffForHumans();
        $rol = fn (?string $valor) => $valor === null ? null : (UserRole::tryFrom($valor)?->label() ?? $valor);
        $eventos = collect();

        foreach (User::where('status', 'pendiente')->latest()->limit(self::ACTIVIDAD_MAXIMA)->get(['id', 'name', 'created_at']) as $usuario) {
            $eventos->push(['tipo' => 'solicitud', 'icono' => 'bi-person-plus', 'titulo' => 'Nueva solicitud de cuenta',
                'detalle' => [$usuario->name], 'fecha' => Carbon::parse($usuario->created_at)]);
        }

        $cambios = UserStatusChange::query()->orderByDesc('created_at')->limit(self::ACTIVIDAD_MAXIMA)->get();
        // Reactivar una cuenta también rellena approved_at: ese evento ya se muestra como «Cuenta reactivada».
        $reactivaciones = $cambios->where('action', 'reactivar')->where('to_status', 'aprobado');
        $aprobados = User::whereNotNull('approved_at')->orderByDesc('approved_at')->limit(self::ACTIVIDAD_MAXIMA)->get(['id', 'name', 'role', 'approved_at']);
        foreach ($aprobados as $usuario) {
            $aprobado = Carbon::parse($usuario->approved_at);
            if ($reactivaciones->contains(fn ($c) => $c->user_id === $usuario->id && abs($c->created_at->diffInSeconds($aprobado)) <= 5)) {
                continue;
            }
            $eventos->push(['tipo' => 'aprobada', 'icono' => 'bi-person-check', 'titulo' => 'Cuenta aprobada',
                'detalle' => array_filter([$usuario->name, $rol($usuario->role)]), 'fecha' => $aprobado]);
        }

        $nombres = User::whereIn('id', $cambios->pluck('user_id')->merge($cambios->pluck('changed_by'))->filter()->unique())->pluck('name', 'id');
        $comunidades = Comunidad::withTrashed()->whereIn('id', $cambios->pluck('to_comunidad_id')->filter()->unique())->pluck('comunidad', 'id');
        foreach ($cambios as $cambio) {
            [$titulo, $icono] = match ($cambio->action) {
                'bloquear' => ['Cuenta bloqueada', 'bi-lock'],
                'reactivar' => ['Cuenta reactivada', 'bi-unlock'],
                'cambiar_rol' => ['Rol cambiado: '.$rol($cambio->from_role).' → '.$rol($cambio->to_role), 'bi-person-gear'],
                'cambiar_comunidad' => [$cambio->to_comunidad_id
                    ? 'Comunidad cambiada a '.($comunidades[$cambio->to_comunidad_id] ?? 'otra comunidad')
                    : 'Comunidad retirada', 'bi-geo-alt'],
                default => ['Cambio en la cuenta', 'bi-pencil'],
            };
            $eventos->push(['tipo' => $cambio->action, 'icono' => $icono, 'titulo' => $titulo, 'fecha' => $cambio->created_at,
                'detalle' => array_filter([$nombres[$cambio->user_id] ?? 'Cuenta eliminada',
                    $cambio->changed_by ? 'por '.($nombres[$cambio->changed_by] ?? 'una cuenta eliminada') : null])]);
        }

        return $eventos->sortByDesc(fn ($e) => $e['fecha']->getTimestamp())->take(self::ACTIVIDAD_MAXIMA)->values()
            ->map(fn ($e) => $e + ['hace' => $hace($e['fecha'])]);
    }
}
