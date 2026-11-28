<?php

namespace Tests\Feature\Secretaria;

use App\Enums\UserRole as R;
use App\Models\User;
use App\Queries\AccessibleTutores;
use App\Services\Authorization\AccessContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** Pantalla de Tutores con el formato de Gestión de usuarios. Los teléfonos nunca aparecen en el listado. */
class TutoresIndexTest extends CatequesisWebTestCase
{
    private const TEL_MARTA = '5551234567';

    private const TEL_RAUL = '5559876543';

    private User $secretaria;

    /** @var array<string, int> */
    private array $t = [];

    /** @var array<string, int> */
    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_10_19_000001_create_user_status_changes_table.php'))->up();
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => 'Centro']);
        DB::table('comunidades')->where('id', 2)->update(['comunidad' => 'Norte']);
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

    private function tutor(string $nombre, string $ap, int $alumno, ?string $telefono, array $extra = []): int
    {
        return DB::table('tutores')->insertGetId($extra + ['nombre' => $nombre, 'ap' => $ap, 'am' => '', 'telefono' => $telefono, 'alumno_id' => $alumno]);
    }

    /** Tutores de alumnos inscritos, del periodo anterior, nunca inscritos, eliminados y sin comunidad; con y sin teléfono. */
    private function escenario(): void
    {
        $cat = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        $gA = DB::table('grupos')->insertGetId(['nombre' => 'Grupo A', 'periodo_id' => 1]);
        $gD = DB::table('grupos')->insertGetId(['nombre' => 'Grupo D', 'periodo_id' => 2]);
        DB::table('asigna_grupo')->insert([
            ['grupo_id' => $gA, 'catequista_id' => $cat, 'nivel_id' => 1, 'periodo_id' => 1, 'comunidad_id' => 1],
            ['grupo_id' => $gD, 'catequista_id' => $cat, 'nivel_id' => 1, 'periodo_id' => 2, 'comunidad_id' => 2],
        ]);

        $this->a['ana'] = $this->alumno('Ana', 1);
        $this->a['beto'] = $this->alumno('Beto', 2);
        $this->a['fabio'] = $this->alumno('Fabio', 2);
        $this->a['gina'] = $this->alumno('Gina', 1);
        $this->a['hugo'] = $this->alumno('Hugo', 1, ['deleted_at' => now()]);
        $this->a['iris'] = $this->alumno('Iris', null);
        DB::table('inscripciones')->insert([
            ['alumno_id' => $this->a['ana'], 'grupo_id' => $gA, 'periodo_id' => 1],
            ['alumno_id' => $this->a['beto'], 'grupo_id' => $gA, 'periodo_id' => 1],
            ['alumno_id' => $this->a['fabio'], 'grupo_id' => $gD, 'periodo_id' => 2],
        ]);

        $this->t['marta'] = $this->tutor('Marta', 'López', $this->a['ana'], self::TEL_MARTA);
        $this->t['pedro'] = $this->tutor('Pedro', 'Ruiz', $this->a['beto'], '');
        $this->t['lucia'] = $this->tutor('Lucía', 'Soto', $this->a['fabio'], null);
        $this->t['raul'] = $this->tutor('Raúl', 'Díaz', $this->a['gina'], self::TEL_RAUL);
        $this->t['hugo'] = $this->tutor('Hugo', 'Tutor', $this->a['hugo'], '5550000001');
        $this->t['iris'] = $this->tutor('Iris', 'Tutor', $this->a['iris'], '5550000002');
        $this->t['borrado'] = $this->tutor('Borrado', 'Tutor', $this->a['ana'], '5550000003', ['deleted_at' => now()]);
    }

    private function ids(array $names): array
    {
        $ids = array_map(fn ($n) => $this->t[$n], $names);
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

    /** 1. Conteos exactos de las 4 tarjetas. */
    public function test_summary_cards_count_every_section_with_real_data(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.tutores.index'))->assertOk()->getContent());

        $cards = [];
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $cards[$this->text($xpath->query('.//*[contains(@class, "gu-stat-title")]', $a)->item(0))] = [
                $this->text($xpath->query('.//*[contains(@class, "gu-stat-value")]', $a)->item(0)), $a->getAttribute('href'),
            ];
        }

        $this->assertSame([
            'Todos los tutores' => ['4', route('secretaria.tutores.index', ['seccion' => 'todos'])],
            'De alumnos inscritos en el periodo actual' => ['2', route('secretaria.tutores.index', ['seccion' => 'inscritos'])],
            'De alumnos sin inscripción en el periodo actual' => ['2', route('secretaria.tutores.index', ['seccion' => 'sin_inscripcion'])],
            'Sin teléfono registrado' => ['2', route('secretaria.tutores.index', ['seccion' => 'sin_telefono'])],
        ], $cards);
    }

    public static function sections(): array
    {
        return [
            'todos' => ['todos', ['marta', 'pedro', 'lucia', 'raul']],
            'inscritos' => ['inscritos', ['marta', 'pedro']],
            'sin inscripción' => ['sin_inscripcion', ['lucia', 'raul']],
            'sin teléfono' => ['sin_telefono', ['pedro', 'lucia']],
            'sección no válida' => ['otra', ['marta', 'pedro', 'lucia', 'raul']],
        ];
    }

    /** 2. Cada tarjeta filtra y se marca activa. */
    #[DataProvider('sections')]
    public function test_each_card_filters_the_list_and_marks_itself_active(string $section, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.tutores.index', ['seccion' => $section]))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
        $active = $this->xpath($response->getContent())->query('//nav[@data-resumen]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertStringContainsString('seccion='.($section === 'otra' ? 'todos' : $section), $active->item(0)->getAttribute('href'));
    }

    public static function filters(): array
    {
        return [
            'nombre del tutor' => [['search' => 'Marta'], ['marta']],
            'apellido del tutor' => [['search' => 'Díaz'], ['raul']],
            'nombre del alumno' => [['search' => 'Beto'], ['pedro']],
            'teléfono (Secretaría)' => [['search' => '555123'], ['marta']],
            'comunidad' => [['comunidad_id' => 2], ['pedro', 'lucia']],
            'comunidad no accesible' => [['comunidad_id' => 999], []],
            'sección y comunidad' => [['seccion' => 'sin_telefono', 'comunidad_id' => 2], ['pedro', 'lucia']],
            'sección y búsqueda' => [['seccion' => 'inscritos', 'search' => 'Pedro'], ['pedro']],
        ];
    }

    /** 3. Filtros y búsqueda. */
    #[DataProvider('filters')]
    public function test_filters_and_search(array $query, array $expected): void
    {
        $this->escenario();
        $response = $this->asSecretaria()->get(route('secretaria.tutores.index', $query))->assertOk();

        $this->assertSame($this->ids($expected), $this->listed($response));
    }

    public function test_filter_panel_fields_and_results_header(): void
    {
        $this->escenario();
        $html = $this->asSecretaria()->get(route('secretaria.tutores.index', ['comunidad_id' => 2]))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $form = $xpath->query('//form[@data-filtros and @method="GET" and @action="'.route('secretaria.tutores.index').'"]');
        $this->assertSame(1, $form->length);
        foreach (['search', 'comunidad_id', 'per_page', 'seccion'] as $field) {
            $this->assertSame(1, $xpath->query('.//*[@name="'.$field.'"]', $form->item(0))->length, $field);
        }
        $this->assertSame(1, $xpath->query('.//a[@aria-label="Limpiar filtros" and @href="'.route('secretaria.tutores.index', ['seccion' => 'todos']).'"]', $form->item(0))->length);
        $this->assertSame('2 tutores encontrados', $this->text($xpath->query('//*[@data-total]')->item(0)));
        $one = $this->xpath($this->get(route('secretaria.tutores.index', ['search' => 'Marta']))->getContent());
        $this->assertSame('1 tutor encontrado', $this->text($one->query('//*[@data-total]')->item(0)));
    }

    /** 4. Paginación que conserva los filtros. */
    public function test_pagination_keeps_every_filter(): void
    {
        $alumno = $this->alumno('Gina', 1);
        foreach (range(1, 12) as $n) {
            $this->tutor(sprintf('Zeta %02d', $n), 'Tutor', $alumno, null);
        }
        $response = $this->asSecretaria()->get(route('secretaria.tutores.index', ['search' => 'Zeta', 'comunidad_id' => 1, 'seccion' => 'todos', 'per_page' => 10]))->assertOk();

        $this->assertSame(10, $response->viewData('registros')->perPage());
        $next = $this->xpath($response->getContent())->query('//a[contains(@href, "page=2")]')->item(0)->getAttribute('href');
        foreach (['search=Zeta', 'comunidad_id=1', 'seccion=todos', 'per_page=10'] as $param) {
            $this->assertStringContainsString($param, $next);
        }
        $this->assertSame(25, $this->get(route('secretaria.tutores.index', ['per_page' => 7]))->viewData('registros')->perPage());
    }

    /** 5. Tarjeta: datos que ya se mostraban, comunidad del alumno y «Sin teléfono» solo si falta. */
    public function test_tutor_card_shows_only_allowed_data(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.tutores.index'))->assertOk()->getContent());
        $card = fn (string $name) => $this->text($xpath->query('//article[@data-tutor="'.$this->t[$name].'"]')->item(0));

        $this->assertSame('Marta López Tutor de Ana Pérez Alumno inscrito Comunidad: Centro Eliminar', $card('marta'));
        $this->assertSame('Pedro Ruiz Tutor de Beto Pérez Alumno inscrito Sin teléfono Comunidad: Norte Eliminar', $card('pedro'));
        $this->assertSame('Lucía Soto Tutor de Fabio Pérez Alumno sin inscripción Sin teléfono Comunidad: Norte Eliminar', $card('lucia'));
        $this->assertSame('Raúl Díaz Tutor de Gina Pérez Alumno sin inscripción Comunidad: Centro Eliminar', $card('raul'));
    }

    public static function roles(): array
    {
        return ['Secretaría' => ['secretaria'], 'Coordinación general' => ['coordinador_general']];
    }

    /** Ningún rol ve teléfonos en el listado; Secretaría solo los tiene en el modal de edición. */
    #[DataProvider('roles')]
    public function test_no_role_sees_phones_in_the_list(string $prefix): void
    {
        $this->escenario();
        $user = $prefix === 'secretaria' ? $this->secretaria : User::factory()->create(['role' => $prefix, 'status' => 'aprobado']);
        $html = $this->actingAs($user)->get(route($prefix.'.tutores.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        foreach ([self::TEL_MARTA, self::TEL_RAUL] as $phone) {
            foreach ($xpath->query('//nav[@data-resumen] | //form[@data-filtros] | //article') as $node) {
                $this->assertStringNotContainsString($phone, $node->ownerDocument->saveHTML($node));
            }
            if ($prefix === 'secretaria') {
                $this->assertSame(1, substr_count($html, $phone), 'solo en el modal de edición');
                $this->assertSame(1, $xpath->query('//div[starts-with(@id, "modalEditar")]//input[@name="telefono" and @value="'.$phone.'"]')->length);
            } else {
                $this->assertStringNotContainsString($phone, $html);
            }
        }
        $this->assertStringNotContainsString('bi-telephone"', $html);
    }

    /** La búsqueda por teléfono solo funciona para Secretaría. */
    public function test_phone_search_is_only_for_secretaria(): void
    {
        $this->escenario();
        $this->actingAs(User::factory()->create(['role' => 'coordinador_general', 'status' => 'aprobado']));

        $this->assertSame([], $this->listed($this->get(route('coordinador_general.tutores.index', ['search' => '555123']))->assertOk()));
        $this->assertSame($this->ids(['marta']), $this->listed($this->get(route('coordinador_general.tutores.index', ['search' => 'Marta']))));
    }

    /** 8. Encabezado y mensajes vacíos. */
    public function test_header_and_empty_states(): void
    {
        $response = $this->asSecretaria()->get(route('secretaria.tutores.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());

        $this->assertSame('Tutores', $this->text($xpath->query('//h1')->item(0)));
        $response->assertSee('Responsables de los alumnos de catequesis.');
        $this->assertSame(1, $xpath->query('//*[@data-bs-target="#modalCrear" and contains(., "Nuevo tutor")]')->length);
        $response->assertSee('Aún no hay tutores registrados');

        $this->tutor('Marta', 'López', $this->alumno('Ana', 1), null);
        $this->get(route('secretaria.tutores.index', ['search' => 'Nadie']))->assertSee('No encontramos tutores con estos filtros');
    }

    /** 6. Las acciones siguen funcionando con sus rutas, modales, validaciones y confirmaciones. */
    public function test_existing_actions_keep_their_routes_modals_and_validations(): void
    {
        $this->escenario();
        $xpath = $this->xpath($this->asSecretaria()->get(route('secretaria.tutores.index'))->assertOk()->getContent());
        $id = $this->t['marta'];

        $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//form[@method="POST" and @action="'.route('secretaria.tutores.store').'"]')->length);
        foreach (['nombre', 'ap', 'am', 'telefono', 'alumno_id'] as $field) {
            $this->assertSame(1, $xpath->query('//div[@id="modalCrear"]//*[@name="'.$field.'"]')->length, $field);
            $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//*[@name="'.$field.'"]')->length, $field);
        }
        $this->assertSame(1, $xpath->query('//div[@id="modalEditar'.$id.'"]//form[@action="'.route('secretaria.tutores.update', $id).'"]//input[@name="_method" and @value="PUT"]')->length);
        $this->assertSame(1, $xpath->query('//article[@data-tutor="'.$id.'"]//*[@data-bs-target="#modalEditar'.$id.'"]')->length);
        $delete = $xpath->query('//article[@data-tutor="'.$id.'"]//form[@action="'.route('secretaria.tutores.destroy', $id).'"]')->item(0);
        $this->assertStringContainsString('js-confirm-form', $delete->getAttribute('class'));
        $this->assertSame('¿Eliminar al tutor?', $delete->getAttribute('data-confirm-title'));
        $this->assertSame('Se eliminará a Marta López como tutor de Ana Pérez. El alumno no se elimina.', $delete->getAttribute('data-confirm-text'));
        $this->assertSame('Eliminar', $delete->getAttribute('data-confirm-button'));
        $this->assertSame('1', $delete->getAttribute('data-confirm-danger'));
        $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="DELETE"]', $delete)->length);

        $nuevo = ['nombre' => 'Nuevo', 'ap' => 'Tutor', 'am' => 'Uno', 'telefono' => '5551112233', 'alumno_id' => $this->a['gina']];
        $this->post(route('secretaria.tutores.store'), $nuevo)
            ->assertRedirect(route('secretaria.tutores.index'))->assertSessionHas('success', 'Tutor registrado correctamente.');
        $this->post(route('secretaria.tutores.store'), $nuevo)->assertSessionHasErrors(['alumno_id' => 'Este tutor ya está registrado para este alumno.']);
        $this->post(route('secretaria.tutores.store'), [])->assertSessionHasErrors(['nombre' => 'El nombre del tutor es obligatorio.']);
        $this->post(route('secretaria.tutores.store'), ['telefono' => str_repeat('1', 21)] + $nuevo)
            ->assertSessionHasErrors(['telefono' => 'El teléfono no puede tener más de 20 caracteres.']);
        $this->put(route('secretaria.tutores.update', $id), ['nombre' => 'Marta Elena', 'ap' => 'López', 'telefono' => '5550001111', 'alumno_id' => $this->a['ana']])
            ->assertSessionHas('success', 'Tutor actualizado correctamente.');
        $this->assertDatabaseHas('tutores', ['id' => $id, 'nombre' => 'Marta Elena', 'telefono' => '5550001111']);
        $this->delete(route('secretaria.tutores.destroy', $id))->assertSessionHas('success', 'Tutor eliminado correctamente.');
        $this->assertSoftDeleted('tutores', ['id' => $id]);
        $this->assertNotSoftDeleted('alumnos', ['id' => $this->a['ana']]);
    }

    /** 7. Nombres con comillas o HTML que no se ejecutan. */
    public function test_names_with_quotes_or_html_are_never_executed(): void
    {
        $tutor = 'O\'Brien "<img src=x onerror=alert(1)>"';
        $alumno = '<b>Ana</b> "x"';
        $id = $this->tutor($tutor, 'López', $this->alumno($alumno, 1), null);

        $html = $this->asSecretaria()->get(route('secretaria.tutores.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>Ana</b>', $html);
        $delete = $xpath->query('//article[@data-tutor="'.$id.'"]//form[contains(@class, "js-confirm-form")]')->item(0);
        $this->assertSame('Se eliminará a '.$tutor.' López como tutor de '.$alumno.' Pérez. El alumno no se elimina.', $delete->getAttribute('data-confirm-text'));
        foreach ($xpath->query('//script') as $script) {
            $this->assertStringNotContainsString('Brien', $script->textContent);
            $this->assertStringNotContainsString('Ana', $script->textContent);
        }
    }

    /** 9. Coordinación general: su lista de siempre, solo lectura y sus rutas. */
    public function test_coordinacion_general_keeps_its_list_and_stays_read_only(): void
    {
        $this->escenario();
        $user = User::factory()->create(['role' => 'coordinador_general', 'status' => 'aprobado']);
        $response = $this->actingAs($user)->get(route('coordinador_general.tutores.index'))->assertOk();
        $html = $response->getContent();
        $xpath = $this->xpath($html);

        // AccessibleTutores::for (alumnos de forIndex): sin el tutor del alumno inscrito solo en el periodo anterior.
        $this->assertSame($this->ids(['marta', 'pedro', 'raul']), $this->listed($response));
        $context = new AccessContext($user->id, R::CoordinadorGeneral, 'aprobado', null, 1);
        $this->assertSame(app(AccessibleTutores::class)->for($context)->count(), $response->viewData('registros')->total());
        foreach (['store' => 'action="'.route('secretaria.tutores.store').'"', 'modal' => 'id="modalCrear"', 'editar' => 'modalEditar', 'eliminar' => 'js-confirm-form'] as $what => $needle) {
            $this->assertStringNotContainsString($needle, $html, $what);
        }
        $this->assertSame(1, $xpath->query('//form[@data-filtros and @action="'.route('coordinador_general.tutores.index').'"]')->length);
        foreach ($xpath->query('//nav[@data-resumen]//a') as $a) {
            $this->assertStringStartsWith(route('coordinador_general.tutores.index').'?seccion=', $a->getAttribute('href'));
        }
    }
}
