(() => {
    let code;
    try {
        code = JSON.parse(decodeURIComponent(location.hash.slice(1)));
    } catch {
        document.body.textContent = '코드 블록을 불러올 수 없습니다.';
        return;
    }
    const style = document.createElement('style');
    style.textContent = String(code.css || '').slice(0, 16384);
    document.head.append(style);
    const content = document.createElement('main');
    content.innerHTML = String(code.html || '').slice(0, 16384);
    // Scripts belong in the JS field. Discard document-level navigation/resource tags.
    content.querySelectorAll('script,base,meta,link,iframe,frame,object,embed').forEach(el => el.remove());
    if (code.execute !== true) {
        content.querySelectorAll('*').forEach(el => {
            for (const attribute of [...el.attributes]) {
                if (attribute.name.toLowerCase().startsWith('on')) el.removeAttribute(attribute.name);
            }
        });
    }
    document.body.append(content);
    document.addEventListener('click', event => {
        if (event.target.closest('a,area')) event.preventDefault();
    }, true);
    document.addEventListener('submit', event => event.preventDefault(), true);
    if (code.execute !== true) return;
    const script = document.createElement('script');
    script.textContent = String(code.js || '').slice(0, 16384);
    document.body.append(script);
})();
