import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Sistema actual de alertas: window.AppAlert vive en resources/js/alerts.js (vía <x-app-alerts />), no en
// los layouts. El escape de los mensajes lo cubre tests/js/alerts.test.mjs; aquí se comprueba que cada layout
// carga ese sistema y que ninguno vuelve a insertar mensajes como HTML.
const layouts = ['admin', 'catequista', 'coordinador_comunidades', 'coordinador_general', 'parroco'];
const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const component = read('resources/views/components/app-alerts.blade.php');

test('el componente de alertas carga alerts.js y pasa los mensajes como JSON escapado', () => {
    assert.match(component, /@vite\(\[\s*'resources\/js\/alerts\.js'\s*\]\)/);
    assert.match(component, /id="app-alert-flash"/);
    assert.match(component, /JSON_HEX_TAG/);
    assert.doesNotMatch(component, /\bhtml\s*:|innerHTML/);
});

for (const layout of layouts) {
    test(`${layout}: carga las alertas con <x-app-alerts /> y no define su propio AppAlert`, () => {
        const source = read(`resources/views/layouts/app_parroquia_${layout}.blade.php`);
        assert.equal(source.split('<x-app-alerts />').length - 1, 1, 'debe incluir <x-app-alerts /> una vez');
        assert.doesNotMatch(source, /window\.AppAlert\s*=/, 'AppAlert se define solo en alerts.js');
    });

    test(`${layout}: ningún mensaje se inserta como HTML sin escapar`, () => {
        const source = read(`resources/views/layouts/app_parroquia_${layout}.blade.php`);
        assert.doesNotMatch(source, /\bhtml\s*:/, 'no debe pasar html: a SweetAlert');
        assert.doesNotMatch(source, /innerHTML/, 'no debe usar innerHTML');
        assert.doesNotMatch(source, /\{!!\s*(session|\$errors|\$message)/, 'no debe imprimir mensajes sin escapar');
    });
}
