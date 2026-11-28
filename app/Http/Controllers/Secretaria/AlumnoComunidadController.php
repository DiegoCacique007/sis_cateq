<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Enums\UserRole as R;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\Comunidad;
use App\Models\Secretaria\Nivel;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleAsignaciones;
use App\Queries\AccessibleComunidades;
use App\Queries\AccessibleInscripciones;
use App\Services\Authorization\AccessContext;
use App\Support\Sacramentos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reporte «Alumnos por comunidad» (periodo activo), con el formato de Gestión de usuarios. Secretaría ve tarjetas,
 * un resumen por comunidad con gráfica y la lista de alumnos; Coordinación de comunidades, solo su comunidad, con
 * tarjetas por sacramento y la lista. Todo pasa por la capa Accessible*, sin modificarla.
 */
class AlumnoComunidadController extends Controller
{
    private const POR_PAGINA = [15, 25, 50, 100];

    public function index(Request $request)
    {
        $request->validate([
            'comunidad_id' => ['nullable', 'integer', 'min:1'],
            'sacramento' => ['nullable', 'string', 'max:255'],
            'numero_nivel' => ['nullable', 'integer', 'min:1'],
        ]);
        $context = app(CatequesisHttp::class)->context($request, C::ViewGroupStudents);
        $esSecretaria = $context->role === R::Secretaria;
        $ruta = $esSecretaria ? 'secretaria.alumnos_comunidades.index' : 'coordinador_comunidades.alumnos_comunidad.index';
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 100);
        $perPage = in_array((int) $request->input('per_page', 15), self::POR_PAGINA, true) ? (int) $request->input('per_page', 15) : 15;
        $seccion = $esSecretaria && $request->query('seccion') === 'sin_asignacion' ? 'sin_asignacion' : 'todos';
        $filtros = array_filter([
            'search' => $search,
            'sacramento' => $request->input('sacramento'),
            'numero_nivel' => $request->input('numero_nivel'),
        ], fn ($valor) => $valor !== null && $valor !== '');

        $assignments = app(AccessibleAsignaciones::class)->for($context);
        $inscriptions = app(AccessibleInscripciones::class)->forStudentReport($context);
        $filtradas = clone $inscriptions;
        if ($request->filled('sacramento') || $request->filled('numero_nivel')) {
            $matching = (clone $assignments)->whereHas('nivel', function ($q) use ($request) {
                $q->when($request->filled('sacramento'), fn ($q) => $q->where('sacramento', $request->input('sacramento')))
                    ->when($request->filled('numero_nivel'), fn ($q) => $q->where('numero', $request->integer('numero_nivel')));
            });
            $filtradas->whereIn('grupo_id', $matching->select('grupo_id'));
        }
        $lista = $seccion === 'sin_asignacion' ? $this->sinAsignacion(clone $filtradas, $context) : clone $filtradas;
        $buscar = fn (Builder $q) => $q->where(fn ($q) => $q
            ->where('alumnos.nombre', 'LIKE', "%{$search}%")
            ->orWhere('alumnos.apellido_paterno', 'LIKE', "%{$search}%")
            ->orWhere('alumnos.apellido_materno', 'LIKE', "%{$search}%"));

        // Lista de alumnos ordenada por comunidad y después por nombre; la paginación conserva filtros y orden.
        $registros = app(AccessibleAlumnos::class)->for($context)
            ->whereIn('alumnos.id', (clone $lista)->select('alumno_id'))
            ->when($request->filled('comunidad_id'), fn ($q) => $q->where('alumnos.comunidad_id', $request->integer('comunidad_id')))
            ->when($search !== '', $buscar)
            ->leftJoin('comunidades', 'alumnos.comunidad_id', '=', 'comunidades.id')
            ->select('alumnos.*')
            ->orderBy('comunidades.comunidad')->orderBy('alumnos.nombre')->orderBy('alumnos.apellido_paterno')
            ->orderBy('alumnos.apellido_materno')->orderBy('alumnos.id')
            ->with(['comunidad', 'inscripciones' => fn ($q) => $q->whereIn('inscripciones.id', (clone $lista)->select('inscripciones.id'))->with('grupo')])
            ->paginate($perPage)->withQueryString();
        $porGrupo = (clone $assignments)->with('nivel')->get()->groupBy('grupo_id');
        foreach ($registros as $alumno) {
            [$tipo, $nivel] = $this->clasificar($alumno->inscripciones, $porGrupo);
            $alumno->setAttribute('etiqueta_nivel', $tipo === 'nivel' ? Sacramentos::etiquetaNivel($nivel?->sacramento, $nivel?->nivel) : null);
            $alumno->setAttribute('aviso_nivel', $tipo === 'sin' && $esSecretaria ? 'sin' : ($tipo === 'nivel' ? null : 'ambigua'));
            $alumno->setAttribute('grupos', $alumno->inscripciones->map(fn ($i) => $i->grupo?->nombre)->filter()->values()->all());
        }

        $tarjetas = $esSecretaria
            ? $this->tarjetasSecretaria($context, $inscriptions, $ruta, $seccion, $request->integer('comunidad_id') ?: null)
            : $this->tarjetasCoordinacion($context, $inscriptions, $assignments, $ruta, (string) $request->input('sacramento', ''));
        $resumen = $esSecretaria ? $this->resumenPorComunidad($context, $filtradas, $porGrupo, $search !== '' ? $buscar : null) : collect();
        $datosGrafica = ['labels' => $resumen->pluck('nombre')->all(), 'values' => $resumen->pluck('total')->all()];

        $comunidades = app(AccessibleComunidades::class)->for($context)->orderBy('comunidad')->get();
        $nivelesDisponibles = Nivel::whereIn('id', (clone $assignments)->select('nivel_id'))->select('numero')->distinct()->orderBy('numero')->get();
        $porPagina = self::POR_PAGINA;

        return view('secretaria.alumnos_comunidades.index', compact(
            'registros', 'comunidades', 'nivelesDisponibles', 'tarjetas', 'resumen', 'datosGrafica', 'esSecretaria',
            'ruta', 'seccion', 'search', 'perPage', 'porPagina', 'filtros'
        ));
    }

    /** Mismo criterio que «Inscritos sin asignación de grupo» de Alumnos. */
    private function sinAsignacion(Builder $inscripciones, AccessContext $context): Builder
    {
        return $inscripciones->where(fn (Builder $q) => $q->whereNull('inscripciones.grupo_id')
            ->orWhereDoesntHave('grupo')
            ->orWhereNotIn('inscripciones.grupo_id', AccessibleAsignaciones::valid()
                ->where('asigna_grupo.periodo_id', $context->activePeriodId)->select('asigna_grupo.grupo_id')));
    }

    /**
     * Nivel de un alumno según sus inscripciones del periodo: una sola inscripción cuyo grupo tiene una única asignación
     * accesible → ['nivel', Nivel]; varias asignaciones o varias inscripciones → ['ambigua', null]; ninguna → ['sin', null].
     */
    private function clasificar(Collection $inscripciones, Collection $porGrupo): array
    {
        if ($inscripciones->count() !== 1) {
            return ['ambigua', null];
        }
        $candidatas = $porGrupo->get($inscripciones->first()->grupo_id, collect());

        return match (true) {
            $candidatas->count() === 1 => ['nivel', $candidatas->first()->nivel],
            $candidatas->count() > 1 => ['ambigua', null],
            default => ['sin', null],
        };
    }

    private function alumnosInscritos(AccessContext $context, Builder $inscripciones): Builder
    {
        return app(AccessibleAlumnos::class)->for($context)->whereIn('alumnos.id', (clone $inscripciones)->select('alumno_id'));
    }

    private function tarjetasSecretaria(AccessContext $context, Builder $inscripciones, string $ruta, string $seccion, ?int $comunidadId): array
    {
        $top = $this->alumnosInscritos($context, $inscripciones)->join('comunidades', 'comunidades.id', '=', 'alumnos.comunidad_id')
            ->groupBy('comunidades.id', 'comunidades.comunidad')
            ->selectRaw('comunidades.id as id, comunidades.comunidad as nombre, count(*) as total')
            ->orderByDesc('total')->orderBy('comunidades.comunidad')->limit(2)->toBase()->get();
        $primera = $top->first();
        $empate = $top->count() === 2 && (int) $top[0]->total === (int) $top[1]->total;

        return array_values(array_filter([
            ['Alumnos inscritos', $this->alumnosInscritos($context, $inscripciones)->count(), route($ruta, ['seccion' => 'todos']),
                'bi-people-fill', 'gu-blue', $seccion === 'todos' && $comunidadId === null],
            ['Comunidades con alumnos', $this->alumnosInscritos($context, $inscripciones)->distinct()->count('alumnos.comunidad_id'),
                route($ruta).'#resumen-comunidades', 'bi-geo-alt-fill', 'gu-green', false],
            $primera ? ['Comunidad con más alumnos: '.$primera->nombre.($empate ? ' (empate)' : ''), (int) $primera->total,
                route($ruta, ['comunidad_id' => $primera->id]), 'bi-trophy-fill', 'gu-orange', $comunidadId === (int) $primera->id] : null,
            ['Sin asignación de grupo válida', $this->alumnosInscritos($context, $this->sinAsignacion(clone $inscripciones, $context))->count(),
                route($ruta, ['seccion' => 'sin_asignacion']), 'bi-diagram-3-fill', 'gu-red', $seccion === 'sin_asignacion'],
        ]));
    }

    private function tarjetasCoordinacion(AccessContext $context, Builder $inscripciones, Builder $asignaciones, string $ruta, string $sacramento): array
    {
        $conSacramento = fn (string $valor) => $this->alumnosInscritos($context, (clone $inscripciones)->whereIn('grupo_id',
            (clone $asignaciones)->whereHas('nivel', fn ($q) => $q->where('sacramento', $valor))->select('grupo_id')))->count();
        $tarjetas = [['Alumnos inscritos', $this->alumnosInscritos($context, $inscripciones)->count(), route($ruta), 'bi-people-fill', 'gu-blue', $sacramento === '']];
        $colores = ['primera_comunion' => ['bi-mortarboard-fill', 'gu-green'], 'confirmacion' => ['bi-award-fill', 'gu-orange']];
        foreach (Sacramentos::ETIQUETAS as $valor => $etiqueta) {
            $tarjetas[] = [$etiqueta, $conSacramento($valor), route($ruta, ['sacramento' => $valor]), ...$colores[$valor], $sacramento === $valor];
        }

        return $tarjetas;
    }

    /** Una fila por comunidad con alumnos (respeta sacramento, nivel y búsqueda): total y desglose; por nombre, como la lista. */
    private function resumenPorComunidad(AccessContext $context, Builder $filtradas, Collection $porGrupo, ?callable $buscar): Collection
    {
        $alumnos = app(AccessibleAlumnos::class)->for($context)->whereIn('alumnos.id', (clone $filtradas)->select('alumno_id'))
            ->when($buscar !== null, $buscar ?? fn ($q) => $q);
        $comunidadDe = (clone $alumnos)->toBase()->pluck('alumnos.comunidad_id', 'alumnos.id');
        $inscripciones = (clone $filtradas)->whereIn('inscripciones.alumno_id', (clone $alumnos)->select('alumnos.id'))
            ->get(['inscripciones.id', 'inscripciones.alumno_id', 'inscripciones.grupo_id'])->groupBy('alumno_id');
        $nombres = Comunidad::query()->whereIn('id', $comunidadDe->unique())->pluck('comunidad', 'id');

        $filas = [];
        foreach ($comunidadDe as $alumnoId => $comunidadId) {
            [$tipo, $nivel] = $this->clasificar($inscripciones->get($alumnoId, collect()), $porGrupo);
            $clave = $tipo === 'nivel' && isset(Sacramentos::ETIQUETAS[$nivel?->sacramento]) ? $nivel->sacramento : 'por_confirmar';
            $filas[$comunidadId] ??= ['id' => (int) $comunidadId, 'nombre' => (string) ($nombres[$comunidadId] ?? ''), 'total' => 0,
                'primera_comunion' => 0, 'confirmacion' => 0, 'por_confirmar' => 0];
            $filas[$comunidadId]['total']++;
            $filas[$comunidadId][$clave]++;
        }

        return collect($filas)->sort(fn ($a, $b) => [$a['nombre'], $a['id']] <=> [$b['nombre'], $b['id']])->values();
    }
}
