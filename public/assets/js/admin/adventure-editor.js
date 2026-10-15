(() => {
    const map = document.querySelector('[data-map-editable]');
    if (map) {
        const status = document.querySelector('[data-map-status]');
        const coordinate = (id, axis) => document.querySelector(`[name="points[${id}][${axis}]"]`);
        const move = (point, x, y) => {
            const id = point.id.replace('map-point-', '');
            for (const [axis, value] of [['x', x], ['y', y]]) {
                const input = coordinate(id, axis);
                if (!input) continue;
                input.value = String(Math.round(Math.max(5, Math.min(95, value)) * 10) / 10);
                point.style[axis === 'x' ? 'left' : 'top'] = `${input.value}%`;
            }
            if (status) status.textContent = '위치가 변경되었습니다. 맵 배치 저장 버튼을 눌러 반영하세요.';
        };
        let drag = null;
        for (const point of map.querySelectorAll('.adventure-map-point')) {
            point.addEventListener('click', (event) => event.preventDefault());
            point.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) return;
                const id = point.id.replace('map-point-', '');
                drag = { point, id: event.pointerId, x: event.clientX, y: event.clientY, startX: Number(coordinate(id, 'x').value), startY: Number(coordinate(id, 'y').value) };
                point.setPointerCapture(event.pointerId);
                event.preventDefault();
            });
            point.addEventListener('pointermove', (event) => {
                if (!drag || drag.point !== point || drag.id !== event.pointerId) return;
                const bounds = map.getBoundingClientRect();
                move(point, drag.startX + (event.clientX - drag.x) / bounds.width * 100, drag.startY + (event.clientY - drag.y) / bounds.height * 100);
            });
            for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) point.addEventListener(type, () => { drag = null; });
            point.addEventListener('keydown', (event) => {
                const delta = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
                if (!delta) return;
                event.preventDefault();
                const id = point.id.replace('map-point-', '');
                const step = event.shiftKey ? 5 : 1;
                move(point, Number(coordinate(id, 'x').value) + delta[0] * step, Number(coordinate(id, 'y').value) + delta[1] * step);
            });
        }
        for (const input of document.querySelectorAll('input[name^="points["]')) input.addEventListener('input', () => {
            const match = input.name.match(/^points\[(\d+)\]\[([xy])\]$/);
            if (!match) return;
            const point = document.getElementById(`map-point-${match[1]}`);
            if (point) move(point, Number(coordinate(match[1], 'x').value), Number(coordinate(match[1], 'y').value));
        });
    }
    for (const form of document.querySelectorAll('[data-adventure-entry]')) {
        let entry;
        try { entry = JSON.parse(form.dataset.adventureEntry); } catch { continue; }
        for (const [key, value] of Object.entries(entry)) {
            if (key === 'regions' && Array.isArray(value)) {
                const regions = form.elements.namedItem('regions[]');
                if (regions) for (const option of regions.options) option.selected = value.map(String).includes(option.value);
                continue;
            }
            const field = form.elements.namedItem(key);
            if (!field || !['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName)) continue;
            field.value = typeof value === 'boolean' ? (value ? '1' : '0') : String(value);
        }
    }
})();
