/* PSD coordinates are in document pixels. The SVG viewBox scales the whole layout. */
(function () {
    'use strict';

    const namespace = 'http://www.w3.org/2000/svg';
    const fontFamilies = {
        santillanadaughter: '"PSD SantillanaDaughter-Regular", cursive',
        montserrat: '"PSD Montserrat-Regular", Arial, sans-serif',
        palatinolinotype: '"PSD PalatinoLinotype-Roman", "Palatino Linotype", serif',
        timesnewroman: '"PSD TimesNewRomanPSMT", "Times New Roman", serif',
        centurygothic: '"PSD CenturyGothic", "Century Gothic", sans-serif',
        monotypecorsiva: '"PSD MonotypeCorsiva", cursive',
        weddingnight: '"PSD WeddingNightRegular", cursive',
        constantia: 'Constantia, Georgia, serif'
    };
    let layoutRequest;
    let clipSequence = 0;
    const context = typeof document === 'undefined' ? null : document.createElement('canvas').getContext('2d');

    function svgElement(name, attributes) {
        const element = document.createElementNS(namespace, name);
        Object.entries(attributes || {}).forEach(function (entry) {
            element.setAttribute(entry[0], String(entry[1]));
        });
        return element;
    }

    function loadLayout(base) {
        if (!layoutRequest) {
            layoutRequest = fetch(base + '/CKP-002-layout.json', {cache: 'no-cache'})
                .then(function (response) {
                    if (!response.ok) throw new Error('CKP-002 layout unavailable');
                    return response.json();
                }).catch(function () {
                    layoutRequest = null;
                    return null;
                });
        }
        return layoutRequest;
    }

    function fontProperties(style) {
        const name = style.fontPostScript.toLowerCase().replace(/[^a-z0-9]/g, '');
        const key = Object.keys(fontFamilies).find(function (family) { return name.includes(family); });
        const weight = style.fauxBold ? 700 : name.includes('semibold') ? 600 : name.includes('bold') ? 700 : 400;
        return {
            family: key === 'centurygothic' && weight === 700
                ? '"CKP002 Century Gothic Bold", "PSD CenturyGothic", "Century Gothic", sans-serif'
                : fontFamilies[key] || 'Georgia, serif',
            weight: weight,
            style: style.fauxItalic || name.includes('italic') ? 'italic' : 'normal'
        };
    }

    function anchorFor(alignment) {
        if (alignment === 'right' || alignment === 'justify-right') return 'end';
        if (alignment === 'center' || alignment === 'justify-center') return 'middle';
        return 'start';
    }

    function cardField(field) {
        return field === 'day_name_malay' ? 'day_name' : field;
    }

    function createLayout(container, item, isCard) {
        const svg = svgElement('svg', {
            class: 'ckp002-layout',
            viewBox: '0 0 ' + item.width + ' ' + item.height,
            preserveAspectRatio: 'xMidYMid meet',
            'aria-hidden': 'true',
            focusable: 'false'
        });
        const definitions = svgElement('defs');
        svg.appendChild(definitions);

        item.fields.forEach(function (field) {
            const box = field.bounds.px;
            if (box.width <= 0 || box.height <= 0) return;
            const clipId = 'ckp002-text-clip-' + (++clipSequence);
            const clip = svgElement('clipPath', {id: clipId, clipPathUnits: 'userSpaceOnUse'});
            clip.appendChild(svgElement('rect', {x: box.left, y: box.top, width: box.width, height: box.height}));
            definitions.appendChild(clip);
            const group = svgElement('g', {'clip-path': 'url(#' + clipId + ')'});
            const text = svgElement('text', {'text-anchor': anchorFor(field.alignment)});
            const fonts = fontProperties(field.style);
            text.style.fontFamily = fonts.family;
            text.style.fontWeight = String(fonts.weight);
            text.style.fontStyle = fonts.style;
            text.style.fill = (field.style.fill && field.style.fill.hex) || '#111111';
            text.style.opacity = String(field.style.fill && field.style.fill.alpha !== undefined ? field.style.fill.alpha : 1);
            text.dataset.ckp002Field = field.field;
            if (isCard) {
                text.dataset.masterPreviewField = cardField(field.field);
                text.dataset.masterSourceTop = String(box.top);
                text.dataset.masterSourceLeft = String(box.left);
                text.dataset.masterSourceHeight = String(box.height);
            }
            group.appendChild(text);
            svg.appendChild(group);
            text._ckp002Field = field;
            text._ckp002Font = fonts;
        });
        container.appendChild(svg);
        return svg;
    }

    function textMetrics(text, size, fonts, spacing, alignment) {
        context.font = fonts.style + ' ' + fonts.weight + ' ' + size + 'px ' + fonts.family;
        context.textAlign = alignment;
        if ('letterSpacing' in context) context.letterSpacing = (spacing * size) + 'px';
        const metrics = context.measureText(text);
        return {
            left: -metrics.actualBoundingBoxLeft,
            right: metrics.actualBoundingBoxRight,
            top: -metrics.actualBoundingBoxAscent,
            bottom: metrics.actualBoundingBoxDescent,
            width: metrics.width
        };
    }

    function transformedBounds(metrics, matrix) {
        const points = [
            [metrics.left, metrics.top], [metrics.right, metrics.top],
            [metrics.left, metrics.bottom], [metrics.right, metrics.bottom]
        ].map(function (point) {
            return [matrix[0] * point[0] + matrix[2] * point[1] + matrix[4],
                matrix[1] * point[0] + matrix[3] * point[1] + matrix[5]];
        });
        return {
            left: Math.min.apply(null, points.map(function (point) { return point[0]; })),
            right: Math.max.apply(null, points.map(function (point) { return point[0]; })),
            top: Math.min.apply(null, points.map(function (point) { return point[1]; })),
            bottom: Math.max.apply(null, points.map(function (point) { return point[1]; }))
        };
    }

    function fitPoint(matrix, box, measure) {
        let low = 0;
        let high = 1;
        const fullBounds = transformedBounds(measure(1), matrix);
        if (fullBounds.right - fullBounds.left <= box.width && fullBounds.bottom - fullBounds.top <= box.height) {
            low = 1;
        } else {
            for (let step = 0; step < 16; step++) {
                const scale = (low + high) / 2;
                const bounds = transformedBounds(measure(scale), matrix);
                if (bounds.right - bounds.left <= box.width && bounds.bottom - bounds.top <= box.height) {
                    low = scale;
                } else {
                    high = scale;
                }
            }
        }
        const bounds = transformedBounds(measure(Math.max(low, 0.001)), matrix);
        const result = matrix.slice();
        result[4] += Math.max(0, box.left - bounds.left) + Math.min(0, box.right - bounds.right);
        result[5] += Math.max(0, box.top - bounds.top) + Math.min(0, box.bottom - bounds.bottom);
        return {scale: low, matrix: result};
    }

    function pointText(text, field, fonts, value, maximumSize) {
        const box = field.bounds.px;
        const style = field.style;
        const matrix = field.transform.slice();
        const anchor = anchorFor(field.alignment);
        const alignment = anchor === 'end' ? 'right' : anchor === 'middle' ? 'center' : 'left';
        let size = style.fontSizePxBeforeTransform;
        matrix[0] *= style.horizontalScale;
        matrix[1] *= style.horizontalScale;
        matrix[2] *= style.verticalScale;
        matrix[3] *= style.verticalScale;

        // Some Photoshop layers have a distant transform origin and a separate rendered text origin.
        if (matrix[4] < box.left - box.width * 2 || matrix[4] > box.right + box.width * 2 ||
            matrix[5] < box.top - box.height * 2 || matrix[5] > box.bottom + box.height * 2) {
            size = style.fontSizePx;
            matrix.splice(0, 6, 1, 0, 0, 1,
                anchor === 'end' ? box.right : anchor === 'middle' ? (box.left + box.right) / 2 : box.left,
                box.bottom - size * 0.08);
        }

        if (maximumSize !== undefined) size = Math.min(size, maximumSize);
        const fitted = fitPoint(matrix, box, function (scale) {
            return textMetrics(value, size * scale, fonts, style.letterSpacingEm, alignment);
        });
        const scale = fitted.scale;
        matrix.splice(0, 6, ...fitted.matrix);
        text.setAttribute('transform', 'matrix(' + matrix.join(' ') + ')');
        text.style.fontSize = (size * Math.max(scale, 0.001)) + 'px';
        text.style.letterSpacing = style.letterSpacingEm + 'em';
        if (text.textContent !== value) text.textContent = value;
        return size * Math.max(scale, 0.001);
    }

    function paragraphText(text, field, fonts, value) {
        const box = field.bounds.px;
        const style = field.style;
        const lineRatio = style.lineHeightPx ? style.lineHeightPx / style.fontSizePx : 1.2;
        let low = 0;
        let high = style.fontSizePx;
        let lines = [];
        for (let step = 0; step < 16; step++) {
            const size = (low + high) / 2;
            context.font = fonts.style + ' ' + fonts.weight + ' ' + size + 'px ' + fonts.family;
            if ('letterSpacing' in context) context.letterSpacing = (style.letterSpacingEm * size) + 'px';
            const candidate = [];
            value.split(/\r?\n/).forEach(function (paragraph) {
                let line = '';
                paragraph.split(/\s+/).filter(Boolean).forEach(function (word) {
                    const next = line ? line + ' ' + word : word;
                    if (line && context.measureText(next).width > box.width) {
                        candidate.push(line);
                        line = word;
                    } else {
                        line = next;
                    }
                });
                candidate.push(line);
            });
            const fits = candidate.every(function (line) { return context.measureText(line).width <= box.width; }) &&
                candidate.length * size * lineRatio <= box.height;
            if (fits) {
                low = size;
                lines = candidate;
            } else {
                high = size;
            }
        }
        const size = Math.max(low, 0.01);
        const anchor = anchorFor(field.alignment);
        const x = anchor === 'end' ? box.right : anchor === 'middle' ? (box.left + box.right) / 2 : box.left;
        const lineHeight = size * lineRatio;
        const y = box.top + Math.max(0, (box.height - lines.length * lineHeight) / 2) + size;
        text.removeAttribute('transform');
        text.style.fontSize = size + 'px';
        text.style.letterSpacing = style.letterSpacingEm + 'em';
        text.replaceChildren();
        lines.forEach(function (line, index) {
            const span = svgElement('tspan', {x: x, y: y + index * lineHeight});
            span.textContent = line;
            text.appendChild(span);
        });
    }

    function fit(container) {
        if (!context) return;
        const parentNames = [];
        container.querySelectorAll('.ckp002-layout text').forEach(function (text) {
            const field = text._ckp002Field;
            if (!field) return;
            const value = field.shapeType === 1 ? (text.dataset.layoutText || text.textContent) : text.textContent;
            if (!value) return;
            if (field.shapeType === 1) {
                paragraphText(text, field, text._ckp002Font, value);
            } else {
                const size = pointText(text, field, text._ckp002Font, value);
                if (container.matches('.wedding-card-back') && ['father_name', 'mother_name'].includes(field.field)) {
                    parentNames.push({text: text, field: field, value: value, size: size});
                }
            }
        });
        if (parentNames.length === 2) {
            const sharedSize = Math.min.apply(null, parentNames.map(function (parent) { return parent.size; }));
            parentNames.forEach(function (parent) {
                pointText(parent.text, parent.field, parent.text._ckp002Font, parent.value, sharedSize);
            });
        }
    }

    function loadFonts(container) {
        if (!document.fonts) return;
        const requests = Array.from(container.querySelectorAll('.ckp002-layout text')).map(function (text) {
            const fonts = text._ckp002Font;
            return document.fonts.load(fonts.style + ' ' + fonts.weight + ' 16px ' + fonts.family).catch(function () {});
        });
        Promise.all(requests).then(function () { fit(container); });
    }

    function renderCard(card, face, layout, legacyMetadata) {
        const overlay = card.querySelector('[data-preview-master-overlays]');
        const item = layout.items['card-' + face];
        if (!overlay || !item) return false;
        overlay.replaceChildren();
        createLayout(overlay, item, true);
        const qr = item.qr || legacyMetadata.qr;
        if (face === 'back' && qr) {
            const image = document.createElement('img');
            image.className = 'master-preview-qr';
            image.dataset.masterPreviewMapQr = '';
            image.alt = 'QR code for the wedding venue Google Maps location';
            image.hidden = true;
            image.style.left = (qr.left / item.width * 100) + '%';
            image.style.top = (qr.top / item.height * 100) + '%';
            image.style.width = ((qr.right - qr.left) / item.width * 100) + '%';
            image.style.height = ((qr.bottom - qr.top) / item.height * 100) + '%';
            overlay.appendChild(image);
        }
        loadFonts(overlay);
        return true;
    }

    function syncProducts(scope, base, side, groomName, brideName) {
        const products = scope.querySelectorAll('[data-desa-product]');
        products.forEach(function (product) {
            if (product.dataset.designCode !== 'CKP-002') {
                product.removeAttribute('data-ckp002-layout-active');
                product.style.removeProperty('--ckp002-aspect-ratio');
                const previous = product.querySelector(':scope > .ckp002-layout');
                if (previous) previous.remove();
            }
        });
        if (!Array.from(products).some(function (product) { return product.dataset.designCode === 'CKP-002'; })) return;
        loadLayout(base).then(function (layout) {
            if (!layout) return;
            products.forEach(function (product) {
                if (product.dataset.designCode !== 'CKP-002') return;
                const item = layout.items[product.dataset.desaProduct];
                if (!item) return;
                let svg = product.querySelector(':scope > .ckp002-layout');
                if (!svg) {
                    svg = createLayout(product, item, false);
                    product.setAttribute('data-ckp002-layout-active', '');
                    product.style.setProperty('--ckp002-aspect-ratio', item.width + ' / ' + item.height);
                    loadFonts(product);
                }
                svg.querySelectorAll('text').forEach(function (text) {
                    const field = text.dataset.ckp002Field;
                    const sourceField = field === 'banner_title' ? 'card_title_malay' : field;
                    const source = product.querySelector('[data-preview-field="' + sourceField + '"]');
                    if (!source) return;
                    let value = source.textContent.trim();
                    if (field === 'banner_title') {
                        value = 'Ke ' + value.toLocaleLowerCase('ms').replace(/(^|\s)\S/g, function (letter) {
                            return letter.toLocaleUpperCase('ms');
                        });
                    }
                    if (text.textContent !== value) text.textContent = value;
                });
                const names = svg.querySelectorAll('text[data-ckp002-field="groom_display"], text[data-ckp002-field="bride_display"]');
                window.CustomerPreviewCoupleOrder.apply(names, side, groomName, brideName, function (text) {
                    return text._ckp002Field.bounds.px;
                });
                fit(product);
            });
        });
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {fitPoint: fitPoint};
    } else {
        window.Ckp002PreviewLayout = {loadLayout: loadLayout, renderCard: renderCard, syncProducts: syncProducts, fit: fit};
    }
}());
