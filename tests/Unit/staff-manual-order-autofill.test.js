import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeAutofill, parseManualOrderMessage } from '../../public/js/staff-manual-order-autofill.js';

test('reads the six Malay WhatsApp answers for one package', () => {
    const message = `1. Bilangan Pakej (Satu pakej/Dua pakej): Satu pakej
2. Pakej kad (Puteri Manis/Jelata): Puteri Manis
3. Pihak pengantin (Pihak lelaki/Pihak perempuan): Pihak perempuan
4. Nama pelanggan: Nur Aisyah
5. Emel: aisyah@example.com
6. No. Telefon: 012-345 6789`;

    assert.deepEqual(parseManualOrderMessage(message), {
        fields: {
            package_count: '1',
            package_type: 'PUTERI_MANIS',
            side: 'PEREMPUAN',
            customer_name: 'Nur Aisyah',
            customer_email: 'aisyah@example.com',
            customer_phone: '0123456789',
        },
        invalid: [],
        recognized: 6,
    });
});

test('reads two packages without requiring a side', () => {
    const message = `*Bilangan Pakej*: Dua pakej
*Pakej kad*: Jelata
*Nama pelanggan*: Muhammad Amir
*Emel*: amir@example.com
*No. Telefon*: +60 12 345 6789`;

    assert.deepEqual(parseManualOrderMessage(message), {
        fields: {
            package_count: '2',
            package_type: 'JELATA',
            customer_name: 'Muhammad Amir',
            customer_email: 'amir@example.com',
            customer_phone: '0123456789',
        },
        invalid: [],
        recognized: 5,
    });
});

test('flags invalid answers and leaves missing fields empty', () => {
    const message = `Bilangan Pakej: tiga pakej
Pakej kad: Puteri Manis
Emel: invalid
No. Telefon: 123
Extra: ignored`;

    assert.deepEqual(parseManualOrderMessage(message), {
        fields: { package_type: 'PUTERI_MANIS' },
        invalid: ['Number of packages', 'Email', 'Phone number'],
        recognized: 4,
    });
});

test('fills the existing form and hides the side for two packages', () => {
    const controls = Object.fromEntries(
        ['package_count', 'package_type', 'side', 'customer_name', 'customer_email', 'customer_phone']
            .map((key) => [key, { value: '' }]),
    );
    controls.package_count.value = '1';
    controls.package_count.addEventListener = (event, handler) => {
        controls.package_count[event] = handler;
    };
    const sideField = { hidden: false };
    const message = {
        value: `Bilangan Pakej: Dua pakej
Pakej kad: Jelata
Nama pelanggan: Amir
Emel: amir@example.com
No. Telefon: 0123456789`,
        addEventListener() {},
    };
    const status = {
        textContent: '',
        classList: { remove() {}, toggle() {} },
    };
    const button = { addEventListener: (event, handler) => { button[event] = handler; } };
    const form = {
        elements: { namedItem: (key) => controls[key] },
        querySelector: () => sideField,
    };
    const nodes = {
        '[data-manual-order-form]': form,
        '[data-whatsapp-order-details]': message,
        '[data-autofill-status]': status,
        '[data-autofill-order]': button,
    };

    initializeAutofill({ querySelector: (selector) => nodes[selector] });
    button.click();

    assert.equal(controls.package_count.value, '2');
    assert.equal(controls.package_type.value, 'JELATA');
    assert.equal(controls.customer_name.value, 'Amir');
    assert.equal(controls.customer_email.value, 'amir@example.com');
    assert.equal(controls.customer_phone.value, '0123456789');
    assert.equal(sideField.hidden, true);
    assert.equal(controls.side.disabled, true);
    assert.equal(controls.side.required, false);
    assert.match(status.textContent, /Filled 5 of 5 fields/);

    message.value = `Bilangan Pakej: Satu pakej
Pihak pengantin: Pihak lelaki`;
    button.click();
    assert.equal(controls.package_count.value, '1');
    assert.equal(controls.side.value, 'LELAKI');
    assert.equal(sideField.hidden, false);
    assert.equal(controls.side.disabled, false);
    assert.equal(controls.side.required, true);
});
