(function () {
    'use strict';

    const printed = window.customerPrintedEventTitles || {};
    const backWords = [
        // The back artwork is the same white invitation panel across themes.
        [44.5, 31.5, 60.6, 33.3, 'kesyukuran', false],
        [61.3, 72.8, 72.6, 73.8, 'KESYUKURAN', true],
        [63.3, 74.7, 79.5, 76.0, 'KESYUKURAN', true],
    ];
    const observed = new Set();
    const observer = new ResizeObserver(function (entries) {
        entries.forEach(function (entry) { layout(entry.target); });
    });

    function observe(item) {
        if (!observed.has(item)) {
            observed.add(item);
            observer.observe(item);
        }
    }

    function imageGeometry(item, image) {
        if (!image || !image.naturalWidth || !image.naturalHeight || !item.clientWidth || !item.clientHeight) {
            return null;
        }
        const width = item.clientWidth;
        const height = item.clientHeight;
        const scale = Math.max(width / image.naturalWidth, height / image.naturalHeight);
        const imageWidth = image.naturalWidth * scale;
        const imageHeight = image.naturalHeight * scale;
        return { width, height, imageWidth, imageHeight, x: (width - imageWidth) / 2, y: (height - imageHeight) / 2 };
    }

    function sourceRect(geometry, bounds) {
        const [x1, y1, x2, y2] = bounds;
        return {
            x: geometry.x + geometry.imageWidth * x1 / 100,
            y: geometry.y + geometry.imageHeight * y1 / 100,
            width: geometry.imageWidth * (x2 - x1) / 100,
            height: geometry.imageHeight * (y2 - y1) / 100,
        };
    }

    function fittedFont(text, fontFamily, fontWeight, desiredSize, maxWidth) {
        const canvas = fittedFont.canvas || (fittedFont.canvas = document.createElement('canvas'));
        const context = canvas.getContext('2d');
        context.font = fontWeight + ' ' + desiredSize + 'px ' + fontFamily;
        const width = context.measureText(text).width;
        return Math.max(4, width > maxWidth ? desiredSize * maxWidth / width : desiredSize);
    }

    function layout(item) {
        const image = item.querySelector('[data-desa-card-artwork], [data-desa-product-artwork], [data-desa-card-back-artwork]');
        const geometry = imageGeometry(item, image);
        if (!geometry) return;
        const details = item._customerTitleDetails;
        if (!details) return;

        if (details.kind === 'back') {
            item.querySelectorAll('.customer-back-title-word').forEach(function (word, index) {
                const [, , , , , strong] = backWords[index];
                const rect = sourceRect(geometry, backWords[index]);
                word.style.left = (rect.x - 1) + 'px';
                word.style.top = (rect.y - 1) + 'px';
                word.style.width = (rect.width + 2) + 'px';
                word.style.height = (rect.height + 2) + 'px';
                const fontSize = fittedFont(word.textContent, 'Arial', strong ? '700' : '400', Math.max(4, rect.height * 1.12), rect.width);
                word.style.fontSize = fontSize + 'px';
                word.style.fontWeight = strong ? '700' : '400';
            });
            return;
        }

        const bounds = details.bounds;
        const rect = sourceRect(geometry, bounds);
        const padX = Math.max(2, geometry.imageWidth * .015);
        const padY = Math.max(2, geometry.imageHeight * .004);
        const mask = item.querySelector('.customer-printed-title-mask');
        const sample = mask.querySelector('img');
        const left = rect.x - padX;
        const top = rect.y - padY;
        mask.style.left = left + 'px';
        mask.style.top = top + 'px';
        mask.style.width = (rect.width + padX * 2) + 'px';
        mask.style.height = (rect.height + padY * 2) + 'px';
        sample.style.width = geometry.imageWidth + 'px';
        sample.style.height = geometry.imageHeight + 'px';
        sample.style.left = (geometry.x - left) + 'px';
        const sourceGap = Math.max(4, bounds[3] - bounds[1] + 1.5);
        const shift = bounds[5] === 'walimat' && !item.dataset.designCode.startsWith('CKI-')
            ? -Math.min(bounds[1] - 1, sourceGap)
            : sourceGap;
        sample.style.top = (geometry.y - top - geometry.imageHeight * shift / 100) + 'px';
        if (item.dataset.designCode === 'CKM-014') {
            sample.style.display = 'none';
            mask.style.background = '#fff';
        }

        const copy = item.querySelector('.customer-printed-title-copy');
        const fontFamily = details.fontFamily;
        const fontWeight = details.fontWeight;
        const centerX = rect.x + rect.width / 2;
        const availableWidth = 2 * Math.min(centerX, geometry.width - centerX) - 4;
        const maxWidth = Math.max(20, Math.min(
            details.style === 'welcome-script' || details.style === 'welcome-upper'
                ? geometry.width * .92
                : geometry.width * .78,
            availableWidth,
            item.dataset.designCode.startsWith('CKS-') && details.style === 'title'
                ? rect.width * 1.12
                : geometry.width
        ));
        const factor = details.style === 'welcome-script' ? 1.05
            : details.style === 'prefixed' ? .85
            : item.dataset.designCode.startsWith('CKS-') ? 1.0
            : item.dataset.designCode.startsWith('CKI-') ? 1.05
            : 1.38;
        const desiredSize = Math.max(5, rect.height * factor);
        const fontSize = fittedFont(copy.textContent, fontFamily, fontWeight, desiredSize, maxWidth);
        copy.style.left = (rect.x + rect.width / 2) + 'px';
        copy.style.top = (rect.y + rect.height / 2) + 'px';
        copy.style.width = maxWidth + 'px';
        copy.style.fontFamily = fontFamily;
        copy.style.fontWeight = fontWeight;
        copy.style.fontSize = fontSize + 'px';
        copy.style.color = details.color;
    }

    function label(title, style, code) {
        const words = code.startsWith('CKM-') || code.startsWith('CKS-')
            ? title.toLowerCase().replace(/\b\w/g, function (letter) { return letter.toUpperCase(); })
            : title;
        if (style === 'prefixed') return 'KE ' + title;
        if (style === 'welcome-script') return 'Selamat Datang Ke ' + words;
        if (style === 'welcome-upper') return 'SELAMAT DATANG KE ' + title;
        return words;
    }

    function update(scope, selectedTitle) {
        scope.querySelectorAll('.customer-printed-title-mask, .customer-printed-title-copy, .customer-back-title-word').forEach(function (element) {
            element.remove();
        });
        scope.querySelectorAll('[data-preview-artwork-slot]').forEach(function (item) {
            item.removeAttribute('data-live-event-title');
            item._customerTitleDetails = null;
            const liveTitle = item.querySelector('[data-preview-field="card_title_malay"]');
            if (liveTitle && liveTitle.dataset.customerTitleDisplay) {
                liveTitle.style.removeProperty('display');
                delete liveTitle.dataset.customerTitleDisplay;
            }
            const code = item.dataset.designCode || '';
            const slot = item.dataset.previewArtworkSlot;
            if (!code || !item.hasAttribute('data-design-artwork')) return;
            const bounds = printed[code] && printed[code][slot];
            const image = item.querySelector('[data-desa-card-artwork], [data-desa-product-artwork], [data-desa-card-back-artwork]');

            if (slot === 'card-back') {
                if (selectedTitle !== 'MAJLIS KESYUKURAN') return;
                item._customerTitleDetails = { kind: 'back' };
                backWords.forEach(function (word) {
                    const replacement = document.createElement('span');
                    replacement.className = 'customer-back-title-word';
                    replacement.textContent = word[4];
                    item.appendChild(replacement);
                });
            } else if (bounds) {
                const style = bounds[4];
                const printedTitle = bounds[5];
                if (slot !== 'card-front' && printedTitle === 'perkahwinan' && selectedTitle === 'MAJLIS PERKAHWINAN') return;
                const original = item.querySelector('[data-preview-field="card_title_malay"]');
                const computed = original ? getComputedStyle(original) : getComputedStyle(item);
                const mask = document.createElement('div');
                mask.className = 'customer-printed-title-mask';
                const sample = document.createElement('img');
                sample.src = image.currentSrc || image.src;
                sample.alt = '';
                mask.appendChild(sample);
                item.appendChild(mask);
                const copy = document.createElement('span');
                copy.className = 'customer-printed-title-copy';
                copy.textContent = label(selectedTitle, style, code);
                item.appendChild(copy);
                item._customerTitleDetails = {
                    kind: 'printed', bounds, style,
                    fontFamily: style === 'welcome-script' ? '"PSD GreatVibes-Regular", cursive' : computed.fontFamily,
                    fontWeight: computed.fontWeight || '400',
                    color: code === 'CKM-014' ? '#111'
                        : code === 'CKM-011' ? '#796e56'
                        : code === 'CKS-224' && slot === 'banner' ? '#053140'
                        : computed.color,
                };
            } else if (['card-front', 'banner', 'bunting', 'arrow-left', 'arrow-right'].includes(slot)
                && !(code.startsWith('CKM-') && ['CKM-011', 'CKM-014'].includes(code) && slot !== 'banner')) {
                item.setAttribute('data-live-event-title', '');
                // Some older artwork rules hide this field with !important.
                if (liveTitle) {
                    liveTitle.style.setProperty('display', 'block', 'important');
                    liveTitle.dataset.customerTitleDisplay = '1';
                }
            }

            if (item._customerTitleDetails) {
                observe(item);
                if (image.complete && image.naturalWidth) layout(item);
                else image.addEventListener('load', function () { layout(item); }, { once: true });
            }
        });
    }

    window.syncCustomerEventTitleArtwork = update;
}());
