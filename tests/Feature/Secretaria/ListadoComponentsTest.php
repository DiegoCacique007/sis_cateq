<?php

namespace Tests\Feature\Secretaria;

use Tests\TestCase;

/** Componentes compartidos de los listados: escapan lo que reciben y el script de confirmación se imprime una vez. */
class ListadoComponentsTest extends TestCase
{
    public function test_components_escape_their_parameters(): void
    {
        $payload = '<img src=x onerror=alert(1)>';

        $html = (string) $this->blade(<<<'BLADE'
            <x-listado.resumen etiqueta="Secciones">
                <x-listado.tarjeta-resumen :href="'/x'" :titulo="$p" :valor="3" icono="bi-people" color="gu-blue" :activa="true" />
            </x-listado.resumen>
            <x-listado.filtros :action="'/x'" :titulo="$p" :descripcion="$p" :insignia="$p" :limpiar="'/x'">
                <x-listado.por-pagina :valor="25" />
            </x-listado.filtros>
            <x-listado.resultados :titulo="$p" :ayuda="$p" :total="1" unidad="alumno" unidades="alumnos">
                <x-listado.tarjeta icono="bi-person-fill" :titulo="$p" :subtitulo="$p">
                    <x-slot:insignias><x-listado.insignia tono="gu-approved" icono="bi-check">{{ $p }}</x-listado.insignia></x-slot:insignias>
                    <x-slot:datos><x-listado.dato icono="bi-collection">{{ $p }}</x-listado.dato></x-slot:datos>
                </x-listado.tarjeta>
            </x-listado.resultados>
            <x-listado.vacio :titulo="$p" :texto="$p" />
            BLADE, ['p' => $payload]);

        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('1 alumno encontrado', $html);
        foreach ([10, 25, 50, 100] as $size) {
            $this->assertStringContainsString('<option value="'.$size.'"', $html);
        }
        $this->assertStringContainsString('<option value="25" selected', $html);
    }

    public function test_confirmation_script_is_printed_once_and_uses_app_alert(): void
    {
        $html = (string) $this->blade('<x-listado.confirmaciones /><x-listado.confirmaciones />');

        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertStringContainsString('window.AppAlert', $html);
        $this->assertStringContainsString('dataset.confirmText', $html);
    }
}
