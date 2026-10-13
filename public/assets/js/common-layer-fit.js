(() => {
  const fit = () => {
    document.querySelectorAll('.custom-published-header').forEach(layer => {
      const styles = getComputedStyle(layer);
      const width = Number.parseFloat(styles.getPropertyValue('--custom-header-width')) || 1920;
      const height = Number.parseFloat(styles.getPropertyValue('--custom-header-height')) || 1080;
      layer.style.setProperty('--common-layer-scale', String(Math.min(window.innerWidth / width, window.innerHeight / height)));
    });
  };
  window.addEventListener('resize', fit, { passive:true });
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fit, { once:true }) : fit();
})();
