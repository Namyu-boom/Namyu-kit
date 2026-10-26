(() => {
    const root = document.querySelector('[data-party]');
    if (!root) {
        return;
    }
    const partyId = root.dataset.party;
    const csrf = root.querySelector('[data-csrf]').value;
    const stage = root.querySelector('[data-stage]');
    const membersBox = root.querySelector('[data-members]');
    const logList = root.querySelector('[data-log]');
    const phaseBadge = root.querySelector('[data-phase]');
    const status = root.querySelector('[data-status]');
    const phaseLabels = { idle: '대기 중', ready: '출정 준비', exploring: '탐색 중', battle: '전투 중' };
    const actionLabels = { attack: '공격', defend: '방어', flee: '도주', skill: '스킬', item: '아이템' };
    const statusLabels = { ko: '쓰러짐', fled: '도주', left: '이탈' };
    let rev = -1;
    let after = 0;
    let view = null;
    let offset = 0;
    let sending = false;
    let timer = 0;
    const logQueue = [];
    let logBusy = false;
    let settledDeadline = 0;

    const h = (tag, attrs = {}, ...children) => {
        const node = document.createElement(tag);
        for (const [key, value] of Object.entries(attrs)) {
            if (value === false || value === null || value === undefined) continue;
            if (key === 'class') node.className = value;
            else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
            else node.setAttribute(key, value === true ? '' : value);
        }
        for (const child of children.flat(Infinity)) {
            if (child === null || child === undefined || child === false) continue;
            node.append(child instanceof Node ? child : document.createTextNode(String(child)));
        }
        return node;
    };
    const avatar = (name, image) =>
        h('span', { class: 'party-avatar' }, image ? h('img', { src: image, alt: '' }) : (name || '?').slice(0, 1));
    const bar = (value, max, kind) => {
        // CSP가 style 속성을 막으므로 CSSOM으로 너비를 지정한다.
        const fill = h('i');
        fill.style.width = `${max > 0 ? Math.max(0, Math.min(100, (value / max) * 100)) : 0}%`;
        return h('span', { class: `party-bar is-${kind}`, role: 'img', 'aria-label': `${value} / ${max}` }, fill);
    };
    const button = (label, action, extra = {}, attrs = {}) =>
        h('button', { type: 'button', ...attrs, onclick: () => send(action, extra) }, label);
    const say = (text, isError = false) => {
        status.textContent = text;
        status.classList.toggle('is-error', isError);
    };

    async function send(action, extra = {}) {
        if (sending) return;
        sending = true;
        const body = new FormData();
        body.append('csrf_token', csrf);
        body.append('party_id', partyId);
        body.append('action', action);
        body.append('after', String(after));
        for (const [key, value] of Object.entries(extra)) body.append(key, value);
        if (action === 'choose' && view?.battle) {
            // 서버 응답 전에 먼저 선택 완료로 표시한다.
            view.battle.myChoice = extra.choice;
            const me = view.battle.actors.find((actor) => actor.character === view.me.character);
            if (me) me.chosen = true;
            render();
        }
        try {
            const response = await fetch('/party/action', { method: 'POST', body, credentials: 'same-origin' });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || '처리하지 못했습니다.');
            say('');
            apply(data);
        } catch (error) {
            say(error.message, true);
            rev = -1;
            schedule(300);
        } finally {
            sending = false;
        }
    }

    async function poll() {
        try {
            const response = await fetch(`/party/poll?id=${encodeURIComponent(partyId)}&rev=${rev}&after=${after}`, {
                credentials: 'same-origin',
            });
            if (response.status === 200) apply(await response.json());
            else if (response.status === 403 || response.status === 404) {
                // 파티에서 빠졌거나 파티가 없어지면 폴링을 멈춘다.
                const data = await response.json().catch(() => ({}));
                say((data.error || '이 파티를 볼 수 없습니다.') + ' 새로고침해 주세요.', true);
                return;
            } else if (response.status !== 204) {
                const data = await response.json().catch(() => ({}));
                say(data.error || '연결이 불안정합니다. 다시 시도하는 중…', true);
            }
        } catch {
            say('연결이 끊겼습니다. 다시 시도하는 중…', true);
        }
        schedule();
    }

    function schedule(delay) {
        window.clearTimeout(timer);
        const wait = delay ?? (document.hidden ? 10000 : 3000);
        timer = window.setTimeout(poll, wait);
    }

    function apply(data) {
        // 먼저 보낸 폴링이 늦게 도착해 더 새 화면을 되돌리지 않게 한다.
        if (rev >= 0 && data.rev < rev) return;
        const previous = view;
        offset = data.now - Date.now() / 1000;
        rev = data.rev;
        view = data;
        for (const log of data.logs) {
            if (log.id > after) {
                after = log.id;
                logQueue.push(log);
            }
        }
        drainLogs();
        render(previous);
    }

    function drainLogs() {
        if (logBusy || logQueue.length === 0) return;
        logBusy = true;
        const log = logQueue.shift();
        const first = logList.children.length === 0;
        const item = h('li', { class: first ? '' : 'is-new' }, h('time', {}, log.time));
        for (const part of log.body.split(' / ')) item.append(h('span', {}, part));
        logList.append(item);
        logList.scrollTop = logList.scrollHeight;
        while (logList.children.length > 200) logList.firstElementChild.remove();
        window.setTimeout(() => {
            logBusy = false;
            drainLogs();
        }, first || logQueue.length > 8 ? 0 : 500);
    }

    function flash(node) {
        if (!node) return;
        node.classList.remove('is-hit');
        void node.offsetWidth;
        node.classList.add('is-hit');
    }

    function renderMembers() {
        membersBox.replaceChildren(
            ...view.members.map((member) => {
                const tags = [];
                if (member.leader) tags.push(h('b', { class: 'party-tag' }, '파티장'));
                if (view.phase === 'ready') tags.push(h('b', { class: `party-tag ${member.ready ? 'is-ok' : ''}` }, member.ready ? '✓ 준비' : '대기'));
                if (['exploring', 'battle'].includes(view.phase))
                    tags.push(h('b', { class: `party-tag ${member.participating ? 'is-ok' : ''}` }, member.participating ? '참가' : '불참'));
                return h(
                    'article',
                    { class: `party-member ${member.online ? 'is-online' : ''} ${member.character === view.me.character ? 'is-me' : ''}` },
                    avatar(member.name, member.image),
                    h(
                        'span',
                        {},
                        h('strong', {}, member.name),
                        h('small', {}, `${member.userName} · ${member.online ? '접속 중' : '자리 비움'}`),
                        h('small', { class: 'party-energy' }, `기력 ${member.resources.stamina}/${member.resources.maxStamina} · 체력 ${member.resources.hp}/${member.resources.maxHp}`),
                    ),
                    h('span', { class: 'party-tags' }, tags),
                );
            }),
        );
    }

    function renderLast() {
        const last = view.last;
        if (!last) return [];
        const lines = [];
        if (last.battle) lines.push(`${last.battle.monster} 전투 ${{ won: '승리', lost: '패배', fled: '이탈' }[last.battle.result] ?? '종료'}`);
        if (last.exploreResult) lines.push(`${last.exploreResult.name}${last.exploreResult.kind === 'investigate' ? (last.exploreResult.success ? ' 조사 성공' : ' 조사 실패') : ''}`);
        return [h('article', { class: 'party-explore-result' }, h('h3', {}, `지난 출정 · ${last.regionName}`), lines.length ? h('p', {}, lines.join(' · ')) : null)];
    }

    function renderIdle() {
        if (!view.me.isLeader) {
            return [...renderLast(), h('p', { class: 'party-wait' }, '파티장이 출정을 준비하면 이 화면에 바로 표시됩니다.')];
        }
        if (view.regions.length === 0) return [h('p', {}, '공개된 탐색 지역이 없습니다.')];
        const chapters = new Map();
        for (const region of view.regions) {
            if (!chapters.has(region.chapter)) chapters.set(region.chapter, []);
            chapters.get(region.chapter).push(h('option', { value: region.id }, region.name));
        }
        const select = h(
            'select',
            { 'aria-label': '출정 지역' },
            [...chapters].sort(([a], [b]) => (a === '') - (b === '') || a.localeCompare(b, 'ko', { numeric: true })).map(([chapter, options]) => (chapter ? h('optgroup', { label: chapter }, options) : options)),
        );
        return [
            ...renderLast(),
            h('h2', {}, '출정 준비'),
            h('p', {}, '지역을 고르고 준비를 시작하면 멤버들에게 준비 확인이 표시됩니다.'),
            h('div', { class: 'party-row' }, select, h('button', { type: 'button', onclick: () => send('open', { region_id: select.value }) }, '출정 준비')),
        ];
    }

    function renderReady() {
        const ready = view.members.filter((member) => member.ready).length;
        const nodes = [h('h2', {}, `${view.regionName} 출정 준비`), h('p', {}, `준비 완료 ${ready} / ${view.members.length}명`)];
        if (view.me.isLeader) {
            nodes.push(
                h('div', { class: 'party-row' }, button(`출발 (${ready}명)`, 'depart', {}, { class: 'is-primary' }), button('준비 취소', 'cancel')),
                h('p', { class: 'party-hint' }, '준비 완료한 멤버만 이번 출정에 참가하고 보상을 받습니다.'),
            );
        } else {
            nodes.push(h('div', { class: 'party-row' }, button(view.me.ready ? '준비 해제' : '준비 완료', 'ready', {}, { class: view.me.ready ? '' : 'is-primary' })));
        }
        if (view.me.isLeader) nodes.push(h('div', { class: 'party-row' }, button(view.me.ready ? '나는 불참 (준비 해제)' : '나도 참가 (준비 완료)', 'ready')));
        return nodes;
    }

    function renderExploring() {
        const nodes = [h('div', { class: 'party-round' }, h('h2', {}, `${view.regionName} 탐색`), h('span', { class: 'party-turns' }, `남은 턴 ${view.turnsLeft ?? '-'} / ${view.turns}`))];
        const battle = view.battle;
        if (battle && battle.result) {
            const label = { won: '승리!', lost: '패배…', fled: '전투 이탈' }[battle.result];
            nodes.push(h('p', { class: `party-result is-${battle.result}` }, `${battle.monster.name} 전투 ${label}`));
        }
        if (view.exploreResult) {
            const result = view.exploreResult;
            const rewards = [];
            if (result.reward > 0) rewards.push(`재화 ${result.reward}`);
            if (result.rewardItemName) rewards.push(`${result.rewardItemName} × ${result.rewardQuantity}`);
            const failed = result.success === false;
            nodes.push(
                h(
                    'article',
                    { class: `party-explore-result ${failed ? 'is-failed' : ''}` },
                    h('h3', {}, result.kind === 'investigate' ? `${result.name} 조사 ${failed ? '실패' : '성공'}` : result.name),
                    h('p', {}, result.text),
                    failed && result.trapDamage > 0 ? h('small', {}, `함정! 참가자 전원 체력 -${result.trapDamage}`) : null,
                    rewards.length ? h('small', {}, `참가자 각자 ${rewards.join(' · ')}`) : null,
                ),
            );
        }
        const proposal = view.proposal;
        if (proposal) {
            const card = h(
                'article',
                { class: 'party-proposal' },
                h('div', { class: 'party-round' }, h('strong', {}, `${proposal.by}의 제안 · ${proposal.label}`), h('span', { 'data-countdown': true, 'data-deadline': proposal.deadline }, '')),
                h('p', {}, `찬성 ${proposal.yes} / 필요 ${proposal.need} · 반대 ${proposal.no}`),
                h('div', { class: 'party-tags' }, proposal.voters.map((voter) => h('b', { class: `party-tag ${voter.agree ? 'is-ok' : 'is-no'}` }, `${voter.agree ? '✓' : '✕'} ${voter.name}`))),
            );
            if (view.me.participating) {
                if (proposal.mine) card.append(h('div', { class: 'party-row' }, button('제안 철회', 'withdraw')));
                else
                    card.append(
                        h(
                            'div',
                            { class: 'party-row' },
                            button('찬성', 'vote', { agree: '1' }, { class: proposal.myVote === true ? 'is-agree is-selected' : 'is-agree' }),
                            button('반대', 'vote', { agree: '0' }, { class: proposal.myVote === false ? 'is-selected' : '' }),
                        ),
                    );
            }
            nodes.push(card);
        }
        const canPropose = view.me.participating && !proposal;
        if (!view.me.participating) {
            nodes.push(h('p', { class: 'party-wait' }, '이번 출정에는 참가하지 않았어요. 진행 상황만 볼 수 있습니다.'));
        } else {
            nodes.push(
                h(
                    'div',
                    { class: 'party-row' },
                    button('탐색하자고 제안', 'propose', { kind: 'explore' }, { class: 'is-primary', disabled: !canPropose }),
                    button('귀환하자고 제안', 'propose', { kind: 'return' }, { disabled: !canPropose }),
                ),
                h('p', { class: 'party-hint' }, '탐색·조사·귀환은 참가자 과반이 찬성하면 실행됩니다. 탐색·조사는 1턴씩 쓰고, 턴을 다 쓰면 자동으로 귀환합니다.'),
            );
        }
        if (view.clues.length) {
            nodes.push(
                h('h3', {}, '조사 지점'),
                h(
                    'div',
                    { class: 'party-clues' },
                    view.clues.map((clue) => {
                        const exhausted = clue.usesLeft === 0;
                        const meta = [`성공률 ${clue.successRate}%`, clue.usesLeft === null ? '횟수 제한 없음' : `남은 횟수 ${clue.usesLeft}`];
                        if (clue.risky) meta.push('실패 시 위험');
                        return h(
                            'article',
                            { class: exhausted ? 'is-exhausted' : '' },
                            h('strong', {}, clue.name, clue.discovered ? ' ✓' : ''),
                            h('small', {}, meta.join(' · ')),
                            clue.discovered ? h('p', {}, clue.text) : null,
                            view.me.participating && !exhausted ? button('조사하자고 제안', 'propose', { kind: 'investigate', id: clue.id }, { disabled: !canPropose }) : null,
                        );
                    }),
                ),
            );
        }
        if (view.me.participating) nodes.push(h('div', { class: 'party-row' }, button('출정에서 빠지기', 'leave_run')));
        return nodes;
    }

    function renderBattle(previous) {
        const battle = view.battle;
        const me = battle.actors.find((actor) => actor.character === view.me.character);
        const monster = h(
            'div',
            { class: 'party-monster' },
            h('div', { class: 'battle-portrait' }, battle.monster.image ? h('img', { src: battle.monster.image, alt: battle.monster.name }) : h('span', { class: 'battle-portrait-fallback' }, battle.monster.name.slice(0, 1))),
            h('div', { class: 'party-monster-info' }, h('div', { class: 'battle-hplabel' }, h('b', {}, battle.monster.name), h('span', {}, `${battle.enemyHp} / ${battle.enemyMaxHp}`)), bar(battle.enemyHp, battle.enemyMaxHp, 'enemy')),
        );
        const actors = h(
            'div',
            { class: 'party-actors' },
            battle.actors.map((actor) => {
                const before = previous?.battle?.actors.find((item) => item.character === actor.character);
                const card = h(
                    'article',
                    { class: `party-actor is-${actor.status} ${actor.character === view.me.character ? 'is-me' : ''}`, 'data-actor': actor.character },
                    h('div', { class: 'party-actor-head' }, avatar(actor.name, actor.image), h('strong', {}, actor.name), h('b', { class: `party-tag ${actor.chosen ? 'is-ok' : ''}` }, statusLabels[actor.status] ?? (actor.chosen ? '✓ 선택 완료' : '고르는 중'))),
                    h('small', {}, `HP ${actor.hp} / ${actor.maxHp}`),
                    bar(actor.hp, actor.maxHp, 'hp'),
                    actor.maxMp > 0 ? bar(actor.mp, actor.maxMp, 'mp') : null,
                );
                if (before && before.hp > actor.hp) window.requestAnimationFrame(() => flash(card));
                return card;
            }),
        );
        if (previous?.battle && previous.battle.enemyHp > battle.enemyHp) window.requestAnimationFrame(() => flash(monster));
        const nodes = [h('div', { class: 'party-round' }, h('strong', {}, `${battle.round}라운드`), h('span', { 'data-countdown': true, 'data-deadline': battle.deadline }, '')), monster, actors];
        if (me && me.status === 'alive') {
            const pick = (choice, id = '') => () => send('choose', { choice, id });
            const command = (label, choice, id = '', small = '', disabled = false) =>
                h(
                    'button',
                    { type: 'button', class: `battle-cmd is-${choice} ${battle.myChoice === choice ? 'is-selected' : ''}`, disabled, onclick: pick(choice, id) },
                    h('span', {}, label),
                    small ? h('small', {}, small) : null,
                );
            nodes.push(
                h(
                    'div',
                    { class: 'battle-commands' },
                    h('p', { class: 'party-hint' }, battle.myChoice ? `선택: ${actionLabels[battle.myChoice]} · 라운드가 끝나기 전까지 바꿀 수 있어요.` : '이번 라운드 행동을 고르세요. 시간이 지나면 자동으로 방어합니다.'),
                    h('div', { class: 'battle-command-row' }, command('공격', 'attack'), command('방어', 'defend'), command('도주', 'flee', '', '보상 없음')),
                    view.skills.length
                        ? h('div', { class: 'battle-command-row' }, view.skills.map((skill) => command(skill.name, 'skill', skill.id, `마력 ${skill.manaCost} / HP ${skill.healthCost || 0} · ${skill.effect === 'heal' ? '회복' : '피해'}`, me.mp < skill.manaCost || me.hp <= (skill.healthCost || 0))))
                        : null,
                    view.items.length
                        ? h('div', { class: 'battle-command-row' }, view.items.map((item) => command(`${item.name} ×${item.quantity}`, 'item', item.id, `체력 ${item.hp >= 0 ? '+' : ''}${item.hp} · 마력 ${item.mp >= 0 ? '+' : ''}${item.mp}${item.stat && item.statEffect ? ` / ${item.stat} +${item.statEffect}` : ''}`)))
                        : null,
                ),
            );
        } else {
            nodes.push(h('p', { class: 'party-wait' }, me ? `${statusLabels[me.status]} 상태라 이번 전투에서는 행동할 수 없어요.` : '이번 전투를 관전 중입니다.'));
        }
        return nodes;
    }

    function render(previous = null) {
        if (!view) return;
        phaseBadge.textContent = phaseLabels[view.phase] ?? view.phase;
        phaseBadge.dataset.phase = view.phase;
        renderMembers();
        const renderers = { idle: renderIdle, ready: renderReady, exploring: renderExploring, battle: renderBattle };
        const focused = document.activeElement?.tagName === 'SELECT' && stage.contains(document.activeElement);
        if (focused && previous?.phase === view.phase) return;
        stage.replaceChildren(...(renderers[view.phase] ?? renderIdle)(previous));
        tick();
    }

    function tick() {
        const node = stage.querySelector('[data-countdown]');
        if (!node) return;
        const deadline = Number(node.dataset.deadline);
        const left = Math.max(0, Math.ceil(deadline - (Date.now() / 1000 + offset)));
        node.textContent = left > 0 ? `남은 시간 ${left}초` : '정산 중…';
        node.classList.toggle('is-urgent', left <= 5);
        if (left === 0 && settledDeadline !== deadline) {
            settledDeadline = deadline;
            schedule(0);
        }
    }

    window.setInterval(tick, 250);
    document.addEventListener('visibilitychange', () => schedule(document.hidden ? undefined : 0));
    document.querySelector('[data-confirm-leave]')?.addEventListener('submit', (event) => {
        if (!window.confirm('파티에서 탈퇴할까요?')) event.preventDefault();
    });
    poll();
})();
