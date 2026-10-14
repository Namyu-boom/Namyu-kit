(() => {
    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = '/assets/css/core/weather-effects.css?v=20261014-10';
    document.head.append(stylesheet);
    const number = (value, fallback) => (Number.isFinite(Number(value)) ? Number(value) : fallback);
    const seeded = (index, salt) => {
        const value = Math.sin(index * 91.73 + salt * 17.11) * 43758.5453;
        return value - Math.floor(value);
    };
    function rain(overlay, count, options = {}) {
        overlay.classList.toggle('has-splat', options.splat !== false);
        for (const [row, salt] of [
            ['front', 1],
            ['back', 11],
        ]) {
            if (row === 'back' && options.backRow === false) continue;
            const layer = document.createElement('div');
            layer.className = 'rain-layer rain-' + row;
            for (let index = 0; index < count; index++) {
                const drop = document.createElement('div');
                drop.className = 'rain-drop';
                drop.style.left = (((index + seeded(index, salt)) * 100) / count).toFixed(2) + '%';
                drop.style.setProperty('--drop-delay', (-seeded(index, salt + 1) * 3).toFixed(3) + 's');
                drop.style.setProperty('--drop-rate', (0.85 + seeded(index, salt + 2) * 0.3).toFixed(3));
                const stem = document.createElement('div');
                stem.className = 'rain-stem';
                const splat = document.createElement('div');
                splat.className = 'rain-splat';
                drop.append(stem, splat);
                layer.append(drop);
            }
            overlay.append(layer);
        }
    }
    function snow(overlay, density) {
        for (let layerIndex = 0; layerIndex < 3; layerIndex++) {
            const layer = document.createElement('i'),
                gradients = [];
            for (let i = 0; i < density; i++) {
                const size = 2 + Math.floor(seeded(i, layerIndex + 5) * 5),
                    alpha = (0.5 + seeded(i, layerIndex + 9) * 0.5).toFixed(2),
                    x = Math.floor(seeded(i, layerIndex + 12) * 600),
                    y = Math.floor(seeded(i, layerIndex + 18) * 600);
                gradients.push(
                    `radial-gradient(${size}px ${size}px at ${x}px ${y}px,rgba(255,255,255,${alpha}) 50%,transparent 52%)`,
                );
            }
            layer.style.backgroundImage = gradients.join(',');
            overlay.append(layer);
        }
    }
    function render(root, type, speed = 5, opacity = 0.55, options = {}) {
        root.querySelector(':scope > .weather-overlay')?.remove();
        if (!['rain', 'snow'].includes(type)) return;
        const overlay = document.createElement('div'),
            rate = Math.max(1, Math.min(10, number(speed, 5))),
            snowDuration = Math.max(2.5, 13 - rate * 0.85),
            isMobile = root.classList.contains('mobile-canvas') || root.clientWidth <= 500;
        overlay.className = `weather-overlay weather-${type}`;
        overlay.setAttribute('aria-hidden', 'true');
        overlay.style.setProperty('--weather-opacity', Math.max(0, Math.min(1, number(opacity, 0.55))));
        overlay.style.setProperty('--weather-travel', `${Math.max(500, root.clientHeight + 120)}px`);
        overlay.style.setProperty('--rain-duration', `${Math.max(0.25, 1.1 - rate * 0.1)}s`);
        overlay.style.setProperty('--snow-duration', `${snowDuration}s`);
        overlay.style.setProperty('--snow-duration-2', `${snowDuration * 2}s`);
        overlay.style.setProperty('--snow-duration-3', `${snowDuration * 3}s`);
        type === 'rain' ? rain(overlay, isMobile ? 18 : 30, options) : snow(overlay, isMobile ? 45 : 70);
        root.prepend(overlay);
    }
    window.NamyuWeather = { render };
    const start = () =>
        document.querySelectorAll('.canvas-effect-rain,.canvas-effect-snow').forEach((root) => {
            const styles = getComputedStyle(root),
                type = root.classList.contains('canvas-effect-rain') ? 'rain' : 'snow';
            render(
                root,
                type,
                styles.getPropertyValue('--weather-speed') || 5,
                styles.getPropertyValue('--weather-opacity') || 0.55,
                { splat: root.dataset.rainSplat !== '0', backRow: root.dataset.rainBackRow !== '0' },
            );
        });
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
