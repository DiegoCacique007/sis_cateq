<?php

namespace Tests\Feature\Secretaria;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\CatequesisWebTestCase;

/** Dashboard de Secretaría: cada cifra y cada gráfica coincide con los datos sembrados. */
class SecretariaDashboardTest extends CatequesisWebTestCase
{
    private User $secretaria;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_10_19_000001_create_user_status_changes_table.php'))->up();
        Carbon::setTestNow('2026-11-22 12:00:00');
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => 'Centro']);
        DB::table('comunidades')->where('id', 2)->update(['comunidad' => 'Norte']);

        $this->secretaria = User::factory()->create(['name' => 'Rosa María López', 'role' => 'secretaria', 'status' => 'aprobado']);
        $this->actingAs($this->secretaria);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function html(): string
    {
        return $this->get(route('secretaria.dashboard'))->assertOk()->getContent();
    }

    private function data(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="dashboard-data">(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function assertStat(string $html, string $stat, int $value): void
    {
        $this->assertMatchesRegularExpression('#data-stat="'.$stat.'"[^>]*>\s*'.$value.'\s*<#', $html, $stat);
    }

    private function alumno(?int $comunidad, string $creado = '2026-01-10 10:00:00', array $extra = []): int
    {
        return DB::table('alumnos')->insertGetId(['comunidad_id' => $comunidad, 'created_at' => $creado] + $extra);
    }

    private function inscripcion(int $alumno, int $periodo, ?int $grupo, string $creado = '2026-02-01 10:00:00', array $extra = []): int
    {
        return DB::table('inscripciones')->insertGetId(['alumno_id' => $alumno, 'periodo_id' => $periodo, 'grupo_id' => $grupo, 'created_at' => $creado] + $extra);
    }

    /** Siembra un periodo activo (1) y uno anterior (2), con registros válidos y otros que no deben contarse. */
    private function seedPeriods(): void
    {
        DB::table('periodos')->where('id', 2)->update(['fecha_inicio' => '2025-01-01', 'fecha_fin' => '2025-12-31']);
        DB::table('comunidades')->insert(['id' => 3, 'comunidad' => 'Cerrada', 'deleted_at' => now()]);

        $a1 = $this->alumno(1, now()->subDays(2));
        $a2 = $this->alumno(1, now()->subDays(40));
        $a3 = $this->alumno(2, now()->subDays(10));
        $borrado = $this->alumno(1, now(), ['deleted_at' => now()]);
        $sinComunidad = $this->alumno(null);
        $comunidadBorrada = $this->alumno(3);

        [$g1, $g2] = [DB::table('grupos')->insertGetId(['periodo_id' => 1]), DB::table('grupos')->insertGetId(['periodo_id' => 1])];
        $g3 = DB::table('grupos')->insertGetId(['periodo_id' => 2]);
        $cat1 = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        $cat2 = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado'])->id;
        User::factory()->create(['role' => 'catequista', 'status' => 'bloqueado']);
        DB::table('asigna_grupo')->insert([
            ['catequista_id' => $cat1, 'comunidad_id' => 1, 'grupo_id' => $g1, 'nivel_id' => 1, 'periodo_id' => 1],
            ['catequista_id' => $cat2, 'comunidad_id' => 2, 'grupo_id' => $g2, 'nivel_id' => 1, 'periodo_id' => 1],
            ['catequista_id' => null, 'comunidad_id' => 1, 'grupo_id' => $g1, 'nivel_id' => 1, 'periodo_id' => 1],
            ['catequista_id' => $cat1, 'comunidad_id' => 1, 'grupo_id' => $g3, 'nivel_id' => 1, 'periodo_id' => 2],
        ]);

        // Periodo activo: 5 inscripciones (3 con grupo). No cuentan la eliminada ni la del alumno eliminado.
        $this->inscripcion($a1, 1, $g1);
        $this->inscripcion($a2, 1, $g1);
        $this->inscripcion($a3, 1, $g2);
        $this->inscripcion($sinComunidad, 1, null);
        $this->inscripcion($comunidadBorrada, 1, null);
        $this->inscripcion($borrado, 1, $g1);
        $this->inscripcion($a1, 1, $g1, extra: ['deleted_at' => now()]);
        // Periodo anterior: 4.
        foreach ([$a1, $a2, $a3, $sinComunidad] as $alumno) {
            $this->inscripcion($alumno, 2, $g3, '2025-03-01 10:00:00');
        }
    }

    public function test_cards_show_exact_titles_figures_and_variation_against_the_previous_period(): void
    {
        $this->seedPeriods();

        $html = $this->html();

        foreach (['Alumnos registrados', 'Inscripciones del periodo', 'Grupos asignados en el periodo', 'Catequistas con grupo en el periodo'] as $title) {
            $this->assertStringContainsString($title, $html);
        }
        $this->assertStat($html, 'alumnos', 3);
        $this->assertStat($html, 'inscripciones', 5);
        $this->assertStat($html, 'grupos', 2);
        $this->assertStat($html, 'catequistas', 2);
        $this->assertStringContainsString('2 dados de alta en los últimos 30 días', $html);
        $this->assertStringContainsString('2 cuentas de catequista aprobadas', $html);

        $xpath = $this->xpath($html);
        $variation = fn (string $stat) => trim(preg_replace('/\s+/u', ' ', $xpath->query('//*[@data-variation="'.$stat.'"]')->item(0)?->textContent ?? ''));
        $this->assertSame('+25,0 % vs. Enero 2025 - Diciembre 2025', $variation('inscripciones'));
        $this->assertSame('+100,0 % vs. Enero 2025 - Diciembre 2025', $variation('grupos'));
        $this->assertSame('+100,0 % vs. Enero 2025 - Diciembre 2025', $variation('catequistas'));
        $this->assertSame(0, $xpath->query('//*[@data-variation="alumnos"]')->length);
    }

    public function test_variation_is_hidden_without_a_previous_period(): void
    {
        $this->inscripcion($this->alumno(1), 1, null);

        $html = $this->html();

        $this->assertStat($html, 'inscripciones', 1);
        $this->assertStringNotContainsString('data-variation=', $html);
        $this->assertSame(3, substr_count($html, 'Sin periodo anterior para comparar'));
    }

    public function test_variation_is_hidden_when_the_previous_period_has_no_records(): void
    {
        DB::table('periodos')->where('id', 2)->update(['fecha_inicio' => '2025-01-01', 'fecha_fin' => '2025-12-31']);
        $this->inscripcion($this->alumno(1), 1, null);

        $html = $this->html();

        $this->assertStringNotContainsString('data-variation=', $html);
        $this->assertSame(3, substr_count($html, 'Sin datos en el periodo anterior'));
    }

    public function test_line_chart_counts_inscriptions_by_creation_date_for_each_window(): void
    {
        $accesible = $this->alumno(1);
        $inaccesible = $this->alumno(null);
        foreach ([0, 6, 7, 29, 30, 90, 91, 200, 400] as $i => $diasAtras) {
            $this->inscripcion($accesible, $i % 2 ? 2 : 1, null, now()->subDays($diasAtras)->toDateTimeString());
        }
        $this->inscripcion($accesible, 1, null, now()->toDateTimeString(), ['deleted_at' => now()]);
        $this->inscripcion($inaccesible, 1, null, now()->toDateTimeString());

        $series = $this->data($this->html())['inscripcionesPorFecha'];

        $this->assertSame(['16/11', '17/11', '18/11', '19/11', '20/11', '21/11', '22/11'], $series['7d']['labels']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 1], $series['7d']['values']);
        $this->assertCount(30, $series['30d']['values']);
        $this->assertSame(['24/10', '22/11'], [$series['30d']['labels'][0], $series['30d']['labels'][29]]);
        $expected30 = array_fill(0, 30, 0);
        $expected30[0] = 1; $expected30[22] = 1; $expected30[23] = 1; $expected30[29] = 1;
        $this->assertSame($expected30, $series['30d']['values']);
        $this->assertSame(['24/08', '31/08', '07/09', '14/09', '21/09', '28/09', '05/10', '12/10', '19/10', '26/10', '02/11', '09/11', '16/11'], $series['90d']['labels']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 2, 0, 0, 1, 2], $series['90d']['values']);
        $this->assertSame(['dic 2025', 'ene 2026', 'feb 2026', 'mar 2026', 'abr 2026', 'may 2026', 'jun 2026', 'jul 2026', 'ago 2026', 'sep 2026', 'oct 2026', 'nov 2026'], $series['1y']['labels']);
        $this->assertSame([0, 0, 0, 0, 0, 1, 0, 0, 2, 0, 2, 3], $series['1y']['values']);
    }

    public function test_bar_chart_and_donut_use_accessible_students(): void
    {
        DB::table('comunidades')->insert([
            ['id' => 3, 'comunidad' => 'Sur'], ['id' => 4, 'comunidad' => 'Este'], ['id' => 5, 'comunidad' => 'Oeste'],
            ['id' => 6, 'comunidad' => 'Lago'], ['id' => 7, 'comunidad' => 'Monte'],
        ]);
        $this->alumno(1, now());
        $this->alumno(1, now()->subDay());
        $this->alumno(2, now()->subDays(6));
        $this->alumno(2, now()->subDays(7));
        $this->alumno(1, now(), ['deleted_at' => now()]);
        $this->alumno(null, now());
        foreach ([3, 3, 3, 4, 5, 6, 7] as $comunidad) {
            $this->alumno($comunidad);
        }

        $html = $this->html();
        $data = $this->data($html);

        $this->assertSame(['16/11', '17/11', '18/11', '19/11', '20/11', '21/11', '22/11'], $data['altas7Dias']['labels']);
        $this->assertSame([1, 0, 0, 0, 0, 1, 1], $data['altas7Dias']['values']);
        $this->assertSame(['Sur', 'Centro', 'Norte', 'Este', 'Lago', 'Otras'], $data['alumnosPorComunidad']['labels']);
        $this->assertSame([3, 2, 2, 1, 1, 2], $data['alumnosPorComunidad']['values']);
        $this->assertSame(11, $data['alumnosPorComunidad']['total']);
        $this->assertStat($html, 'alumnos', 11);
    }

    public function test_recent_activity_lists_account_events_without_sensitive_data(): void
    {
        $at = fn (int $minutes) => now()->subMinutes($minutes);
        User::factory()->create(['name' => 'Pedro Pendiente', 'email' => 'pedro-privado@example.com', 'status' => 'pendiente', 'created_at' => $at(60)]);
        User::factory()->create(['name' => 'Ana Aprobada', 'email' => 'ana-privado@example.com', 'role' => 'catequista', 'status' => 'aprobado', 'approved_at' => $at(120)]);
        $bruno = User::factory()->create(['name' => 'Bruno Bloqueado', 'role' => 'catequista', 'status' => 'bloqueado']);
        $carla = User::factory()->create(['name' => 'Carla Cambio', 'role' => 'parroco', 'status' => 'aprobado']);
        $diego = User::factory()->create(['name' => 'Diego Comunidad', 'role' => 'coordinador_comunidades', 'status' => 'aprobado']);
        $elena = User::factory()->create(['name' => 'Elena Reactivada', 'role' => 'catequista', 'status' => 'aprobado', 'approved_at' => $at(300)]);
        $cambio = fn (User $u, string $action, int $minutes, array $extra = []) => DB::table('user_status_changes')->insert(
            ['user_id' => $u->id, 'changed_by' => $this->secretaria->id, 'action' => $action, 'created_at' => $at($minutes)] + $extra);
        $cambio($bruno, 'bloquear', 30, ['from_status' => 'aprobado', 'to_status' => 'bloqueado']);
        $cambio($carla, 'cambiar_rol', 180, ['from_role' => 'catequista', 'to_role' => 'parroco']);
        $cambio($diego, 'cambiar_comunidad', 240, ['from_comunidad_id' => 1, 'to_comunidad_id' => 2]);
        $cambio($elena, 'reactivar', 300, ['from_status' => 'bloqueado', 'to_status' => 'aprobado']);

        $html = $this->html();
        $xpath = $this->xpath($html);
        $items = $xpath->query('//*[@data-activity]');
        $events = [];
        foreach ($items as $item) {
            $events[] = [$item->getAttribute('data-activity'), trim(preg_replace('/\s+/u', ' ', $item->textContent))];
        }

        $this->assertSame([
            ['bloquear', 'Cuenta bloqueada Bruno Bloqueado · por Rosa María López · hace 30 minutos'],
            ['solicitud', 'Nueva solicitud de cuenta Pedro Pendiente · hace 1 hora'],
            ['aprobada', 'Cuenta aprobada Ana Aprobada · Catequista · hace 2 horas'],
            ['cambiar_rol', 'Rol cambiado: Catequista → Párroco Carla Cambio · por Rosa María López · hace 3 horas'],
            ['cambiar_comunidad', 'Comunidad cambiada a Norte Diego Comunidad · por Rosa María López · hace 4 horas'],
            ['reactivar', 'Cuenta reactivada Elena Reactivada · por Rosa María López · hace 5 horas'],
        ], $events);
        $this->assertStringNotContainsString('privado@example.com', $html);
        $this->assertStringNotContainsString('remember_token', $html);
    }

    public function test_latest_inscriptions_table_and_inscriptions_with_group_gauge(): void
    {
        DB::table('grupos')->insert(['id' => 10, 'periodo_id' => 1, 'nombre' => 'Grupo A']);
        foreach (range(1, 9) as $n) {
            $alumno = $this->alumno($n % 2 ? 1 : 2, extra: ['nombre' => "Alumno{$n}", 'apellido_paterno' => 'Pérez', 'apellido_materno' => '']);
            $this->inscripcion($alumno, 1, $n === 9 ? null : 10, now()->subDays(10 - $n)->toDateTimeString());
        }
        $otroPeriodo = $this->alumno(1, extra: ['nombre' => 'OtroPeriodo']);
        $this->inscripcion($otroPeriodo, 2, null, now()->toDateTimeString());

        $html = $this->html();
        $xpath = $this->xpath($html);
        $rows = [];
        foreach ($xpath->query('//tbody[@id="ultimas-inscripciones"]/tr') as $tr) {
            $rows[] = array_map(fn ($td) => trim(preg_replace('/\s+/u', ' ', $td->textContent)), iterator_to_array($xpath->query('td', $tr)));
        }

        $this->assertCount(8, $rows);
        $this->assertSame(['Alumno9 Pérez', 'Centro', 'Sin grupo', '21/11/2026'], $rows[0]);
        $this->assertSame(['Alumno8 Pérez', 'Norte', 'Grupo A', '20/11/2026'], $rows[1]);
        $this->assertSame('Alumno2 Pérez', $rows[7][0]);
        $this->assertStringNotContainsString('OtroPeriodo', $html);
        $this->assertSame(['conGrupo' => 8, 'total' => 9, 'porcentaje' => 88.9], $this->data($html)['inscripcionesConGrupo']);
        $this->assertStringContainsString('href="'.route('secretaria.inscripciones.index').'"', $html);
    }

    public function test_names_are_escaped_in_html_and_json(): void
    {
        $payload = '<img src=x onerror=alert(1)>';
        DB::table('comunidades')->where('id', 1)->update(['comunidad' => $payload]);
        $this->inscripcion($this->alumno(1, now(), ['nombre' => $payload]), 1, null, now()->toDateTimeString());

        $html = $this->html();

        $this->assertStringNotContainsString($payload, $html);
        $this->assertSame([$payload], $this->data($html)['alumnosPorComunidad']['labels']);
    }

    public function test_welcome_banner_replaces_the_title(): void
    {
        User::factory()->create(['status' => 'pendiente']);

        $html = $this->withSession(['periodo_activo_nombre' => 'Enero 2026 - Diciembre 2026'])->html();
        $xpath = $this->xpath($html);
        $banner = $xpath->query('//*[@data-welcome]');

        $this->assertSame(1, $banner->length);
        $text = trim(preg_replace('/\s+/u', ' ', $banner->item(0)->textContent));
        $this->assertStringContainsString('¡Hola, Rosa!', $text, 'saludo de respaldo; el navegador lo cambia según su hora local');
        $this->assertSame(1, $xpath->query('.//h1//*[@data-greeting]', $banner->item(0))->length);
        $this->assertStringContainsString('Periodo Enero 2026 - Diciembre 2026', $text);
        $this->assertStringContainsString('1 solicitud pendiente', $text);
        $this->assertSame(1, $xpath->query('.//a[@href="'.route('secretaria.usuarios.index', ['seccion' => 'pendientes']).'"]', $banner->item(0))->length);
        $cta = $xpath->query('.//a[contains(., "Nueva inscripción")]', $banner->item(0));
        $this->assertSame(1, $cta->length);
        $this->assertStringContainsString('btn-light', $cta->item(0)->getAttribute('class'));
        $this->assertSame(route('secretaria.inscripciones.index'), $cta->item(0)->getAttribute('href'));
        $this->assertSame(0, $xpath->query('//h1[contains(., "Panel de Secretaría")]')->length);
        $this->assertSame(1, $xpath->query('//h1')->length);
    }

    public function test_welcome_banner_without_pending_requests(): void
    {
        $text = $this->xpath($this->html())->query('//*[@data-welcome]')->item(0)->textContent;

        $this->assertStringContainsString('Sin solicitudes pendientes', $text);
    }

    public function test_quick_access_row_links_to_real_routes(): void
    {
        $xpath = $this->xpath($this->html());
        $links = [];
        foreach ($xpath->query('//*[@data-quick-access]//a') as $a) {
            $links[trim($xpath->query('.//*[@data-quick-title]', $a->parentNode)->item(0)->textContent)] = $a->getAttribute('href');
        }

        $this->assertSame([
            'Alumnos' => route('secretaria.alumnos.index'),
            'Inscripciones' => route('secretaria.inscripciones.index'),
            'Asignar grupos' => route('secretaria.asigna_grupo.index'),
            'Boletas' => route('secretaria.boletas.index'),
        ], $links);
        $this->assertSame(4, $xpath->query('//*[@data-quick-access]//*[contains(@class, "quick-icon")]/i[contains(@class, "bi-")]')->length);
    }

    public function test_activity_icons_are_colored_by_type(): void
    {
        $at = fn (int $minutes) => now()->subMinutes($minutes);
        User::factory()->create(['status' => 'pendiente', 'created_at' => $at(10)]);
        User::factory()->create(['role' => 'catequista', 'status' => 'aprobado', 'approved_at' => $at(20)]);
        $otro = User::factory()->create(['role' => 'catequista', 'status' => 'aprobado']);
        foreach (['bloquear' => 30, 'reactivar' => 40, 'cambiar_rol' => 50] as $action => $minutes) {
            DB::table('user_status_changes')->insert(['user_id' => $otro->id, 'changed_by' => $this->secretaria->id, 'action' => $action,
                'from_role' => 'catequista', 'to_role' => 'parroco', 'to_status' => $action === 'reactivar' ? 'pendiente' : null, 'created_at' => $at($minutes)]);
        }

        $xpath = $this->xpath($this->html());
        $tones = [];
        foreach ($xpath->query('//*[@data-activity]') as $item) {
            $icon = $xpath->query('.//*[contains(@class, "activity-icon")]', $item)->item(0)->getAttribute('class');
            preg_match('/activity-icon--(\w+)/', $icon, $tone);
            $tones[$item->getAttribute('data-activity')] = $tone[1] ?? null;
        }

        $this->assertSame(['solicitud' => 'primary', 'aprobada' => 'success', 'bloquear' => 'danger', 'reactivar' => 'primary', 'cambiar_rol' => 'neutral'], $tones);
    }

    public function test_stat_cards_and_charts_share_one_palette(): void
    {
        $css = file_get_contents(resource_path('css/parroquia-admin.css'));
        $this->assertMatchesRegularExpression('/--sis-palette-1:\s*var\(--sis-primary\);/', $css);
        foreach (range(2, 6) as $n) {
            $this->assertMatchesRegularExpression('/--sis-palette-'.$n.':\s*#[0-9a-f]{6};/i', $css);
        }
        foreach (range(1, 4) as $n) {
            $this->assertMatchesRegularExpression('/\.tone-'.$n.'\s*\{[^}]*--tone:\s*var\(--sis-palette-'.$n.'\)/', $css);
        }

        $xpath = $this->xpath($this->html());
        $tones = [];
        foreach ($xpath->query('//*[contains(@class, "stats-card")]') as $card) {
            preg_match('/\btone-(\d)\b/', $card->getAttribute('class'), $m);
            $tones[] = $m[1] ?? null;
        }
        $this->assertSame(['1', '2', '3', '4'], $tones);
        $this->assertSame(4, $xpath->query('//*[contains(@class, "stats-card")]//*[contains(@class, "stats-value")]')->length);
    }

    public function test_empty_states_and_primary_actions(): void
    {
        $html = $this->html();
        $xpath = $this->xpath($html);

        foreach (['inscripciones', 'altas', 'comunidades', 'con-grupo'] as $chart) {
            $this->assertSame(1, $xpath->query('//*[@data-chart-empty="'.$chart.'"]')->length, $chart);
        }
        $this->assertStringContainsString('Aún no hay inscripciones en este periodo', $html);
        $this->assertStringContainsString('Sin actividad reciente', $html);
        foreach (['alumnos', 'inscripciones', 'grupos', 'catequistas'] as $stat) {
            $this->assertStat($html, $stat, 0);
        }
        $nueva = $xpath->query('//a[contains(., "Nueva inscripción")]');
        $this->assertSame(1, $nueva->length);
        $this->assertSame(route('secretaria.inscripciones.index'), $nueva->item(0)->getAttribute('href'));
        foreach (['7d' => '7D', '30d' => '30D', '90d' => '90D', '1y' => '1Y'] as $period => $label) {
            $this->assertSame($label, trim($xpath->query('//*[@data-chart-period="'.$period.'"]')->item(0)->textContent));
        }
    }
}
