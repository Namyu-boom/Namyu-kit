(() => {
    const fit = () => {
        document.querySelectorAll('.custom-published-header').forEach((layer) => {
            const styles = getComputedStyle(layer);
            const width = Number.parseFloat(styles.getPropertyValue('--custom-header-width')) || 1920;
            const canvas = document.querySelector('.published-page');
            const bounds = canvas?.getBoundingClientRect();
            const available = bounds?.width || window.innerWidth;
            const scale = Math.min(1, available / width);
            layer.style.setProperty('--common-layer-scale', String(scale));
            layer.style.left = `${bounds ? bounds.left + window.scrollX : (window.innerWidth - width * scale) / 2}px`;
            layer.style.top = `${bounds ? bounds.top + window.scrollY : 0}px`;
            layer.style.transform = `scale(${scale})`;
            layer.style.transformOrigin = 'top left';
        });
    };
    window.addEventListener('resize', fit, { passive: true });
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fit, { once: true }) : fit();
})();
