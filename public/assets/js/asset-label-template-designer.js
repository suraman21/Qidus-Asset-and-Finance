(() => {
    'use strict';

    const root = document.getElementById('asset-label-designer');
    const form = document.getElementById('asset-label-template-form');
    if (!root || !form) return;

    const NS = 'http://www.w3.org/2000/svg';
    const svg = document.getElementById('alt-canvas');
    const status = document.getElementById('alt-canvas-status');
    const caption = document.getElementById('alt-size-caption');
    const definitionInput = document.getElementById('alt-definition-json');
    const nameInput = document.getElementById('alt-name');
    const modeInput = document.getElementById('alt-mode');
    const keyInput = document.getElementById('alt-key');
    const presetDefs = JSON.parse(root.dataset.presets || '{}');
    const labels = JSON.parse(root.dataset.labels || '{}');
    let definition = JSON.parse(root.dataset.definition || '{}');
    let selected = Math.max(0, definition.components.length - 1);
    let dragging = null;

    const controls = {
        select: document.getElementById('alt-component-select'),
        x: document.getElementById('alt-x'), y: document.getElementById('alt-y'),
        width: document.getElementById('alt-width'), height: document.getElementById('alt-height'),
        visible: document.getElementById('alt-visible'), token: document.getElementById('alt-token'),
        content: document.getElementById('alt-content'),
        fontFamily: document.getElementById('alt-font-family'), fontSize: document.getElementById('alt-font-size'),
        fontWeight: document.getElementById('alt-font-weight'), fontStyle: document.getElementById('alt-font-style'), textAlign: document.getElementById('alt-text-align'),
        textColor: document.getElementById('alt-text-color'), bgEnabled: document.getElementById('alt-bg-enabled'),
        textBackground: document.getElementById('alt-text-background'),
        codeForeground: document.getElementById('alt-code-foreground'), codeBackground: document.getElementById('alt-code-background'),
        conditionToken: document.getElementById('alt-condition-token'), conditionOp: document.getElementById('alt-condition-op'),
        conditionValue: document.getElementById('alt-condition-value'), imageFit: document.getElementById('alt-image-fit'),
        delete: document.getElementById('alt-delete-component'),
    };

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function activeComponent() {
        return definition.components[selected] || null;
    }

    function setAttr(node, values) {
        Object.entries(values).forEach(([key, value]) => {
            if (value !== null && value !== undefined) node.setAttribute(key, String(value));
        });
    }

    function svgNode(name, attributes = {}) {
        const node = document.createElementNS(NS, name);
        setAttr(node, attributes);
        return node;
    }

    function tokenLabel(token) {
        return labels[token] || token.replaceAll('_', ' ');
    }

    function sampleText(component) {
        if (component.type === 'static_text') return component.content || '';
        if (component.type === 'image') return tokenLabel('organization_logo');
        if (component.type === 'qr') return tokenLabel('qr');
        if (component.type === 'barcode') return tokenLabel('barcode');
        if (component.data_token === 'asset_number') return 'AST-000001';
        return tokenLabel(component.data_token || 'asset_name');
    }

    function addText(parent, text, x, y, attrs = {}) {
        const node = svgNode('text', { x, y, ...attrs });
        node.textContent = text;
        parent.appendChild(node);
        return node;
    }

    function renderCode(parent, component, isQr) {
        const { x_mm: x, y_mm: y, width_mm: w, height_mm: h } = component;
        const style = component.style || {};
        parent.appendChild(svgNode('rect', {
            x, y, width: w, height: h,
            fill: style.background || '#FFFFFF',
            stroke: '#374151', 'stroke-width': 0.25,
        }));
        if (isQr) {
            const pad = Math.max(1.2, w * 0.11);
            const cell = Math.min((w - pad * 2) / 9, (h - pad * 2) / 9);
            const startX = x + (w - cell * 9) / 2;
            const startY = y + (h - cell * 9) / 2;
            const modules = [
                '111101111', '100101001', '101101101', '100101001', '111101111',
                '001010100', '110101011', '010111010', '101001101',
            ];
            modules.forEach((row, rowIndex) => {
                [...row].forEach((value, columnIndex) => {
                    if (value === '1') parent.appendChild(svgNode('rect', {
                        x: startX + columnIndex * cell, y: startY + rowIndex * cell,
                        width: cell * 0.88, height: cell * 0.88, fill: style.foreground || '#111827',
                    }));
                });
            });
        } else {
            const pattern = [2, 1, 1, 3, 2, 1, 3, 1, 2, 2, 1, 4, 1, 2, 3, 1, 1, 2, 2, 3, 1, 2, 4, 1, 2, 1, 3, 2];
            const total = pattern.reduce((sum, part) => sum + part, 0);
            const scale = (w - 3) / total;
            let cursor = x + 1.5;
            pattern.forEach((part, index) => {
                if (index % 2 === 0) parent.appendChild(svgNode('rect', {
                    x: cursor, y: y + 1, width: Math.max(0.16, part * scale), height: Math.max(1, h - 2),
                    fill: style.foreground || '#111827',
                }));
                cursor += part * scale;
            });
        }
    }

    function renderComponent(component, index) {
        const group = svgNode('g', {
            class: `alt-svg-component${index === selected ? ' is-selected' : ''}${component.visible ? '' : ' is-hidden-component'}`,
            tabindex: '0', role: 'button', 'data-index': index,
            'aria-label': `${tokenLabel(component.type)}: ${sampleText(component)}`,
        });
        if (component.type === 'qr' || component.type === 'barcode') {
            renderCode(group, component, component.type === 'qr');
        } else if (component.type === 'image') {
            group.appendChild(svgNode('rect', {
                x: component.x_mm, y: component.y_mm, width: component.width_mm, height: component.height_mm,
                fill: '#F3F4F6', stroke: '#6B7280', 'stroke-dasharray': '1 0.7', 'stroke-width': 0.35,
            }));
            addText(group, tokenLabel('organization_logo'), component.x_mm + component.width_mm / 2,
                component.y_mm + component.height_mm / 2, { 'text-anchor': 'middle', 'dominant-baseline': 'middle', 'font-size': 2.2, fill: '#374151' });
        } else {
            const style = component.style || {};
            if (style.background) group.appendChild(svgNode('rect', {
                x: component.x_mm, y: component.y_mm, width: component.width_mm, height: component.height_mm,
                fill: style.background,
            }));
            const anchor = style.text_align === 'center' ? 'middle' : style.text_align === 'right' ? 'end' : 'start';
            const textX = style.text_align === 'center' ? component.x_mm + component.width_mm / 2
                : style.text_align === 'right' ? component.x_mm + component.width_mm - 0.5 : component.x_mm + 0.5;
            const pointSizeMm = Number(style.font_size_pt || 8) * (25.4 / 72);
            addText(group, sampleText(component), textX, component.y_mm + Math.min(component.height_mm - 0.4, component.height_mm / 2 + pointSizeMm * 0.32), {
                'text-anchor': anchor,
                'font-family': style.font_family === 'monospace' ? 'monospace' : style.font_family === 'serif' ? 'serif' : 'sans-serif',
                'font-size': pointSizeMm,
                'font-weight': style.font_weight === 'bold' ? '700' : '400',
                'font-style': style.font_style === 'italic' ? 'italic' : 'normal',
                fill: style.color || '#111827',
            });
        }
        group.appendChild(svgNode('rect', {
            x: component.x_mm, y: component.y_mm, width: component.width_mm, height: component.height_mm,
            class: 'alt-component-hitbox', fill: 'transparent', 'pointer-events': 'all',
        }));
        return group;
    }

    function previewIssues() {
        const issues = [];
        definition.components.forEach((component, index) => {
            const x = Number(component.x_mm), y = Number(component.y_mm);
            const width = Number(component.width_mm), height = Number(component.height_mm);
            if (x < 0 || y < 0 || x + width > Number(definition.width_mm) || y + height > Number(definition.height_mm)) {
                issues.push(`${index + 1}: ${labels.overflow || 'component extends beyond label bounds'}`);
            }
            if (component.type === 'qr' && (Math.min(width, height) < 15 || Math.abs(width - height) > 0.5)) {
                issues.push(`${index + 1}: ${labels.qrSize || 'QR must be square and at least 15 mm'}`);
            }
            if (component.type === 'barcode' && (width < 25 || height < 6)) {
                issues.push(`${index + 1}: ${labels.barcodeSize || 'Code 128 minimum size is 25 × 6 mm'}`);
            }
        });
        status.textContent = issues.length
            ? `${labels.previewErrors || 'Preview errors — dimensions are not adjusted automatically:'} ${issues.join('; ')}`
            : (labels.canvasHelp || 'Select and position components on the canvas.');
        status.classList.toggle('has-errors', issues.length > 0);
    }

    function render() {
        const width = Number(definition.width_mm || 100);
        const height = Number(definition.height_mm || 50);
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        svg.replaceChildren();
        svg.appendChild(svgNode('rect', { x: 0, y: 0, width, height, class: 'alt-canvas-paper' }));
        const grid = svgNode('pattern', { id: 'alt-grid', width: 5, height: 5, patternUnits: 'userSpaceOnUse' });
        grid.appendChild(svgNode('path', { d: 'M 5 0 L 0 0 0 5', class: 'alt-grid-line' }));
        const defs = svgNode('defs');
        defs.appendChild(grid);
        svg.appendChild(defs);
        svg.appendChild(svgNode('rect', { x: 0, y: 0, width, height, fill: 'url(#alt-grid)', class: 'alt-canvas-grid' }));
        definition.components.forEach((component, index) => svg.appendChild(renderComponent(component, index)));
        caption.textContent = `${width} × ${height} mm · ${labels.schematic || 'Layout preview — code marks are schematic, not scannable.'}`;
        previewIssues();
        refreshSelect();
        syncProperties();
        syncJson();
    }

    function refreshSelect() {
        const previous = selected;
        controls.select.replaceChildren();
        definition.components.forEach((component, index) => {
            const option = document.createElement('option');
            option.value = String(index);
            option.textContent = `${index + 1}. ${tokenLabel(component.type)} · ${sampleText(component)}`;
            controls.select.appendChild(option);
        });
        if (definition.components.length > 0) {
            selected = Math.min(Math.max(0, previous), definition.components.length - 1);
            controls.select.value = String(selected);
        }
    }

    function hide(element, hidden) {
        if (element) element.hidden = hidden;
    }

    function syncProperties() {
        const component = activeComponent();
        if (!component) return;
        controls.x.value = component.x_mm;
        controls.y.value = component.y_mm;
        controls.width.value = component.width_mm;
        controls.height.value = component.height_mm;
        controls.visible.checked = component.visible === true;
        const isText = component.type === 'text';
        const isStatic = component.type === 'static_text';
        const isImage = component.type === 'image';
        const isCode = component.type === 'qr' || component.type === 'barcode';
        hide(document.getElementById('alt-token-field'), !(isText || isImage));
        hide(document.getElementById('alt-content-field'), !isStatic);
        hide(document.getElementById('alt-text-style'), !(isText || isStatic));
        hide(document.getElementById('alt-code-style'), !isCode);
        const identityText = isText && component.data_token === 'asset_number';
        hide(document.getElementById('alt-condition-field'), isCode || identityText);
        hide(document.getElementById('alt-image-fit-field'), !isImage);
        controls.token.value = component.data_token || 'asset_name';
        controls.token.disabled = isImage;
        [...controls.token.options].forEach(option => { option.disabled = isText && option.value === 'organization_logo'; });
        controls.content.value = component.content || '';
        const style = component.style || {};
        controls.fontFamily.value = style.font_family || 'sans';
        controls.fontSize.value = style.font_size_pt || 8;
        controls.fontWeight.value = style.font_weight || 'normal';
        controls.fontStyle.value = style.font_style || 'normal';
        controls.textAlign.value = style.text_align || 'left';
        controls.textColor.value = style.color || '#111827';
        controls.bgEnabled.checked = Boolean(style.background);
        controls.textBackground.value = style.background || '#ffffff';
        controls.textBackground.disabled = !controls.bgEnabled.checked;
        controls.codeForeground.value = style.foreground || '#111827';
        controls.codeBackground.value = style.background || '#ffffff';
        controls.imageFit.value = style.fit || 'contain';
        controls.conditionToken.value = component.when?.token || '';
        controls.conditionOp.value = component.when?.operator || 'not_empty';
        controls.conditionValue.value = component.when?.value || '';
        controls.conditionValue.hidden = controls.conditionOp.value !== 'equals' || !controls.conditionToken.value;
        const protectedIdentity = component.type === 'qr'
            || (definition.mode === 'standard_dual' && component.type === 'barcode')
            || identityText;
        controls.visible.disabled = protectedIdentity;
        controls.delete.disabled = protectedIdentity;
    }

    function syncJson() {
        definition.name = nameInput.value.trim() || definition.name;
        definitionInput.value = JSON.stringify(definition);
        root.dataset.definition = definitionInput.value;
        if (modeInput && keyInput) {
            const prefix = modeInput.value === 'compact_qr' ? 'custom_compact' : 'custom_standard';
            if (!keyInput.dataset.touched) keyInput.value = `${prefix}_v1`;
        }
    }

    function selectComponent(index) {
        if (!Number.isInteger(index) || index < 0 || index >= definition.components.length) return;
        selected = index;
        render();
        const node = svg.querySelector(`[data-index="${index}"]`);
        if (node) node.focus({ preventScroll: true });
    }

    function updateActive(mutator) {
        const component = activeComponent();
        if (!component) return;
        mutator(component);
        render();
    }

    function numberControl(control, key) {
        control.addEventListener('input', () => {
            const parsed = Number(control.value);
            if (!Number.isFinite(parsed)) return;
            updateActive(component => { component[key] = Math.round(parsed * 100) / 100; });
        });
    }

    numberControl(controls.x, 'x_mm');
    numberControl(controls.y, 'y_mm');
    numberControl(controls.width, 'width_mm');
    numberControl(controls.height, 'height_mm');
    controls.select.addEventListener('change', () => selectComponent(Number(controls.select.value)));
    controls.visible.addEventListener('change', () => updateActive(component => { component.visible = controls.visible.checked; }));
    controls.token.addEventListener('change', () => updateActive(component => { component.data_token = controls.token.value; }));
    controls.content.addEventListener('input', () => updateActive(component => { component.content = controls.content.value; }));
    controls.fontFamily.addEventListener('change', () => updateActive(component => { component.style.font_family = controls.fontFamily.value; }));
    controls.fontSize.addEventListener('input', () => updateActive(component => { component.style.font_size_pt = Number(controls.fontSize.value); }));
    controls.fontWeight.addEventListener('change', () => updateActive(component => { component.style.font_weight = controls.fontWeight.value; }));
    controls.fontStyle.addEventListener('change', () => updateActive(component => { component.style.font_style = controls.fontStyle.value; }));
    controls.textAlign.addEventListener('change', () => updateActive(component => { component.style.text_align = controls.textAlign.value; }));
    controls.textColor.addEventListener('input', () => updateActive(component => { component.style.color = controls.textColor.value.toUpperCase(); }));
    controls.bgEnabled.addEventListener('change', () => {
        controls.textBackground.disabled = !controls.bgEnabled.checked;
        updateActive(component => { component.style.background = controls.bgEnabled.checked ? controls.textBackground.value.toUpperCase() : null; });
    });
    controls.textBackground.addEventListener('input', () => updateActive(component => { component.style.background = controls.textBackground.value.toUpperCase(); }));
    controls.codeForeground.addEventListener('input', () => updateActive(component => { component.style.foreground = controls.codeForeground.value.toUpperCase(); }));
    controls.codeBackground.addEventListener('input', () => updateActive(component => { component.style.background = controls.codeBackground.value.toUpperCase(); }));
    controls.conditionToken.addEventListener('change', () => updateActive(component => {
        component.when = controls.conditionToken.value ? {
            token: controls.conditionToken.value,
            operator: controls.conditionOp.value,
            ...(controls.conditionOp.value === 'equals' ? { value: controls.conditionValue.value.trim() } : {}),
        } : null;
        controls.conditionValue.hidden = controls.conditionOp.value !== 'equals' || !controls.conditionToken.value;
    }));
    controls.conditionOp.addEventListener('change', () => updateActive(component => {
        component.when = controls.conditionToken.value ? {
            token: controls.conditionToken.value,
            operator: controls.conditionOp.value,
            ...(controls.conditionOp.value === 'equals' ? { value: controls.conditionValue.value.trim() } : {}),
        } : null;
        controls.conditionValue.hidden = controls.conditionOp.value !== 'equals' || !controls.conditionToken.value;
    }));
    controls.conditionValue.addEventListener('input', () => updateActive(component => {
        if (component.when?.operator === 'equals') component.when.value = controls.conditionValue.value.trim();
    }));
    controls.imageFit.addEventListener('change', () => updateActive(component => { component.style.fit = controls.imageFit.value; }));
    nameInput.addEventListener('input', syncJson);
    if (keyInput) keyInput.addEventListener('input', () => { keyInput.dataset.touched = '1'; });

    function toCanvasPoint(event) {
        const matrix = svg.getScreenCTM();
        if (!matrix) return null;
        const point = svg.createSVGPoint();
        point.x = event.clientX;
        point.y = event.clientY;
        return point.matrixTransform(matrix.inverse());
    }

    svg.addEventListener('pointerdown', event => {
        const group = event.target.closest('[data-index]');
        if (!group) return;
        const index = Number(group.dataset.index);
        selectComponent(index);
        const point = toCanvasPoint(event);
        if (!point) return;
        const component = activeComponent();
        dragging = { index, dx: point.x - component.x_mm, dy: point.y - component.y_mm };
        svg.setPointerCapture(event.pointerId);
    });
    svg.addEventListener('pointermove', event => {
        if (!dragging) return;
        const point = toCanvasPoint(event);
        const component = definition.components[dragging.index];
        if (!point || !component) return;
        component.x_mm = Math.round((point.x - dragging.dx) * 100) / 100;
        component.y_mm = Math.round((point.y - dragging.dy) * 100) / 100;
        render();
    });
    svg.addEventListener('pointerup', () => { dragging = null; });
    svg.addEventListener('pointercancel', () => { dragging = null; });
    svg.addEventListener('keydown', event => {
        const group = event.target.closest('[data-index]');
        if (!group || !['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        selectComponent(Number(group.dataset.index));
        const step = event.shiftKey ? 5 : 0.5;
        const component = activeComponent();
        if (event.key === 'ArrowLeft') component.x_mm -= step;
        if (event.key === 'ArrowRight') component.x_mm += step;
        if (event.key === 'ArrowUp') component.y_mm -= step;
        if (event.key === 'ArrowDown') component.y_mm += step;
        render();
    });

    function newId(type) {
        const base = type.replace(/[^a-z0-9]+/g, '_');
        let candidate = `${base}_${definition.components.length + 1}`;
        let suffix = 2;
        while (definition.components.some(component => component.id === candidate)) candidate = `${base}_${definition.components.length + suffix++}`;
        return candidate;
    }

    document.querySelectorAll('[data-add-component]').forEach(button => {
        button.addEventListener('click', () => {
            const type = button.dataset.addComponent;
            const small = definition.mode === 'compact_qr';
            const addedWidth = type === 'qr' ? (small ? 18 : 20) : type === 'barcode' ? 30 : 25;
            const addedHeight = type === 'qr' ? (small ? 18 : 20) : type === 'barcode' ? 8 : 6;
            const component = {
                id: newId(type), type, x_mm: 4, y_mm: Math.max(1, Number(definition.height_mm) - addedHeight - 2),
                width_mm: addedWidth, height_mm: addedHeight, visible: true,
            };
            if (type === 'text') Object.assign(component, {
                data_token: 'asset_name', style: { font_family: 'sans', font_size_pt: 8, font_weight: 'normal', font_style: 'normal', color: '#111827', background: null, text_align: 'left' }, when: null,
            });
            if (type === 'static_text') Object.assign(component, {
                content: 'New text', style: { font_family: 'sans', font_size_pt: 8, font_weight: 'normal', font_style: 'normal', color: '#111827', background: null, text_align: 'left' }, when: null,
            });
            if (type === 'image') Object.assign(component, { data_token: 'organization_logo', style: { fit: 'contain' }, when: null });
            if (type === 'qr') Object.assign(component, { data_token: 'asset_number', style: { foreground: '#111827', background: '#FFFFFF' }, when: null });
            if (type === 'barcode') Object.assign(component, { data_token: 'asset_number', symbology: 'code128', style: { foreground: '#111827', background: '#FFFFFF' }, when: null });
            definition.components.push(component);
            selected = definition.components.length - 1;
            render();
            status.textContent = labels.componentAdded || 'Component added. Adjust its position and size.';
        });
    });

    controls.delete.addEventListener('click', () => {
        const component = activeComponent();
        if (!component) return;
        const protectedIdentity = component.type === 'qr'
            || (definition.mode === 'standard_dual' && component.type === 'barcode')
            || (component.type === 'text' && component.data_token === 'asset_number');
        if (protectedIdentity) {
            status.textContent = labels.protectedComponent || 'Required identity components cannot be removed.';
            return;
        }
        definition.components.splice(selected, 1);
        selected = Math.max(0, Math.min(selected, definition.components.length - 1));
        render();
    });

    if (modeInput) modeInput.addEventListener('change', () => {
        const preset = presetDefs[modeInput.value];
        if (!preset) return;
        definition = clone(preset);
        nameInput.value = definition.name;
        selected = Math.max(0, definition.components.length - 1);
        if (keyInput && !keyInput.dataset.touched) keyInput.value = modeInput.value === 'compact_qr' ? 'custom_compact_v1' : 'custom_standard_v1';
        render();
    });

    form.addEventListener('submit', () => {
        definition.name = nameInput.value.trim();
        definitionInput.value = JSON.stringify(definition);
    });
    document.querySelectorAll('form[data-confirm]').forEach(confirmForm => {
        confirmForm.addEventListener('submit', event => {
            if (!window.confirm(confirmForm.dataset.confirm || 'Continue?')) event.preventDefault();
        });
    });

    render();
    if (keyInput && !keyInput.value) keyInput.value = modeInput?.value === 'compact_qr' ? 'custom_compact_v1' : 'custom_standard_v1';
})();
