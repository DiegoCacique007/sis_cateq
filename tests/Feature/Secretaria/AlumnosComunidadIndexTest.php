<?php

namespace Tests\Feature\Secretaria;

use App\Enums\UserRole as R;
use App\Models\User;
use App\Support\Sacramentos;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** «Alumnos por comunidad»: reporte con resumen por comunidad, gráfica (Secretaría) y lista de alumnos ordenada. */
class AlumnosComunidadIndexTest extends CatequesisWebTestCase
{
    private User $secretaria;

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
        DB::table('comunidades')->insert(['id' => 3, 'comunidad' => 'Sur']);
        DB::table('niveles')->where('id', 1)->update(['nivel' => 'Primer nivel', 'sacramento' => 'primera_comunion', 'numero' => 1]);
        DB::table('niveles')->where('id', 2)->update(['nivel' => 'Segundo nivel', 'sacramento' => 'confirmacion', 'numero' => 2]);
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

    private function inscribir(int $alumno, int $grupo, int $periodo = 1): void
    {
        DB::table('inscripciones')->insert(['alumno_id' => $alumno, 'grupo_id' => $grupo, 'periodo_id' => $periodo]);
    }

    /**
     * Centro: Ana y Zoe (primera comunión), Carla (grupo sin asignación) y Elsa (grupo con dos asignaciones);
     * Norte: Beto y Bruno (confirmación); Sur: Sara (primera comunión). No cuentan: periodo anterior, nunca inscrita,
     * eliminado y sin comunidad.
     */
    private function escenario(): void
    {
        $cat = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        foreach (['A', 'B', 'C', 'E'] as $letra) {
            $this->g[$letra] = DB::table('grupos')->insertGetId(['nombre' => 'Grupo '.$letra, 'periodo_id' => 1]);
        }
        $this->g['D'] = DB::table('grupos')->insertGetId(['nombre' => 'Grupo D', 'periodo_id' => 2]);
        DB::table('asigna_grupo')->insert([
            ['grupo_id' => $this->g['A'], 'nivel_id' => 1, 'comunidad_id' => 1, 'catequista_id' => $cat, 'periodo_id' => 1],
            ['grupo_id' => $this->g['B'], 'nivel_id' => 2, 'comunidad_id' => 2, 'catequista_id' => $cat, 'periodo_id' => 1],
            ['grupo_id' => $this->g['E'], 'nivel_id' => 1, 'comunidad_id' => 1, 'catequista_id' => $cat, 'periodo_id' => 1],
            ['grupo_id' => $this->g['E'], 'nivel_id' => 2, 'comunidad_id' => 1, 'catequista_id' => $cat, 'periodo_id' => 1],
            ['grupo_id' => $this->g['D'], 'nivel_id' => 1, 'comunidad_id' => 2, 'catequista_id' => $cat, 'periodo_id' => 2],
        ]);
        foreach (['ana' => [1, 'A'], 'zoe' => [1, 'A'], 'carla' => [1, 'C'], 'elsa' => [1, 'E'], 'beto' => [2, 'B'], 'bruno' => [2, 'B'], 'sara' => [3, 'A']] as $nombre => [$comunidad, $grupo]) {
            $this->a[$nombre] = $this->alumno(ucfirst($nombre), $comunidad);
            $this->inscribir($this->a[$nombre], $this->g[$grupo]);
        }
        $this->inscribir($this->alumno('Fabio', 2), $this->g['D'], 2);
        $this->alumno('Gina', 1);
        $this->inscribir($this->alumno('Hugo', 1, ['deleted_at' => now()]), $this->g['A']);
        $this->inscribir($this->alumno('Iris', null), $this->g['A']);
    }

    private function names($response): array
    {
        $ids = array_flip($this->a);

        return $response->viewData('registros')->getCollection()->map(fn ($alumno) => $ids[$alumno->id] ?? $alumno->nombre)->all();
    }

    private function asSecretaria(): static
    {
        return $this->actingAs($this->secretaria);
    }

    private function coordinador(): User
    {
        return User::factory()->create(['role' => 'coordinador_comunidades', 'status' => 'aprobado', 'comunidad_id' => 1]);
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

    /** 1. Tarjetas de Secretaría con conteos reales del periodo. */
    public function test_secretaria_summary_cards(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent());

        $this->assertSame([
            'Alumnos inscritos' => ['7', route('secretaria.alumnos_comunidades.index', ['seccion' => 'todos'])],
            'Comunidades con alumnos' => ['3', route('secretaria.alumnos_comunidades.index').'#resumen-comunidades'],
            'Comunidad con más alumnos: Centro' => ['4', route('secretaria.alumnos_comunidades.index', ['comunidad_id' => 1])],
            'Sin asignación de grupo válida' => ['1', route('secretaria.alumnos_comunidades.index', ['seccion' => 'sin_asignacion'])],
        ], $this->cards($xpath));
    }

    public function test_tie_for_the_community_with_most_students_is_marked(): void
    {
        $grupo = DB::table('grupos')->insertGetId(['nombre' => 'Grupo A', 'periodo_id' => 1]);
        $this->inscribir($this->alumno('Uno', 2), $grupo);
        $this->inscribir($this->alumno('Dos', 1), $grupo);

        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent());

        $this->assertArrayHasKey('Comunidad con más alumnos: Centro (empate)', $this->cards($xpath));
    }

    /** 2. Tarjetas de Coordinación de comunidades: solo su comunidad, por sacramento; sin resumen ni gráfica. */
    public function test_coordinacion_de_comunidades_cards_without_summary_or_chart(): void
    {
        $this->escenario();
        $html = $this->actingAs($this->coordinador())->get(route('coordinador_comunidades.alumnos_comunidad.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame([
            'Alumnos inscritos' => ['3', route('coordinador_comunidades.alumnos_comunidad.index')],
            'Primera comunión' => ['3', route('coordinador_comunidades.alumnos_comunidad.index', ['sacramento' => 'primera_comunion'])],
            'Confirmación' => ['0', route('coordinador_comunidades.alumnos_comunidad.index', ['sacramento' => 'confirmacion'])],
        ], $this->cards($xpath));
        $this->assertSame(0, $xpath->query('//*[@id="resumen-comunidades"]')->length);
        $this->assertStringNotContainsString('datos-comunidades', $html);
        $this->assertStringNotContainsString('alumnos-comunidad.js', $html);
        $this->assertStringNotContainsString('Sin asignación de grupo', $html);
        $this->assertSame(['Centro'], array_map(fn ($o) => $this->text($o), iterator_to_array($xpath->query('//select[@name="comunidad_id"]/option[@value!=""]'))));
    }

    /** 3. Resumen por comunidad: desglose exacto y «Ver alumnos». */
    public function test_community_summary_breakdown_and_link(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent());

        $cards = [];
        foreach ($xpath->query('//*[@id="resumen-comunidades"]//article[@data-comunidad]') as $article) {
            $cards[] = $this->text($article);
        }
        $this->assertSame([
            'Centro 4 alumnos inscritos Primera comunión: 2 Confirmación: 0 Nivel por confirmar: 2 Ver alumnos',
            'Norte 2 alumnos inscritos Primera comunión: 0 Confirmación: 2 Nivel por confirmar: 0 Ver alumnos',
            'Sur 1 alumno inscrito Primera comunión: 1 Confirmación: 0 Nivel por confirmar: 0 Ver alumnos',
        ], $cards);
        $link = $xpath->query('//*[@id="resumen-comunidades"]//article[@data-comunidad="2"]//a[contains(., "Ver alumnos")]')->item(0);
        $this->assertSame(route('secretaria.alumnos_comunidades.index', ['comunidad_id' => 2]).'#lista-alumnos', $link->getAttribute('href'));
    }

    public function test_summary_respects_the_sacramento_filter(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index', ['sacramento' => 'confirmacion']))->assertOk()->getContent());

        $this->assertSame(['1', '2'], array_map(fn ($a) => $a->getAttribute('data-comunidad'), iterator_to_array($xpath->query('//*[@id="resumen-comunidades"]//article[@data-comunidad]'))));
        $link = $xpath->query('//*[@id="resumen-comunidades"]//article[@data-comunidad="1"]//a')->item(0)->getAttribute('href');
        $this->assertStringContainsString('sacramento=confirmacion', $link);
    }

    /** 7. Gráfica: datos exactos y escapados, solo para Secretaría. */
    public function test_chart_data_for_secretaria(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<script type="application/json" id="datos-comunidades">(.*?)</script>#s', $html, $m));
        $this->assertSame(['labels' => ['Centro', 'Norte', 'Sur'], 'values' => [4, 2, 1]], json_decode($m[1], true));
        $this->assertStringContainsString('alumnos-comunidad', $html);
        $this->assertSame(1, $this->xpath($html)->query('//*[@id="alumnosComunidadChart"]')->length);
    }

    public static function filters(): array
    {
        return [
            'sin filtros (orden por comunidad y nombre)' => [[], ['ana', 'carla', 'elsa', 'zoe', 'beto', 'bruno', 'sara']],
            'búsqueda' => [['search' => 'Zoe'], ['zoe']],
            'comunidad' => [['comunidad_id' => 2], ['beto', 'bruno']],
            'sacramento' => [['sacramento' => 'confirmacion'], ['elsa', 'beto', 'bruno']],
            'número de nivel' => [['numero_nivel' => 1], ['ana', 'elsa', 'zoe', 'sara']],
            'sección sin asignación' => [['seccion' => 'sin_asignacion'], ['carla']],
            'sección y comunidad' => [['seccion' => 'sin_asignacion', 'comunidad_id' => 2], []],
            'sección no válida' => [['seccion' => 'otra'], ['ana', 'carla', 'elsa', 'zoe', 'beto', 'bruno', 'sara']],
            'búsqueda y sacramento' => [['search' => 'B', 'sacramento' => 'confirmacion'], ['beto', 'bruno']],
        ];
    }

    /** 4. Filtros y orden definido. */
    #[DataProvider('filters')]
    public function test_filters_search_and_order(array $query, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index', $query))->assertOk();

        $this->assertSame($expected, $this->names($response));
    }

    public function test_filter_panel_and_results_header(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index', ['comunidad_id' => 2]))->assertOk()->getContent());

        $form = $xpath->query('//form[@data-filtros and @method="GET" and @action="'.route('secretaria.alumnos_comunidades.index').'"]');
        $this->assertSame(1, $form->length);
        foreach (['search', 'comunidad_id', 'sacramento', 'numero_nivel', 'per_page', 'seccion'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form->item(0))->length, $field);
        }
        $this->assertSame(0, $xpath->query('.//*[@name="periodo_id"]', $form->item(0))->length);
        $this->assertSame(['15', '25', '50', '100'], array_map(fn ($o) => $o->getAttribute('value'), iterator_to_array($xpath->query('.//select[@name="per_page"]/option', $form->item(0)))));
        $this->assertSame('2 alumnos encontrados', $this->text($xpath->query('//*[@data-total]')->item(0)));
    }

    /** 5. Paginación: 15 por defecto; conserva filtros y orden. */
    public function test_pagination_keeps_filters_and_order(): void
    {
        $grupo = DB::table('grupos')->insertGetId(['nombre' => 'Grupo Z', 'periodo_id' => 1]);
        $cat = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        DB::table('asigna_grupo')->insert(['grupo_id' => $grupo, 'nivel_id' => 1, 'comunidad_id' => 1, 'catequista_id' => $cat, 'periodo_id' => 1]);
        foreach (range(20, 1) as $n) {
            $this->inscribir($this->alumno(sprintf('Zeta %02d', $n), 1), $grupo);
        }
        $query = ['search' => 'Zeta', 'comunidad_id' => 1, 'sacramento' => 'primera_comunion', 'numero_nivel' => 1];
        $first = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index', $query))->assertOk();

        $this->assertSame(15, $first->viewData('registros')->perPage());
        $this->assertSame('Zeta 01', $first->viewData('registros')->first()->nombre);
        $next = $this->xpath($first->getContent())->query('//a[contains(@href, "page=2")]')->item(0)->getAttribute('href');
        foreach (['search=Zeta', 'comunidad_id=1', 'sacramento=primera_comunion', 'numero_nivel=1'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        $second = $this->get($next)->assertOk();
        $this->assertSame(['Zeta 16', 'Zeta 17', 'Zeta 18', 'Zeta 19', 'Zeta 20'], $second->viewData('registros')->getCollection()->pluck('nombre')->all());
        $this->assertSame(15, $this->get(route('secretaria.alumnos_comunidades.index', ['per_page' => 7]))->viewData('registros')->perPage());
        $this->assertSame(25, $this->get(route('secretaria.alumnos_comunidades.index', ['per_page' => 25]))->viewData('registros')->perPage());
    }

    /** 6. Tarjeta de alumno: textos corregidos, grupo y sin fecha de nacimiento. */
    public function test_student_card_texts(): void
    {
        $this->escenario();
        DB::table('alumnos')->where('id', $this->a['ana'])->update(['fecha_nacimiento' => '2016-05-10']);
        $html = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $card = fn (string $name) => $this->text($xpath->query('//article[@data-alumno="'.$this->a[$name].'"]')->item(0));

        $this->assertSame('Ana Pérez Centro Primera comunión · Primer nivel Grupo: Grupo A', $card('ana'));
        $this->assertSame('Beto Pérez Norte Confirmación · Segundo nivel Grupo: Grupo B', $card('beto'));
        $this->assertSame('Carla Pérez Centro Sin asignación de grupo Grupo: Grupo C', $card('carla'));
        $this->assertSame('Elsa Pérez Centro Nivel por confirmar Grupo: Grupo E', $card('elsa'));
        foreach (['primera comunion', 'Nivel 1', '10/05/2016', '2016-05-10', 'Alumno activo'] as $absent) {
            $this->assertStringNotContainsString($absent, $html, $absent);
        }
    }

    /** C5: las etiquetas de sacramento y nivel salen de un solo lugar. */
    public function test_sacramento_labels_come_from_one_place(): void
    {
        $this->assertSame(['primera_comunion' => 'Primera comunión', 'confirmacion' => 'Confirmación'], Sacramentos::ETIQUETAS);
        $this->assertSame('Primera comunión · Primer nivel', Sacramentos::etiquetaNivel('primera_comunion', 'Primer nivel'));
        $this->assertSame('Nivel libre', Sacramentos::etiquetaNivel(null, 'Nivel libre'));
        $this->assertSame(Sacramentos::ETIQUETAS, \App\Http\Controllers\Secretaria\AlumnoController::SACRAMENTOS);
    }

    /** 8. Nombres con comillas o HTML. */
    public function test_names_with_quotes_or_html_are_never_executed(): void
    {
        $this->escenario();
        DB::table('comunidades')->where('id', 3)->update(['comunidad' => '<b>Sur</b> "x"']);
        DB::table('alumnos')->where('id', $this->a['sara'])->update(['nombre' => 'O\'Sara "<img src=x onerror=alert(1)>"']);
        DB::table('grupos')->where('id', $this->g['B'])->update(['nombre' => '<i>Grupo</i>']);

        $html = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk()->getContent();

        foreach (['<b>Sur</b>', '<img src=x', '<i>Grupo</i>'] as $raw) {
            $this->assertStringNotContainsString($raw, $html);
        }
        preg_match('#<script type="application/json" id="datos-comunidades">(.*?)</script>#s', $html, $m);
        $this->assertContains('<b>Sur</b> "x"', json_decode($m[1], true)['labels']);
        foreach ($this->xpath($html)->query('//script[not(@type="application/json")]') as $script) {
            $this->assertStringNotContainsString('Sara', $script->textContent);
            $this->assertStringNotContainsString('Sur', $script->textContent);
        }
    }

    /** 9. Encabezado y mensajes vacíos. */
    public function test_header_and_empty_states(): void
    {
        $response = $this->asSecretaria()->get(route('secretaria.alumnos_comunidades.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame('Alumnos por comunidad', $this->text($xpath->query('//h1')->item(0)));
        $response->assertSee('Alumnos inscritos en el periodo actual, por comunidad, sacramento y nivel.');
        $response->assertSee('Aún no hay alumnos inscritos en este periodo');

        $this->escenario();
        $this->get(route('secretaria.alumnos_comunidades.index', ['search' => 'Nadie']))->assertSee('No encontramos alumnos con estos filtros');
    }

    public static function forbidden(): array
    {
        return [
            'catequista en Secretaría' => ['catequista', '/secretaria/alumnos-comunidades'],
            'párroco en Secretaría' => ['parroco', '/secretaria/alumnos-comunidades'],
            'coordinación general en Secretaría' => ['coordinador_general', '/secretaria/alumnos-comunidades'],
            'coordinación de comunidades en Secretaría' => ['coordinador_comunidades', '/secretaria/alumnos-comunidades'],
            'catequista en Coordinación' => ['catequista', '/coordinador-comunidades/alumnos-comunidad'],
            'párroco en Coordinación' => ['parroco', '/coordinador-comunidades/alumnos-comunidad'],
            'coordinación general en Coordinación' => ['coordinador_general', '/coordinador-comunidades/alumnos-comunidad'],
            'secretaría en Coordinación' => ['secretaria', '/coordinador-comunidades/alumnos-comunidad'],
        ];
    }

    /** 10. Los demás roles reciben 403. */
    #[DataProvider('forbidden')]
    public function test_other_roles_are_forbidden(string $role, string $path): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'status' => 'aprobado', 'comunidad_id' => 1]));

        $this->get($path)->assertForbidden();
    }

    /** Coordinación de comunidades: su lista (solo grupos de su comunidad con asignación válida), sus rutas y solo lectura. */
    public function test_coordinacion_de_comunidades_list_routes_and_order(): void
    {
        $this->escenario();
        $this->actingAs($this->coordinador());
        $response = $this->get(route('coordinador_comunidades.alumnos_comunidad.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame(['ana', 'zoe', 'sara'], $this->names($response));
        $this->assertSame(1, $xpath->query('//form[@data-filtros and @action="'.route('coordinador_comunidades.alumnos_comunidad.index').'"]')->length);
        $this->assertSame([], $this->names($this->get(route('coordinador_comunidades.alumnos_comunidad.index', ['comunidad_id' => 2]))));
        $this->assertSame(['ana', 'zoe', 'sara'], $this->names($this->get(route('coordinador_comunidades.alumnos_comunidad.index', ['sacramento' => 'primera_comunion']))));
    }
}
