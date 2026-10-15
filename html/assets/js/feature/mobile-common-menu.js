(() => {
  const install = () => {
    document.querySelectorAll('.custom-header-navigation').forEach(container => {
      const menu = container.querySelector(':scope > ul');
      if (!menu || container.querySelector('.custom-header-mobile-menu')) return;
      const details = document.createElement('details');
      details.className = 'custom-header-mobile-menu';
      const summary = document.createElement('summary');
      summary.setAttribute('aria-label', '메뉴 열기');
      summary.textContent = '☰';
      details.append(summary, menu.cloneNode(true));
      details.addEventListener('click', event => { if (event.target.closest('a')) details.removeAttribute('open'); });
      container.append(details);
    });
  };
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', install, { once:true }) : install();
})();
