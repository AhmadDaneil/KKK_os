const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/staff-bulk-complete.js'), 'utf8');

async function submittedUrl(action) {
    const formUrl = 'https://example.test/staff/orders/bulk-complete';
    const startUrl = 'https://example.test/staff/orders/bulk-start';
    const pageUrl = 'https://example.test/staff/orders?workstream=printing';
    const count = { textContent: '' };
    const message = { textContent: '' };
    const complete = {
        dataset: { bulkAction: 'complete' },
        formAction: pageUrl,
        hasAttribute: () => false,
    };
    const start = {
        dataset: { bulkAction: 'start' },
        formAction: startUrl,
        hasAttribute: (name) => name === 'formaction',
    };
    const choice = {
        checked: true,
        disabled: false,
        dataset: {
            bulkCanStart: 'true',
            bulkCanComplete: 'true',
            orderReference: 'KKK-001',
        },
    };
    let onSubmit;
    let requestedUrl;
    const form = {
        action: formUrl,
        dataset: { bulkLabel: 'production', bulkRefresh: 'staff-order-list' },
        querySelector: (selector) => ({
            '[data-bulk-count]': count,
            '[data-bulk-message]': message,
        })[selector] || null,
        querySelectorAll: () => [start, complete],
        addEventListener: (name, handler) => {
            if (name === 'submit') onSubmit = handler;
        },
    };
    choice.form = form;
    const document = {
        addEventListener: (name, handler) => {
            if (name === 'DOMContentLoaded') handler();
        },
        querySelectorAll: (selector) => selector === 'form[data-bulk-complete]' ? [form] : [choice],
        getElementById: () => null,
    };
    const context = {
        document,
        window: { confirm: () => true, location: { href: pageUrl } },
        FormData: class { },
        MutationObserver: class { observe() { } },
        fetch: async (url) => {
            requestedUrl = url;
            return { ok: false, json: async () => ({ message: 'Stop after recording request' }) };
        },
    };
    vm.runInNewContext(source, context);

    await onSubmit({ preventDefault() { }, submitter: action === 'start' ? start : complete });

    return requestedUrl;
}

test('Mark as done posts to the bulk completion route', async () => {
    assert.equal(await submittedUrl('complete'), 'https://example.test/staff/orders/bulk-complete');
});

test('Start Printing posts to the bulk start route', async () => {
    assert.equal(await submittedUrl('start'), 'https://example.test/staff/orders/bulk-start');
});
