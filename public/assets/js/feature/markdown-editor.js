(() => {
    document.querySelectorAll('textarea[data-markdown]').forEach((input) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'markdown-editor';
        input.before(wrapper);
        wrapper.append(input);
        const toolbar = document.createElement('div');
        toolbar.className = 'markdown-toolbar';
        toolbar.setAttribute('aria-label', '마크다운 편집');
        wrapper.prepend(toolbar);
        for (const [label, prefix, suffix] of [
            ['제목', '## ', ''],
            ['굵게', '**', '**'],
            ['기울임', '*', '*'],
            ['목록', '- ', ''],
            ['인용', '> ', ''],
            ['코드', '`', '`'],
            ['링크', '[', '](/home)'],
        ]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.onclick = () => {
                const start = input.selectionStart,
                    end = input.selectionEnd,
                    selected = input.value.slice(start, end) || '내용';
                input.setRangeText(prefix + selected + suffix, start, end, 'select');
                input.focus();
                input.dispatchEvent(new Event('input', { bubbles: true }));
            };
            toolbar.append(button);
        }
        const previewButton = document.createElement('button');
        previewButton.type = 'button';
        previewButton.textContent = '미리보기';
        previewButton.setAttribute('aria-pressed', 'false');
        toolbar.append(previewButton);
        const preview = document.createElement('div');
        preview.className = 'markdown-preview';
        preview.hidden = true;
        wrapper.append(preview);
        const status = document.createElement('small');
        status.setAttribute('role', 'status');
        wrapper.append(status);
        let timer,
            revision = 0;
        async function update() {
            if (preview.hidden) return;
            const current = ++revision;
            const token = input.form?.querySelector('[name="csrf_token"]')?.value || '';
            try {
                const response = await fetch('/api/markdown/preview', {
                    method: 'POST',
                    body: new URLSearchParams({ content: input.value, csrf_token: token }),
                    headers: { Accept: 'application/json' },
                });
                const result = await response.json();
                if (current !== revision) return;
                if (!response.ok || typeof result.html !== 'string')
                    throw new Error('미리보기를 불러오지 못했습니다.');
                // HTML is produced exclusively by the server's escaping Markdown renderer.
                preview.innerHTML = result.html;
                status.textContent = '';
            } catch {
                if (current === revision)
                    status.textContent = '미리보기를 불러오지 못했습니다. 로그인 상태를 확인해 주세요.';
            }
        }
        previewButton.onclick = () => {
            preview.hidden = !preview.hidden;
            previewButton.setAttribute('aria-pressed', String(!preview.hidden));
            update();
        };
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(update, 250);
        });
    });
})();
