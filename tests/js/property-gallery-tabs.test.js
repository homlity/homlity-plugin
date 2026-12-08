/** @jest-environment node */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const script = fs.readFileSync(path.join(__dirname, '../../assets/js/property-gallery-tabs.js'), 'utf8');

const SIGNED = 'https://cdn.test/b.jpg?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Signature=abc123';

function setup(urls) {
    const nodes = urls.map((url) => `<div data-homlity-panorama="1" data-panorama-url="${url.replace(/&/g, '&amp;')}"></div>`).join('');
    const dom = new JSDOM(`
        <div class="property-gallery-tabs">
            <section class="property-gallery-tabs__panel is-active" data-panel="photos360">${nodes}</section>
        </div>
    `, { runScripts: 'outside-only' });
    dom.window.requestAnimationFrame = () => 0;
    dom.window.pannellum = { viewer: jest.fn() };
    dom.window.eval(script);
    dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
    return dom;
}

test('el visor 360 pide la panorámica con homlity_cors para no reutilizar la copia en caché sin CORS', () => {
    const urls = ['https://cdn.test/a.jpg', 'https://cdn.test/a.jpg?v=2', SIGNED];
    const dom = setup(urls);
    const viewer = dom.window.pannellum.viewer;

    expect(viewer.mock.calls.map((call) => call[1].panorama)).toEqual([
        'https://cdn.test/a.jpg?homlity_cors=1',
        'https://cdn.test/a.jpg?v=2&homlity_cors=1',
        SIGNED,
    ]);
    expect(viewer.mock.calls[0][1].type).toBe('equirectangular');

    // El HTML conserva la URL original.
    const attrs = Array.from(dom.window.document.querySelectorAll('[data-homlity-panorama]'))
        .map((node) => node.getAttribute('data-panorama-url'));
    expect(attrs).toEqual(urls);
    dom.window.close();
});

test('una URL con Signature= en cualquier caja tampoco se modifica', () => {
    const url = 'https://cdn.test/c.jpg?Expires=1&signature=xyz&Key-Pair-Id=K';
    const dom = setup([url]);

    expect(dom.window.pannellum.viewer.mock.calls[0][1].panorama).toBe(url);
    dom.window.close();
});
