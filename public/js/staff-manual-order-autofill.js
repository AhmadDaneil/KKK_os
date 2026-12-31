const fieldLabels = {
    package_count: 'Number of packages',
    package_type: 'Card package',
    side: 'Package side',
    customer_name: 'Customer name',
    customer_email: 'Email',
    customer_phone: 'Phone number',
};

const labelKeys = {
    'bilangan pakej': 'package_count',
    'jumlah pakej': 'package_count',
    'number of packages': 'package_count',
    'pakej kad': 'package_type',
    'jenis pakej': 'package_type',
    'card package': 'package_type',
    'pihak pengantin': 'side',
    'pihak': 'side',
    'package side': 'side',
    'nama pelanggan': 'customer_name',
    'customer name': 'customer_name',
    'emel': 'customer_email',
    'email': 'customer_email',
    'email address': 'customer_email',
    'no telefon': 'customer_phone',
    'nombor telefon': 'customer_phone',
    'nombor tel': 'customer_phone',
    'no tel': 'customer_phone',
    'telefon': 'customer_phone',
    'phone number': 'customer_phone',
};

function normalizeValue(key, value) {
    const text = value.trim().replace(/^[_*`"\s]+|[_*`"\s]+$/g, '').trim();
    const lower = text.toLowerCase().replace(/\s+/g, ' ');

    if (key === 'package_count') {
        const one = /(?:^|\W)(?:satu|one|1)(?:\W|$)/u.test(lower);
        const two = /(?:^|\W)(?:dua|two|2)(?:\W|$)/u.test(lower);
        return one === two ? null : (two ? '2' : '1');
    }

    if (key === 'package_type') {
        const packageName = lower.replace(/^(?:pakej|package)\s+/u, '');
        return ({ 'puteri manis': 'PUTERI_MANIS', jelata: 'JELATA' })[packageName] ?? null;
    }

    if (key === 'side') {
        if (/^(?:(?:pihak|pengantin)\s+)?lelaki$/u.test(lower) || /^(?:groom|groom's side)$/u.test(lower)) {
            return 'LELAKI';
        }
        if (/^(?:(?:pihak|pengantin)\s+)?perempuan$/u.test(lower) || /^(?:bride|bride's side)$/u.test(lower)) {
            return 'PEREMPUAN';
        }
        return null;
    }

    if (key === 'customer_name') {
        return text && text !== '-' ? text : null;
    }

    if (key === 'customer_email') {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/u.test(text) ? text : null;
    }

    if (key === 'customer_phone') {
        let digits = text.replace(/[\s()+.-]/gu, '');
        if (digits.startsWith('60')) {
            digits = '0' + digits.slice(2);
        }
        return /^01\d{8,9}$/u.test(digits) ? digits : null;
    }

    return null;
}

export function parseManualOrderMessage(message) {
    const rawFields = {};

    for (const line of message.replace(/\r\n?/gu, '\n').split('\n')) {
        const cleanLine = line.replace(/^\s*(?:[•*-]\s*)?(?:\d+\s*[.)]\s*)?/u, '').trim();
        const parts = cleanLine.match(/^(.+?)\s*(?::|：|=|\s[-–—]\s)\s*(.+)$/u);
        if (!parts) {
            continue;
        }

        const label = parts[1].replace(/\([^)]*\)/gu, '')
            .replace(/[*_`]/gu, '')
            .toLowerCase()
            .replace(/[^\p{L}\p{N}]+/gu, ' ')
            .trim()
            .replace(/\s+/gu, ' ');
        const key = labelKeys[label];
        if (key) {
            rawFields[key] = parts[2];
        }
    }

    const fields = {};
    const invalid = [];
    for (const [key, value] of Object.entries(rawFields)) {
        const normalized = normalizeValue(key, value);
        if (normalized === null) {
            invalid.push(fieldLabels[key]);
        } else {
            fields[key] = normalized;
        }
    }

    return { fields, invalid, recognized: Object.keys(rawFields).length };
}

export function initializeAutofill(root = document) {
    const form = root.querySelector('[data-manual-order-form]');
    const message = root.querySelector('[data-whatsapp-order-details]');
    const status = root.querySelector('[data-autofill-status]');
    const button = root.querySelector('[data-autofill-order]');
    if (!form || !message || !status || !button) {
        return;
    }

    const packageCount = form.elements.namedItem('package_count');
    const sideField = form.querySelector('[data-single-package-side]');
    const sideSelect = form.elements.namedItem('side');
    const updateSideField = () => {
        const hasTwoPackages = packageCount.value === '2';
        sideField.hidden = hasTwoPackages;
        sideSelect.disabled = hasTwoPackages;
        sideSelect.required = !hasTwoPackages;
    };

    const autofill = () => {
        const result = parseManualOrderMessage(message.value);
        status.classList.remove('is-error');
        if (result.recognized === 0) {
            status.textContent = 'No matching details found. Use the field names shown in the example.';
            status.classList.add('is-error');
            return;
        }

        if (result.fields.package_count) {
            packageCount.value = result.fields.package_count;
            if (packageCount.value === '2') {
                sideSelect.value = '';
            }
        }
        updateSideField();

        for (const [key, value] of Object.entries(result.fields)) {
            if (key === 'package_count' || (key === 'side' && packageCount.value === '2')) {
                continue;
            }
            form.elements.namedItem(key).value = value;
        }

        const requiredKeys = ['package_count', 'package_type', 'customer_name', 'customer_email', 'customer_phone'];
        if (packageCount.value === '1') {
            requiredKeys.splice(2, 0, 'side');
        }
        const missing = requiredKeys.filter((key) => !result.fields[key]).map((key) => fieldLabels[key]);
        const filled = requiredKeys.length - missing.length;
        const notices = [`Filled ${filled} of ${requiredKeys.length} fields from the message.`];
        if (missing.length) {
            notices.push(`Check or enter: ${missing.join(', ')}.`);
        }
        if (result.invalid.length) {
            notices.push(`Unrecognized answer: ${result.invalid.join(', ')}.`);
        }
        status.textContent = notices.join(' ');
        status.classList.toggle('is-error', missing.length > 0 || result.invalid.length > 0);
    };

    packageCount.addEventListener('change', updateSideField);
    message.addEventListener('paste', () => window.setTimeout(autofill, 0));
    button.addEventListener('click', autofill);
    updateSideField();
}

if (typeof document !== 'undefined') {
    initializeAutofill();
}
