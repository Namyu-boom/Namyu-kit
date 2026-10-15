(() => {
    const bounds = (layouts) => ({
        x: Math.min(...layouts.map((b) => b.x)),
        y: Math.min(...layouts.map((b) => b.y)),
        right: Math.max(...layouts.map((b) => b.x + b.width)),
        bottom: Math.max(...layouts.map((b) => b.y + b.height)),
    });
    function snap(layout, peers, size, tolerance = 8) {
        const axes = [
            ['x', 'width', [0, size.width / 2, size.width]],
            ['y', 'height', [0, size.height / 2, size.height]],
        ];
        const result = { ...layout, guides: [] };
        for (const [axis, dimension, edges] of axes) {
            for (const peer of peers)
                edges.push(peer[axis], peer[axis] + peer[dimension] / 2, peer[axis] + peer[dimension]);
            let closest = tolerance + 1,
                delta = 0,
                guide;
            for (const offset of [0, layout[dimension] / 2, layout[dimension]])
                for (const edge of edges) {
                    const distance = edge - layout[axis] - offset;
                    if (Math.abs(distance) < closest) {
                        closest = Math.abs(distance);
                        delta = distance;
                        guide = edge;
                    }
                }
            if (closest <= tolerance) {
                result[axis] += delta;
                result.guides.push({ axis, value: guide });
            }
        }
        return result;
    }
    function installTabs(props, effectPanel) {
        const tabs = document.createElement('div');
        tabs.className = 'property-tabs';
        tabs.setAttribute('role', 'tablist');
        tabs.setAttribute('aria-orientation', 'vertical');
        const panels = {};
        for (const [key, title] of [
            ['content', '내용'],
            ['design', '디자인'],
            ['layout', '배치'],
            ['effects', '효과'],
        ]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = title;
            button.dataset.propertyTab = key;
            button.setAttribute('role', 'tab');
            button.id = 'property-tab-' + key;
            button.setAttribute('aria-controls', 'property-panel-' + key);
            const panel = document.createElement('section');
            panel.id = 'property-panel-' + key;
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', button.id);
            panels[key] = panel;
            tabs.append(button);
            button.onclick = () => activate(key);
            button.onkeydown = (event) => {
                const buttons = [...tabs.children],
                    index = buttons.indexOf(button);
                if (['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
                    event.preventDefault();
                    const next = buttons[(index + (['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : 3)) % 4];
                    next.click();
                    next.focus();
                }
            };
        }
        for (const child of [...props.children]) {
            if (child.tagName === 'H2') continue;
            const ids = [...child.querySelectorAll('input,textarea,select')].map((el) => el.id);
            const key =
                child === effectPanel
                    ? 'effects'
                    : ids.some((id) =>
                            [
                                'prop-x',
                                'prop-y',
                                'prop-width',
                                'prop-height',
                                'prop-z',
                                'prop-locked',
                                'prop-hidden',
                            ].includes(id),
                        ) || child.classList.contains('layer-actions')
                      ? 'layout'
                      : ids.some((id) => ['prop-content', 'prop-link', 'prop-visibility'].includes(id)) ||
                          child.classList.contains('image-upload-control') || child.classList.contains('code-editor-panel')
                        ? 'content'
                        : 'design';
            panels[key].append(child);
        }
        props.append(tabs, ...Object.values(panels));
        function activate(key) {
            for (const button of tabs.children) {
                const active = button.dataset.propertyTab === key;
                button.setAttribute('aria-selected', String(active));
                button.tabIndex = active ? 0 : -1;
            }
            for (const [name, panel] of Object.entries(panels)) panel.hidden = name !== key;
        }
        activate('content');
        return { panels, activate };
    }
    window.NamyuEditorTools = { bounds, snap, installTabs };
})();
