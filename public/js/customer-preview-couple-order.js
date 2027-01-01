(function (root, factory) {
    const coupleOrder = factory();

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = coupleOrder;
    } else {
        root.CustomerPreviewCoupleOrder = coupleOrder;
    }
}(typeof window === 'undefined' ? globalThis : window, function () {
    'use strict';

    function apply(nodes, side, groomName, brideName, position) {
        const names = Array.from(nodes);
        if (names.length !== 2) return;

        if (position) {
            names.sort(function (first, second) {
                const a = position(first);
                const b = position(second);
                const topDifference = a.top - b.top;
                const sameRow = Math.abs(topDifference) < Math.max(a.height, b.height) * 0.5;

                return sameRow ? a.left - b.left : topDifference;
            });
        }

        const values = side === 'PEREMPUAN' ? [brideName, groomName] : [groomName, brideName];
        names.forEach(function (node, index) {
            if (node.matches && node.matches('text[data-ckp002-field]')) {
                node.dataset.layoutText = values[index];
            }
            node.textContent = values[index];
        });
    }

    function applyProducts(scope, side, groomName, brideName) {
        scope.querySelectorAll('[data-desa-product]').forEach(function (product) {
            const groups = new Map();
            product.querySelectorAll('[data-preview-field="groom_display"], [data-preview-field="bride_display"]').forEach(function (node) {
                const group = groups.get(node.parentElement) || [];
                group.push(node);
                groups.set(node.parentElement, group);
            });
            groups.forEach(function (nodes) {
                apply(nodes, side, groomName, brideName);
            });
        });
    }

    return {apply: apply, applyProducts: applyProducts};
}));
