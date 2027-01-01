const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = process.env.KKK_REPO || path.resolve(__dirname, '../..');
const coupleOrderContext = {window: {}};
vm.runInNewContext(fs.readFileSync(path.join(root, 'public/js/customer-preview-couple-order.js'), 'utf8'), coupleOrderContext);
const coupleOrder = coupleOrderContext.window.CustomerPreviewCoupleOrder;
const dashboard = fs.readFileSync(path.join(root, 'resources/views/orders/dashboard.blade.php'), 'utf8');

function node(field, bounds = {}) {
    return {dataset: {previewField: field, ...bounds}, textContent: '', matches: () => false};
}

test('product names follow the selected side and update when the side changes', () => {
    const first = node('groom_display');
    const second = node('bride_display');
    const parent = {};
    first.parentElement = parent;
    second.parentElement = parent;
    const product = {querySelectorAll: () => [first, second]};
    const scope = {querySelectorAll: () => [product]};

    for (const [side, expected] of [['PEREMPUAN', ['Aisyah', 'Adam']], ['LELAKI', ['Adam', 'Aisyah']]]) {
        coupleOrder.applyProducts(scope, side, 'Adam', 'Aisyah');
        assert.deepEqual([first.textContent, second.textContent], expected);
    }
});

test('PSD product anchors use visual order for both stacked and horizontal names', () => {
    const metadata = JSON.parse(fs.readFileSync(path.join(root, 'public/images/card-previews/CKP-002-layout.json')));
    const fields = metadata.items['card-front'].fields.filter(field => ['groom_display', 'bride_display'].includes(field.field));
    const names = fields.map(field => node(field.field, {bounds: field.bounds.px}));
    const position = name => name.dataset.bounds;

    coupleOrder.apply(names, 'PEREMPUAN', 'Adam', 'Aisyah', position);
    assert.deepEqual([...names].sort((a, b) => position(a).top - position(b).top).map(name => name.textContent), ['Aisyah', 'Adam']);

    const left = node('bride_display', {bounds: {top: 10, left: 5, height: 20}});
    const right = node('groom_display', {bounds: {top: 11, left: 50, height: 20}});
    coupleOrder.apply([right, left], 'LELAKI', 'Adam', 'Aisyah', position);
    assert.deepEqual([left.textContent, right.textContent], ['Adam', 'Aisyah']);
});

test('portrait card front follows the selected side at its existing PSD anchors', () => {
    const context = vm.createContext({
        window: {CustomerPreviewCoupleOrder: coupleOrder}, preview: {dataset: {}},
        value(name, fallback) {
            return ({'couple[groom_name]': 'Adam Full', 'couple[bride_name]': 'Aisyah Full',
                'couple[groom_abbreviation]': 'Adam', 'couple[bride_abbreviation]': 'Aisyah'})[name]
                || (name.endsWith('[design][theme]') ? 'portrait' : fallback);
        },
        setText() {}, setMasterText() {}, syncLocationQr() {}, syncDesignArtwork() {},
        syncCustomerEventTitleArtwork() {}, applyCkm002ProductLayout() {}, fitMasterText() {},
        masterDateParts: () => ({}), formatDate: value => value, formatTime12Hour: value => value,
        formatMasterTime: value => value, designCardTitle: value => value,
    });
    for (const name of ['setMasterCoupleOrder', 'syncPreviewScope']) {
        const match = dashboard.match(new RegExp('        function ' + name + '\\([\\s\\S]*?\\r?\\n        }'));
        assert.ok(match);
        vm.runInContext(match[0], context);
    }
    const groom = node('groom_display', {masterSourceTop: '200', masterSourceLeft: '10', masterSourceHeight: '40'});
    const bride = node('bride_display', {masterSourceTop: '100', masterSourceLeft: '10', masterSourceHeight: '40'});
    const card = {querySelector: selector => selector.includes('groom_display') ? groom : bride};
    const scope = {querySelectorAll: selector => selector === '[data-preview-design-face="front"]' ? [card] : []};

    context.syncPreviewScope(scope, 'PEREMPUAN', true);
    assert.deepEqual([bride.textContent, groom.textContent], ['Aisyah', 'Adam']);
    context.syncPreviewScope(scope, 'LELAKI', true);
    assert.deepEqual([bride.textContent, groom.textContent], ['Adam', 'Aisyah']);
});
