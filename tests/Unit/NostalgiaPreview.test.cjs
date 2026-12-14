const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = process.env.KKK_REPO || path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'resources/views/orders/dashboard.blade.php'), 'utf8');
const markup = fs.readFileSync(path.join(root, 'resources/views/orders/partials/card-preview.blade.php'), 'utf8');
function loadFunction(context, name) {
    const match = source.match(new RegExp('        function ' + name + '\\([\\s\\S]*?\\r?\\n        }'));
    assert.ok(match, name);
    vm.runInContext(match[0], context);
}
function node() {return {dataset: {}, style: {}, className: '', children: [], textContent: '', hidden: false,
    appendChild(child) {this.children.push(child);}, replaceChildren() {this.children = [];}};}
function card(metadata) {
    const overlay = node();
    return {metadata, dataset: {}, classList: {contains: name => name === 'wedding-card-front' && metadata.face === 'front'},
        querySelector: selector => selector === '[data-preview-master-overlays]' ? overlay : null,
        querySelectorAll: () => [], overlay};
}
const frontFields = ['card_title_malay', 'groom_display', 'bride_display', 'day_name', 'event_date'];
const backFields = ['father_name', 'mother_name', 'groom_name', 'bride_name', 'day_name', 'event_day', 'month_year',
    'hijri_date', 'meal_time', 'bersanding_time', 'contact_1_name', 'contact_1_phone', 'contact_2_name',
    'contact_2_phone', 'contact_3_name', 'contact_3_phone', 'full_address'];
for (let number = 1; number <= 8; number++) {
    const code = 'CKN-' + String(number).padStart(3, '0');
    test(code + ' renders complete front and back fields and updates customer data with fallbacks', () => {
        const controls = {};
        const context = vm.createContext({document: {createElement: node}, form: {elements: {namedItem: key => controls[key] || null}},
            masterCoupleNameFontSizeCqw: () => null, syncLocationQr() {}, syncDesignArtwork() {}, syncCustomerEventTitleArtwork() {},
            fitMasterText() {}, formatDate: value => value || 'TARIKH', formatTime12Hour: value => value || '-',
        });
        for (const name of ['field', 'value', 'setText', 'setMasterText', 'setMasterCoupleOrder', 'masterFontFamily',
            'masterFontWeight', 'masterAlignment', 'masterFieldWidth', 'renderMasterTextLayers', 'masterDateParts',
            'formatMasterTime', 'formatBackCardMonthYear', 'designCardTitle', 'syncPreviewScope']) loadFunction(context, name);
        const cards = ['front', 'back'].map(face => {
            const data = JSON.parse(fs.readFileSync(path.join(root, 'public/images/card-previews', code + '-' + face + '.json')));
            assert.deepEqual(data.fields.map(field => field.field).sort(), [...(face === 'front' ? frontFields : backFields)].sort());
            const item = card(data);
            context.renderMasterTextLayers(item, data);
            return item;
        });
        function matching(selector, items) {
            const match = selector.match(/data-master-preview-field="([^"]+)"/);
            return match ? items.filter(item => item.dataset.masterPreviewField === match[1]) : [];
        }
        for (const item of cards) {
            item.querySelectorAll = selector => matching(selector, item.overlay.children);
            const original = item.querySelector;
            item.querySelector = selector => original(selector) || item.querySelectorAll(selector)[0] || null;
        }
        const products = [...markup.matchAll(/<article\b[^>]*data-preview-artwork-slot="(banner|bunting|arrow-left|arrow-right|sticker|wooden-hanger)"[\s\S]*?<\/article>/g)].map(match => ({
            slot: match[1], nodes: [...match[0].matchAll(/data-preview-field="([a-z_]+)"/g)].map(field => ({dataset: {previewField: field[1]}, textContent: ''})),
        }));
        assert.equal(products.length, 6);
        const scope = {querySelectorAll(selector) {
            if (selector === '[data-preview-design-face="front"]') return [cards[0]];
            if (selector === '[data-preview-design-face="back"]') return [cards[1]];
            const previewField = selector.match(/^\[data-preview-field="([^"]+)"\]$/);
            if (previewField) return products.flatMap(product => product.nodes).filter(item => item.dataset.previewField === previewField[1]);
            return matching(selector, cards.flatMap(item => item.overlay.children));
        }};
        const text = key => scope.querySelectorAll('[data-master-preview-field="' + key + '"]')[0].textContent;
        for (const side of ['LELAKI', 'PEREMPUAN']) {
            const prefix = 'sides[' + side + ']';
            const set = (key, value) => {controls[key] = {value};};
            set('couple[groom_name]', 'Nama Pengantin Lelaki Yang Panjang');
            set('couple[bride_name]', 'Nama Pengantin Perempuan Yang Panjang');
            set('couple[groom_abbreviation]', 'Adam'); set('couple[bride_abbreviation]', 'Aisyah');
            set(prefix + '[design][card_title]', 'MAJLIS KESYUKURAN');
            set(prefix + '[event][day_name]', 'Sabtu'); set(prefix + '[event][event_date]', '2027-01-16');
            set(prefix + '[event][meal_time]', '11:00'); set(prefix + '[event][meal_end_time]', '16:00');
            set(prefix + '[event][full_address]', 'Alamat majlis pelanggan');
            set(prefix + '[parents][father_name]', 'Nama Bapa Pelanggan');
            for (let index = 1; index <= 3; index++) {
                set(prefix + '[event][contacts][' + index + '][contact_name]', 'Ahli ' + index);
                set(prefix + '[event][contacts][' + index + '][contact_phone]', '010000000' + index);
            }
            context.syncPreviewScope(scope, side, true);
            assert.equal(text('card_title_malay'), 'MAJLIS KESYUKURAN');
            assert.equal(text('father_name'), 'Nama Bapa Pelanggan');
            assert.equal(text('mother_name'), 'NAMA IBU');
            assert.equal(text('meal_time'), '11:00 AM - 4:00 PM');
            assert.equal(text('event_date'), '16 JANUARI 2027');
            assert.equal(text('full_address'), 'Alamat majlis pelanggan');
            for (const product of products) {
                assert.equal(product.nodes.find(item => item.dataset.previewField === 'event_date').textContent, '2027-01-16');
                if (['banner', 'bunting', 'arrow-left', 'arrow-right'].includes(product.slot)) {
                    assert.equal(product.nodes.find(item => item.dataset.previewField === 'card_title_malay').textContent, 'MAJLIS KESYUKURAN');
                    assert.equal(product.nodes.find(item => item.dataset.previewField === 'groom_display').textContent, 'Adam');
                    assert.equal(product.nodes.find(item => item.dataset.previewField === 'bride_display').textContent, 'Aisyah');
                }
            }
            for (let index = 1; index <= 3; index++) assert.equal(text('contact_' + index + '_name'), 'Ahli ' + index);
            const frontNames = cards[0].overlay.children.filter(item => ['groom_display', 'bride_display'].includes(item.dataset.masterPreviewField));
            frontNames.sort((a, b) => Number(a.dataset.masterSourceLeft) - Number(b.dataset.masterSourceLeft));
            assert.deepEqual(frontNames.map(item => item.textContent), side === 'LELAKI' ? ['Adam', 'Aisyah'] : ['Aisyah', 'Adam']);
            set(prefix + '[design][card_title]', '');
            context.syncPreviewScope(scope, side, true);
            assert.equal(text('card_title_malay'), 'MAJLIS PERKAHWINAN');
        }
        const title = cards[0].overlay.children.find(item => item.dataset.masterPreviewField === 'card_title_malay');
        assert.equal(title.style.fontFamily, number <= 5 ? '"PSD HandBoys", cursive' : '"PSD Montserrat-Regular", Arial, sans-serif');
        assert.equal(title.style.fontWeight, '400');
        assert.equal(title.dataset.previewField, 'card_title_malay');
        for (const filename of ['card-front', 'card-back', 'banner', 'bunting', 'arrow-left', 'arrow-right', 'sticker', 'wooden-hanger']) {
            const bytes = fs.readFileSync(path.join(root, 'public/images/designs/nostalgia', code, filename + '.webp'));
            assert.equal(bytes.subarray(0, 4).toString(), 'RIFF');
        }
        assert.ok(cards[1].metadata.qr && cards[1].metadata.qr.right > cards[1].metadata.qr.left);
    });
}
test('Nostalgia exporter retains one dynamic title and ignores hidden title variants', () => {
    const jsx = fs.readFileSync(path.join(root, 'photoshop/export_master_live_preview.jsx'), 'utf8');
    const context = vm.createContext({LayerKind: {TEXT: 'text'}, normalizedName: value => value.toLowerCase().replace(/[^a-z0-9]/g, ''),
        textLayerMetadata: (layer, field) => ({field, font: layer.font})});
    const start = jsx.indexOf('function collectNostalgiaTitle(');
    const end = jsx.indexOf('\nfunction ', start + 1);
    vm.runInContext(jsx.slice(start, end), context);
    const layers = [{visible: true, name: 'WALIMATUL URUS', kind: 'text', font: 'MontserratRoman-Regular'},
        {visible: false, name: 'Walimatul Urus', kind: 'text', font: 'Unused'},
        {visible: true, name: 'Walimatul Urus', kind: 'text', font: 'HandBoys'}];
    const fields = [];
    context.collectNostalgiaTitle({layers}, fields);
    assert.equal(fields.length, 1);
    assert.equal(fields[0].font, 'HandBoys');
    assert.ok(layers.every(layer => !layer.visible));
});
