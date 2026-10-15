(() => {
    const zone = document.getElementById('template-drop-zone');
    if (!zone) return;
    const input = zone.querySelector('input[type=file]');
    zone.addEventListener('dragover', (event) => {
        event.preventDefault();
        zone.classList.add('is-dragging');
    });
    zone.addEventListener('dragleave', () => { zone.classList.remove('is-dragging'); });
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-dragging');
        if (event.dataTransfer.files.length !== 1) return;
        input.files = event.dataTransfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    input.addEventListener('change', () => {
        const file = input.files[0];
        input.setCustomValidity(file && (!file.name.toLowerCase().endsWith('.zip') || file.size > 80 * 1024 * 1024) ? '80MB 이하의 ZIP 파일을 선택해 주세요.' : '');
        input.reportValidity();
    });
})();
