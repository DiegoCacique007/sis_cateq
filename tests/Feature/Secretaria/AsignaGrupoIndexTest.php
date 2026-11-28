<?php

namespace Tests\Feature\Secretaria;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** Pantalla Asignar grupos con el formato de Gestión de usuarios (solo Secretaría, siempre el periodo actual). */
class AsignaGrupoIndexTest extends CatequesisWebTestCase
{
    private User $secretaria;

    /** @var array<string, int> asignaciones */
    private array $as = [];

    /** @var array<string, int> usuarios */
    private array $u = [];

    /** @var array<string, int> grupos */
    private array $g = [];

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_10_19_000001_create_user_status_changes_table.php'))->up();
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => 'Centro']);
        DB::table('comunidades')->where('id', 2)->update(['comunidad' => 'Norte']);
        DB::table('niveles')->where('id', 1)->update(['nivel' => 'Primer nivel', 'sacramento' => 'primera_comunion']);
        DB::table('niveles')->where('id', 2)->update(['nivel' => 'Segundo nivel', 'sacramento' => 'confirmacion']);
        DB::table('niveles')->insert([
            // En la base real `sacramento` admite NULL; el esquema de pruebas no, así que se simula con ''.
            ['id' => 3, 'nivel' => 'Nivel libre', 'sacramento' => '', 'deleted_at' => null],
            ['id' => 4, 'nivel' => 'Nivel viejo', 'sacramento' => 'primera_comunion', 'deleted_at' => now()],
        ]);
        DB::table('unidades')->insert(['id' => 3, 'nivel_id' => 1, 'nombre' => 'Unidad extra']);
        $this->secretaria = User::factory()->create(['name' => 'Rosa', 'role' => 'secretaria', 'status' => 'aprobado']);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function text($node): string
    {
        return trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function usuario(string $clave, string $name, string $role, string $status): int
    {
        return $this->u[$clave] = User::factory()->create(['name' => $name, 'role' => $role, 'status' => $status])->id;
    }

    private function grupo(string $nombre, int $periodo = 1): int
    {
        return DB::table('grupos')->insertGetId(['nombre' => $nombre, 'periodo_id' => $periodo]);
    }

    private function asignar(int $grupo, int $comunidad, int $nivel, ?int $catequista, int $periodo = 1, array $extra = []): int
    {
        return DB::table('asigna_grupo')->insertGetId($extra + ['grupo_id' => $grupo, 'comunidad_id' => $comunidad, 'nivel_id' => $nivel,
            'catequista_id' => $catequista, 'periodo_id' => $periodo]);
    }

    private function inscribir(int $grupo, array $extra = [], array $alumno = []): int
    {
        $id = DB::table('alumnos')->insertGetId($alumno + ['nombre' => 'Alumno', 'comunidad_id' => 1]);

        return DB::table('inscripciones')->insertGetId($extra + ['alumno_id' => $id, 'grupo_id' => $grupo, 'periodo_id' => 1]);
    }

    /**
     * Catequistas aprobado, bloqueado, pendiente, de otro rol y sin catequista; el mismo grupo dos veces; grupos sin
     * alumnos; nivel sin sacramento y nivel eliminado; una asignación eliminada y otra de otro periodo.
     */
    private function escenario(): void
    {
        $this->usuario('ana', 'Catequista Ana', 'catequista', 'aprobado');
        $this->usuario('beto', 'Catequista Beto', 'catequista', 'aprobado');
        $this->usuario('bloq', 'Catequista Bloqueado', 'catequista', 'bloqueado');
        $this->usuario('pend', 'Catequista Pendiente', 'catequista', 'pendiente');
        $this->usuario('parro', 'Párroco Uno', 'parroco', 'aprobado');
        $this->usuario('sin', 'Catequista Sin Grupo', 'catequista', 'aprobado');
        $this->usuario('bloq2', 'Bloqueado Sin Grupo', 'catequista', 'bloqueado');
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $letra) {
            $this->g[$letra] = $this->grupo('Grupo '.$letra);
        }
        $this->g['X'] = $this->grupo('Grupo X', 2);

        $this->as['a1'] = $this->asignar($this->g['A'], 1, 1, $this->u['ana']);
        $this->as['a2'] = $this->asignar($this->g['B'], 1, 2, $this->u['bloq']);
        $this->as['a3'] = $this->asignar($this->g['C'], 1, 3, $this->u['pend']);
        $this->as['a4'] = $this->asignar($this->g['D'], 1, 1, null);
        $this->as['a5'] = $this->asignar($this->g['E'], 1, 1, $this->u['parro']);
        $this->as['a6'] = $this->asignar($this->g['A'], 2, 2, $this->u['beto']);
        $this->as['a7'] = $this->asignar($this->g['F'], 1, 4, $this->u['ana']);
        $this->as['a8'] = $this->asignar($this->g['G'], 1, 1, $this->u['beto'], 1, ['deleted_at' => now()]);
        $this->as['a9'] = $this->asignar($this->g['X'], 1, 1, $this->u['beto'], 2);

        // Grupo A: 2 alumnos (una inscripción resuelta a a1, con 2 calificaciones). Grupo B: 1 alumno con 1 calificación. Grupo E: 1.
        $i1 = $this->inscribir($this->g['A'], ['asigna_grupo_id' => $this->as['a1']]);
        $this->inscribir($this->g['A']);
        $i3 = $this->inscribir($this->g['B']);
        $this->inscribir($this->g['E']);
        $this->inscribir($this->g['C'], ['deleted_at' => now()]);
        $this->inscribir($this->g['D'], [], ['deleted_at' => now()]);
        $this->inscribir($this->g['F'], ['periodo_id' => 2]);
        DB::table('evaluaciones')->insert([
            ['inscripcion_id' => $i1, 'unidad_id' => 1, 'rubro_id' => 1, 'periodo_id' => 1, 'calificacion' => 8],
            ['inscripcion_id' => $i1, 'unidad_id' => 3, 'rubro_id' => 1, 'periodo_id' => 1, 'calificacion' => 9],
            ['inscripcion_id' => $i3, 'unidad_id' => 2, 'rubro_id' => 1, 'periodo_id' => 1, 'calificacion' => 7],
        ]);
    }

    private function ids(array $names): array
    {
        $ids = array_map(fn ($n) => $this->as[$n], $names);
        sort($ids);

        return $ids;
    }

    private function listed($response): array
    {
        $ids = $response->viewData('registros')->getCollection()->pluck('id')->all();
        sort($ids);

        return $ids;
    }

    private function asSecretaria(): static
    {
        return $this->actingAs($this->secretaria);
    }

    /** 1. Conteos exactos de las 4 tarjetas y la línea informativa. */
    public function test_summary_cards_and_info_line_count_real_data(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $cards = [];
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $cards[$this->text($xpath->query('.//*[contains(@class, "gu-stat-title")]', $a)->item(0))] = [
                $this->text($xpath->query('.//*[contains(@class, "gu-stat-value")]', $a)->item(0)), $a->getAttribute('href'),
            ];
        }
        $this->assertSame([
            'Asignaciones del periodo' => ['7', route('secretaria.asigna_grupo.index', ['seccion' => 'todos'])],
            'Catequista sin acceso' => ['4', route('secretaria.asigna_grupo.index', ['seccion' => 'catequista_sin_acceso'])],
            'Grupo con varias asignaciones' => ['2', route('secretaria.asigna_grupo.index', ['seccion' => 'varias'])],
            'Sin alumnos inscritos' => ['3', route('secretaria.asigna_grupo.index', ['seccion' => 'sin_alumnos'])],
        ], $cards);
        $this->assertSame('1 catequista aprobado sin grupo en este periodo.', $this->text($xpath->query('//*[@data-catequistas-sin-grupo]')->item(0)));
    }

    public function test_info_line_when_every_catechist_has_a_group(): void
    {
        $this->usuario('ana', 'Catequista Ana', 'catequista', 'aprobado');
        $this->asignar($this->grupo('Grupo A'), 1, 1, $this->u['ana']);

        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk()->getContent());

        $this->assertSame('Todos los catequistas aprobados tienen grupo en este periodo.', $this->text($xpath->query('//*[@data-catequistas-sin-grupo]')->item(0)));
    }

    public static function sections(): array
    {
        return [
            'todos' => ['todos', ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7']],
            'catequista sin acceso' => ['catequista_sin_acceso', ['a2', 'a3', 'a4', 'a5']],
            'varias' => ['varias', ['a1', 'a6']],
            'sin alumnos' => ['sin_alumnos', ['a3', 'a4', 'a7']],
            'sección no válida' => ['otra', ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7']],
        ];
    }

    /** 2. Cada tarjeta filtra y se marca activa. */
    #[DataProvider('sections')]
    public function test_each_card_filters_the_list_and_marks_itself_active(string $section, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index', ['seccion' => $section]))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
        $active = $this->xpath($response->getContent())->query('//nav[@data-resumen]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertStringContainsString('seccion='.($section === 'otra' ? 'todos' : $section), $active->item(0)->getAttribute('href'));
    }

    public static function filters(): array
    {
        return [
            'grupo' => [fn ($t) => ['search' => 'Grupo B'], ['a2']],
            'catequista por texto' => [fn ($t) => ['search' => 'Bloqueado'], ['a2']],
            'comunidad por texto' => [fn ($t) => ['search' => 'Norte'], ['a6']],
            'nivel por texto' => [fn ($t) => ['search' => 'Nivel libre'], ['a3']],
            'comunidad' => [fn ($t) => ['comunidad_id' => 2], ['a6']],
            'comunidad inexistente' => [fn ($t) => ['comunidad_id' => 999], []],
            'sacramento' => [fn ($t) => ['nivel' => 'sacramento:confirmacion'], ['a2', 'a6']],
            'nivel' => [fn ($t) => ['nivel' => 'nivel:1'], ['a1', 'a4', 'a5']],
            'nivel sin sacramento' => [fn ($t) => ['nivel' => 'nivel:3'], ['a3']],
            'nivel no válido' => [fn ($t) => ['nivel' => 'otro'], ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7']],
            'catequista' => [fn ($t) => ['catequista_id' => $t->u['ana']], ['a1', 'a7']],
            'catequista bloqueado' => [fn ($t) => ['catequista_id' => $t->u['bloq']], ['a2']],
            'sección y comunidad' => [fn ($t) => ['seccion' => 'catequista_sin_acceso', 'comunidad_id' => 1], ['a2', 'a3', 'a4', 'a5']],
            'sección y catequista' => [fn ($t) => ['seccion' => 'varias', 'catequista_id' => $t->u['beto']], ['a6']],
        ];
    }

    /** 3. Filtros y búsqueda. */
    #[DataProvider('filters')]
    public function test_filters_and_search(callable $query, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index', $query($this)))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
    }

    public function test_filter_panel_fields_catechist_options_and_results_header(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index', ['comunidad_id' => 2]))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $form = $xpath->query('//form[@data-filtros and @method="GET" and @action="'.route('secretaria.asigna_grupo.index').'"]');
        $this->assertSame(1, $form->length);
        foreach (['search', 'comunidad_id', 'nivel', 'catequista_id', 'per_page', 'seccion'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form->item(0))->length, $field);
        }
        $this->assertSame(0, $xpath->query('.//*[@name="periodo_id"]', $form->item(0))->length, 'sin filtro de periodo');
        $options = array_map(fn ($o) => $this->text($o), iterator_to_array($xpath->query('.//select[@name="catequista_id"]/option[@value!=""]', $form->item(0))));
        $this->assertSame(['Catequista Ana', 'Catequista Beto', 'Catequista Bloqueado (bloqueado)', 'Catequista Pendiente (pendiente)',
            'Catequista Sin Grupo', 'Párroco Uno (sin rol de catequista)'], $options);
        $this->assertSame('1 asignación encontrada', $this->text($xpath->query('//*[@data-total]')->item(0)));
        $all = $this->xpath($this->get(route('secretaria.asigna_grupo.index'))->getContent());
        $this->assertSame('7 asignaciones encontradas', $this->text($all->query('//*[@data-total]')->item(0)));
    }

    /** 4. Paginación que conserva los filtros. */
    public function test_pagination_keeps_every_filter(): void
    {
        $this->usuario('ana', 'Catequista Ana', 'catequista', 'aprobado');
        foreach (range(1, 12) as $n) {
            $this->asignar($this->grupo(sprintf('Zeta %02d', $n)), 1, 1, $this->u['ana']);
        }
        $query = ['search' => 'Zeta', 'comunidad_id' => 1, 'nivel' => 'nivel:1', 'catequista_id' => $this->u['ana'], 'seccion' => 'todos', 'per_page' => 10];
        $response = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index', $query))->assertOk();

        $this->assertSame(10, $response->viewData('registros')->perPage());
        $next = urldecode($this->xpath($response->getContent())->query('//a[contains(@href, "page=2")]')->item(0)->getAttribute('href'));
        foreach (['search=Zeta', 'comunidad_id=1', 'nivel=nivel:1', 'catequista_id='.$this->u['ana'], 'seccion=todos', 'per_page=10'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        $this->assertSame(25, $this->get(route('secretaria.asigna_grupo.index', ['per_page' => 7]))->viewData('registros')->perPage());
    }

    /** 5. Tarjeta: grupo, comunidad, nivel, catequista, alumnos inscritos e insignias de aviso. */
    public function test_assignment_card_shows_data_and_warnings(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk()->getContent());
        $card = fn (string $name) => $this->text($xpath->query('//article[@data-asignacion="'.$this->as[$name].'"]')->item(0));

        $this->assertSame('Grupo A Centro Primera comunión · Primer nivel Grupo con varias asignaciones Catequista: Catequista Ana Alumnos inscritos: 2 Eliminar', $card('a1'));
        $this->assertSame('Grupo B Centro Confirmación · Segundo nivel Catequista bloqueado Catequista: Catequista Bloqueado Alumnos inscritos: 1 Eliminar', $card('a2'));
        $this->assertSame('Grupo C Centro Nivel libre (sin sacramento) Cuenta del catequista pendiente Catequista: Catequista Pendiente Alumnos inscritos: 0 Eliminar', $card('a3'));
        $this->assertSame('Grupo D Centro Primera comunión · Primer nivel Sin catequista Catequista: — Alumnos inscritos: 0 Eliminar', $card('a4'));
        $this->assertSame('Grupo E Centro Primera comunión · Primer nivel Sin rol de catequista Catequista: Párroco Uno Alumnos inscritos: 1 Eliminar', $card('a5'));
        $this->assertSame('Grupo A Norte Confirmación · Segundo nivel Grupo con varias asignaciones Catequista: Catequista Beto Alumnos inscritos: 2 Eliminar', $card('a6'));
        $this->assertSame('Grupo F Centro Nivel eliminado Catequista: Catequista Ana Alumnos inscritos: 0 Eliminar', $card('a7'));
    }

    /** 9. Encabezado y mensajes vacíos. */
    public function test_header_and_empty_states(): void
    {
        $response = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame('Asignar grupos', $this->text($xpath->query('//h1')->item(0)));
        $response->assertSee('Grupos del periodo actual con su comunidad, nivel y catequista.');
        $this->assertSame(1, $xpath->query('//*[@data-bs-target="#modalCrear" and contains(., "Nueva asignación")]')->length);
        $response->assertSee('Aún no hay asignaciones en este periodo');

        $this->usuario('ana', 'Catequista Ana', 'catequista', 'aprobado');
        $this->asignar($this->grupo('Grupo A'), 1, 1, $this->u['ana']);
        $this->get(route('secretaria.asigna_grupo.index', ['search' => 'Nadie']))->assertSee('No encontramos asignaciones con estos filtros');
    }

    /** 7. Acciones: modales, validaciones de siempre y confirmaciones con nombres solo en data-*. */
    public function test_existing_actions_keep_their_routes_modals_and_validations(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk()->getContent());
        $id = $this->as['a1'];

        $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//form[@method="POST" and @action="'.route('secretaria.asigna_grupo.store').'"]')->length);
        foreach (['comunidad_id', 'grupo_id', 'nivel_id', 'catequista_id'] as $field) {
            $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//*[@name="'.$field.'"]')->length, $field);
            $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//*[@name="'.$field.'"]')->length, $field);
        }
        $this->assertSame(1, $xpath->query('//article[@data-asignacion="'.$id.'"]//*[@data-bs-target="#modalEditar'.$id.'"]')->length);

        $delete = fn (string $name) => $xpath->query('//article[@data-asignacion="'.$this->as[$name].'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $this->assertSame(route('secretaria.asigna_grupo.destroy', $id), $delete('a1')->getAttribute('action'));
        $this->assertSame('¿Eliminar la asignación?', $delete('a1')->getAttribute('data-confirm-title'));
        $this->assertSame('Se eliminará la asignación del grupo Grupo A (Centro) con Catequista Ana. Los 2 alumnos inscritos y sus calificaciones dejarán de mostrarse en Evaluaciones y Boletas, y el catequista dejará de ver el grupo, mientras no tenga otra asignación válida. Tiene 2 calificaciones registradas.', $delete('a1')->getAttribute('data-confirm-text'));
        $this->assertSame('Se eliminará la asignación del grupo Grupo B (Centro) con Catequista Bloqueado. El alumno inscrito y sus calificaciones dejarán de mostrarse en Evaluaciones y Boletas, y el catequista dejará de ver el grupo, mientras no tenga otra asignación válida. Tiene 1 calificación registrada.', $delete('a2')->getAttribute('data-confirm-text'));
        $this->assertSame('Se eliminará la asignación del grupo Grupo C (Centro) con Catequista Pendiente.', $delete('a3')->getAttribute('data-confirm-text'));
        $this->assertSame('Se eliminará la asignación del grupo Grupo D (Centro) sin catequista.', $delete('a4')->getAttribute('data-confirm-text'));
        $this->assertSame('1', $delete('a1')->getAttribute('data-confirm-danger'));

        // Confirmación al editar solo si hay alumnos inscritos.
        $edit = fn (string $name) => $xpath->query('//div[@id="modalEditar'.$this->as[$name].'"]//form')->item(0);
        $this->assertStringContainsString('js-confirm-form', $edit('a1')->getAttribute('class'));
        $this->assertSame('Cambiar el grupo o el nivel puede hacer que los 2 alumnos inscritos y sus calificaciones dejen de mostrarse. Cambiar solo el catequista los conserva.', $edit('a1')->getAttribute('data-confirm-text'));
        $this->assertSame('Cambiar el grupo o el nivel puede hacer que el alumno inscrito y sus calificaciones dejen de mostrarse. Cambiar solo el catequista lo conserva.', $edit('a2')->getAttribute('data-confirm-text'));
        $this->assertStringNotContainsString('js-confirm-form', (string) $edit('a3')->getAttribute('class'));
        $this->assertFalse($edit('a3')->hasAttribute('data-confirm-text'));

        $nueva = ['comunidad_id' => 1, 'grupo_id' => $this->grupo('Grupo Nuevo'), 'nivel_id' => 1, 'catequista_id' => $this->u['sin']];
        $this->post(route('secretaria.asigna_grupo.store'), $nueva)->assertSessionHas('success', 'Asignación registrada correctamente.');
        $this->post(route('secretaria.asigna_grupo.store'), $nueva)->assertSessionHasErrors(['catequista_id' => 'Esta asignación de grupo ya existe.']);
        $this->post(route('secretaria.asigna_grupo.store'), ['catequista_id' => $this->u['bloq2']] + $nueva)
            ->assertSessionHasErrors(['catequista_id' => 'El catequista seleccionado no existe o no está aprobado.']);
        $this->post(route('secretaria.asigna_grupo.store'), [])->assertSessionHasErrors(['comunidad_id' => 'Selecciona una comunidad.', 'grupo_id' => 'Selecciona un grupo.']);
        $this->post(route('secretaria.asigna_grupo.store'), ['comunidad_id' => 1, 'grupo_id' => $this->g['G'], 'nivel_id' => 1, 'catequista_id' => $this->u['beto']])
            ->assertSessionHas('success', 'La asignación existía anteriormente y fue reactivada correctamente.');
        $this->put(route('secretaria.asigna_grupo.update', $this->as['a3']), ['comunidad_id' => 1, 'grupo_id' => $this->g['C'], 'nivel_id' => 3, 'catequista_id' => $this->u['ana']])
            ->assertSessionHas('success', 'Asignación actualizada correctamente.');
        $this->put(route('secretaria.asigna_grupo.update', $id), ['comunidad_id' => 2, 'grupo_id' => $this->g['A'], 'nivel_id' => 2, 'catequista_id' => $this->u['beto']])
            ->assertSessionHasErrors(['catequista_id' => 'Ya existe una asignación con estos mismos datos.']);
        $this->delete(route('secretaria.asigna_grupo.destroy', $id))->assertSessionHas('success', 'Asignación eliminada correctamente.');
        $this->assertSoftDeleted('asigna_grupo', ['id' => $id]);
    }

    /** 8. Nombres con comillas o HTML que no se ejecutan. */
    public function test_names_with_quotes_or_html_are_never_executed(): void
    {
        $grupo = 'O\'Grupo "<img src=x onerror=alert(1)>"';
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => '<b>Centro</b>']);
        $this->usuario('x', 'Cat "<script>alert(2)</script>"', 'catequista', 'aprobado');
        $id = $this->asignar($this->grupo($grupo), 1, 1, $this->u['x']);

        $html = $this->asSecretaria()->get(route('secretaria.asigna_grupo.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>Centro</b>', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $delete = $xpath->query('//article[@data-asignacion="'.$id.'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $this->assertSame('Se eliminará la asignación del grupo '.$grupo.' (<b>Centro</b>) con Cat "<script>alert(2)</script>".', $delete->getAttribute('data-confirm-text'));
        foreach ($xpath->query('//script') as $script) {
            $this->assertStringNotContainsString('Grupo "', $script->textContent);
            $this->assertStringNotContainsString('alert(2)', $script->textContent);
        }
    }

    public static function otherRoles(): array
    {
        return [['catequista'], ['parroco'], ['coordinador_general'], ['coordinador_comunidades']];
    }

    /** 10. Solo Secretaría: los demás roles reciben 403. */
    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'status' => 'aprobado', 'comunidad_id' => 1]));

        $this->get('/secretaria/asigna_grupo')->assertForbidden();
    }
}
