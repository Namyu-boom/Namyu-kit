(() => {
    document.querySelectorAll('form[data-cast]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const button = form.querySelector('.fishing-cast-button');
            const casting = form.querySelector('.fishing-casting');
            if (!button || button.dataset.ready === '1') {
                return;
            }
            event.preventDefault();
            button.disabled = true;
            button.hidden = true;
            if (casting) {
                casting.hidden = false;
            }
            const wait = 1800 + Math.floor(Math.random() * 2600);
            setTimeout(() => {
                button.dataset.ready = '1';
                form.submit();
            }, wait);
        });
    });
})();
