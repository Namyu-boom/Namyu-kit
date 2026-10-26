(() => {
    'use strict';
    const launch = document.getElementById('bgm-launch');
    if (window.self !== window.top) {
        launch?.remove();
        return;
    }
    if (launch) launch.addEventListener('click', () => {
        location.assign('/bgm-player?page=' + encodeURIComponent(location.pathname + location.search + location.hash));
    });
    const content = document.getElementById('bgm-content');
    if (!content) return;
    let current = new URL(content.getAttribute('src'), location.origin);
    function sync() {
        try {
            const next = new URL(content.contentWindow.location.href);
            if (next.origin !== location.origin || next.pathname === '/bgm-player') return;
            document.title = content.contentDocument.title;
            // Frame navigations already create entries in the browser's joint history.
            // Replace the displayed URL without creating a second entry per navigation.
            history.replaceState({bgm: true}, '', next.href);
            current = next;
        } catch { /* Cross-origin pages cannot update the site URL. */ }
    }
    content.addEventListener('load', sync);
    // A cached frame can finish before this deferred script runs.
    if (content.contentDocument?.readyState === 'complete') sync();
    document.getElementById('bgm-stop').addEventListener('click', () => location.replace(current.href));
})();
