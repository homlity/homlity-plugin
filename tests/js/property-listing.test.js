/** @jest-environment node */
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');
const script = fs.readFileSync(path.join(__dirname, '../../assets/js/property-listing.js'), 'utf8');
let dom;
afterEach(() => dom.window.close());
function setup(view = 'grid', query = '') {
    dom = new JSDOM(`<div class="property-listing" data-view="${view}" data-empty-message="Sin resultados &lt;seguros&gt;" data-preset-tag="7" data-preset-tag-ids="[7]">
      <select class="property-listing__sort"><option value="date">Fecha</option><option value="price_asc">Precio</option></select>
      <div class="property-listing__grid"></div><div class="property-listing__map-container"><div class="property-listing__map" id="listing-map"></div></div>
    </div>`, { runScripts: 'outside-only', url: 'https://example.test/' + query });
    return dom.window;
}

test('propaga el modo de comparación a las peticiones AJAX', async () => {
    const win = setup('grid', '?homlity_index_compare=1');
    win.fetch = jest.fn().mockResolvedValue({ json: async () => ({ success: true, data: { html: '', total: 0, pages: 0, map_data: [] } }) });
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    win.document.querySelector('select').dispatchEvent(new win.Event('change'));
    await new Promise(resolve => setTimeout(resolve, 0));
    expect(new URL(win.fetch.mock.calls[0][0]).searchParams.get('homlity_index_compare')).toBe('1');
});
test('AJAX empty results use configured text safely and retain legacy tag data', async () => {
    const win = setup();
    win.fetch = jest.fn().mockResolvedValue({ json: async () => ({ success: true, data: { html: '', total: 0, pages: 0, map_data: [] } }) });
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    const sort = win.document.querySelector('select');
    sort.value = 'price_asc';
    sort.dispatchEvent(new win.Event('change'));
    await new Promise(resolve => setTimeout(resolve, 0));
    expect(win.document.querySelector('.property-listing__empty').textContent).toBe('Sin resultados <seguros>');
    expect(win.document.querySelector('seguros')).toBeNull();
    expect(win.fetch.mock.calls[0][1].body).toContain('preset_tag=7');
});
test('pinta el aviso y oculta la paginación cuando llegan sugerencias', async () => {
    const win = setup();
    const pagination = win.document.createElement('nav');
    pagination.className = 'property-listing__pagination';
    win.document.querySelector('.property-listing').appendChild(pagination);
    win.fetch = jest.fn().mockResolvedValue({ json: async () => ({ success: true, data: {
        html: '<article class="property-card"></article>', total: 0, pages: 0, map_data: [],
        suggestion: { notice: 'Opciones cercanas' }
    } }) });
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    win.document.querySelector('select').dispatchEvent(new win.Event('change'));
    await new Promise(resolve => setTimeout(resolve, 0));
    expect(win.document.querySelector('.property-listing__suggestion').textContent).toBe('Opciones cercanas');
    expect(win.document.querySelector('.property-listing__pagination').hidden).toBe(true);
});
test('actual map size changes invalidate the Leaflet map', () => {
    const win = setup('map');
    let onResize;
    const observe = jest.fn();
    win.ResizeObserver = class { constructor(callback) { onResize = callback; } observe = observe; };
    const map = { setView: jest.fn().mockReturnThis(), invalidateSize: jest.fn() };
    win.L = { map: jest.fn(() => map), tileLayer: jest.fn(() => ({ addTo: jest.fn() })) };
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    expect(observe).toHaveBeenCalledWith(win.document.querySelector('.property-listing__map'));
    onResize();
    expect(map.invalidateSize).toHaveBeenCalledTimes(1);
});

test('no inyecta Leaflet si L ya existe', () => {
    const win = setup('grid');
    win.L = {};
    win.homlityListingI18n = { leafletUrl: 'https://example.test/leaflet.js' };
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    expect(win.document.querySelectorAll('script[src*="leaflet.js"]')).toHaveLength(0);
});

test('inyecta Leaflet una sola vez cuando el mapa lo necesita', () => {
    const win = setup('map');
    win.homlityListingI18n = { leafletUrl: 'https://example.test/leaflet.js' };
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    expect(win.document.querySelectorAll('script[src="https://example.test/leaflet.js"]')).toHaveLength(1);
});

test('espera un script Leaflet ya presente en el DOM', () => {
    const win = setup('map');
    win.homlityListingI18n = { leafletUrl: 'https://example.test/leaflet.js' };
    const existing = win.document.createElement('script');
    existing.src = 'https://example.test/leaflet.js';
    win.document.head.appendChild(existing);
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    expect(win.document.querySelectorAll('script[src="https://example.test/leaflet.js"]')).toHaveLength(1);
    existing.dispatchEvent(new win.Event('load'));
});

test.each([['0', '1'], ['1', '0']])('AJAX retains title code=%s and operation=%s', async (code, operation) => {
    const win = setup();
    const listing = win.document.querySelector('.property-listing');
    listing.dataset.cardTitleCode = code;
    listing.dataset.cardTitleOperation = operation;
    win.fetch = jest.fn().mockResolvedValue({ json: async () => ({ success: true, data: { html: '', total: 0, pages: 0, map_data: [] } }) });
    win.eval(script);
    win.document.dispatchEvent(new win.Event('DOMContentLoaded'));
    win.document.querySelector('select').dispatchEvent(new win.Event('change'));
    await new Promise(resolve => setTimeout(resolve, 0));
    const body = new URLSearchParams(win.fetch.mock.calls[0][1].body);
    expect(body.get('card_title_code')).toBe(code);
    expect(body.get('card_title_operation')).toBe(operation);
});
