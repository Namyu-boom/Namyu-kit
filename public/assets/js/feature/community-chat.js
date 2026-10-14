(() => {
    const list = document.querySelector('[data-chat-messages]');
    if (!list) return;
    const status = document.querySelector('[data-chat-status]');
    const online = document.querySelector('[data-online]');
    let signature = '';
    let stopped = false;
    const element = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    const hidden = (name, value) => {
        const input = element('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        return input;
    };
    const avatar = (msg) => {
        const span = element('span', undefined, 'chat-avatar');
        if (msg.image) {
            const img = element('img');
            img.src = msg.image;
            img.alt = '';
            span.append(img);
        } else {
            span.textContent = (msg.name || '?').slice(0, 1);
        }
        return span;
    };
    const render = (messages) => {
        const next = JSON.stringify(messages);
        if (next === signature || list.contains(document.activeElement)) return;
        const nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 60;
        const position = list.scrollTop;
        const fragment = document.createDocumentFragment();
        for (const message of messages) {
            const row = element('div', undefined, 'chat-msg');
            const bubble = element('span', undefined, 'chat-bubble');
            bubble.append(element('b', message.name));
            bubble.append(element('span', message.body, 'chat-text'));
            bubble.append(element('time', message.time));
            const details = element('details', undefined, 'chat-report');
            const form = element('form');
            form.method = 'post';
            const reason = element('input');
            reason.name = 'reason';
            reason.maxLength = 255;
            reason.required = true;
            reason.placeholder = '신고 사유';
            reason.setAttribute('aria-label', '신고 사유');
            const button = element('button', '신고');
            button.type = 'submit';
            form.append(hidden('csrf_token', list.dataset.csrf), hidden('action', 'report'), hidden('message_id', message.id), reason, button);
            details.append(element('summary', '신고'), form);
            bubble.append(details);
            row.append(avatar(message), bubble);
            fragment.append(row);
        }
        if (!messages.length) fragment.append(element('p', '첫 메시지를 남겨 주세요.', 'notice-empty'));
        list.replaceChildren(fragment);
        signature = next;
        list.scrollTop = nearBottom ? list.scrollHeight : position;
    };
    const renderOnline = (people) => {
        if (!online || !Array.isArray(people)) return;
        online.textContent = '';
        people.forEach((o) => {
            const chip = element('span', undefined, 'chat-online-chip');
            chip.title = o.name;
            if (o.image) {
                const img = element('img');
                img.src = o.image;
                img.alt = '';
                chip.append(img);
            } else {
                chip.append(element('i', (o.name || '?').slice(0, 1)));
            }
            chip.append(document.createTextNode(' ' + o.name));
            online.append(chip);
        });
    };
    const poll = async () => {
        if (stopped) return;
        if (!document.hidden) {
            try {
                const response = await fetch(`/api/chat/messages?room=${encodeURIComponent(list.dataset.room)}`, { cache: 'no-store' });
                if (response.status === 401 || response.status === 403) {
                    stopped = true;
                    if (status) status.textContent = '로그인 또는 채팅방 참여 상태를 확인해 주세요.';
                    return;
                }
                if (!response.ok) throw new Error('poll failed');
                const data = await response.json();
                render(data.messages);
                renderOnline(data.online);
                if (status) status.textContent = '3초마다 새 메시지를 확인합니다.';
            } catch {
                if (status) status.textContent = '연결을 다시 확인하고 있습니다.';
            }
        }
        if (!stopped) window.setTimeout(poll, 3000);
    };
    list.scrollTop = list.scrollHeight;
    poll();
})();
