<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatequesisWebTestCase;

/** Layout de Secretaría (diseño Metis): conserva chatbot, alertas y periodos; menú, cabecera y recursos reales. */
class SecretariaLayoutTest extends CatequesisWebTestCase
{
    private User $secretaria;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_10_19_000001_create_user_status_changes_table.php'))->up();
        // EvaluacionController usa CONCAT de MySQL; el SQLite en memoria no lo tiene. Solo para estas pruebas.
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$partes) => implode('', $partes));

        $this->secretaria = User::factory()->create(['name' => 'Rosa María López', 'role' => 'secretaria', 'status' => 'aprobado']);
        $this->actingAs($this->secretaria);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** Elementos del menú: texto => ruta. */
    private static function menu(): array
    {
        return [
            'Inicio' => 'secretaria.dashboard',
            'Gestión de usuarios' => 'secretaria.usuarios.index',
            'Alumnos' => 'secretaria.alumnos.index',
            'Tutores' => 'secretaria.tutores.index',
            'Inscripciones' => 'secretaria.inscripciones.index',
            'Asignar grupos' => 'secretaria.asigna_grupo.index',
            'Alumnos por comunidad' => 'secretaria.alumnos_comunidades.index',
            'Boletas' => 'secretaria.boletas.index',
            'Evaluaciones' => 'secretaria.evaluaciones.index',
            'Comunidades' => 'secretaria.comunidades.index',
            'Niveles' => 'secretaria.niveles.index',
            'Grupos' => 'secretaria.grupos.index',
            'Periodos' => 'secretaria.periodos.index',
            'Unidades' => 'secretaria.unidades.index',
            'Rubros' => 'secretaria.rubros.index',
        ];
    }

    private const CATALOGOS = ['Comunidades', 'Niveles', 'Grupos', 'Periodos', 'Unidades', 'Rubros'];

    /** 1. Conserva chatbot, alertas, ventana de periodos y el aviso del periodo activo. */
    #[DataProvider('somePages')]
    public function test_layout_keeps_chatbot_alerts_period_window_and_notice(string $route): void
    {
        $html = $this->withSession(['warning' => 'El periodo que tenías seleccionado ya no está disponible.'])
            ->get(route($route))->assertOk()
            ->assertSee('data-chatbot', false)
            ->assertSee('id="app-alert-flash"', false)
            ->assertSee('id="modalCambiarPeriodo"', false)
            ->assertSee('data-bs-target="#modalCambiarPeriodo"', false)
            ->assertSee('name="periodo_id" value="1"', false)
            ->assertSee('Periodo actual:')
            ->assertSee('Enero 2026 - Diciembre 2026')
            ->getContent();

        preg_match('#<script type="application/json" id="app-alert-flash">(.*?)</script>#s', $html, $flash);
        $this->assertSame('El periodo que tenías seleccionado ya no está disponible.', json_decode($flash[1], true)['warning']);
    }

    public static function somePages(): array
    {
        return [['secretaria.dashboard'], ['secretaria.periodos.index']];
    }

    /** 2. El menú apunta solo a rutas reales de Secretaría; «Catálogos» es desplegable. */
    public function test_menu_links_point_to_real_routes(): void
    {
        $xpath = $this->xpath($this->get(route('secretaria.dashboard'))->assertOk()->getContent());

        $links = [];
        foreach ($xpath->query('//aside[@id="admin-sidebar"]//a[contains(@class, "nav-link") and not(@data-bs-toggle)]') as $a) {
            $links[trim($a->textContent)] = $a->getAttribute('href');
        }
        $this->assertSame(array_map(fn (string $route) => route($route), self::menu()), $links);
        $this->assertSame(1, $xpath->query('//aside[@id="admin-sidebar"]//a[@data-bs-toggle="collapse"][contains(., "Catálogos")]')->length);
        $this->assertSame(0, $xpath->query('//aside[@id="admin-sidebar"]//a[@target or starts-with(@href, "http") and not(starts-with(@href, "'.url('/').'"))]')->length);
    }

    #[DataProvider('activePages')]
    public function test_menu_highlights_the_current_page(string $label): void
    {
        $xpath = $this->xpath($this->get(route(self::menu()[$label]))->assertOk()->getContent());

        $active = $xpath->query('//aside[@id="admin-sidebar"]//a[contains(concat(" ", normalize-space(@class), " "), " active ") and not(@data-bs-toggle)]');
        $this->assertSame(1, $active->length, $label);
        $this->assertSame($label, trim($active->item(0)->textContent));
        $inCatalogs = in_array($label, self::CATALOGOS, true);
        $this->assertSame($inCatalogs ? 'true' : 'false', $xpath->query('//aside[@id="admin-sidebar"]//a[@data-bs-toggle="collapse"]')->item(0)->getAttribute('aria-expanded'));
        $this->assertSame($inCatalogs ? 1 : 0, $xpath->query('//div[@id="menuCatalogos" and contains(concat(" ", normalize-space(@class), " "), " show ")]')->length);
    }

    public static function activePages(): array
    {
        return collect(array_keys(self::menu()))->mapWithKeys(fn (string $label) => [$label => [$label]])->all();
    }

    /** 3. Menú del usuario en la cabecera: nombre, rol, «Mi perfil» y «Cerrar sesión» por POST con CSRF. */
    public function test_user_menu_keeps_profile_and_logout(): void
    {
        $html = $this->get(route('secretaria.dashboard'))->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $header = '//header[contains(@class, "admin-header")]';

        $text = $xpath->query($header)->item(0)->textContent;
        $this->assertStringContainsString('Rosa María López', $text);
        $this->assertStringContainsString('Secretaría', $text);
        $this->assertSame(1, $xpath->query($header.'//*[@id="accountMenuToggle" and @data-bs-toggle="dropdown"]')->length);
        $profile = $xpath->query($header.'//a[@href="'.url('/cuenta/contrasena').'"]');
        $this->assertSame(1, $profile->length);
        $this->assertStringContainsString('Mi perfil', $profile->item(0)->textContent);
        $logout = $xpath->query($header.'//form[@id="account-logout-form" and @method="POST" and @action="'.route('logout').'"]');
        $this->assertSame(1, $logout->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $logout->item(0))->length);
        $this->assertStringContainsString('Cerrar sesión', $logout->item(0)->textContent);
        $this->assertSame(1, substr_count($html, 'id="account-logout-form"'));
        $this->assertSame(0, $xpath->query('//aside[@id="admin-sidebar"]//a[@href="'.url('/cuenta/contrasena').'"]')->length);
    }

    /** 4. El buscador de la cabecera usa la búsqueda real de alumnos. */
    public function test_header_search_uses_the_real_student_search(): void
    {
        $xpath = $this->xpath($this->get(route('secretaria.dashboard'))->assertOk()->getContent());

        $form = $xpath->query('//header//form[@method="GET" and @action="'.route('secretaria.alumnos.index').'"]');
        $this->assertSame(1, $form->length);
        $this->assertSame(1, $xpath->query('.//input[@name="search"]', $form->item(0))->length);

        DB::table('alumnos')->insert([['comunidad_id' => 1, 'nombre' => 'Anabel'], ['comunidad_id' => 1, 'nombre' => 'Bernardo']]);
        $this->get(route('secretaria.alumnos.index', ['search' => 'Anabel']))->assertOk()->assertSee('Anabel')->assertDontSee('Bernardo');
    }

    /** 5. Campana: cuenta las solicitudes pendientes, enlaza a ellas y no muestra correos. */
    public function test_bell_counts_pending_requests_without_emails(): void
    {
        User::factory()->create(['name' => 'Solicitante Uno', 'email' => 'uno-privado@example.com', 'status' => 'pendiente', 'created_at' => now()->subHour()]);
        User::factory()->create(['name' => 'Solicitante Dos', 'email' => 'dos-privado@example.com', 'status' => 'pendiente', 'created_at' => now()->subMinutes(5)]);
        User::factory()->create(['role' => 'catequista', 'status' => 'aprobado']);

        $html = $this->get(route('secretaria.periodos.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame('2', trim($xpath->query('//header//*[@data-pending-count]')->item(0)->textContent));
        $this->assertStringContainsString('2 solicitudes pendientes de revisión', $xpath->query('//header')->item(0)->textContent);
        $this->assertSame(1, $xpath->query('//header//a[@href="'.route('secretaria.usuarios.index', ['seccion' => 'pendientes']).'"]')->length);
        // La campana se ve en todas las pantallas: no muestra nombres (rompería los filtros de Gestión de usuarios) ni correos.
        $this->assertStringNotContainsString('Solicitante', $html);
        $this->assertStringNotContainsString('privado@example.com', $html);
    }

    public function test_bell_hides_the_badge_without_pending_requests(): void
    {
        $xpath = $this->xpath($this->get(route('secretaria.dashboard'))->assertOk()->getContent());

        $this->assertSame(1, $xpath->query('//header//*[@id="notificationsToggle"]')->length);
        $this->assertSame(0, $xpath->query('//header//*[@data-pending-count]')->length);
        $this->assertStringContainsString('No hay solicitudes pendientes', $xpath->query('//header')->item(0)->textContent);
    }

    /** 6. Fuente y azul de la pantalla de acceso; el azul se define una sola vez. */
    public function test_uses_the_login_font_and_blue_defined_once(): void
    {
        $login = file_get_contents(resource_path('views/auth/login.blade.php'));
        $this->assertSame(1, preg_match('/--blue-main:\s*(#[0-9a-f]{6})/i', $login, $blue));
        $this->assertSame(1, preg_match("/--font-body:\s*'([^']+)'/", $login, $font));
        $this->assertSame(1, preg_match('#https://fonts\.googleapis\.com/css2\?[^"]+#', $login, $fontUrl));
        $css = file_get_contents(resource_path('css/parroquia-admin.css'));

        $html = $this->get(route('secretaria.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString($fontUrl[0], $html);
        $this->assertStringNotContainsString('family=Inter', $html);
        $this->assertSame(1, substr_count(strtolower($css), strtolower($blue[1])), 'el azul se define una sola vez');
        $this->assertMatchesRegularExpression('/--sis-primary:\s*'.preg_quote($blue[1], '/').';/i', $css);
        $this->assertStringContainsString("'{$font[1]}'", $css);
        $this->assertStringContainsString('--bs-primary: var(--sis-primary);', $css);
        $this->assertMatchesRegularExpression('/\.admin-sidebar\s*\{[^}]*background(-color)?:\s*var\(--sis-primary\)/', $css);
        $this->assertMatchesRegularExpression('/--bs-body-font-size:\s*0?\.875rem/', $css);
    }

    /** 7. Recursos: un solo Bootstrap, sin Alpine ni librerías de la demo; las gráficas solo en el dashboard. */
    public function test_assets_are_not_duplicated(): void
    {
        $dashboard = $this->get(route('secretaria.dashboard'))->assertOk()->getContent();
        $periodos = $this->get(route('secretaria.periodos.index'))->assertOk()->getContent();

        foreach ([$dashboard, $periodos] as $html) {
            $this->assertSame(1, substr_count($html, 'dist/css/bootstrap'), 'una sola hoja de Bootstrap');
            $this->assertSame(1, substr_count($html, 'bootstrap.bundle.min.js'));
            $this->assertStringContainsString('secretaria-admin', $html);
            foreach (['alpinejs', 'x-data=', 'treemap', 'chartjs-plugin-zoom', 'prism', 'cdn.jsdelivr.net/npm/chart.js', 'resources/css/app.css', 'resources/js/app.js'] as $forbidden) {
                $this->assertStringNotContainsStringIgnoringCase($forbidden, $html, $forbidden);
            }
        }
        $this->assertStringContainsString('secretaria-dashboard', $dashboard);
        $this->assertStringNotContainsString('secretaria-dashboard', $periodos);
    }

    /** 8. Sin restos de la demo de Metis. */
    public function test_no_demo_leftovers(): void
    {
        foreach (['secretaria.dashboard', 'secretaria.periodos.index'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            foreach (['Metis', 'Go Pro', 'colorlib', 'dashboardpack', 'John Doe', 'Revenue', '$54,320', 'Storage Status',
                'Sales by Location', 'Quick Add', 'Ctrl+K', 'Recent Orders', 'Toggle theme'] as $demo) {
                $this->assertStringNotContainsStringIgnoringCase($demo, $html, "{$route}: {$demo}");
            }
        }
    }

    private static function luminance(string $hex): float
    {
        $channel = function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }

    /** Contraste WCAG del texto blanco sobre el azul principal con una capa blanca de opacidad $alpha. */
    private static function whiteOverTranslucentBlue(string $blue, float $alpha): float
    {
        [$r, $g, $b] = sscanf($blue, '#%02x%02x%02x');
        $mixed = sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round(255 * $alpha + $c * (1 - $alpha)), [$r, $g, $b]));

        return (1.05) / (self::luminance($mixed) + 0.05);
    }

    private function css(): string
    {
        return file_get_contents(resource_path('css/parroquia-admin.css'));
    }

    /** 10. Fondo gris muy claro para que resalten las tarjetas: esquinas de 12-16 px y sombra en lugar de borde. */
    public function test_page_background_is_very_light_gray_and_cards_use_shadow(): void
    {
        $css = $this->css();

        $this->assertSame(1, preg_match('/--surface-app:\s*(#[0-9a-f]{6})/i', $css, $bg));
        $this->assertGreaterThan(0.85, self::luminance($bg[1]), 'gris muy claro');
        $this->assertLessThan(0.93, self::luminance($bg[1]), 'no blanco: las tarjetas deben resaltar');
        $this->assertSame(1, preg_match('/\n\.card\s*\{([^}]*)\}/', $css, $card));
        $this->assertSame(1, preg_match('/--bs-card-border-radius:\s*(\d+)px/', $card[1], $radius));
        $this->assertGreaterThanOrEqual(12, (int) $radius[1]);
        $this->assertLessThanOrEqual(16, (int) $radius[1]);
        $this->assertMatchesRegularExpression('/--bs-card-border-width:\s*0/', $card[1]);
        $this->assertMatchesRegularExpression('/box-shadow:\s*var\(--sis-card-shadow\)/', $card[1]);
        $this->assertMatchesRegularExpression('/\.card-hover:hover\s*\{[^}]*transform:\s*translateY\(-\d+px\)/', $css);
        $this->assertMatchesRegularExpression('/prefers-reduced-motion[^{]*\{[^@]*\.card-hover/', $css);
        // El texto del pie, sobre el fondo gris, mantiene AA.
        $this->assertMatchesRegularExpression('/\.admin-footer\s*\{[^}]*color:\s*var\(--ink-secondary\)/', $css);
    }

    /** 11. Logo integrado en el azul; elemento activo blanco translúcido; transiciones suaves; contraste AA. */
    public function test_sidebar_brand_active_item_and_contrast(): void
    {
        $xpath = $this->xpath($this->get(route('secretaria.dashboard'))->assertOk()->getContent());
        $brand = $xpath->query('//header//a[contains(concat(" ", normalize-space(@class), " "), " header-brand ")]');
        $this->assertSame(1, $brand->length);
        $this->assertStringContainsString('SIS CATEQ', $brand->item(0)->textContent);
        $this->assertSame(1, $xpath->query('.//img', $brand->item(0))->length);

        $css = $this->css();
        preg_match('/--sis-primary:\s*(#[0-9a-f]{6})/i', $css, $blue);
        $this->assertMatchesRegularExpression('/\.header-brand\s*\{[^}]*background(-color)?:\s*var\(--sis-primary\)/', $css);
        $this->assertSame(1, preg_match('/\.sidebar-nav \.nav-link\.active\s*\{([^}]*)\}/', $css, $active));
        $this->assertSame(1, preg_match('/background-color:\s*rgba\(255,\s*255,\s*255,\s*(0?\.\d+)\)/', $active[1], $activeAlpha), 'activo translúcido');
        $this->assertMatchesRegularExpression('/(?<!-)color:\s*#fff\b/', $active[1]);
        $this->assertSame(1, preg_match('/\.sidebar-nav \.nav-link:hover[^{]*\{[^}]*rgba\(255,\s*255,\s*255,\s*(0?\.\d+)\)/', $css, $hoverAlpha));
        $this->assertLessThan((float) $activeAlpha[1], (float) $hoverAlpha[1], 'el activo se distingue del hover');
        foreach (['activo' => $activeAlpha[1], 'hover' => $hoverAlpha[1]] as $state => $alpha) {
            $this->assertGreaterThanOrEqual(4.5, self::whiteOverTranslucentBlue($blue[1], (float) $alpha), "contraste {$state}");
        }
        $this->assertMatchesRegularExpression('/\.sidebar-nav \.nav-link\s*\{[^}]*transition:[^;]*background-color 0\.2s/', $css);
    }

    /** 9. Todas las pantallas de Secretaría cargan dentro del layout nuevo. */
    #[DataProvider('screens')]
    public function test_every_secretaria_screen_loads_inside_the_new_layout(string $url): void
    {
        $this->get(url($url))->assertOk()
            ->assertSee('id="admin-sidebar"', false)
            ->assertSee('class="admin-header"', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('data-chatbot', false)
            ->assertSee('id="app-alert-flash"', false);
    }

    public static function screens(): array
    {
        return collect(['secretaria/dashboard', 'secretaria/usuarios', 'secretaria/usuarios/pendientes', 'secretaria/alumnos', 'secretaria/tutores',
            'secretaria/inscripciones', 'secretaria/asigna_grupo', 'secretaria/alumnos-comunidades', 'secretaria/boletas', 'secretaria/evaluaciones',
            'secretaria/comunidades', 'secretaria/niveles', 'secretaria/grupos', 'secretaria/periodos', 'secretaria/unidades', 'secretaria/rubros',
            'cuenta/contrasena'])->mapWithKeys(fn (string $url) => [$url => ['/'.$url]])->all();
    }
}
