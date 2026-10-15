(() => {
  const type = document.querySelector('select[name="displayType"]');
  const limit = document.querySelector('input[name="postsPerPage"]');
  if (!type || !limit) return;
  if (![...type.options].some(option => option.value === 'calendar')) {
    const option = document.createElement('option');
    option.value = 'calendar'; option.textContent = '캘린더형 게시판'; type.append(option);
  }
  limit.max = '500';
  const label = limit.closest('label');
  if (label) label.firstChild.textContent = '한 화면 최대 게시글 수';
})();
