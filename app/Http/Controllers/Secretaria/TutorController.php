<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Enums\UserRole as R;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Models\Secretaria\Tutor;
use App\Queries\AccessibleAlumnos;
use App\Queries\AccessibleComunidades;
use App\Queries\AccessibleInscripciones;
use App\Queries\AccessibleTutores;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TutorController extends Controller
{
    public const SECCIONES = ['todos', 'inscritos', 'sin_inscripcion', 'sin_telefono'];

    /**
     * Listado con el formato de Gestión de usuarios. Secretaría ve los tutores de todos los alumnos registrados (la misma
     * población que «Todos los alumnos»); los demás roles conservan su lista (AccessibleTutores). La capa no se modifica.
     * El teléfono nunca se muestra en el listado y solo Secretaría puede buscar por él.
     */
    public function index(Request $request)
    {
        $context = app(CatequesisHttp::class)->context($request, C::ViewTutors);
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 100);
        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        app(CatequesisHttp::class)->enforce(app(\App\Services\Authorization\CatequesisAccess::class)->can($context, C::ViewGroupStudents));
        $esSecretaria = $context->role === R::Secretaria;
        $seccion = in_array($request->query('seccion'), self::SECCIONES, true) ? $request->query('seccion') : 'todos';
        $comunidadId = filter_var($request->query('comunidad_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

        $base = fn () => $esSecretaria
            ? Tutor::query()->whereIn('tutores.alumno_id', app(AccessibleAlumnos::class)->for($context)->select('alumnos.id'))
            : app(AccessibleTutores::class)->for($context);
        $inscritos = fn () => app(AccessibleInscripciones::class)->forStudentReport($context)->select('inscripciones.alumno_id');
        $secciones = [
            'todos' => fn (Builder $q) => $q,
            'inscritos' => fn (Builder $q) => $q->whereIn('tutores.alumno_id', $inscritos()),
            'sin_inscripcion' => fn (Builder $q) => $q->whereNotIn('tutores.alumno_id', $inscritos()),
            'sin_telefono' => fn (Builder $q) => $q->where(fn ($q) => $q->whereNull('tutores.telefono')->orWhere('tutores.telefono', '')),
        ];
        $resumen = collect($secciones)->map(fn (callable $aplicar) => $aplicar($base())->count())->all();

        $registros = $secciones[$seccion]($base())
            ->leftJoin('alumnos', 'tutores.alumno_id', '=', 'alumnos.id')
            ->select('tutores.*')->with('alumno.comunidad')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('tutores.nombre', 'LIKE', "%{$search}%")
                ->orWhere('tutores.ap', 'LIKE', "%{$search}%")
                ->orWhere('tutores.am', 'LIKE', "%{$search}%")
                ->when($esSecretaria, fn ($q) => $q->orWhere('tutores.telefono', 'LIKE', "%{$search}%"))
                ->orWhere('alumnos.nombre', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_paterno', 'LIKE', "%{$search}%")
                ->orWhere('alumnos.apellido_materno', 'LIKE', "%{$search}%")))
            ->when($comunidadId, fn ($q) => $q->where('alumnos.comunidad_id', $comunidadId))
            ->orderBy('tutores.nombre')->orderBy('tutores.ap')->paginate($perPage)->withQueryString();
        $alumnosInscritos = app(AccessibleInscripciones::class)->forStudentReport($context)
            ->whereIn('inscripciones.alumno_id', $registros->getCollection()->pluck('alumno_id'))->pluck('inscripciones.alumno_id')->flip();
        $registros->getCollection()->each(function ($t) use ($alumnosInscritos) {
            $t->setAttribute('alumno_nombre', $t->alumno?->nombre_completo);
            $t->setAttribute('alumno_inscrito', $alumnosInscritos->has($t->alumno_id));
        });
        $comunidades = app(AccessibleComunidades::class)->for($context)->orderBy('comunidad')->get();
        $alumnos = app(AccessibleAlumnos::class)->for($context)->orderBy('nombre')->orderBy('apellido_paterno')->get();
        $alumnos->each(fn ($a) => $a->setAttribute('text', $a->nombre_completo));

        return view('secretaria.tutores.index', compact(
            'registros', 'alumnos', 'comunidades', 'resumen', 'seccion', 'search', 'comunidadId', 'perPage'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'ap' => ['required', 'string', 'max:255'],
            'am' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'alumno_id' => [
                'required',
                'exists:alumnos,id',
                Rule::unique('tutores', 'alumno_id')
                    ->where('nombre', $request->nombre)
                    ->where('ap', $request->ap)
                    ->where('am', $request->am)
                    ->whereNull('deleted_at'),
            ],
        ], [
            'nombre.required' => 'El nombre del tutor es obligatorio.',
            'nombre.string' => 'El nombre del tutor debe ser texto.',
            'nombre.max' => 'El nombre del tutor no puede tener más de 255 caracteres.',

            'ap.required' => 'El apellido paterno del tutor es obligatorio.',
            'ap.string' => 'El apellido paterno debe ser texto.',
            'ap.max' => 'El apellido paterno no puede tener más de 255 caracteres.',

            'am.string' => 'El apellido materno debe ser texto.',
            'am.max' => 'El apellido materno no puede tener más de 255 caracteres.',

            'telefono.string' => 'El teléfono debe ser texto.',
            'telefono.max' => 'El teléfono no puede tener más de 20 caracteres.',

            'alumno_id.required' => 'Selecciona un alumno.',
            'alumno_id.exists' => 'El alumno seleccionado no existe.',
            'alumno_id.unique' => 'Este tutor ya está registrado para este alumno.',
        ]);

        Tutor::create($validated);

        return redirect()
            ->route('secretaria.tutores.index')
            ->with('success', 'Tutor registrado correctamente.');
    }

    public function update(Request $request, $id)
    {
        $tutor = Tutor::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'ap' => ['required', 'string', 'max:255'],
            'am' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'alumno_id' => [
                'required',
                'exists:alumnos,id',
                Rule::unique('tutores', 'alumno_id')
                    ->where('nombre', $request->nombre)
                    ->where('ap', $request->ap)
                    ->where('am', $request->am)
                    ->whereNull('deleted_at')
                    ->ignore($tutor->id),
            ],
        ], [
            'nombre.required' => 'El nombre del tutor es obligatorio.',
            'nombre.string' => 'El nombre del tutor debe ser texto.',
            'nombre.max' => 'El nombre del tutor no puede tener más de 255 caracteres.',

            'ap.required' => 'El apellido paterno del tutor es obligatorio.',
            'ap.string' => 'El apellido paterno debe ser texto.',
            'ap.max' => 'El apellido paterno no puede tener más de 255 caracteres.',

            'am.string' => 'El apellido materno debe ser texto.',
            'am.max' => 'El apellido materno no puede tener más de 255 caracteres.',

            'telefono.string' => 'El teléfono debe ser texto.',
            'telefono.max' => 'El teléfono no puede tener más de 20 caracteres.',

            'alumno_id.required' => 'Selecciona un alumno.',
            'alumno_id.exists' => 'El alumno seleccionado no existe.',
            'alumno_id.unique' => 'Este tutor ya está registrado para este alumno.',
        ]);

        $tutor->update($validated);

        return redirect()
            ->route('secretaria.tutores.index')
            ->with('success', 'Tutor actualizado correctamente.');
    }

    public function destroy($id)
    {
        $tutor = Tutor::findOrFail($id);
        $tutor->delete();

        return redirect()
            ->route('secretaria.tutores.index')
            ->with('success', 'Tutor eliminado correctamente.');
    }
}
