const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/customer-ckp-002-preview.js'), 'utf8');
const sandbox = {module: {exports: {}}};
vm.runInNewContext(source, sandbox);
const {fitPoint} = sandbox.module.exports;

test('short text retains its PSD scale and anchor', () => {
    const result = fitPoint([2, 0, 0, 2, 50, 40],
        {left: 0, top: 0, right: 100, bottom: 80, width: 100, height: 80},
        scale => ({left: -10 * scale, right: 10 * scale, top: -8 * scale, bottom: 2 * scale}));

    assert.equal(result.scale, 1);
    assert.equal(result.matrix[4], 50);
    assert.equal(result.matrix[5], 40);
});

test('long text shrinks to the PSD box', () => {
    const result = fitPoint([2, 0, 0, 2, 50, 40],
        {left: 0, top: 0, right: 100, bottom: 80, width: 100, height: 80},
        scale => ({left: -100 * scale, right: 100 * scale, top: -8 * scale, bottom: 2 * scale}));

    assert.ok(result.scale <= 0.25 && result.scale > 0.2499);
});

test('a script swash outside the anchor is moved inside the box without collapsing the text', () => {
    const result = fitPoint([1, 0, 0, 1, 0, 20],
        {left: 4, top: 0, right: 104, bottom: 30, width: 100, height: 30},
        scale => ({left: -3 * scale, right: 45 * scale, top: -12 * scale, bottom: 2 * scale}));

    assert.equal(result.scale, 1);
    assert.equal(result.matrix[4], 7);
    assert.equal(result.matrix[5], 20);
});
