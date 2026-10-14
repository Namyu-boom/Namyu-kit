(() => {
    const CAST_MS = 3000;
    document.querySelectorAll('form[data-cast]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const button = form.querySelector('.fishing-cast-button');
            const progress = form.querySelector('.fishing-progress');
            if (!button || button.dataset.ready === '1') {
                return;
            }
            event.preventDefault();
            button.disabled = true;
            button.hidden = true;
            if (progress) {
                progress.hidden = false;
            }
            setTimeout(() => {
                button.dataset.ready = '1';
                form.submit();
            }, CAST_MS);
        });
    });
})();
