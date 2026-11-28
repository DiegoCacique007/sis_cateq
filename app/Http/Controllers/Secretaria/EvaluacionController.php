<?php

namespace App\Http\Controllers\Secretaria;

use App\Enums\CatequesisCapability as C;
use App\Http\Controllers\Controller;
use App\Http\Support\CatequesisHttp;
use App\Queries\AccessibleAsignaciones;
use App\Queries\AccessibleEvaluaciones;
use App\Queries\AccessibleInscripciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EvaluacionController extends Controller
{
    public function index(Request $request)
    {
        $context = app(CatequesisHttp::class)->context($request, C::ViewEvaluations);
        $periodoId = $context->activePeriodId;

        // El periodo solo se escoge desde la barra superior.
        $filtros = $request->validate([
            'grupo_id' => ['nullable', 'integer', 'min:1'],
            'nivel_id' => ['nullable', 'integer', 'min:1'],
            'unidad_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $grupoId = $filtros['grupo_id'] ?? null;
        $nivelId = $filtros['nivel_id'] ?? null;
        $unidadId = $filtros['unidad_id'] ?? null;

        // Una letra de grupo (por ejemplo A) puede existir en varios niveles
        // y comunidades. No se deben confundir las unidades de esos niveles.
        $asignaciones = app(AccessibleAsignaciones::class)->for($context)
            ->where('periodo_id', $periodoId)
            ->get(['asigna_grupo.id', 'asigna_grupo.grupo_id', 'asigna_grupo.nivel_id']);

        $gruposNiveles = $asignaciones
            ->map(fn ($a) => [
                'grupo_id' => (int) $a->grupo_id,
                'nivel_id' => (int) $a->nivel_id,
            ])
            ->unique(fn ($a) => $a['grupo_id'].'-'.$a['nivel_id'])
            ->values()->all();

        $grupos = DB::table('grupos')
            ->whereNull('deleted_at')
            ->whereIn('id', $asignaciones->pluck('grupo_id')->unique())
            ->select('id', 'nombre')
            ->orderBy('nombre')
            ->get();

        $niveles = DB::table('niveles')
            ->whereNull('deleted_at')
            ->whereIn('id', $asignaciones->pluck('nivel_id')->unique())
            ->select('id', 'nivel')
            ->orderBy('nivel')
            ->get();

        // Cada unidad conserva su ID real; nunca se agrupa solo por nombre.
        $unidades = DB::table('unidades')
            ->whereNull('deleted_at')
            ->whereIn('nivel_id', $niveles->pluck('id'))
            ->select('id', 'nivel_id', 'numero', 'nombre',
                DB::raw("CONCAT('Unidad ', numero, ' - ', nombre) as text"))
            ->orderBy('numero')
            ->orderBy('id')
            ->get();

        // Se mantienen los rubros tal como estaban definidos.
        $rubros = DB::table('rubros')
            ->whereNull('deleted_at')
            ->select('id', 'nombre', 'valor')
            ->orderBy('nombre')
            ->get();

        $alumnos = collect();
        $calificacionesMap = [];
        $grupoSeleccionado = null;
        $unidadSeleccionada = null;
        $contextoCompleto = false;

        if ($periodoId && $grupoId && $nivelId && $unidadId) {
            $grupoSeleccionado = $grupos->firstWhere('id', (int) $grupoId);
            $nivelValido = collect($gruposNiveles)->contains(
                fn ($a) => $a['grupo_id'] === (int) $grupoId && $a['nivel_id'] === (int) $nivelId
            );
            $unidadSeleccionada = $unidades->first(
                fn ($u) => (int) $u->id === (int) $unidadId && (int) $u->nivel_id === (int) $nivelId
            );

            $contextoCompleto = (bool) ($grupoSeleccionado && $nivelValido && $unidadSeleccionada);

            if ($contextoCompleto) {
                $asignacionesDelNivel = $asignaciones->filter(fn ($a) =>
                    (int) $a->grupo_id === (int) $grupoId &&
                    (int) $a->nivel_id === (int) $nivelId
                );
                $idsAsignaciones = $asignacionesDelNivel->pluck('id')->all();

                // Las inscripciones antiguas pueden no tener asigna_grupo_id.
                // Solo se admiten sin ese vínculo si el grupo posee un único
                // nivel en el periodo; de otro modo la asociación sería ambigua.
                $nivelesDelGrupo = $asignaciones->filter(fn ($a) =>
                    (int) $a->grupo_id === (int) $grupoId
                )->pluck('nivel_id')->unique();
                $admitirInscripcionSinAsignacion = $nivelesDelGrupo->count() === 1;

                $alumnos = DB::table('inscripciones')
                    ->whereIn('inscripciones.id', app(AccessibleInscripciones::class)
                        ->for($context)->select('inscripciones.id'))
                    ->join('alumnos', 'inscripciones.alumno_id', '=', 'alumnos.id')
                    ->where('inscripciones.periodo_id', $periodoId)
                    ->where('inscripciones.grupo_id', $grupoId)
                    ->whereNull('inscripciones.deleted_at')
                    ->whereNull('alumnos.deleted_at')
                    ->where(function ($q) use ($idsAsignaciones, $admitirInscripcionSinAsignacion) {
                        $q->whereIn('inscripciones.asigna_grupo_id', $idsAsignaciones);
                        if ($admitirInscripcionSinAsignacion) {
                            $q->orWhereNull('inscripciones.asigna_grupo_id');
                        }
                    })
                    ->select(
                        'inscripciones.id as inscripcion_id',
                        'alumnos.id as alumno_id',
                        DB::raw("TRIM(CONCAT(alumnos.nombre, ' ', alumnos.apellido_paterno, ' ', COALESCE(alumnos.apellido_materno, ''))) as alumno_nombre")
                    )
                    ->orderBy('alumnos.nombre')
                    ->orderBy('alumnos.apellido_paterno')
                    ->get();

                $inscripcionIds = $alumnos->pluck('inscripcion_id')->all();
                if (!empty($inscripcionIds)) {
                    $evaluacionesRaw = app(AccessibleEvaluaciones::class)->for($context)
                        ->whereIn('inscripcion_id', $inscripcionIds)
                        ->where('unidad_id', $unidadId)
                        ->whereNull('deleted_at')
                        ->get();

                    foreach ($evaluacionesRaw as $ev) {
                        $calificacionesMap[$ev->inscripcion_id][$ev->rubro_id] = $ev;
                    }
                }
            }
        }

        return view('secretaria.evaluaciones.index', compact(
            'grupos', 'niveles', 'unidades', 'rubros', 'alumnos',
            'periodoId', 'grupoId', 'nivelId', 'unidadId', 'gruposNiveles',
            'contextoCompleto', 'grupoSeleccionado', 'unidadSeleccionada', 'calificacionesMap'
        ));
    }

    // Secretaría tiene acceso a consulta, pero no a registrar, modificar
    // ni eliminar calificaciones. Estas acciones corresponden al módulo
    // y a las autorizaciones propias de Catequista.
    public function guardarMasivo(Request $request)
    {
        abort(403, 'La captura de evaluaciones corresponde exclusivamente a Catequista.');
    }

    public function destroy(Request $request, $id)
    {
        abort(403, 'La modificación de evaluaciones corresponde exclusivamente a Catequista.');
    }
}
