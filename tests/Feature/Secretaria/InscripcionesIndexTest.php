<?php

namespace Tests\Feature\Secretaria;

use App\Enums\UserRole as R;
use App\Models\User;
use App\Queries\AccessibleInscripciones;
use App\Services\Authorization\AccessContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** Pantalla de Inscripciones con el formato de Gestión de usuarios: siempre el periodo actual, sin «Alta/Baja». */
class InscripcionesIndexTest extends CatequesisWebTestCase
{
    private User $secretaria;

    /** @var array<string, int> inscripciones */
    private array $i = [];

    /** @var array<string, int> alumnos */
    private array $a = [];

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

    private function alumno(string $nombre, ?int $comunidad, array $extra = []): int
    {
        return DB::table('alumnos')->insertGetId($extra + ['nombre' => $nombre, 'apellido_paterno' => 'Pérez', 'apellido_materno' => '', 'comunidad_id' => $comunidad]);
    }

    private function grupo(string $nombre, int $periodo = 1, array $extra = []): int
    {
        return DB::table('grupos')->insertGetId($extra + ['nombre' => $nombre, 'periodo_id' => $periodo]);
    }

    private function asignacion(int $grupo, ?int $catequista, int $nivel, int $periodo = 1): void
    {
        DB::table('asigna_grupo')->insert(['grupo_id' => $grupo, 'catequista_id' => $catequista, 'nivel_id' => $nivel, 'periodo_id' => $periodo, 'comunidad_id' => 1]);
    }

    private function inscribir(int $alumno, int $grupo, int $periodo = 1, array $extra = []): int
    {
        return DB::table('inscripciones')->insertGetId($extra + ['alumno_id' => $alumno, 'grupo_id' => $grupo, 'periodo_id' => $periodo, 'created_at' => '2026-02-03 10:00:00']);
    }

    /** Sacramentos, nivel ambiguo, sin asignación, sin catequista, grupo eliminado, otro periodo y registros que no cuentan. */
    private function escenario(): void
    {
        $cat = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        foreach (['A', 'B', 'C', 'E', 'F'] as $letra) {
            $this->g[$letra] = $this->grupo('Grupo '.$letra);
        }
        $this->g['G'] = $this->grupo('Grupo G', 1, ['deleted_at' => now()]);
        $this->g['D'] = $this->grupo('Grupo D', 2);
        $this->asignacion($this->g['A'], $cat, 1);
        $this->asignacion($this->g['B'], $cat, 2);
        $this->asignacion($this->g['E'], $cat, 1);
        $this->asignacion($this->g['E'], $cat, 2);
        $this->asignacion($this->g['F'], null, 1);
        $this->asignacion($this->g['D'], $cat, 1, 2);

        foreach (['ana' => 1, 'beto' => 2, 'carla' => 1, 'dario' => 1, 'elsa' => 1, 'juan' => 1, 'fabio' => 2, 'zoe' => 1] as $nombre => $comunidad) {
            $this->a[$nombre] = $this->alumno(ucfirst($nombre), $comunidad);
        }
        DB::table('alumnos')->where('id', $this->a['ana'])->update(['fecha_nacimiento' => '2016-05-10']);
        $this->a['hugo'] = $this->alumno('Hugo', 1, ['deleted_at' => now()]);
        $this->a['iris'] = $this->alumno('Iris', null);

        $this->i['ana'] = $this->inscribir($this->a['ana'], $this->g['A'], 1, ['created_at' => '2026-03-05 09:00:00']);
        $this->i['beto'] = $this->inscribir($this->a['beto'], $this->g['B']);
        $this->i['carla'] = $this->inscribir($this->a['carla'], $this->g['C']);
        $this->i['dario'] = $this->inscribir($this->a['dario'], $this->g['F']);
        $this->i['elsa'] = $this->inscribir($this->a['elsa'], $this->g['E']);
        $this->i['juan'] = $this->inscribir($this->a['juan'], $this->g['G']);
        $this->i['hugo'] = $this->inscribir($this->a['hugo'], $this->g['A']);
        $this->i['iris'] = $this->inscribir($this->a['iris'], $this->g['A']);
        $this->i['zoe'] = $this->inscribir($this->a['zoe'], $this->g['A'], 1, ['deleted_at' => now()]);
        $this->i['fabio'] = $this->inscribir($this->a['fabio'], $this->g['D'], 2);

        // Calificaciones: Ana 2 (unidad del nivel 1), Beto 1 (unidad del nivel 2).
        DB::table('evaluaciones')->insert([
            ['inscripcion_id' => $this->i['ana'], 'unidad_id' => 1, 'rubro_id' => 1, 'periodo_id' => 1, 'calificacion' => 8],
            ['inscripcion_id' => $this->i['ana'], 'unidad_id' => 1, 'rubro_id' => 2, 'periodo_id' => 1, 'calificacion' => 9],
            ['inscripcion_id' => $this->i['beto'], 'unidad_id' => 2, 'rubro_id' => 1, 'periodo_id' => 1, 'calificacion' => 7],
        ]);
    }

    private function ids(array $names): array
    {
        $ids = array_map(fn ($n) => $this->i[$n], $names);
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

    private function cards(DOMXPath $xpath): array
    {
        $cards = [];
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $cards[$this->text($xpath->query('.//*[contains(@class, "gu-stat-title")]', $a)->item(0))] = [
                $this->text($xpath->query('.//*[contains(@class, "gu-stat-value")]', $a)->item(0)), $a->getAttribute('href'),
            ];
        }

        return $cards;
    }

    /** 1. Conteos exactos de las tarjetas: una por sacramento del catálogo y «Sin asignación». */
    public function test_summary_cards_count_every_section_with_real_data(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk()->getContent());

        $this->assertSame([
            'Inscripciones del periodo actual' => ['6', route('secretaria.inscripciones.index', ['seccion' => 'todos'])],
            'Primera comunión' => ['2', route('secretaria.inscripciones.index', ['seccion' => 'primera_comunion'])],
            'Confirmación' => ['2', route('secretaria.inscripciones.index', ['seccion' => 'confirmacion'])],
            'Sin asignación de grupo válida' => ['3', route('secretaria.inscripciones.index', ['seccion' => 'sin_asignacion'])],
        ], $this->cards($xpath));
    }

    public function test_only_sacramentos_present_in_the_catalog_get_a_card(): void
    {
        DB::table('niveles')->update(['sacramento' => 'primera_comunion']);
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk()->getContent());

        $this->assertSame(['Inscripciones del periodo actual', 'Primera comunión', 'Sin asignación de grupo válida'], array_keys($this->cards($xpath)));
    }

    public static function sections(): array
    {
        return [
            'todos' => ['todos', ['ana', 'beto', 'carla', 'dario', 'elsa', 'juan']],
            'primera comunión' => ['primera_comunion', ['ana', 'elsa']],
            'confirmación' => ['confirmacion', ['beto', 'elsa']],
            'sin asignación' => ['sin_asignacion', ['carla', 'dario', 'juan']],
            'sección no válida' => ['otra', ['ana', 'beto', 'carla', 'dario', 'elsa', 'juan']],
        ];
    }

    /** 2. Cada tarjeta filtra y se marca activa. */
    #[DataProvider('sections')]
    public function test_each_card_filters_the_list_and_marks_itself_active(string $section, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.inscripciones.index', ['seccion' => $section]))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
        $active = $this->xpath($response->getContent())->query('//nav[@data-resumen]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertStringContainsString('seccion='.($section === 'otra' ? 'todos' : $section), $active->item(0)->getAttribute('href'));
    }

    public static function filters(): array
    {
        return [
            'alumno' => [fn ($t) => ['search' => 'Carla'], ['carla']],
            'grupo por texto' => [fn ($t) => ['search' => 'Grupo B'], ['beto']],
            'comunidad' => [fn ($t) => ['comunidad_id' => 2], ['beto']],
            'comunidad no accesible' => [fn ($t) => ['comunidad_id' => 999], []],
            'grupo' => [fn ($t) => ['grupo_id' => $t->g['A']], ['ana']],
            'grupo inexistente' => [fn ($t) => ['grupo_id' => 9999], []],
            'sacramento' => [fn ($t) => ['nivel' => 'sacramento:confirmacion'], ['beto', 'elsa']],
            'nivel' => [fn ($t) => ['nivel' => 'nivel:1'], ['ana', 'elsa']],
            'nivel no válido' => [fn ($t) => ['nivel' => 'otro'], ['ana', 'beto', 'carla', 'dario', 'elsa', 'juan']],
            'sección y comunidad' => [fn ($t) => ['seccion' => 'sin_asignacion', 'comunidad_id' => 1], ['carla', 'dario', 'juan']],
            'sección y búsqueda' => [fn ($t) => ['seccion' => 'primera_comunion', 'search' => 'Elsa'], ['elsa']],
        ];
    }

    /** 3. Filtros y búsqueda. */
    #[DataProvider('filters')]
    public function test_filters_and_search(callable $query, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.inscripciones.index', $query($this)))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
    }

    public function test_filter_panel_fields_and_results_header(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.inscripciones.index', ['comunidad_id' => 2]))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $form = $xpath->query('//form[@data-filtros and @method="GET" and @action="'.route('secretaria.inscripciones.index').'"]');
        $this->assertSame(1, $form->length);
        foreach (['search', 'comunidad_id', 'grupo_id', 'nivel', 'per_page', 'seccion'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form->item(0))->length, $field);
        }
        $this->assertSame(0, $xpath->query('.//*[@name="periodo_id"]', $form->item(0))->length, 'sin filtro de periodo');
        $placeholder = $xpath->query('.//input[@name="search"]', $form->item(0))->item(0)->getAttribute('placeholder');
        $this->assertStringNotContainsStringIgnoringCase('periodo', $placeholder);
        $this->assertSame('Nombre del alumno o del grupo...', $placeholder);
        $this->assertSame(1, $xpath->query('.//a[@aria-label="Limpiar filtros" and @href="'.route('secretaria.inscripciones.index', ['seccion' => 'todos']).'"]', $form->item(0))->length);
        $this->assertSame('1 inscripción encontrada', $this->text($xpath->query('//*[@data-total]')->item(0)));
        $all = $this->xpath($this->get(route('secretaria.inscripciones.index'))->getContent());
        $this->assertSame('6 inscripciones encontradas', $this->text($all->query('//*[@data-total]')->item(0)));
    }

    /** 4. Paginación que conserva los filtros. */
    public function test_pagination_keeps_every_filter(): void
    {
        $grupo = $this->grupo('Grupo Z');
        foreach (range(1, 12) as $n) {
            $this->inscribir($this->alumno(sprintf('Zeta %02d', $n), 1), $grupo);
        }
        $response = $this->asSecretaria()->get(route('secretaria.inscripciones.index', ['search' => 'Zeta', 'comunidad_id' => 1, 'grupo_id' => $grupo, 'nivel' => 'otro', 'seccion' => 'todos', 'per_page' => 10]))->assertOk();

        $this->assertSame(10, $response->viewData('registros')->perPage());
        $next = $this->xpath($response->getContent())->query('//a[contains(@href, "page=2")]')->item(0)->getAttribute('href');
        foreach (['search=Zeta', 'comunidad_id=1', 'grupo_id='.$grupo, 'nivel=otro', 'seccion=todos', 'per_page=10'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        $this->assertSame(25, $this->get(route('secretaria.inscripciones.index', ['per_page' => 7]))->viewData('registros')->perPage());
    }

    /** 5. Tarjeta: solo datos existentes; sin fecha de nacimiento ni «Alta/Baja». */
    public function test_inscription_card_shows_only_existing_data(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $card = fn (string $name) => $this->text($xpath->query('//article[@data-inscripcion="'.$this->i[$name].'"]')->item(0));

        $this->assertSame('Ana Pérez Centro Primera comunión · Primer nivel Grupo: Grupo A Fecha de inscripción: 05/03/2026 Eliminar', $card('ana'));
        $this->assertSame('Beto Pérez Norte Confirmación · Segundo nivel Grupo: Grupo B Fecha de inscripción: 03/02/2026 Eliminar', $card('beto'));
        $this->assertStringContainsString('Nivel por confirmar', $card('elsa'));
        $this->assertStringContainsString('Sin asignación de grupo', $card('carla'));
        $this->assertStringContainsString('Sin asignación de grupo', $card('dario'));
        $this->assertSame('Juan Pérez Centro Grupo eliminado Grupo: Grupo G Fecha de inscripción: 03/02/2026 Eliminar', $card('juan'));
        foreach (['10/05/2016', '2016-05-10', 'status-badge', 'name="estado"', 'Estado de inscripción'] as $absent) {
            $this->assertStringNotContainsString($absent, $html, $absent);
        }
        foreach ($xpath->query('//article//*[contains(@class, "gu-pill")]') as $pill) {
            $this->assertNotContains($this->text($pill), ['Alta', 'Baja'], 'sin insignias Alta/Baja');
        }
    }

    /** 8. Encabezado y mensajes vacíos. */
    public function test_header_and_empty_states(): void
    {
        $response = $this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame('Inscripciones', $this->text($xpath->query('//h1')->item(0)));
        $response->assertSee('Alumnos inscritos en los grupos del periodo actual.');
        $this->assertSame(1, $xpath->query('//*[@data-bs-target="#modalCrear" and contains(., "Nueva inscripción")]')->length);
        $response->assertSee('Aún no hay inscripciones en este periodo');

        $this->inscribir($this->alumno('Ana', 1), $this->grupo('Grupo A'));
        $this->get(route('secretaria.inscripciones.index', ['search' => 'Nadie']))->assertSee('No encontramos inscripciones con estos filtros');
    }

    /** 6. Acciones con sus rutas, modales, validaciones y confirmación con el número de calificaciones. */
    public function test_existing_actions_keep_their_routes_modals_and_validations(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk()->getContent());
        $id = $this->i['ana'];

        $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//form[@method="POST" and @action="'.route('secretaria.inscripciones.store').'"]')->length);
        foreach (['alumno_id', 'grupo_id'] as $field) {
            $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//*[@name="'.$field.'"]')->length, $field);
            $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//*[@name="'.$field.'"]')->length, $field);
        }
        $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//form[@action="'.route('secretaria.inscripciones.update', $id).'"]//input[@name="_method" and @value="PUT"]')->length);
        $this->assertSame(1, $xpath->query('//article[@data-inscripcion="'.$id.'"]//*[@data-bs-target="#modalEditar'.$id.'"]')->length);
        $confirm = fn (string $name) => $xpath->query('//article[@data-inscripcion="'.$this->i[$name].'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $delete = $confirm('ana');
        $this->assertSame(route('secretaria.inscripciones.destroy', $id), $delete->getAttribute('action'));
        $this->assertSame('¿Eliminar la inscripción?', $delete->getAttribute('data-confirm-title'));
        $this->assertSame('Se eliminará la inscripción de Ana Pérez en el grupo Grupo A. Sus calificaciones de este periodo dejarán de mostrarse en el sistema. Tiene 2 calificaciones registradas.', $delete->getAttribute('data-confirm-text'));
        $this->assertStringEndsWith('Tiene 1 calificación registrada.', $confirm('beto')->getAttribute('data-confirm-text'));
        $this->assertSame('Se eliminará la inscripción de Carla Pérez en el grupo Grupo C. Sus calificaciones de este periodo dejarán de mostrarse en el sistema.', $confirm('carla')->getAttribute('data-confirm-text'));
        $this->assertSame('Eliminar', $delete->getAttribute('data-confirm-button'));
        $this->assertSame('1', $delete->getAttribute('data-confirm-danger'));
        $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="DELETE"]', $delete)->length);

        $nueva = ['alumno_id' => $this->a['zoe'], 'grupo_id' => $this->g['A']];
        $this->post(route('secretaria.inscripciones.store'), $nueva)
            ->assertRedirect(route('secretaria.inscripciones.index'))->assertSessionHas('success', 'Inscripción registrada correctamente.');
        $this->post(route('secretaria.inscripciones.store'), $nueva)->assertSessionHasErrors(['grupo_id' => 'Este alumno ya está inscrito en este grupo y periodo.']);
        $this->post(route('secretaria.inscripciones.store'), [])->assertSessionHasErrors(['alumno_id' => 'Selecciona un alumno.', 'grupo_id' => 'Selecciona un grupo.']);
        $this->put(route('secretaria.inscripciones.update', $id), ['alumno_id' => $this->a['ana'], 'grupo_id' => $this->g['C']])
            ->assertSessionHas('success', 'Inscripción actualizada correctamente.');
        $this->assertDatabaseHas('inscripciones', ['id' => $id, 'grupo_id' => $this->g['C']]);
        $this->delete(route('secretaria.inscripciones.destroy', $id))->assertSessionHas('success', 'Inscripción eliminada correctamente.');
        $this->assertSoftDeleted('inscripciones', ['id' => $id]);
        $this->assertSame(2, DB::table('evaluaciones')->where('inscripcion_id', $id)->count(), 'las calificaciones no se borran');
    }

    /** 7. Nombres con comillas o HTML que no se ejecutan. */
    public function test_names_with_quotes_or_html_are_never_executed(): void
    {
        $alumno = 'O\'Brien "<img src=x onerror=alert(1)>"';
        $grupo = '<b>Grupo</b> "x"';
        $id = $this->inscribir($this->alumno($alumno, 1), $this->grupo($grupo));

        $html = $this->asSecretaria()->get(route('secretaria.inscripciones.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>Grupo</b>', $html);
        $delete = $xpath->query('//article[@data-inscripcion="'.$id.'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $this->assertSame('Se eliminará la inscripción de '.$alumno.' Pérez en el grupo '.$grupo.'. Sus calificaciones de este periodo dejarán de mostrarse en el sistema.', $delete->getAttribute('data-confirm-text'));
        foreach ($xpath->query('//script') as $script) {
            $this->assertStringNotContainsString('Brien', $script->textContent);
            $this->assertStringNotContainsString('<b>Grupo', $script->textContent);
        }
    }

    /** 9. Coordinación general: su lista de siempre, solo lectura, sus rutas y sin la tarjeta «Sin asignación». */
    public function test_coordinacion_general_keeps_its_list_and_stays_read_only(): void
    {
        $this->escenario();
        $user = User::factory()->create(['role' => 'coordinador_general', 'status' => 'aprobado']);
        $response = $this->actingAs($user)->get(route('coordinador_general.inscripciones.index'))->assertOk();
        $html = $response->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame($this->ids(['ana', 'beto']), $this->listed($response));
        $context = new AccessContext($user->id, R::CoordinadorGeneral, 'aprobado', null, 1);
        $this->assertSame(app(AccessibleInscripciones::class)->forIndex($context)->count(), $response->viewData('registros')->total());
        $this->assertSame(['Inscripciones del periodo actual', 'Primera comunión', 'Confirmación'], array_keys($this->cards($xpath)));
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $this->assertStringStartsWith(route('coordinador_general.inscripciones.index').'?seccion=', $a->getAttribute('href'));
        }
        foreach (['store' => 'action="'.route('secretaria.inscripciones.store').'"', 'modal' => 'id="modalCrear"', 'editar' => 'modalEditar', 'eliminar' => 'js-confirm-form', 'nacimiento' => '10/05/2016'] as $what => $needle) {
            $this->assertStringNotContainsString($needle, $html, $what);
        }
        $this->assertSame(1, $xpath->query('//form[@data-filtros and @action="'.route('coordinador_general.inscripciones.index').'"]')->length);
        // Para su rol, «sin_asignacion» no es una sección válida: equivale a «todos».
        $this->assertSame($this->ids(['ana', 'beto']), $this->listed($this->get(route('coordinador_general.inscripciones.index', ['seccion' => 'sin_asignacion']))));
    }
}
