(function () {
    'use strict';

    const designCode = 'CKM-001';
    const assetVersion = '20261216-ckm001-1';
    const svgNamespace = 'http://www.w3.org/2000/svg';

    function start() {
        const preview = document.querySelector('[data-live-preview]');
        const form = document.getElementById('customer-order-form');

        if (!preview || !form) {
            return;
        }

        const assetBase = preview.dataset.previewMasterBase || '/images/card-previews';
        const metadataRequests = new Map();
        let clipSequence = 0;
        let resizeObserver = null;

        function fetchMetadata(key) {
            if (!metadataRequests.has(key)) {
                const request = fetch(assetBase + '/' + key + '.json?v=' + assetVersion, { cache: 'no-cache' })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('CKM-001 preview metadata not found');
                        }

                        return response.json();
                    });

                metadataRequests.set(key, request);
                request.catch(function () {
                    metadataRequests.delete(key);
                });
            }

            return metadataRequests.get(key);
        }

        function sourceBounds(field) {
            const bounds = field.bounds || field;
            const left = Number(bounds.left || field.left || 0);
            const top = Number(bounds.top || field.top || 0);
            const right = Number(bounds.right || field.right || left);
            const bottom = Number(bounds.bottom || field.bottom || top);

            return {
                left: left,
                top: top,
                right: right,
                bottom: bottom,
                width: Number(bounds.width || field.width) || Math.max(0, right - left),
                height: Number(bounds.height || field.height) || Math.max(0, bottom - top)
            };
        }

        function alignmentFor(field) {
            const alignment = String(field.alignment || '').toLowerCase();

            if (alignment.includes('left')) {
                return 'left';
            }
            if (alignment.includes('right')) {
                return 'right';
            }

            return 'center';
        }

        function fontFamilyFor(fontName) {
            const font = String(fontName || '').toLowerCase();

            if (font.includes('amalficoast')) return '"Amalfi Coast", cursive';
            if (font.includes('montserrat')) return 'Montserrat, Arial, sans-serif';
            if (font.includes('agencyfb')) return '"Agency FB", "Arial Narrow", sans-serif';
            if (font.includes('centurygothic')) return '"Century Gothic", Arial, sans-serif';
            if (font.includes('constantia')) return 'Constantia, Georgia, serif';
            if (font.includes('baskerville')) return 'Baskerville, Georgia, serif';

            return 'Georgia, serif';
        }

        function fontWeightFor(fontName) {
            const font = String(fontName || '').toLowerCase();

            if (font.includes('black')) return '900';
            if (font.includes('semibold') || font.includes('demibold')) return '600';
            if (font.includes('bold')) return '700';
            if (font.includes('medium')) return '500';
            if (font.includes('light')) return '300';

            return '400';
        }

        function colorFor(field) {
            if (field.colorHex) {
                return field.colorHex;
            }

            if (!field.color) {
                return '#111111';
            }

            return 'rgb(' + [field.color.red, field.color.green, field.color.blue].map(function (channel) {
                return Math.max(0, Math.min(255, Math.round(Number(channel) || 0)));
            }).join(', ') + ')';
        }

        function matchingNodes(scope, fieldName) {
            return Array.from(scope.querySelectorAll('[data-master-preview-field], [data-preview-field]')).filter(function (node) {
                return node.dataset.masterPreviewField === fieldName || node.dataset.previewField === fieldName;
            });
        }

        function inputValue(name) {
            const control = Array.from(form.elements).find(function (element) {
                return element.name === name;
            });

            return control && control.value ? String(control.value).trim() : '';
        }

        function selectedSide(scope) {
            const sideContainer = scope.closest('[data-card-preview], [data-live-product-preview]');

            return sideContainer
                ? sideContainer.dataset.cardPreview || sideContainer.dataset.liveProductPreview || ''
                : '';
        }

        function selectedCardTitle(side) {
            const rawTitle = inputValue('sides[' + side + '][design][card_title]').toUpperCase().replace(/\s+/g, '');

            if (rawTitle === 'KENDURIKESYUKURAN' || rawTitle === 'MAJLISKESYUKURAN') {
                return 'MAJLIS KESYUKURAN';
            }

            return 'MAJLIS PERKAHWINAN';
        }

        function fallbackText(scope, fieldName) {
            const side = selectedSide(scope);
            const prefix = 'sides[' + side + ']';
            const dateValue = inputValue(prefix + '[event][event_date]');
            const date = dateValue ? new Date(dateValue + 'T00:00:00') : null;
            const monthNames = ['JANUARI', 'FEBRUARI', 'MAC', 'APRIL', 'MEI', 'JUN', 'JULAI', 'OGOS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DISEMBER'];
            const day = date && !Number.isNaN(date.getTime()) ? String(date.getDate()) : '';
            const month = date && !Number.isNaN(date.getTime()) ? monthNames[date.getMonth()] : '';
            const year = date && !Number.isNaN(date.getTime()) ? String(date.getFullYear()) : '';
            const groomName = inputValue('couple[groom_name]') || 'NAMA PENGANTIN LELAKI';
            const brideName = inputValue('couple[bride_name]') || 'NAMA PENGANTIN PEREMPUAN';

            const values = {
                card_title_malay: selectedCardTitle(side),
                groom_display: inputValue('couple[groom_abbreviation]') || groomName,
                bride_display: inputValue('couple[bride_abbreviation]') || brideName,
                groom_name: groomName,
                bride_name: brideName,
                day_name: inputValue(prefix + '[event][day_name]').toUpperCase() || 'HARI',
                event_date: day ? day + ' ' + month + ' ' + year : 'TARIKH',
                event_day: day || 'TARIKH',
                month_year: month && year ? month + ' ' + year : 'BULAN TAHUN',
                hijri_date: inputValue(prefix + '[event][hijri_date]').toUpperCase() || 'TARIKH HIJRAH',
                father_name: inputValue(prefix + '[parents][father_name]') || 'NAMA BAPA',
                mother_name: inputValue(prefix + '[parents][mother_name]') || 'NAMA IBU',
                full_address: inputValue(prefix + '[event][full_address]') || 'ALAMAT MAJLIS',
                meal_time: inputValue(prefix + '[event][meal_time]') || '-',
                bersanding_time: inputValue(prefix + '[event][bersanding_time]') || '-',
                contact_1_name: inputValue(prefix + '[event][contacts][1][contact_name]') || 'NAMA 1',
                contact_1_phone: inputValue(prefix + '[event][contacts][1][contact_phone]') || '-',
                contact_2_name: inputValue(prefix + '[event][contacts][2][contact_name]') || 'NAMA 2',
                contact_2_phone: inputValue(prefix + '[event][contacts][2][contact_phone]') || '-',
                contact_3_name: inputValue(prefix + '[event][contacts][3][contact_name]') || 'NAMA 3',
                contact_3_phone: inputValue(prefix + '[event][contacts][3][contact_phone]') || '-'
            };

            return values[fieldName] || '';
        }

        function currentText(scope, fieldName) {
            const masterNode = Array.from(scope.querySelectorAll('[data-master-preview-field]')).find(function (candidate) {
                return candidate.dataset.masterPreviewField === fieldName && candidate.textContent.trim() !== '';
            });

            if (masterNode) {
                return masterNode.textContent;
            }

            const inputText = fallbackText(scope, fieldName);
            if (inputText) {
                return inputText;
            }

            const node = matchingNodes(scope, fieldName).find(function (candidate) {
                return candidate.textContent.trim() !== '';
            });

            return node ? node.textContent : '';
        }

        function fitSvgText(svg) {
            if (!svg) {
                return;
            }

            svg.querySelectorAll('text[data-ckm-base-font]').forEach(function (text) {
                const baseFontSize = Number(text.dataset.ckmBaseFont || 0);
                const maxWidth = Number(text.dataset.ckmMaxWidth || 0);
                const maxHeight = Number(text.dataset.ckmMaxHeight || 0);

                text.style.fontSize = baseFontSize + 'px';
                text.removeAttribute('textLength');
                text.removeAttribute('lengthAdjust');

                if (!baseFontSize || !maxWidth || !text.getComputedTextLength) {
                    return;
                }

                const measuredWidth = text.getComputedTextLength();
                const measuredHeight = text.getBBox().height;
                const widthScale = measuredWidth > maxWidth ? maxWidth / measuredWidth : 1;
                const heightScale = maxHeight && measuredHeight > maxHeight ? maxHeight / measuredHeight : 1;
                const scale = Math.min(1, widthScale, heightScale);

                if (scale < 1) {
                    text.style.fontSize = Math.max(1, baseFontSize * scale) + 'px';
                }

                if (text.getComputedTextLength() > maxWidth + 0.1) {
                    text.setAttribute('textLength', String(maxWidth));
                    text.setAttribute('lengthAdjust', 'spacingAndGlyphs');
                }
            });
        }

        function renderExactText(scope, overlay, metadata, preserveQr) {
            if (!overlay) {
                return null;
            }

            const width = Number(metadata.width || 1);
            const height = Number(metadata.height || 1);
            const svg = document.createElementNS(svgNamespace, 'svg');
            svg.classList.add('ckm001-master-svg');
            svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
            svg.setAttribute('preserveAspectRatio', 'none');
            svg.setAttribute('aria-hidden', 'true');
            svg.style.position = 'absolute';
            svg.style.inset = '0';
            svg.style.width = '100%';
            svg.style.height = '100%';
            svg.style.overflow = 'hidden';

            const definitions = document.createElementNS(svgNamespace, 'defs');

            (metadata.fields || []).forEach(function (field) {
                const bounds = sourceBounds(field);
                const text = document.createElementNS(svgNamespace, 'text');
                const alignment = alignmentFor(field);
                const fontName = field.postScriptFontName || field.font || '';
                const resolution = Number(metadata.resolution || 300);
                const fontSize = Number(field.fontSizePx || (Number(field.fontSizePt || 0) * resolution / 72));
                const tracking = Number(field.tracking || 0) / 1000;
                const anchorX = field.x !== null && field.x !== undefined
                    ? Number(field.x)
                    : (alignment === 'left' ? bounds.left : alignment === 'right' ? bounds.right : (bounds.left + bounds.right) / 2);
                const baselineY = field.y !== null && field.y !== undefined ? Number(field.y) : bounds.bottom;
                const clipId = 'ckm001-text-clip-' + (++clipSequence);
                const clip = document.createElementNS(svgNamespace, 'clipPath');
                const rectangle = document.createElementNS(svgNamespace, 'rect');
                const rectangleWidth = Math.max(1, bounds.width);
                const rectangleHeight = Math.max(1, bounds.height);

                clip.setAttribute('id', clipId);
                clip.setAttribute('clipPathUnits', 'userSpaceOnUse');
                rectangle.setAttribute('x', String(bounds.left));
                rectangle.setAttribute('y', String(bounds.top));
                rectangle.setAttribute('width', String(rectangleWidth));
                rectangle.setAttribute('height', String(rectangleHeight));
                clip.appendChild(rectangle);
                definitions.appendChild(clip);

                text.classList.add('ckm001-master-text');
                text.dataset.masterPreviewField = field.field;
                text.dataset.previewField = field.field;
                text.dataset.ckmBaseFont = String(fontSize);
                text.dataset.ckmMaxWidth = String(rectangleWidth);
                text.dataset.ckmMaxHeight = String(rectangleHeight);
                text.setAttribute('x', String(anchorX));
                text.setAttribute('y', String(baselineY));
                text.setAttribute('text-anchor', alignment === 'left' ? 'start' : alignment === 'right' ? 'end' : 'middle');
                text.setAttribute('dominant-baseline', 'alphabetic');
                text.setAttribute('clip-path', 'url(#' + clipId + ')');
                text.style.fontFamily = fontFamilyFor(fontName);
                text.style.fontSize = fontSize + 'px';
                text.style.fontWeight = fontWeightFor(fontName);
                text.style.fontStyle = String(fontName).toLowerCase().includes('italic') ? 'italic' : 'normal';
                text.style.letterSpacing = tracking + 'em';
                text.style.fill = colorFor(field);
                text.textContent = currentText(scope, field.field);
                svg.appendChild(text);
            });

            svg.insertBefore(definitions, svg.firstChild);

            const preservedNodes = preserveQr
                ? Array.from(overlay.children).filter(function (node) {
                    return node.matches('.master-preview-qr');
                })
                : [];
            overlay.replaceChildren.apply(overlay, preservedNodes.concat(svg));
            window.requestAnimationFrame(function () {
                fitSvgText(svg);
            });

            return svg;
        }

        function watchTextOverlay(overlay) {
            if (!overlay || overlay.dataset.ckmObserver === 'true') {
                return;
            }

            overlay.dataset.ckmObserver = 'true';
            const observer = new MutationObserver(function () {
                const svg = overlay.querySelector('.ckm001-master-svg');
                if (svg) {
                    window.requestAnimationFrame(function () {
                        fitSvgText(svg);
                    });
                }
            });
            observer.observe(overlay, { childList: true, characterData: true, subtree: true });
        }

        function mountCard(card) {
            const code = String(card.dataset.previewDesignCode || '').trim().toUpperCase();
            const face = card.dataset.previewDesignFace;
            const overlay = card.querySelector('[data-preview-master-overlays]');

            if (code !== designCode) {
                card.classList.remove('ckm001-psd-exact');
                card.dataset.ckmExactKey = '';
                return;
            }

            const key = code + '-' + face;
            if (card.dataset.previewLoadedCode !== key || !overlay) {
                return;
            }

            watchTextOverlay(overlay);
            const existingSvg = overlay.querySelector('.ckm001-master-svg');
            if (card.dataset.ckmExactKey === key && existingSvg) {
                window.requestAnimationFrame(function () {
                    fitSvgText(existingSvg);
                });
                return;
            }

            if (card.dataset.ckmExactPendingKey === key) {
                return;
            }

            card.dataset.ckmExactPendingKey = key;
            card.classList.add('ckm001-psd-exact');
            const image = card.querySelector('[data-preview-master-image]');
            const versionedImageUrl = assetBase + '/' + key + '.webp?v=' + assetVersion;
            const imageReady = new Promise(function (resolve, reject) {
                const probe = new Image();
                probe.onload = function () { resolve(versionedImageUrl); };
                probe.onerror = reject;
                probe.src = versionedImageUrl;
            });

            Promise.all([fetchMetadata(key), imageReady]).then(function (results) {
                if (card.dataset.previewDesignCode !== designCode || card.dataset.previewLoadedCode !== key) {
                    return;
                }

                if (image) {
                    image.src = results[1];
                    image.hidden = false;
                }
                card.dataset.ckmExactKey = key;
                card.dataset.ckmExactPendingKey = '';
                renderExactText(card, overlay, results[0], true);
            }).catch(function () {
                card.dataset.ckmExactKey = '';
                card.dataset.ckmExactPendingKey = '';
            });
        }

        function productCodeFor(side) {
            return inputValue('sides[' + side + '][design][design_code]').toUpperCase();
        }

        function loadProduct(product, side, type) {
            const imageUrl = assetBase + '/' + designCode + '-' + type + '.webp?v=' + assetVersion;
            const key = designCode + '-' + type;
            let image = product.querySelector('.ckm001-product-artwork');
            let overlay = product.querySelector('.ckm001-product-overlays');

            if (!image) {
                image = document.createElement('img');
                image.className = 'ckm001-product-artwork';
                image.alt = '';
                image.hidden = true;
                product.appendChild(image);
            }

            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'ckm001-product-overlays';
                product.appendChild(overlay);
            }

            if (product.dataset.ckmExactProductKey === key || product.dataset.ckmExactRequestKey === key) {
                return;
            }

            product.dataset.ckmExactRequestKey = key;
            const imageReady = new Promise(function (resolve, reject) {
                const probe = new Image();
                probe.onload = function () { resolve(imageUrl); };
                probe.onerror = reject;
                probe.src = imageUrl;
            });

            Promise.all([fetchMetadata(key), imageReady]).then(function (results) {
                if (product.dataset.ckmExactRequestKey !== key || productCodeFor(side) !== designCode) {
                    return;
                }

                image.src = results[1];
                image.alt = 'Wedding ' + type.replace('-', ' ') + ' design ' + designCode;
                image.hidden = false;
                product.style.aspectRatio = results[0].width + ' / ' + results[0].height;
                watchTextOverlay(overlay);
                renderExactText(product, overlay, results[0], false);
                product.classList.add('live-product--ckm-master');
                product.dataset.ckmExactProductKey = key;
                if (resizeObserver) {
                    resizeObserver.observe(product);
                }
            }).catch(function () {
                if (product.dataset.ckmExactRequestKey === key) {
                    product.dataset.ckmExactRequestKey = '';
                    product.dataset.ckmExactProductKey = '';
                    product.classList.remove('live-product--ckm-master');
                    image.hidden = true;
                    overlay.replaceChildren();
                }
            });
        }

        function syncProducts() {
            preview.querySelectorAll('[data-live-product-preview]').forEach(function (scope) {
                const side = scope.dataset.liveProductPreview;
                const products = scope.querySelectorAll('[data-desa-product], [data-preview-product-kind]');
                products.forEach(function (product) {
                    const type = product.dataset.desaProduct || product.dataset.previewProductKind;
                    product.dataset.desaProduct = type;
                    const code = productCodeFor(side);
                    if (code !== designCode) {
                        product.dataset.ckmExactRequestKey = '';
                        product.dataset.ckmExactProductKey = '';
                        product.classList.remove('live-product--ckm-master');
                        product.style.removeProperty('aspect-ratio');
                        const image = product.querySelector('.ckm001-product-artwork');
                        const overlay = product.querySelector('.ckm001-product-overlays');
                        if (image) image.hidden = true;
                        if (overlay) overlay.replaceChildren();
                        return;
                    }

                    loadProduct(product, side, type);
                });
            });
        }

        function syncCards() {
            preview.querySelectorAll('[data-preview-design-face]').forEach(mountCard);
        }

        function syncAll() {
            syncCards();
            syncProducts();
        }

        const previewObserver = new MutationObserver(function () {
            syncCards();
        });
        previewObserver.observe(preview, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['data-preview-loaded-code', 'data-preview-design-code']
        });

        resizeObserver = new ResizeObserver(function (entries) {
            entries.forEach(function (entry) {
                fitSvgText(entry.target.querySelector('.ckm001-master-svg'));
            });
        });

        form.addEventListener('input', function () {
            window.requestAnimationFrame(syncAll);
        });
        form.addEventListener('change', function () {
            window.requestAnimationFrame(syncAll);
        });
        window.addEventListener('resize', syncAll);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(syncAll);
        }
        syncAll();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());
