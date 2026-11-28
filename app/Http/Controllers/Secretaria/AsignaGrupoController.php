<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\AsignaGrupo;
use App\Models\User;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleEvaluaciones;
use App\Queries\AccessibleInscripciones;
use App\Services\Authorization\AccessContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AsignaGrupoController extends Controller
{
    public const SECCIONES = ['todos', 'catequista_sin_acceso', 'varias', 'sin_alumnos'];

    /**
     * Listado con el formato de Gestión de usuarios, siempre del periodo activo. La lista y las tarjetas usan la consulta
     * directa de siempre (Secretaría debe ver también las asignaciones incompletas, que la capa Accessible* excluye);
     * los conteos de alumnos inscritos y de calificaciones pasan por la capa, sin modificarla.
     */
    public function index(Request $request)
    {
        $context = app(CatequesisHttp::class)->context($request, C::ManageAssignments);
        $periodoId = session('periodo_activo_id');
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 100);
        $perPage = (int) $request->input('per_page', 25);

        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 25;
        }

        $seccion = in_array($request->query('seccion'), self::SECCIONES, true) ? $request->query('seccion') : 'todos';
        $comunidadId = filter_var($request->query('comunidad_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $catequistaId = filter_var($request->query('catequista_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $nivel = (string) $request->query('nivel', '');
        // «sacramento:primera_comunion», «sacramento:confirmacion» o «nivel:{id}»; cualquier otro valor se ignora.
        $sacramentoFiltro = preg_match('/^sacramento:(primera_comunion|confirmacion)$/', $nivel, $m) === 1 ? $m[1] : null;
        $nivelFiltro = preg_match('/^nivel:([1-9]\d*)$/', $nivel, $m) === 1 ? (int) $m[1] : null;

        $base = fn () => AsignaGrupo::query()->where('asigna_grupo.periodo_id', $periodoId);
        $aprobados = fn () => User::query()->where('role', 'catequista')->where('status', 'aprobado')->select('id');
        // Grupos con más de una asignación (no eliminada) en el periodo.
        $repetidos = fn () => AsignaGrupo::query()->where('periodo_id', $periodoId)->whereNotNull('grupo_id')
            ->groupBy('grupo_id')->havingRaw('count(*) > 1')->select('grupo_id');
        $gruposConAlumnos = fn () => $this->inscripciones($context)->whereNotNull('inscripciones.grupo_id')->select('inscripciones.grupo_id');
        $secciones = [
            'todos' => fn (Builder $q) => $q,
            'catequista_sin_acceso' => fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('asigna_grupo.catequista_id')
                ->orWhereNotIn('asigna_grupo.catequista_id', $aprobados())),
            'varias' => fn (Builder $q) => $q->whereIn('asigna_grupo.grupo_id', $repetidos()),
            'sin_alumnos' => fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('asigna_grupo.grupo_id')
                ->orWhereNotIn('asigna_grupo.grupo_id', $gruposConAlumnos())),
        ];
        $resumen = collect($secciones)->map(fn (callable $aplicar) => $aplicar($base())->count())->all();
        $catequistasSinGrupo = User::query()->where('role', 'catequista')->where('status', 'aprobado')
            ->whereNotIn('id', $base()->whereNotNull('asigna_grupo.catequista_id')->select('asigna_grupo.catequista_id'))->count();

        $registros = $secciones[$seccion]($base())
            ->leftJoin('comunidades', 'asigna_grupo.comunidad_id', '=', 'comunidades.id')
            ->leftJoin('grupos', 'asigna_grupo.grupo_id', '=', 'grupos.id')
            ->leftJoin('niveles', 'asigna_grupo.nivel_id', '=', 'niveles.id')
            ->leftJoin('periodos', 'asigna_grupo.periodo_id', '=', 'periodos.id')
            ->leftJoin('users', 'asigna_grupo.catequista_id', '=', 'users.id')
            ->select(
                'asigna_grupo.*',
                'comunidades.comunidad as comunidad_nombre',
                'grupos.nombre as grupo_nombre',
                'niveles.nivel as nivel_nombre',
                'niveles.sacramento as nivel_sacramento',
                'niveles.deleted_at as nivel_eliminado',
                'periodos.fecha_inicio',
                'periodos.fecha_fin',
                'users.name as catequista_nombre',
                'users.role as catequista_rol',
                'users.status as catequista_estado'
            )
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('comunidades.comunidad', 'LIKE', "%{$search}%")
                        ->orWhere('grupos.nombre', 'LIKE', "%{$search}%")
                        ->orWhere('niveles.nivel', 'LIKE', "%{$search}%")
                        ->orWhere('users.name', 'LIKE', "%{$search}%");
                });
            })
            ->when($comunidadId, fn ($q) => $q->where('asigna_grupo.comunidad_id', $comunidadId))
            ->when($catequistaId, fn ($q) => $q->where('asigna_grupo.catequista_id', $catequistaId))
            ->when($sacramentoFiltro, fn ($q) => $q->where('niveles.sacramento', $sacramentoFiltro))
            ->when($nivelFiltro, fn ($q) => $q->where('asigna_grupo.nivel_id', $nivelFiltro))
            ->orderBy('comunidades.comunidad')
            ->orderBy('grupos.nombre')
            ->paginate($perPage)
            ->withQueryString();

        $this->datosDeTarjeta($registros->getCollection(), $context, $repetidos()->pluck('grupo_id')->flip());

        $registros->getCollection()->transform(function ($registro) {
            $registro->periodo_nombre = $this->formatearPeriodo($registro->fecha_inicio, $registro->fecha_fin);
            return $registro;
        });

        // Filtro «Catequista»: los aprobados y, además, quienes tienen una asignación en el periodo aunque ya no lo estén.
        $catequistasFiltro = User::query()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('role', 'catequista')->where('status', 'aprobado'))
                ->orWhereIn('id', $base()->whereNotNull('asigna_grupo.catequista_id')->select('asigna_grupo.catequista_id')))
            ->orderBy('name')->get(['id', 'name', 'role', 'status']);
        $nivelesFiltro = DB::table('niveles')->whereNull('deleted_at')->select('id', 'nivel', 'sacramento')->orderBy('nivel')->get();

        $comunidades = DB::table('comunidades')
            ->whereNull('deleted_at')
            ->select('id', 'comunidad')
            ->orderBy('comunidad')
            ->get();

        $grupos = DB::table('grupos')
            ->whereNull('deleted_at')
            ->select('id', 'nombre')
            ->orderBy('nombre')
            ->get();

        $niveles = DB::table('niveles')
            ->whereNull('deleted_at')
            ->select('id', 'nivel')
            ->orderBy('nivel')
            ->get();

        $periodos = DB::table('periodos')
            ->whereNull('deleted_at')
            ->select('id', 'fecha_inicio', 'fecha_fin')
            ->orderBy('fecha_inicio', 'desc')
            ->get()
            ->map(function ($periodo) {
                $periodo->text = $this->formatearPeriodo($periodo->fecha_inicio, $periodo->fecha_fin);
                return $periodo;
            });

        $catequistas = DB::table('users')
            ->where('role', 'catequista')
            ->where('status', 'aprobado')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return view('secretaria.asigna_grupo.index', compact(
            'registros',
            'comunidades',
            'grupos',
            'niveles',
            'periodos',
            'catequistas',
            'resumen',
            'seccion',
            'search',
            'comunidadId',
            'catequistaId',
            'nivel',
            'perPage',
            'catequistasSinGrupo',
            'catequistasFiltro',
            'nivelesFiltro'
        ));
    }

    /** Inscripciones del periodo de alumnos accesibles: la misma base que la pantalla Inscripciones (capa Accessible*). */
    private function inscripciones(AccessContext $context): Builder
    {
        return app(AccessibleInscripciones::class)->forStudentReport($context)
            ->whereIn('inscripciones.alumno_id', app(AccessibleAlumnos::class)->for($context)->select('alumnos.id'));
    }

    /** Alumnos inscritos y calificaciones por grupo, y avisos de cada asignación de la página (sin consultas por tarjeta). */
    private function datosDeTarjeta($asignaciones, AccessContext $context, $repetidos): void
    {
        $grupos = $asignaciones->pluck('grupo_id')->filter()->unique();
        $alumnos = $this->inscripciones($context)->whereIn('inscripciones.grupo_id', $grupos)
            ->selectRaw('inscripciones.grupo_id, count(*) as total')->groupBy('inscripciones.grupo_id')
            ->toBase()->pluck('total', 'grupo_id');
        $calificaciones = app(AccessibleEvaluaciones::class)->for($context)
            ->join('inscripciones', 'inscripciones.id', '=', 'evaluaciones.inscripcion_id')
            ->whereIn('inscripciones.grupo_id', $grupos)->whereNotNull('evaluaciones.calificacion')
            ->selectRaw('inscripciones.grupo_id, count(*) as total')->groupBy('inscripciones.grupo_id')
            ->toBase()->pluck('total', 'grupo_id');

        foreach ($asignaciones as $asignacion) {
            $asignacion->setAttribute('alumnos_count', (int) ($alumnos[$asignacion->grupo_id] ?? 0));
            $asignacion->setAttribute('calificaciones_count', (int) ($calificaciones[$asignacion->grupo_id] ?? 0));
            $asignacion->setAttribute('grupo_repetido', $asignacion->grupo_id !== null && $repetidos->has($asignacion->grupo_id));
            $asignacion->setAttribute('aviso_catequista', match (true) {
                $asignacion->catequista_id === null || $asignacion->catequista_nombre === null => 'Sin catequista',
                $asignacion->catequista_rol !== 'catequista' => 'Sin rol de catequista',
                $asignacion->catequista_estado === 'bloqueado' => 'Catequista bloqueado',
                $asignacion->catequista_estado !== 'aprobado' => 'Cuenta del catequista pendiente',
                default => null,
            });
        }
    }

    public function store(Request $request)
    {
        $periodoActivoId = session('periodo_activo_id');

        $validated = $request->validate([
            'comunidad_id' => ['required', 'exists:comunidades,id'],
            'grupo_id' => ['required', 'exists:grupos,id'],
            'nivel_id' => ['required', 'exists:niveles,id'],
            'catequista_id' => [
                'required',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('role', 'catequista')
                        ->where('status', 'aprobado');
                }),
            ],
        ], [
            'comunidad_id.required' => 'Selecciona una comunidad.',
            'comunidad_id.exists' => 'La comunidad seleccionada no existe.',
            'grupo_id.required' => 'Selecciona un grupo.',
            'grupo_id.exists' => 'El grupo seleccionado no existe.',
            'nivel_id.required' => 'Selecciona un nivel.',
            'nivel_id.exists' => 'El nivel seleccionado no existe.',
            'catequista_id.required' => 'Selecciona un catequista.',
            'catequista_id.exists' => 'El catequista seleccionado no existe o no está aprobado.',
        ]);

        $existente = AsignaGrupo::withTrashed()
            ->where('comunidad_id', $validated['comunidad_id'])
            ->where('grupo_id', $validated['grupo_id'])
            ->where('nivel_id', $validated['nivel_id'])
            ->where('catequista_id', $validated['catequista_id'])
            ->where('periodo_id', $periodoActivoId)
            ->first();

        if ($existente) {
            if ($existente->trashed()) {
                $existente->restore();

                return redirect()
                    ->route('secretaria.asigna_grupo.index')
                    ->with('success', 'La asignación existía anteriormente y fue reactivada correctamente.');
            }

            return back()
                ->withErrors([
                    'catequista_id' => 'Esta asignación de grupo ya existe.',
                ])
                ->withInput();
        }

        $validated['periodo_id'] = $periodoActivoId;

        AsignaGrupo::create($validated);

        return redirect()
            ->route('secretaria.asigna_grupo.index')
            ->with('success', 'Asignación registrada correctamente.');
    }

    public function update(Request $request, $id)
    {
        $periodoActivoId = session('periodo_activo_id');
        $asignaGrupo = AsignaGrupo::findOrFail($id);

        $validated = $request->validate([
            'comunidad_id' => ['required', 'exists:comunidades,id'],
            'grupo_id' => ['required', 'exists:grupos,id'],
            'nivel_id' => ['required', 'exists:niveles,id'],
            'catequista_id' => [
                'required',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('role', 'catequista')
                        ->where('status', 'aprobado');
                }),
            ],
        ], [
            'comunidad_id.required' => 'Selecciona una comunidad.',
            'comunidad_id.exists' => 'La comunidad seleccionada no existe.',
            'grupo_id.required' => 'Selecciona un grupo.',
            'grupo_id.exists' => 'El grupo seleccionado no existe.',
            'nivel_id.required' => 'Selecciona un nivel.',
            'nivel_id.exists' => 'El nivel seleccionado no existe.',
            'catequista_id.required' => 'Selecciona un catequista.',
            'catequista_id.exists' => 'El catequista seleccionado no existe o no está aprobado.',
        ]);

        $duplicada = AsignaGrupo::withTrashed()
            ->where('comunidad_id', $validated['comunidad_id'])
            ->where('grupo_id', $validated['grupo_id'])
            ->where('nivel_id', $validated['nivel_id'])
            ->where('catequista_id', $validated['catequista_id'])
            ->where('periodo_id', $periodoActivoId)
            ->where('id', '!=', $asignaGrupo->id)
            ->first();

        if ($duplicada) {
            return back()
                ->withErrors([
                    'catequista_id' => 'Ya existe una asignación con estos mismos datos.',
                ])
                ->withInput();
        }

        $validated['periodo_id'] = $periodoActivoId;

        $asignaGrupo->update($validated);

        return redirect()
            ->route('secretaria.asigna_grupo.index')
            ->with('success', 'Asignación actualizada correctamente.');
    }

    public function destroy($id)
    {
        $asignaGrupo = AsignaGrupo::findOrFail($id);
        $asignaGrupo->delete();

        return redirect()
            ->route('secretaria.asigna_grupo.index')
            ->with('success', 'Asignación eliminada correctamente.');
    }

    private function formatearPeriodo($fechaInicio, $fechaFin): string
    {
        $inicio = Carbon::parse($fechaInicio)->locale('es')->translatedFormat('F Y');
        $fin = Carbon::parse($fechaFin)->locale('es')->translatedFormat('F Y');

        return ucfirst($inicio) . ' - ' . ucfirst($fin);
    }
}
