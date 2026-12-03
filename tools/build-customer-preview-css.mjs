import fs from 'node:fs';
import path from 'node:path';

const sourceDirectory = 'resources/css/customer-preview';
const manifest = JSON.parse(fs.readFileSync(`${sourceDirectory}/manifest.json`, 'utf8'));
const checkOnly = process.argv.includes('--check');

for (const [target, bundle] of Object.entries(manifest)) {
    const rules = new Map();
    for (const file of bundle.files) {
        const source = fs.readFileSync(path.join(sourceDirectory, file), 'utf8');
        const blocks = source.split(/\/\* @preview-order (\d+) \*\/\n/);
        if (blocks[0] !== '') throw new Error(`Unexpected content in ${file}`);
        for (let index = 1; index < blocks.length; index += 2) {
            const order = Number(blocks[index]);
            if (rules.has(order)) throw new Error(`Duplicate order ${order} in ${target}`);
            rules.set(order, blocks[index + 1]);
        }
    }
    if (rules.size !== bundle.count) throw new Error(`Missing rules in ${target}`);
    let result = '';
    for (let order = 0; order < bundle.count; order++) {
        if (!rules.has(order)) throw new Error(`Missing order ${order} in ${target}`);
        result += rules.get(order);
    }
    result += bundle.after;
    if (checkOnly) {
        if (fs.readFileSync(target, 'utf8').replace(/\r\n/g, '\n') !== result.replace(/\r\n/g, '\n')) throw new Error(`Outdated bundle: ${target}`);
    } else {
        fs.writeFileSync(target, result);
    }
    console.log(`${checkOnly ? 'Verified' : 'Built'} ${target}: ${bundle.count} blocks`);
}
