(() => {
    const list = document.querySelector('.menu-admin-list');
    if (!list) return;
    const maxDepth = 6,
        menuLimit = 50,
        addButton = document.querySelector('[data-add-menu]');
    const cards = () => [...list.querySelectorAll('[data-menu-card]')],
        parentOf = (c) => c.querySelector('[data-parent-input]')?.value || '',
        idOf = (c) => c.dataset.menuId || '';
    const setParent = (c, v) => {
        c.dataset.parentId = v;
        c.querySelector('[data-parent-input]').value = v;
    };
    const setId = (c, v) => {
        c.dataset.menuId = v;
        c.querySelector('[data-menu-id-input]').value = v;
        const apply = c.querySelector('[data-apply]');
        if (apply) apply.name = `apply_template[${v}]`;
        const save = c.querySelector('[name="save_one"]');
        if (save) save.value = v;
    };
    const overview = document.createElement('nav');
    overview.className = 'menu-tree-overview';
    overview.setAttribute('aria-label', '현재 메뉴 구성');
    list.before(overview);
    function renderOverview() {
        const heading = document.createElement('strong');
        heading.textContent = '현재 메뉴 구성';
        const tree = document.createElement('ol');
        cards().forEach((card) => {
            const name = card.querySelector('input[name="menu_label[]"]').value.trim();
            if (!name) return;
            const item = document.createElement('li'),
                button = document.createElement('button');
            button.type = 'button';
            button.textContent = name;
            item.style.setProperty('--tree-depth', depthOf(card));
            button.addEventListener('click', () => {
                card.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
                card.querySelector('input[name="menu_label[]"]').focus({ preventScroll: true });
            });
            item.append(button);
            tree.append(item);
        });
        if (!tree.childElementCount) {
            const empty = document.createElement('li');
            empty.textContent = '메뉴를 추가하면 여기에 구성이 표시됩니다.';
            tree.append(empty);
        }
        overview.replaceChildren(heading, tree);
    }
    const depthOf = (c) => {
        let d = 0,
            p = parentOf(c),
            guard = 0;
        while (p && guard++ < menuLimit) {
            const owner = cards().find((x) => idOf(x) === p);
            if (!owner) break;
            d++;
            p = parentOf(owner);
        }
        return Math.min(d, maxDepth);
    };
    const descendantsOf = (card) => {
        const group = [card],
            start = cards().indexOf(card),
            depth = depthOf(card);
        for (let i = start + 1, all = cards(); i < all.length; i++) {
            if (depthOf(all[i]) <= depth) break;
            group.push(all[i]);
        }
        return group;
    };
    const previousSibling = (card) => {
        const all = cards(),
            index = all.indexOf(card),
            depth = depthOf(card);
        for (let i = index - 1; i >= 0; i--)
            if (depthOf(all[i]) === depth) return all[i];
            else if (depthOf(all[i]) < depth) break;
        return null;
    };
    const nextSibling = (card) => {
        const all = cards(),
            group = descendantsOf(card),
            end = all.indexOf(group[group.length - 1]),
            depth = depthOf(card);
        for (let i = end + 1; i < all.length; i++)
            if (depthOf(all[i]) === depth) return all[i];
            else if (depthOf(all[i]) < depth) break;
        return null;
    };
    const indentParent = (card) => {
        const all = cards(),
            index = all.indexOf(card),
            depth = depthOf(card);
        for (let i = index - 1; i >= 0; i--)
            if (depthOf(all[i]) === depth) return all[i];
            else if (depthOf(all[i]) < depth) break;
        return null;
    };
    const refresh = () => {
        const all = cards();
        all.forEach((card, index) => {
            const depth = depthOf(card);
            card.style.setProperty('--tree-depth', depth);
            card.classList.toggle('is-child', depth > 0);
            card.classList.toggle('is-root', depth === 0);
            card.querySelector('.menu-card-number span').textContent = String(index + 1);
            card.querySelector('[data-tree="up"]').disabled = !previousSibling(card);
            card.querySelector('[data-tree="down"]').disabled = !nextSibling(card);
            card.querySelector('[data-tree="indent"]').disabled =
                !indentParent(card) || Math.max(...descendantsOf(card).map(depthOf)) >= maxDepth;
            card.querySelector('[data-tree="outdent"]').disabled = depth === 0;
        });
        if (addButton) addButton.disabled = all.length >= menuLimit;
        renderOverview();
    };
    const filterTemplates = (card, reset = false) => {
        const feature = card.querySelector('[data-feature]').value,
            template = card.querySelector('[data-template]');
        [...template.options].forEach((option, index) => {
            if (index === 0) return;
            option.hidden = feature !== '' && option.dataset.feature !== feature;
            option.disabled = option.hidden;
        });
        if (reset && feature !== '' && template.selectedOptions[0]?.dataset.feature !== feature) template.value = '';
        template.disabled = false;
    };
    const update = (card, autoPath = false) => {
        const destination = card.querySelector('[data-destination]'),
            feature = card.querySelector('[data-feature]'),
            template = card.querySelector('[data-template]'),
            apply = card.querySelector('[data-apply]'),
            help = card.querySelector('[data-template-help]'),
            preview = card.querySelector('[data-template-preview]'),
            name = card.querySelector('input[name="menu_label[]"]');
        const selected = template.selectedOptions[0];
        if (selected?.dataset.feature && feature.value !== selected.dataset.feature)
            feature.value = selected.dataset.feature;
        filterTemplates(card);
        if (autoPath && selected?.dataset.path) destination.value = selected.dataset.path;
        card.classList.toggle('is-empty', name.value.trim() === '' && !feature.value && !template.value);
        apply.disabled = !template.value;
        if (template.value && !card.querySelector('.template-status:not(.is-empty)')) apply.checked = true;
        if (apply.disabled) apply.checked = false;
        if (template.value) {
            preview.href = `/preview/template/${encodeURIComponent(template.value)}`;
            preview.hidden = false;
            help.textContent =
                '템플릿을 고르면 기능과 메뉴 주소가 자동으로 맞춰집니다. 저장하면 이 메뉴 전용 편집본이 연결됩니다.';
        } else {
            preview.removeAttribute('href');
            preview.hidden = true;
            help.textContent = '템플릿을 바로 선택하거나, 기능으로 좁혀서 고를 수 있습니다.';
        }
        help.classList.add('visible');
    };
    const move = (card, before) => {
        descendantsOf(card).forEach((item) => list.insertBefore(item, before));
    };
    const clearCard = (card) => {
        const feature = card.querySelector('[data-feature]'),
            template = card.querySelector('[data-template]');
        card.querySelector('input[name="menu_label[]"]').value = '';
        card.querySelector('[data-destination]').value = '';
        feature.value = '';
        template.value = '';
        card.querySelector('select[name="visibility[]"]').value = 'all';
        card.querySelector('[data-apply]').checked = false;
        setParent(card, '');
        filterTemplates(card, true);
        update(card);
        refresh();
    };
    const bind = (card) => {
        if (card.dataset.bound) return;
        card.dataset.bound = '1';
        const choice = card.querySelector('.template-choice');
        if (choice && !choice.parentElement.classList.contains('menu-template-details')) {
            const details = document.createElement('details'),
                summary = document.createElement('summary');
            details.className = 'menu-template-details';
            summary.textContent = '\ud15c\ud50c\ub9bf \uc5f0\uacb0';
            details.open = true;
            choice.before(details);
            details.append(summary, choice);
        }
        const feature = card.querySelector('[data-feature]'),
            template = card.querySelector('[data-template]');
        feature.addEventListener('change', () => {
            filterTemplates(card, true);
            update(card);
        });
        template.addEventListener('change', () => update(card, true));
        card.querySelectorAll('input,select').forEach((control) => {
            if (control !== feature && control !== template) control.addEventListener('change', () => update(card));
        });
        card.querySelector('input[name="menu_label[]"]').addEventListener('input', () => {
            update(card);
            renderOverview();
        });
        card.querySelector('[data-clear-menu]').addEventListener('click', () => clearCard(card));
        card.querySelectorAll('[data-tree]').forEach((button) =>
            button.addEventListener('click', () => {
                const action = button.dataset.tree;
                if (action === 'indent') {
                    const candidate = indentParent(card);
                    if (candidate && Math.max(...descendantsOf(card).map(depthOf)) < maxDepth)
                        setParent(card, idOf(candidate));
                } else if (action === 'outdent') {
                    const parent = cards().find((x) => idOf(x) === parentOf(card));
                    if (parent) {
                        const afterParent = descendantsOf(parent).at(-1)?.nextSibling || null;
                        move(card, afterParent);
                        setParent(card, parentOf(parent));
                    }
                } else if (action === 'up') {
                    const previous = previousSibling(card);
                    if (previous) move(card, previous);
                } else if (action === 'down') {
                    const next = nextSibling(card);
                    if (next) move(card, descendantsOf(next).at(-1)?.nextSibling || null);
                }
                refresh();
            }),
        );
        filterTemplates(card);
        update(card);
    };
    const makeBlank = () => {
        const all = cards(),
            source =
                all.find((card) => card.classList.contains('is-empty')) ||
                all[all.length - 1] ||
                document.querySelector('#blank-menu-card')?.content.firstElementChild;
        if (!source || all.length >= menuLimit) return;
        const clone = source.cloneNode(true),
            id = `menu-new-${Date.now()}-${all.length + 1}`;
        clone.dataset.bound = '';
        clone.querySelector('.menu-template-details')?.setAttribute('open', '');
        setId(clone, id);
        setParent(clone, '');
        clone.querySelectorAll('input,select').forEach((control) => {
            if (control.type === 'checkbox') control.checked = false;
            else if (control.tagName === 'SELECT') control.selectedIndex = 0;
            else if (control.name !== 'menu_id[]' && control.name !== 'parent_id[]') control.value = '';
        });
        clone.querySelectorAll('.template-actions a[href]').forEach((link) => {
            if (!link.hasAttribute('data-template-preview')) link.remove();
        });
        const status = clone.querySelector('.template-status');
        if (status) {
            status.className = 'template-status is-empty';
            status.innerHTML = '<span>미연결</span><strong>기능과 템플릿을 선택하세요.</strong>';
        }
        list.appendChild(clone);
        bind(clone);
        refresh();
        clone.querySelector('input[name="menu_label[]"]')?.focus();
    };
    cards().forEach(bind);
    addButton?.addEventListener('click', makeBlank);
    refresh();
})();
