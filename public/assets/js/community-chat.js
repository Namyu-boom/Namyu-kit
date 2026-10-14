(() => {
  const list = document.querySelector('[data-chat-messages]');
  if (!list) return;
  const status = document.querySelector('[data-chat-status]');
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
    input.type = 'hidden'; input.name = name; input.value = value;
    return input;
  };
  const render = messages => {
    const next = JSON.stringify(messages);
    if (next === signature || list.contains(document.activeElement)) return;
    const nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 60;
    const position = list.scrollTop;
    const fragment = document.createDocumentFragment();
    for (const message of messages) {
      const card = element('article', undefined, 'chat-message');
      card.append(element('strong', message.authorName || '알 수 없음'));
      const time = element('time', message.createdAt);
      card.append(time, element('p', message.body));
      const details = element('details');
      const form = element('form'); form.method = 'post';
      const reason = element('input'); reason.name = 'reason'; reason.maxLength = 255;
      reason.required = true; reason.placeholder = '신고 사유'; reason.setAttribute('aria-label', '신고 사유');
      const button = element('button', '신고'); button.type = 'submit';
      form.append(hidden('csrf_token', list.dataset.csrf), hidden('action', 'report'), hidden('message_id', message.id), reason, button);
      details.append(element('summary', '메시지 신고'), form); card.append(details); fragment.append(card);
    }
    if (!messages.length) fragment.append(element('p', '첫 메시지를 남겨 주세요.', 'notice-empty'));
    list.replaceChildren(fragment); signature = next;
    list.scrollTop = nearBottom ? list.scrollHeight : position;
  };
  const poll = async () => {
    if (stopped) return;
    if (!document.hidden) {
      try {
        const response = await fetch(`/api/chat/messages?room=${encodeURIComponent(list.dataset.room)}`, { cache:'no-store' });
        if (response.status === 401 || response.status === 403) {
          stopped = true; status.textContent = '로그인 또는 채팅방 참여 상태를 확인해 주세요.'; return;
        }
        if (!response.ok) throw new Error('poll failed');
        const data = await response.json(); render(data.messages);
        status.textContent = '3초마다 새 메시지를 확인합니다.';
      } catch { status.textContent = '연결을 다시 확인하고 있습니다.'; }
    }
    if (!stopped) window.setTimeout(poll, 3000);
  };
  list.scrollTop = list.scrollHeight;
  poll();
})();
