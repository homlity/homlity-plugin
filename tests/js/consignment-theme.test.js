/** @jest-environment node */
const fs = require('fs');
const path = require('path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../..', file), 'utf8');

// App.jsx escribe los colores del admin en el anfitrión del shadow DOM. Ninguna
// regla interna puede volver a declarar las variables --hcf-*, o las taparía.
test.each(['assets/src/consignment/styles.css', 'assets/dist/index.css'])(
    '%s solo declara las variables de color en :host',
    (file) => {
        const css = read(file).replace(/\/\*[\s\S]*?\*\//g, '');
        const rules = css.match(/[^{}]+\{[^{}]*--hcf-[\w-]+\s*:[^{}]*\}/g) || [];

        expect(rules.length).toBeGreaterThan(0);
        rules.forEach((rule) => {
            expect(rule.slice(0, rule.indexOf('{')).trim()).toBe(':host');
        });
    }
);
