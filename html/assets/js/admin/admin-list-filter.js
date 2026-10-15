(() => {
  const text = value => String(value || '').toLocaleLowerCase('ko-KR');
  document.querySelectorAll('.board-detail-section').forEach(section => {
    const list = section.querySelector(':scope > .board-post-list');
    const heading = section.querySelector(':scope > .section-title');
    if (!list || !heading || list.querySelector('form input:not([type="hidden"]), form textarea, form select')) return;
    const rows = [...list.querySelectorAll(':scope > article')];
    if (rows.length < 4) return;
    const filter = document.createElement('label');
    filter.className = 'admin-quick-filter';
    filter.innerHTML = '<span class="sr-only">목록 필터</span><input type="search" placeholder="이 목록에서 찾기" autocomplete="off">';
    heading.insertAdjacentElement('afterend', filter);
    const input = filter.querySelector('input');
    input.addEventListener('input', () => {
      const query = text(input.value.trim()); let visible = 0;
      rows.forEach(row => { const show = query === '' || text(row.textContent).includes(query); row.hidden = !show; if (show) visible++; });
      let empty = list.querySelector(':scope > .quick-filter-empty');
      if (!empty) { empty = document.createElement('p'); empty.className = 'empty-posts quick-filter-empty'; empty.textContent = '일치하는 항목이 없습니다.'; list.append(empty); }
      empty.hidden = visible !== 0;
    });
  });
})();
