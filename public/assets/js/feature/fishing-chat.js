(() => {
    const root = document.querySelector('[data-chat]');
    if (!root) {
        return;
    }
    const spot = root.dataset.spot;
    const pollUrl = root.dataset.poll || '/fishing/poll';
    const log = root.querySelector('[data-chat-log]');
    const online = root.querySelector('[data-online]');
    const empty = root.querySelector('[data-chat-empty]');
    const form = root.querySelector('[data-chat-form]');
    let last = Number(root.dataset.last) || 0;
    let busy = false;

    const avatar = (msg) => {
        const span = document.createElement('span');
        span.className = 'chat-avatar';
        if (msg.image) {
            const img = document.createElement('img');
            img.src = msg.image;
            img.alt = '';
            span.append(img);
        } else {
            span.textContent = (msg.name || '?').slice(0, 1);
        }
        return span;
    };
    const appendMessage = (msg) => {
        const row = document.createElement('div');
        row.className = 'chat-msg';
        const bubble = document.createElement('span');
        bubble.className = 'chat-bubble';
        const name = document.createElement('b');
        name.textContent = msg.name;
        const text = document.createElement('span');
        text.className = 'chat-text';
        text.textContent = msg.body;
        const time = document.createElement('time');
        time.textContent = msg.time;
        bubble.append(name, text, time);
        row.append(avatar(msg), bubble);
        log.append(row);
    };
    const renderOnline = (list) => {
        if (!online) {
            return;
        }
        online.textContent = '';
        list.forEach((o) => {
            const chip = document.createElement('span');
            chip.className = 'chat-online-chip';
            chip.title = o.name;
            if (o.image) {
                const img = document.createElement('img');
                img.src = o.image;
                img.alt = '';
                chip.append(img);
            } else {
                const i = document.createElement('i');
                i.textContent = (o.name || '?').slice(0, 1);
                chip.append(i);
            }
            chip.append(document.createTextNode(' ' + o.name));
            online.append(chip);
        });
    };
    const apply = (data) => {
        if (Array.isArray(data.messages) && data.messages.length) {
            if (empty) {
                empty.hidden = true;
            }
            data.messages.forEach((m) => {
                if (m.id > last) {
                    appendMessage(m);
                    last = m.id;
                }
            });
            log.scrollTop = log.scrollHeight;
        }
        if (data.online) {
            renderOnline(data.online);
        }
    };
    const poll = () => {
        if (busy) {
            return;
        }
        busy = true;
        fetch(`${pollUrl}?spot=${encodeURIComponent(spot)}&after=${last}`, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then(apply)
            .catch(() => {})
            .finally(() => {
                busy = false;
            });
    };
    if (form) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const input = form.querySelector('input[name="body"]');
            if (!input || !input.value.trim()) {
                return;
            }
            fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) })
                .then((r) => r.json())
                .then((data) => {
                    input.value = '';
                    apply(data);
                })
                .catch(() => {});
        });
    }
    log.scrollTop = log.scrollHeight;
    setInterval(poll, 3000);
})();
