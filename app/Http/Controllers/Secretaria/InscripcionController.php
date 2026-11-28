<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Enums\UserRole as R;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\Inscripcion;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleAsignaciones;
use App\Queries\AccessibleComunidades;
use App\Queries\AccessibleEvaluaciones;
use App\Queries\AccessibleGrupos;
use App\Queries\AccessibleInscripciones;
use App\Queries\AccessibleNiveles;
use App\Services\Authorization\AccessContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InscripcionController extends Controller
{
    /**
     * Listado con el formato de Gestión de usuarios, siempre del periodo activo (se cambia con «Periodo actual»).
     * Secretaría ve las inscripciones del periodo de alumnos accesibles, incluidas las de grupos eliminados;
     * los demás roles conservan su lista (forIndex). Todo pasa por la capa Accessible*, sin modificarla.
     */
    public function index(Request $request)
    {
        $context = app(CatequesisHttp::class)->context($request, C::ViewInscriptions);
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 100);
        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        app(CatequesisHttp::class)->enforce(app(\App\Services\Authorization\CatequesisAccess::class)->can($context, C::ViewGroupStudents));
        $esSecretaria = $context->role === R::Secretaria;
        $comunidadId = filter_var($request->query('comunidad_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $grupoId = filter_var($request->query('grupo_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $nivel = (string) $request->query('nivel', '');
        $filtroNivel = $this->filtroNivel($nivel);

        $base = fn () => $esSecretaria
            ? app(AccessibleInscripciones::class)->forStudentReport($context)
                ->whereIn('inscripciones.alumno_id', app(AccessibleAlumnos::class)->for($context)->select('alumnos.id'))
            : app(AccessibleInscripciones::class)->forIndex($context);
        // Una tarjeta por cada sacramento que exista en el catálogo de niveles (el esquema solo admite dos).
        $enCatalogo = app(AccessibleNiveles::class)->for($context)->whereNotNull('sacramento')->distinct()->pluck('sacramento')->all();
        $sacramentos = array_intersect_key(AlumnoController::SACRAMENTOS, array_flip($enCatalogo));
        $secciones = ['todos' => fn (Builder $q) => $q];
        foreach (array_keys($sacramentos) as $sacramento) {
            $secciones[$sacramento] = fn (Builder $q) => $q->whereIn('inscripciones.grupo_id', $this->gruposConNivel($context, fn ($n) => $n->where('sacramento', $sacramento)));
        }
        if ($esSecretaria) {
            // Mismo criterio que «Inscritos sin asignación de grupo» de Alumnos.
            $secciones['sin_asignacion'] = fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('inscripciones.grupo_id')
                ->orWhereDoesntHave('grupo')
                ->orWhereNotIn('inscripciones.grupo_id', AccessibleAsignaciones::valid()
                    ->where('asigna_grupo.periodo_id', $context->activePeriodId)->select('asigna_grupo.grupo_id')));
        }
        $seccion = is_string($request->query('seccion')) && isset($secciones[$request->query('seccion')]) ? $request->query('seccion') : 'todos';
        $resumen = collect($secciones)->map(fn (callable $aplicar) => $aplicar($base())->count())->all();

        $registros = $secciones[$seccion]($base())
            ->leftJoin('alumnos', 'inscripciones.alumno_id', '=', 'alumnos.id')
            ->leftJoin('grupos', 'inscripciones.grupo_id', '=', 'grupos.id')
            ->select('inscripciones.*', 'grupos.nombre as grupo_nombre')
            ->with(['alumno.comunidad', 'grupo' => fn ($q) => $q->withTrashed()])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('alumnos.nombre', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_paterno', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_materno', 'LIKE', "%{$search}%")
                ->orWhere('grupos.nombre', 'LIKE', "%{$search}%")))
            ->when($comunidadId, fn ($q) => $q->where('alumnos.comunidad_id', $comunidadId))
            ->when($grupoId, fn ($q) => $q->where('inscripciones.grupo_id', $grupoId))
            ->when($filtroNivel !== null, fn ($q) => $q->whereIn('inscripciones.grupo_id', $this->gruposConNivel($context, $filtroNivel)))
            ->orderBy('alumnos.nombre')->orderBy('alumnos.apellido_paterno')->paginate($perPage)->withQueryString();
        $this->datosDeTarjeta($registros->getCollection(), $context, $esSecretaria);
        $alumnos = app(AccessibleAlumnos::class)->for($context)->orderBy('nombre')->orderBy('apellido_paterno')->get();
        $alumnos->each(fn ($a) => $a->setAttribute('text', $a->nombre_completo));
        $grupos = app(AccessibleGrupos::class)->for($context)->orderBy('nombre')->get();
        $comunidades = app(AccessibleComunidades::class)->for($context)->orderBy('comunidad')->get();
        $niveles = app(AccessibleNiveles::class)->for($context)->orderBy('numero')->orderBy('nivel')->get();

        return view('secretaria.inscripciones.index', compact(
            'registros', 'alumnos', 'grupos', 'comunidades', 'niveles', 'sacramentos', 'resumen', 'seccion',
            'search', 'comunidadId', 'grupoId', 'nivel', 'perPage'
        ));
    }

    /** Grupos con una asignación accesible del periodo cuyo nivel cumple el filtro (mismo criterio que Alumnos). */
    private function gruposConNivel(AccessContext $context, callable $filtro): Builder
    {
        return app(AccessibleAsignaciones::class)->for($context)->whereHas('nivel', $filtro)->select('asigna_grupo.grupo_id');
    }

    /** «sacramento:primera_comunion», «sacramento:confirmacion» o «nivel:{id}»; cualquier otro valor se ignora. */
    private function filtroNivel(string $nivel): ?callable
    {
        if (preg_match('/^sacramento:(primera_comunion|confirmacion)$/', $nivel, $m)) {
            return fn (Builder $q) => $q->where('sacramento', $m[1]);
        }
        if (preg_match('/^nivel:([1-9]\d*)$/', $nivel, $m)) {
            return fn (Builder $q) => $q->whereKey((int) $m[1]);
        }

        return null;
    }

    /** Nivel, estado de la asignación y número de calificaciones de las inscripciones de la página (sin consultas por tarjeta). */
    private function datosDeTarjeta($inscripciones, AccessContext $context, bool $esSecretaria): void
    {
        $asignaciones = app(AccessibleAsignaciones::class)->for($context)
            ->whereIn('asigna_grupo.grupo_id', $inscripciones->pluck('grupo_id')->filter()->unique())
            ->with('nivel')->get()->groupBy('grupo_id');
        // Calificaciones que el sistema muestra hoy (las mismas que dejarían de verse al eliminar la inscripción).
        $calificaciones = $esSecretaria
            ? app(AccessibleEvaluaciones::class)->for($context)->whereIn('evaluaciones.inscripcion_id', $inscripciones->pluck('id'))
                ->whereNotNull('evaluaciones.calificacion')
                ->selectRaw('evaluaciones.inscripcion_id, count(*) as total')->groupBy('evaluaciones.inscripcion_id')
                ->toBase()->pluck('total', 'inscripcion_id')
            : collect();

        foreach ($inscripciones as $inscripcion) {
            $candidatas = $asignaciones->get($inscripcion->grupo_id, collect());
            $inscripcion->setAttribute('alumno_nombre', $inscripcion->alumno?->nombre_completo);
            $inscripcion->setAttribute('grupo_eliminado', $inscripcion->grupo_id !== null && ($inscripcion->grupo === null || $inscripcion->grupo->trashed()));
            $inscripcion->setAttribute('asignacion', match (true) {
                $candidatas->count() === 1 => 'nivel',
                $candidatas->count() > 1 => 'ambigua',
                default => 'sin',
            });
            $inscripcion->setAttribute('nivel_actual', $candidatas->count() === 1 ? $candidatas->first()->nivel : null);
            $inscripcion->setAttribute('calificaciones_count', (int) ($calificaciones[$inscripcion->id] ?? 0));
        }
    }

    public function store(Request $request)
    {
        $periodoActivoId = session('periodo_activo_id');

        $validated = $request->validate([
            'alumno_id' => [
                'required',
                'exists:alumnos,id',
            ],

            'grupo_id' => [
                'required',
                'exists:grupos,id',
                Rule::unique('inscripciones', 'grupo_id')
                    ->where(function ($query) use ($request, $periodoActivoId) {
                        return $query
                            ->where('alumno_id', $request->alumno_id)
                            ->where('periodo_id', $periodoActivoId)
                            ->whereNull('deleted_at');
                    }),
            ],
        ], [
            'alumno_id.required' => 'Selecciona un alumno.',
            'alumno_id.exists' => 'El alumno seleccionado no existe.',
            'grupo_id.required' => 'Selecciona un grupo.',
            'grupo_id.exists' => 'El grupo seleccionado no existe.',
            'grupo_id.unique' => 'Este alumno ya está inscrito en este grupo y periodo.',
        ]);

        $validated['periodo_id'] = $periodoActivoId;

        Inscripcion::create($validated);

        return redirect()
            ->route('secretaria.inscripciones.index')
            ->with('success', 'Inscripción registrada correctamente.');
    }

    public function update(Request $request, $id)
    {
        $periodoActivoId = session('periodo_activo_id');

        $inscripcion = Inscripcion::findOrFail($id);

        $validated = $request->validate([
            'alumno_id' => [
                'required',
                'exists:alumnos,id',
            ],

            'grupo_id' => [
                'required',
                'exists:grupos,id',
                Rule::unique('inscripciones', 'grupo_id')
                    ->where(function ($query) use ($request, $periodoActivoId) {
                        return $query
                            ->where('alumno_id', $request->alumno_id)
                            ->where('periodo_id', $periodoActivoId)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($inscripcion->id),
            ],
        ], [
            'alumno_id.required' => 'Selecciona un alumno.',
            'alumno_id.exists' => 'El alumno seleccionado no existe.',
            'grupo_id.required' => 'Selecciona un grupo.',
            'grupo_id.exists' => 'El grupo seleccionado no existe.',
            'grupo_id.unique' => 'Este alumno ya está inscrito en este grupo y periodo.',
        ]);

        $validated['periodo_id'] = $periodoActivoId;

        $inscripcion->update($validated);

        return redirect()
            ->route('secretaria.inscripciones.index')
            ->with('success', 'Inscripción actualizada correctamente.');
    }

    public function destroy($id)
    {
        $inscripcion = Inscripcion::findOrFail($id);
        $inscripcion->delete();

        return redirect()
            ->route('secretaria.inscripciones.index')
            ->with('success', 'Inscripción eliminada correctamente.');
    }
}
