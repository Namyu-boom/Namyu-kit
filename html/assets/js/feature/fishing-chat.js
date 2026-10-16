(() => {
    const root = document.querySelector('[data-chat]');
    if (!root) {
        return;
    }
    const channelId = root.dataset.channel || root.dataset.spot;
    const param = root.dataset.param || 'spot';
    const pollUrl = root.dataset.poll || '/fishing/poll';
    const log = root.querySelector('[data-chat-log]');
    const online = root.querySelector('[data-online]');
    const empty = root.querySelector('[data-chat-empty]');
    const form = root.querySelector('[data-chat-form]');
    let last = Number(root.dataset.last) || 0;
    let busy = false;
    let stopped = false,
        sending = false;
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    root.append(status);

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
            while (log.children.length > 200) log.firstElementChild.remove();
            log.scrollTop = log.scrollHeight;
        }
        if (data.online) {
            renderOnline(data.online);
        }
    };
    const poll = () => {
        if (busy || stopped || document.hidden) {
            return;
        }
        busy = true;
        fetch(`${pollUrl}?${param}=${encodeURIComponent(channelId)}&after=${last}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => {
                if (r.status === 401 || r.status === 403) {
                    stopped = true;
                    status.textContent = '로그인 또는 낚시터 접근 상태를 확인해 주세요.';
                }
                if (!r.ok) throw new Error('poll failed');
                return r.json();
            })
            .then(apply)
            .catch(() => {
                if (!stopped) status.textContent = '연결을 다시 확인하고 있습니다.';
            })
            .finally(() => {
                busy = false;
            });
    };
    if (form) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const input = form.querySelector('input[name="body"]');
            if (!input || !input.value.trim() || sending || stopped) {
                return;
            }
            sending = true;
            const sent = input.value;
            fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) })
                .then((r) => {
                    if (!r.ok) throw new Error('send failed');
                    return r.json();
                })
                .then((data) => {
                    if (input.value === sent) input.value = '';
                    status.textContent = '';
                    apply(data);
                })
                .catch(() => {
                    status.textContent = '전송하지 못했습니다. 입력한 내용은 유지됩니다.';
                })
                .finally(() => {
                    sending = false;
                });
        });
    }
    log.scrollTop = log.scrollHeight;
    setInterval(poll, 3000);
})();
