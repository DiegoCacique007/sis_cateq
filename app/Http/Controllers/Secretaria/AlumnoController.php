<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Enums\UserRole as R;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\Alumno;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleAsignaciones;
use App\Queries\AccessibleComunidades;
use App\Queries\AccessibleInscripciones;
use App\Queries\AccessibleNiveles;
use App\Services\Authorization\AccessContext;
use App\Services\Authorization\CatequesisAccess;
use App\Support\Sacramentos;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlumnoController extends Controller
{
    public const SECCIONES = ['todos', 'inscritos', 'sin_inscripcion', 'sin_asignacion'];

    public const SACRAMENTOS = Sacramentos::ETIQUETAS;

    /**
     * Listado con el formato de Gestión de usuarios. Todas las cifras pasan por la capa Accessible* (sin modificarla).
     * Secretaría ve a todos los alumnos registrados no eliminados; los demás roles conservan su lista (forIndex).
     */
    public function index(Request $request)
    {
        $http = app(CatequesisHttp::class);
        $context = $http->context($request, C::ViewStudents);
        $http->enforce(app(CatequesisAccess::class)->can($context, C::ViewGroupStudents));

        $search = mb_substr(trim((string) $request->input('search', '')), 0, 100);
        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        $seccion = in_array($request->query('seccion'), self::SECCIONES, true) ? $request->query('seccion') : 'todos';
        $comunidadId = filter_var($request->query('comunidad_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $nivel = (string) $request->query('nivel', '');
        $filtroNivel = $this->filtroNivel($nivel);

        $base = fn () => $context->role === R::Secretaria
            ? app(AccessibleAlumnos::class)->for($context)
            : app(AccessibleAlumnos::class)->forIndex($context);
        $secciones = $this->secciones($context);
        $resumen = collect($secciones)->map(fn (callable $aplicar) => $aplicar($base())->count())->all();

        $registros = $secciones[$seccion]($base())
            ->leftJoin('comunidades', 'alumnos.comunidad_id', '=', 'comunidades.id')
            ->select('alumnos.*', 'comunidades.comunidad as comunidad_nombre')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('alumnos.nombre', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_paterno', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_materno', 'LIKE', "%{$search}%")
                ->orWhere('comunidades.comunidad', 'LIKE', "%{$search}%")))
            ->when($comunidadId, fn ($q) => $q->where('alumnos.comunidad_id', $comunidadId))
            ->when($filtroNivel !== null, fn ($q) => $q->whereIn('alumnos.id',
                app(AccessibleInscripciones::class)->forStudentReport($context)
                    ->whereIn('inscripciones.grupo_id', app(AccessibleAsignaciones::class)->for($context)->whereHas('nivel', $filtroNivel)->select('asigna_grupo.grupo_id'))
                    ->select('inscripciones.alumno_id')))
            ->orderBy('alumnos.nombre')->orderBy('alumnos.apellido_paterno')
            ->paginate($perPage)->withQueryString();
        $this->datosDelPeriodo($registros->getCollection(), $context);

        $comunidades = app(AccessibleComunidades::class)->for($context)->orderBy('comunidad')->get();
        $niveles = app(AccessibleNiveles::class)->for($context)->orderBy('numero')->orderBy('nivel')->get();
        $sacramentos = self::SACRAMENTOS;

        return view('secretaria.alumnos.index', compact(
            'registros', 'comunidades', 'niveles', 'sacramentos', 'resumen', 'seccion', 'search', 'comunidadId', 'nivel', 'perPage'
        ));
    }

    /** Secciones de las tarjetas de resumen. «Inscritos» = inscripción en el periodo activo según la capa. */
    private function secciones(AccessContext $context): array
    {
        $inscritos = fn () => app(AccessibleInscripciones::class)->forStudentReport($context)->select('inscripciones.alumno_id');
        // Inscritos cuyo grupo no tiene una asignación válida en el periodo (sin catequista, sin nivel o eliminada) o fue eliminado.
        $sinAsignacion = fn () => app(AccessibleInscripciones::class)->forStudentReport($context)
            ->where(fn (Builder $q) => $q->whereNull('inscripciones.grupo_id')
                ->orWhereDoesntHave('grupo')
                ->orWhereNotIn('inscripciones.grupo_id', AccessibleAsignaciones::valid()
                    ->where('asigna_grupo.periodo_id', $context->activePeriodId)->select('asigna_grupo.grupo_id')))
            ->select('inscripciones.alumno_id');

        return [
            'todos' => fn (Builder $q) => $q,
            'inscritos' => fn (Builder $q) => $q->whereIn('alumnos.id', $inscritos()),
            'sin_inscripcion' => fn (Builder $q) => $q->whereNotIn('alumnos.id', $inscritos()),
            'sin_asignacion' => fn (Builder $q) => $q->whereIn('alumnos.id', $sinAsignacion()),
        ];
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

    /** Inscripción, grupo y nivel del periodo activo de los alumnos de la página (sin consultas por alumno). */
    private function datosDelPeriodo($alumnos, AccessContext $context): void
    {
        $inscripciones = app(AccessibleInscripciones::class)->forStudentReport($context)
            ->whereIn('inscripciones.alumno_id', $alumnos->pluck('id'))->with('grupo')->get()->groupBy('alumno_id');
        $asignaciones = app(AccessibleAsignaciones::class)->for($context)
            ->whereIn('asigna_grupo.grupo_id', $inscripciones->flatten()->pluck('grupo_id')->filter()->unique())
            ->with('nivel')->get()->groupBy('grupo_id');

        foreach ($alumnos as $alumno) {
            $propias = $inscripciones->get($alumno->id, collect());
            // Mismo criterio que Alumnos por comunidad: una sola asignación válida del grupo → su nivel; si no, por confirmar.
            $candidatas = $propias->count() === 1 ? $asignaciones->get($propias->first()->grupo_id, collect()) : collect();
            $alumno->setAttribute('inscrito_periodo', $propias->isNotEmpty());
            $alumno->setAttribute('grupos_periodo', $propias->map(fn ($i) => $i->grupo?->nombre)->filter()->values()->all());
            $alumno->setAttribute('nivel_periodo', $candidatas->count() === 1 ? $candidatas->first()->nivel : null);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['required', 'string', 'max:255'],
            'apellido_materno' => ['nullable', 'string', 'max:255'],
            'comunidad_id' => [
                'required',
                'exists:comunidades,id',
                Rule::unique('alumnos', 'comunidad_id')
                    ->where('nombre', $request->nombre)
                    ->where('apellido_paterno', $request->apellido_paterno)
                    ->where('apellido_materno', $request->apellido_materno)
                    ->whereNull('deleted_at'),
            ],
            'fecha_nacimiento' => ['nullable', 'date'],
        ], [
            'nombre.required' => 'El nombre del alumno es obligatorio.',
            'apellido_paterno.required' => 'El apellido paterno es obligatorio.',
            'comunidad_id.required' => 'Selecciona una comunidad.',
            'comunidad_id.exists' => 'La comunidad seleccionada no existe.',
            'comunidad_id.unique' => 'Este alumno ya está registrado en esta comunidad.',
            'fecha_nacimiento.date' => 'La fecha de nacimiento no es válida.',
        ]);

        if (! empty($validated['fecha_nacimiento'])) {
            $fechaNacimiento = Carbon::parse($validated['fecha_nacimiento']);
            $hoy = Carbon::now();

            if (($hoy->year - $fechaNacimiento->year) < 7) {
                return back()
                    ->withInput()
                    ->with('error', 'No se puede continuar: El alumno tiene menos de 7 años y no cumple los 7 en el año en curso.');
            }

            if ($fechaNacimiento->age >= 15) {
                return back()
                    ->withInput()
                    ->with('error', 'No se puede continuar: El alumno ya tiene 15 años cumplidos o más.');
            }
        }

        Alumno::create($validated);

        return redirect()
            ->route('secretaria.alumnos.index')
            ->with('success', 'Alumno registrado correctamente. Se puede continuar en cualquiera de los niveles.');
    }

    public function update(Request $request, $id)
    {
        $alumno = Alumno::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['required', 'string', 'max:255'],
            'apellido_materno' => ['nullable', 'string', 'max:255'],
            'comunidad_id' => [
                'required',
                'exists:comunidades,id',
                Rule::unique('alumnos', 'comunidad_id')
                    ->where('nombre', $request->nombre)
                    ->where('apellido_paterno', $request->apellido_paterno)
                    ->where('apellido_materno', $request->apellido_materno)
                    ->whereNull('deleted_at')
                    ->ignore($alumno->id),
            ],
            'fecha_nacimiento' => ['nullable', 'date'],
        ], [
            'nombre.required' => 'El nombre del alumno es obligatorio.',
            'apellido_paterno.required' => 'El apellido paterno es obligatorio.',
            'comunidad_id.required' => 'Selecciona una comunidad.',
            'comunidad_id.exists' => 'La comunidad seleccionada no existe.',
            'comunidad_id.unique' => 'Este alumno ya está registrado en esta comunidad.',
            'fecha_nacimiento.date' => 'La fecha de nacimiento no es válida.',
        ]);

        if (! empty($validated['fecha_nacimiento'])) {
            $fechaNacimiento = Carbon::parse($validated['fecha_nacimiento']);
            $hoy = Carbon::now();

            if (($hoy->year - $fechaNacimiento->year) < 7) {
                return back()
                    ->withInput()
                    ->with('error', 'No se puede continuar: El alumno tiene menos de 7 años y no cumple los 7 en el año en curso.');
            }

            if ($fechaNacimiento->age >= 15) {
                return back()
                    ->withInput()
                    ->with('error', 'No se puede continuar: El alumno ya tiene 15 años cumplidos o más.');
            }
        }

        $alumno->update($validated);

        return redirect()
            ->route('secretaria.alumnos.index')
            ->with('success', 'Alumno actualizado correctamente. Se puede continuar en cualquiera de los niveles.');
    }

    public function destroy($id)
    {
        $alumno = Alumno::findOrFail($id);
        $alumno->delete();

        return redirect()
            ->route('secretaria.alumnos.index')
            ->with('success', 'Alumno eliminado correctamente.');
    }
}
