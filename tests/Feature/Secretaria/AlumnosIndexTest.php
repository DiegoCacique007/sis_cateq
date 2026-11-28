<?php

namespace Tests\Feature\Secretaria;

use App\Enums\UserRole as R;
use App\Models\User;
use App\Queries\AccessibleAlumnos;
use App\Services\Authorization\AccessContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** Pantalla de Alumnos con el formato de Gestión de usuarios: tarjetas-filtro, filtros, resultados y acciones. */
class AlumnosIndexTest extends CatequesisWebTestCase
{
    private User $secretaria;

    /** @var array<string, int> */
    private array $a = [];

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
        return DB::table('alumnos')->insertGetId($extra + ['nombre' => $nombre, 'apellido_paterno' => 'Pérez', 'apellido_materno' => '',
            'comunidad_id' => $comunidad, 'created_at' => '2026-02-03 10:00:00']);
    }

    private function grupo(string $nombre, int $periodo = 1, array $extra = []): int
    {
        return DB::table('grupos')->insertGetId(['nombre' => $nombre, 'periodo_id' => $periodo] + $extra);
    }

    private function asignacion(int $grupo, ?int $catequista, int $nivel, int $periodo = 1, int $comunidad = 1): void
    {
        DB::table('asigna_grupo')->insert(['grupo_id' => $grupo, 'catequista_id' => $catequista, 'nivel_id' => $nivel,
            'periodo_id' => $periodo, 'comunidad_id' => $comunidad]);
    }

    private function inscribir(int $alumno, ?int $grupo, int $periodo = 1, array $extra = []): void
    {
        DB::table('inscripciones')->insert(['alumno_id' => $alumno, 'grupo_id' => $grupo, 'periodo_id' => $periodo] + $extra);
    }

    /**
     * Escenario: inscritos con asignación válida, sin asignación (sin grupo asignado, sin catequista, grupo eliminado),
     * con nivel ambiguo, inscritos solo en el periodo anterior, nunca inscritos, eliminados y sin comunidad.
     */
    private function escenario(): void
    {
        $cat = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        $gA = $this->grupo('Grupo A');
        $gB = $this->grupo('Grupo B');
        $gC = $this->grupo('Grupo C');
        $gE = $this->grupo('Grupo E');
        $gF = $this->grupo('Grupo F');
        $gD = $this->grupo('Grupo D', 2);
        $gG = $this->grupo('Grupo G', 1, ['deleted_at' => now()]);
        $this->asignacion($gA, $cat, 1);
        $this->asignacion($gB, $cat, 2, comunidad: 2);
        $this->asignacion($gE, $cat, 1);
        $this->asignacion($gE, $cat, 2);
        $this->asignacion($gF, null, 1);
        $this->asignacion($gD, $cat, 1, 2);

        $this->a['ana'] = $this->alumno('Ana', 1, ['fecha_nacimiento' => '2016-05-10', 'created_at' => '2026-03-04 09:00:00']);
        $this->a['beto'] = $this->alumno('Beto', 2);
        $this->a['carla'] = $this->alumno('Carla', 1);
        $this->a['dario'] = $this->alumno('Dario', 1);
        $this->a['elsa'] = $this->alumno('Elsa', 1);
        $this->a['fabio'] = $this->alumno('Fabio', 2);
        $this->a['gina'] = $this->alumno('Gina', 1);
        $this->a['hugo'] = $this->alumno('Hugo', 1, ['deleted_at' => now()]);
        $this->a['iris'] = $this->alumno('Iris', null);
        $this->a['juan'] = $this->alumno('Juan', 1);

        $this->inscribir($this->a['ana'], $gA);
        $this->inscribir($this->a['beto'], $gB);
        $this->inscribir($this->a['carla'], $gC);
        $this->inscribir($this->a['dario'], $gF);
        $this->inscribir($this->a['elsa'], $gE);
        $this->inscribir($this->a['fabio'], $gD, 2);
        $this->inscribir($this->a['gina'], $gA, 1, ['deleted_at' => now()]);
        $this->inscribir($this->a['hugo'], $gA);
        $this->inscribir($this->a['juan'], $gG);
    }

    private function ids(array $names): array
    {
        $ids = array_map(fn ($n) => $this->a[$n], $names);
        sort($ids);

        return $ids;
    }

    private function listed($response): array
    {
        $ids = $response->viewData('registros')->getCollection()->pluck('id')->all();
        sort($ids);

        return $ids;
    }

    private function secretaria(): static
    {
        return $this->actingAs($this->secretaria);
    }

    public function test_summary_cards_count_every_section_with_real_data(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->secretaria()->get(route('secretaria.alumnos.index'))->assertOk()->getContent());

        $cards = [];
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $cards[$this->text($xpath->query('.//*[contains(@class, "gu-stat-title")]', $a)->item(0))] = [
                $this->text($xpath->query('.//*[contains(@class, "gu-stat-value")]', $a)->item(0)), $a->getAttribute('href'),
            ];
        }

        $this->assertSame([
            'Todos los alumnos' => ['8', route('secretaria.alumnos.index', ['seccion' => 'todos'])],
            'Inscritos en el periodo actual' => ['6', route('secretaria.alumnos.index', ['seccion' => 'inscritos'])],
            'Sin inscripción en el periodo actual' => ['2', route('secretaria.alumnos.index', ['seccion' => 'sin_inscripcion'])],
            'Inscritos sin asignación de grupo' => ['3', route('secretaria.alumnos.index', ['seccion' => 'sin_asignacion'])],
        ], $cards);
        $this->assertSame(4, $xpath->query('//nav[@data-resumen]//a//*[contains(@class, "gu-stat-icon")]/i[contains(@class, "bi-")]')->length);
    }

    public static function sections(): array
    {
        return [
            'todos' => ['todos', ['ana', 'beto', 'carla', 'dario', 'elsa', 'fabio', 'gina', 'juan']],
            'inscritos' => ['inscritos', ['ana', 'beto', 'carla', 'dario', 'elsa', 'juan']],
            'sin inscripción' => ['sin_inscripcion', ['fabio', 'gina']],
            'sin asignación' => ['sin_asignacion', ['carla', 'dario', 'juan']],
            'sección no válida' => ['otra', ['ana', 'beto', 'carla', 'dario', 'elsa', 'fabio', 'gina', 'juan']],
        ];
    }

    #[DataProvider('sections')]
    public function test_each_card_filters_the_list_and_marks_itself_active(string $section, array $expected): void
    {
        $this->escenario();
        $response = $this->secretaria()->get(route('secretaria.alumnos.index', ['seccion' => $section]))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
        $active = $this->xpath($response->getContent())->query('//nav[@data-resumen]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertStringContainsString('seccion='.(in_array($section, ['todos', 'inscritos', 'sin_inscripcion', 'sin_asignacion'], true) ? $section : 'todos'), $active->item(0)->getAttribute('href'));
    }

    public static function filters(): array
    {
        return [
            'nombre' => [['search' => 'Carla'], ['carla']],
            'apellido' => [['search' => 'Pérez', 'comunidad_id' => 2], ['beto', 'fabio']],
            'comunidad por texto' => [['search' => 'Norte'], ['beto', 'fabio']],
            'comunidad' => [['comunidad_id' => 2], ['beto', 'fabio']],
            'comunidad no accesible' => [['comunidad_id' => 999], []],
            'sacramento' => [['nivel' => 'sacramento:confirmacion'], ['beto', 'elsa']],
            'nivel' => [['nivel' => 'nivel:1'], ['ana', 'elsa']],
            'nivel no válido' => [['nivel' => 'otro:1'], ['ana', 'beto', 'carla', 'dario', 'elsa', 'fabio', 'gina', 'juan']],
            'sección y comunidad' => [['seccion' => 'sin_asignacion', 'comunidad_id' => 1], ['carla', 'dario', 'juan']],
            'sección y sacramento' => [['seccion' => 'inscritos', 'nivel' => 'sacramento:primera_comunion'], ['ana', 'elsa']],
        ];
    }

    #[DataProvider('filters')]
    public function test_filters_and_search(array $query, array $expected): void
    {
        $this->escenario();
        $response = $this->secretaria()->get(route('secretaria.alumnos.index', $query))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
    }

    public function test_filter_panel_fields_and_results_header(): void
    {
        $this->escenario();
        $html = $this->secretaria()->get(route('secretaria.alumnos.index', ['comunidad_id' => 2]))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $form = $xpath->query('//form[@data-filtros and @method="GET" and @action="'.route('secretaria.alumnos.index').'"]');
        $this->assertSame(1, $form->length);
        foreach (['search', 'comunidad_id', 'nivel', 'per_page', 'seccion'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form->item(0))->length, $field);
        }
        $this->assertStringContainsString('Filtros de búsqueda', $html);
        $this->assertSame(1, $xpath->query('.//button[@type="submit" and contains(., "Buscar")]', $form->item(0))->length);
        $this->assertSame(1, $xpath->query('.//a[@aria-label="Limpiar filtros" and @href="'.route('secretaria.alumnos.index', ['seccion' => 'todos']).'"]', $form->item(0))->length);
        $this->assertSame(['Primera comunión', 'Confirmación'], array_map(fn ($g) => $g->getAttribute('label'), iterator_to_array($xpath->query('//select[@name="nivel"]/optgroup'))));
        $this->assertSame('2 alumnos encontrados', $this->text($xpath->query('//*[@data-total]')->item(0)));

        $one = $this->xpath($this->get(route('secretaria.alumnos.index', ['search' => 'Carla']))->getContent());
        $this->assertSame('1 alumno encontrado', $this->text($one->query('//*[@data-total]')->item(0)));
    }

    public function test_pagination_keeps_every_filter(): void
    {
        foreach (range(1, 12) as $n) {
            $this->alumno(sprintf('Zeta %02d', $n), 1);
        }
        $response = $this->secretaria()->get(route('secretaria.alumnos.index', ['search' => 'Zeta', 'comunidad_id' => 1, 'nivel' => 'otro', 'seccion' => 'todos', 'per_page' => 10]))->assertOk();

        $this->assertSame(10, $response->viewData('registros')->perPage());
        $next = $this->xpath($response->getContent())->query('//a[contains(@href, "page=2")]')->item(0)->getAttribute('href');
        foreach (['search=Zeta', 'comunidad_id=1', 'nivel=otro', 'seccion=todos', 'per_page=10'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        $this->assertSame(25, $this->get(route('secretaria.alumnos.index', ['per_page' => 7]))->viewData('registros')->perPage());
    }

    public function test_student_card_shows_only_existing_data(): void
    {
        $this->escenario();
        $html = $this->secretaria()->get(route('secretaria.alumnos.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $card = fn (string $name) => $this->text($xpath->query('//article[@data-alumno="'.$this->a[$name].'"]')->item(0));

        $this->assertSame('Ana Pérez Centro Primera comunión · Primer nivel Inscrito Grupo actual: Grupo A Registro: 04/03/2026 Eliminar', $card('ana'));
        $this->assertStringContainsString('Confirmación · Segundo nivel', $card('beto'));
        $this->assertStringContainsString('Nivel por confirmar', $card('elsa'));
        $this->assertStringContainsString('Nivel por confirmar', $card('carla'));
        $this->assertSame('Gina Pérez Centro Sin inscripción Grupo actual: — Registro: 03/02/2026 Eliminar', $card('gina'));
        $this->assertStringContainsString('Sin inscripción', $card('fabio'));
        // La fecha de nacimiento solo está en el modal de edición, nunca en la tarjeta.
        $this->assertStringNotContainsString('10/05/2016', $html);
        $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$this->a['ana'].'"]//input[@name="fecha_nacimiento" and @value="2016-05-10"]')->length);
        foreach (['Tutor', 'Teléfono', 'teléfono'] as $personal) {
            $this->assertStringNotContainsString($personal, $card('ana'));
        }
    }

    public function test_header_and_empty_states(): void
    {
        $response = $this->secretaria()->get(route('secretaria.alumnos.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame('Alumnos', $this->text($xpath->query('//h1')->item(0)));
        $response->assertSee('Registro, búsqueda e inscripción de los alumnos de catequesis.');
        $this->assertSame(1, $xpath->query('//*[@data-bs-target="#modalCrear" and contains(., "Nuevo alumno")]')->length);
        $response->assertSee('Aún no hay alumnos registrados');

        $this->alumno('Ana', 1);
        $this->get(route('secretaria.alumnos.index', ['search' => 'Nadie']))->assertSee('No encontramos alumnos con estos filtros');
    }

    public function test_existing_actions_keep_their_routes_modals_and_validations(): void
    {
        $this->escenario();
        $html = $this->secretaria()->get(route('secretaria.alumnos.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $id = $this->a['ana'];

        $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//form[@method="POST" and @action="'.route('secretaria.alumnos.store').'"]')->length);
        foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'comunidad_id', 'fecha_nacimiento'] as $field) {
            $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//*[@name="'.$field.'"]')->length, $field);
            $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//*[@name="'.$field.'"]')->length, $field);
        }
        $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//form[@action="'.route('secretaria.alumnos.update', $id).'"]//input[@name="_method" and @value="PUT"]')->length);
        $this->assertSame(1, $xpath->query('//article[@data-alumno="'.$id.'"]//*[@data-bs-target="#modalEditar'.$id.'"]')->length);
        $delete = $xpath->query('//article[@data-alumno="'.$id.'"]//form[@action="'.route('secretaria.alumnos.destroy', $id).'"]')->item(0);
        $this->assertStringContainsString('js-confirm-form', $delete->getAttribute('class'));
        $this->assertSame('¿Eliminar al alumno?', $delete->getAttribute('data-confirm-title'));
        $this->assertSame('Se eliminará a Ana Pérez. Sus inscripciones y calificaciones dejarán de mostrarse en el sistema.', $delete->getAttribute('data-confirm-text'));
        $this->assertSame('Eliminar', $delete->getAttribute('data-confirm-button'));
        $this->assertSame('1', $delete->getAttribute('data-confirm-danger'));
        $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="DELETE"]', $delete)->length);

        $nuevo = ['nombre' => 'Nuevo', 'apellido_paterno' => 'Alumno', 'apellido_materno' => 'López', 'comunidad_id' => 1];
        $this->post(route('secretaria.alumnos.store'), $nuevo)
            ->assertRedirect(route('secretaria.alumnos.index'))->assertSessionHas('success', 'Alumno registrado correctamente. Se puede continuar en cualquiera de los niveles.');
        $this->post(route('secretaria.alumnos.store'), $nuevo)
            ->assertSessionHasErrors(['comunidad_id' => 'Este alumno ya está registrado en esta comunidad.']);
        $this->post(route('secretaria.alumnos.store'), [])->assertSessionHasErrors(['nombre' => 'El nombre del alumno es obligatorio.']);
        $this->put(route('secretaria.alumnos.update', $id), ['nombre' => 'Ana María', 'apellido_paterno' => 'Pérez', 'comunidad_id' => 2])
            ->assertSessionHas('success', 'Alumno actualizado correctamente. Se puede continuar en cualquiera de los niveles.');
        $this->assertDatabaseHas('alumnos', ['id' => $id, 'nombre' => 'Ana María', 'comunidad_id' => 2]);
        $this->delete(route('secretaria.alumnos.destroy', $id))->assertSessionHas('success', 'Alumno eliminado correctamente.');
        $this->assertSoftDeleted('alumnos', ['id' => $id]);
    }

    public function test_names_with_quotes_or_html_are_never_executed(): void
    {
        $payload = 'O\'Brien "<img src=x onerror=alert(1)>"';
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => '<b>Centro</b>']);
        $id = $this->alumno($payload, 1);

        $html = $this->secretaria()->get(route('secretaria.alumnos.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>Centro</b>', $html);
        $delete = $xpath->query('//article[@data-alumno="'.$id.'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $this->assertSame('Se eliminará a '.$payload.' Pérez. Sus inscripciones y calificaciones dejarán de mostrarse en el sistema.', $delete->getAttribute('data-confirm-text'));
        foreach ($xpath->query('//script') as $script) {
            $this->assertStringNotContainsString('Brien', $script->textContent);
        }
    }

    public static function supervisors(): array
    {
        return [[R::Parroco, 'parroco'], [R::CoordinadorGeneral, 'coordinador_general']];
    }

    #[DataProvider('supervisors')]
    public function test_supervisors_keep_their_list_and_stay_read_only(R $role, string $prefix): void
    {
        $this->escenario();
        $user = User::factory()->create(['role' => $role->value, 'status' => 'aprobado']);
        $this->actingAs($user);

        $response = $this->get(route($prefix.'.alumnos.index'))->assertOk();
        $html = $response->getContent();
        $xpath = $this->xpath($html);

        // Su lista sigue siendo la de siempre (forIndex): no incluye al alumno inscrito solo en el periodo anterior.
        $this->assertSame($this->ids(['ana', 'beto', 'carla', 'dario', 'elsa', 'gina', 'juan']), $this->listed($response));
        $context = new AccessContext($user->id, $role, 'aprobado', null, 1);
        $this->assertSame(app(AccessibleAlumnos::class)->forIndex($context)->count(), $response->viewData('registros')->total());
        foreach (['store' => route('secretaria.alumnos.store'), 'modal' => 'id="modalCrear"', 'editar' => 'modalEditar', 'eliminar' => 'js-confirm-form'] as $what => $needle) {
            $this->assertStringNotContainsString($needle, $html, $what);
        }
        $this->assertSame(1, $xpath->query('//form[@data-filtros and @action="'.route($prefix.'.alumnos.index').'"]')->length);
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $this->assertStringStartsWith(route($prefix.'.alumnos.index').'?seccion=', $a->getAttribute('href'));
        }
    }
}
