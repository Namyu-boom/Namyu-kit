(() => {
    const modal = document.querySelector('[data-battle-modal]');
    if (!modal) {
        return;
    }
    // 전투 창이 떠 있는 동안 뒤 화면은 스크롤·포커스되지 않게 한다.
    document.body.classList.add('has-battle-modal');
    const focusable = () => [...modal.querySelectorAll('button:not([disabled]), select, [href]')];
    (modal.querySelector('[autofocus]') || focusable()[0])?.focus();
    modal.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') return;
        const items = focusable();
        if (items.length === 0) return;
        const first = items[0];
        const last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    modal.addEventListener('submit', (event) => {
        const message = event.target.dataset.battleExit;
        if (message && !window.confirm(message)) {
            event.preventDefault();
            return;
        }
        // 두 번 눌러 같은 턴이 중복 전송되지 않게 막는다.
        for (const button of modal.querySelectorAll('button')) button.disabled = true;
    });
})();
