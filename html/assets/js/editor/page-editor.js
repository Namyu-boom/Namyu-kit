(() => {
    const root = document.querySelector('#page-editor');
    if (!root) return;

    const canvas = document.querySelector('#editor-canvas');
    const frame = document.querySelector('.canvas-frame');
    const stage = document.createElement('div');
    stage.className = 'canvas-stage';
    canvas.before(stage);
    stage.append(canvas);
    const layerList = document.querySelector('#layer-list');
    const props = document.querySelector('#block-properties');
    const emptyProps = document.querySelector('#empty-properties');
    const saveState = document.querySelector('#save-state');
    const toolbar = document.querySelector('.workspace-toolbar');
    const actions = document.querySelector('.editor-actions');
    const library = document.querySelector('.editor-library');
    const pageKey = root.dataset.pageKey || 'home';
    const boardTemplate = /^board-/.test(root.dataset.templateSource || pageKey);
    const sitePages = parseJson(root.dataset.pages, {});
    let doc = normalizeDoc(parseJson(root.dataset.document, {}));
    const commonDoc = normalizeDoc(parseJson(root.dataset.commonDocument, {}));
    let showCommonPreview = false,
        previewEffects = false;
    let selected = null,
        viewport = 'desktop',
        zoom = 0.62,
        clipboard = null;
    let selection = new Set(),
        snapEnabled = true;
    let blockSequence = 0;
    let dragState = null,
        resizeState = null,
        panState = null,
        uploadTarget = null,
        suppressClick = false,
        dirtyTimer = 0,
        autoSaveTimer = 0,
        saveInFlight = false,
        autoSavePending = false,
        spacePressed = false;
    let history = [JSON.stringify(doc)],
        historyIndex = 0;
    let lastSavedDocument = JSON.stringify(doc),
        savePromise = null;
    if (parseJson(root.dataset.document, {}).mode === 'flow') lastSavedDocument = root.dataset.document;
    const uploadTokens = new Map();
    let imagePreviewURL = '';

    const fields = {
        content: document.querySelector('#prop-content'),
        x: document.querySelector('#prop-x'),
        y: document.querySelector('#prop-y'),
        width: document.querySelector('#prop-width'),
        height: document.querySelector('#prop-height'),
        zIndex: document.querySelector('#prop-z'),
        locked: document.querySelector('#prop-locked'),
        fontSize: document.querySelector('#prop-font-size'),
        radius: document.querySelector('#prop-radius'),
        color: document.querySelector('#prop-color'),
        background: document.querySelector('#prop-background'),
        backgroundEnabled: document.querySelector('#prop-background-enabled'),
    };

    const lineHeightInput = addInput(
        fields.fontSize.closest('label'),
        '줄 간격',
        'prop-line-height',
        'number',
        '',
    );
    lineHeightInput.min = '1';
    lineHeightInput.max = '10000';
    lineHeightInput.step = '0.1';
    fields.lineHeight = lineHeightInput;
    const letterSpacingInput = addInput(
        lineHeightInput.closest('label'),
        '자간',
        'prop-letter-spacing',
        'number',
        '',
    );
    letterSpacingInput.min = '-20';
    letterSpacingInput.max = '100';
    letterSpacingInput.step = '0.1';
    fields.letterSpacing = letterSpacingInput;
    const alignSelect = addSelect(letterSpacingInput.closest('label'), '텍스트 정렬', [
        ['left', '왼쪽'],
        ['center', '가운데'],
        ['right', '오른쪽'],
        ['justify', '양쪽'],
    ]);
    alignSelect.id = 'prop-text-align';
    const visibilitySelect = addSelect(fields.content.closest('label'), '표시 대상', [
        ['all', '모두'],
        ['guest', '비로그인'],
        ['member', '로그인 회원'],
        ['admin', '관리자'],
        ['owner', '사이트 소유자'],
        ['hidden', '숨김'],
    ]);
    visibilitySelect.id = 'prop-visibility';
    const hiddenInput = addInput(
        fields.locked.closest('label'),
        '현재 기기에서 숨김',
        'prop-hidden',
        'checkbox',
        '',
    );
    alignSelect.onchange = () => {
        const b = getBlock();
        if (b && !b.locked) {
            b.style.textAlign = alignSelect.value;
            if (b.token && doc.tokens[b.token]) doc.tokens[b.token].style.textAlign = alignSelect.value;
            snapshot();
            render();
        }
    };
    visibilitySelect.onchange = () => {
        const b = getBlock();
        if (b && !b.locked) {
            b.visibility = visibilitySelect.value;
            snapshot();
            render();
        }
    };
    hiddenInput.onchange = () => {
        const b = getBlock();
        if (b && !b.locked && viewport !== 'desktop') {
            getLayout(b).hidden = hiddenInput.checked;
            snapshot();
            render();
        }
    };

    const linkInput = addInput(
        fields.content.closest('label'),
        '링크 주소',
        'prop-link',
        'text',
        '/home 또는 외부 주소',
    );
    const pageSelect = addSelect(linkInput.closest('label'), '페이지 연결', pageOptions());
    const fontSelect = addSelect(pageSelect.closest('label'), '글꼴', [
        ['body', '본문'],
        ['ui', '화면용'],
        ['display', '제목용'],
        ['noto-sans', 'Noto Sans KR'],
        ['noto-serif', 'Noto Serif KR'],
        ['gowun-dodum', 'Gowun Dodum'],
        ['gowun-batang', 'Gowun Batang'],
        ['jua', 'Jua'],
        ['black-han', 'Black Han Sans'],
    ]);
    const imageUploadRow = document.createElement('div');
    const runningCode = new Set();
    const codePanel = document.createElement('div');
    codePanel.className = 'code-editor-panel';
    const codeFields = {};
    const codeLimitNote = document.createElement('small');
    codeLimitNote.textContent = '각 입력은 최대 16KB입니다. 한글은 글자당 여러 바이트를 사용합니다. jQuery 4.0.0은 블록 안에 내장되어 있습니다.';
    codePanel.append(codeLimitNote);
    for (const key of ['html', 'css', 'js']) {
        const label = document.createElement('label');
        label.textContent = key.toUpperCase();
        const input = document.createElement('textarea');
        input.rows = key === 'html' ? 7 : 5;
        input.maxLength = 16384;
        input.spellcheck = false;
        input.dataset.codeField = key;
        input.setAttribute('aria-label', `코드 블록 ${key.toUpperCase()}`);
        input.oninput = () => {
            const block = getBlock();
            if (block?.type !== 'code') return;
            block.code[key] = input.value;
            runningCode.delete(block.id);
            const oldFrame = canvas.querySelector(`[data-id="${block.id}"] iframe`);
            if (oldFrame) oldFrame.replaceWith(createCodeFrame(block));
            saveState.textContent = '수정됨';
            scheduleAutoSave();
        };
        input.onchange = () => snapshot();
        codeFields[key] = input;
        label.append(input);
        codePanel.append(label);
    }
    const codeActions = document.createElement('div');
    codeActions.className = 'code-actions';
    for (const [run, title] of [[true, '실행 미리보기'], [false, '실행 중지']]) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = title;
        button.dataset.codeRun = String(run);
        button.onclick = () => {
            const block = getBlock();
            if (block?.type !== 'code') return;
            run ? runningCode.add(block.id) : runningCode.delete(block.id);
            canvas.querySelector(`[data-id="${block.id}"] iframe`)?.replaceWith(createCodeFrame(block));
        };
        codeActions.append(button);
    }
    codePanel.append(codeActions);
    fields.content.closest('label').after(codePanel);
    fontSelect.dataset.fontPreview = '';
    for (const option of fontSelect.options) option.className = `font-${option.value}`;
    function previewSelectedFont() {
        fontSelect.className = `font-${fontSelect.value}`;
    }
    previewSelectedFont();
    const fitHeightButton = document.createElement('button');
    fitHeightButton.type = 'button';
    fitHeightButton.textContent = '내용에 높이 맞춤';
    fitHeightButton.dataset.fitHeight = '';
    document.querySelector('#canvas-height').closest('label').after(fitHeightButton);
    fitHeightButton.onclick = () => {
        const bottom = Math.max(0, ...doc.blocks.map((block) => {
            const layout = getLayout(block);
            return layout.hidden ? 0 : layout.y + layout.height;
        }));
        (viewport === 'desktop' ? doc.canvas : doc[viewport]).height = Math.max(480, Math.ceil(bottom));
        snapshot();
        render();
    };
    imageUploadRow.className = 'image-upload-control';
    imageUploadRow.innerHTML =
        '<button type="button">이미지 파일 선택</button><small>PNG, JPEG, WebP, GIF · 최대 100MB</small>';
    const imagePreview = document.createElement('img');
    imagePreview.className = 'image-upload-preview';
    imagePreview.hidden = true;
    imagePreview.alt = '이미지 미리보기';
    imageUploadRow.append(imagePreview);
    fontSelect.closest('label').after(imageUploadRow);
    const borderEnabled = document.createElement('input');
    borderEnabled.type = 'checkbox';
    const borderLabel = document.createElement('label');
    borderLabel.append(borderEnabled, document.createTextNode(' 테두리 사용'));
    fields.backgroundEnabled.closest('label').after(borderLabel);
    const borderGrid = document.createElement('div');
    borderGrid.className = 'property-grid';
    borderGrid.innerHTML =
        '<label>테두리 두께<input id="prop-border-width" type="number" min="0" max="30"></label><label>테두리 색상<input id="prop-border-color" type="color"></label>';
    borderLabel.after(borderGrid);
    const borderWidth = borderGrid.querySelector('#prop-border-width');
    const borderColor = borderGrid.querySelector('#prop-border-color');
    const effectPanel = document.createElement('section');
    effectPanel.className = 'effect-properties';
    effectPanel.innerHTML =
        '<h3>블록 효과</h3><label>나타나기<select data-block-effect></select></label><label>재생 시간<input type="number" min="100" max="30000" data-effect-duration></label><label>시작 지연<input type="number" min="0" max="30000" data-effect-delay></label><label>이동 거리<input type="number" min="0" max="500" data-effect-distance></label><label><input type="checkbox" data-effect-repeat>반복 재생</label><h3>마우스를 올렸을 때</h3><label>효과<select data-block-hover></select></label><label>전환 시간<input type="number" min="50" max="5000" data-hover-duration></label><label>이동·빛나기 거리<input type="number" min="0" max="100" data-hover-distance></label><label>글자색<input type="color" data-hover-color></label><label>배경색<input type="color" data-hover-background></label>';
    const effectPreviewButton = document.createElement('button');
    effectPreviewButton.type = 'button';
    effectPreviewButton.textContent = '블록 효과 미리보기';
    effectPreviewButton.setAttribute('aria-pressed', 'false');
    effectPreviewButton.onclick = () => {
        previewEffects = !previewEffects;
        effectPreviewButton.setAttribute('aria-pressed', String(previewEffects));
        render();
    };
    effectPanel.append(effectPreviewButton);
    borderGrid.after(effectPanel);
    const effectInputs = Object.fromEntries(
        [
            'block-effect',
            'effect-duration',
            'effect-delay',
            'effect-distance',
            'effect-repeat',
            'block-hover',
            'hover-duration',
            'hover-distance',
            'hover-color',
            'hover-background',
        ].map((key) => [key, effectPanel.querySelector(`[data-${key}]`)]),
    );
    for (const [key, values] of [
        [
            'block-effect',
            [
                ['none', '없음'],
                ['fade', '서서히 나타남'],
                ['slide-up', '아래에서 나타남'],
                ['slide-down', '위에서 나타남'],
                ['slide-left', '오른쪽에서 나타남'],
                ['slide-right', '왼쪽에서 나타남'],
                ['float', '두둥실'],
                ['pulse', '크기 변화'],
            ],
        ],
        [
            'block-hover',
            [
                ['none', '없음'],
                ['lift', '위로 이동'],
                ['scale', '확대'],
                ['rotate', '기울이기'],
                ['glow', '빛나기'],
                ['color', '색상 변경'],
            ],
        ],
    ]) {
        for (const [value, label] of values) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            effectInputs[key].append(option);
        }
    }
    for (const [key, input] of Object.entries(effectInputs)) {
        const update = () => {
            const block = getBlock();
            if (!block) return;
            const target = key.startsWith('hover') || key === 'block-hover' ? block.hover : block.effect;
            const property = key.startsWith('block-') ? 'name' : key.split('-')[1];
            if (property === 'repeat') target.iteration = input.checked ? 'infinite' : 'once';
            else target[property] = input.type === 'number' ? Number(input.value) : input.value;
            snapshot();
            render();
        };
        input.addEventListener(
            input.type === 'number' || input.type === 'color' ? 'input' : 'change',
            update,
        );
    }
    const canvasEffects = document.createElement('section');
    canvasEffects.className = 'canvas-effects-settings';
    canvasEffects.innerHTML =
        '<h2>배경 효과</h2><label>효과<select data-canvas-effect><option value="none">없음</option><option value="rain">비</option><option value="snow">눈</option></select></label><label>속도<input type="number" min="1" max="10" step="0.1" data-canvas-speed></label><label>불투명도<input type="number" min="0" max="100" data-canvas-opacity></label><label>배경색<input type="color" data-canvas-background></label><label>배경 이미지<span class="canvas-bg-row"><button type="button" data-canvas-bg-upload>이미지 선택</button><button type="button" data-canvas-bg-clear hidden>제거</button></span></label>';
    const rainOptions = document.createElement('div');
    rainOptions.className = 'rain-options';
    rainOptions.innerHTML =
        '<label><input type="checkbox" data-rain-splat>물 튀김</label><label><input type="checkbox" data-rain-back-row>뒤쪽 빗줄기</label>';
    canvasEffects.append(rainOptions);
    for (const [key, selector] of [
        ['rainSplat', '[data-rain-splat]'],
        ['rainBackRow', '[data-rain-back-row]'],
    ])
        rainOptions.querySelector(selector).addEventListener('change', (event) => {
            doc.canvas[key] = event.target.checked;
            snapshot();
            render();
        });
    library.append(canvasEffects);
    const canvasInputs = {
        effect: canvasEffects.querySelector('[data-canvas-effect]'),
        effectSpeed: canvasEffects.querySelector('[data-canvas-speed]'),
        effectOpacity: canvasEffects.querySelector('[data-canvas-opacity]'),
        background: canvasEffects.querySelector('[data-canvas-background]'),
    };
    for (const [key, input] of Object.entries(canvasInputs))
        input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', () => {
            doc.canvas[key] = input.type === 'number' ? Number(input.value) : input.value;
            snapshot();
            render();
        });
    const uploadInput = document.createElement('input');
    uploadInput.type = 'file';
    uploadInput.accept = 'image/png,image/jpeg,image/webp,image/gif';
    uploadInput.hidden = true;
    document.body.append(uploadInput);
    imageUploadRow.querySelector('button').onclick = () => {
        const block = getBlock();
        if (block?.type === 'image' && !block.locked) {
            uploadTarget = block;
            uploadInput.click();
        }
    };
    const bgUploadInput = document.createElement('input');
    bgUploadInput.type = 'file';
    bgUploadInput.accept = 'image/png,image/jpeg,image/webp,image/gif';
    bgUploadInput.hidden = true;
    document.body.append(bgUploadInput);
    canvasEffects.querySelector('[data-canvas-bg-upload]').onclick = () => bgUploadInput.click();
    canvasEffects.querySelector('[data-canvas-bg-clear]').onclick = () => {
        doc.canvas.backgroundImage = '';
        snapshot();
        render();
    };
    bgUploadInput.onchange = () => {
        const file = bgUploadInput.files?.[0];
        bgUploadInput.value = '';
        if (file) uploadCanvasBackground(file);
    };

    const propertyTabs = window.NamyuEditorTools.installTabs(props, effectPanel);
    installChrome();
    installAdvancedTools();
    bind();
    installNumericControls();
    installColorControls();
    render();
    requestAnimationFrame(fitZoom);
    if (lastSavedDocument !== JSON.stringify(doc)) {
        saveState.textContent = '저장 전';
        scheduleAutoSave();
    }

    function parseJson(value, fallback) {
        return window.NamyuEditorModel.parseJson(value, fallback);
    }
    function finite(value, fallback) {
        return window.NamyuEditorModel.finite(value, fallback);
    }
    function normalizeDoc(value) {
        return window.NamyuEditorModel.normalizeDoc(value, pageKey);
    }
    function normalizeBlock(block, index = 0) {
        return window.NamyuEditorModel.normalizeBlock(block, index);
    }

    function installChrome() {
        const picker = root.querySelector('.page-picker');
        if (picker) {
            const searchLabel = document.createElement('label'),
                search = document.createElement('input'),
                count = document.createElement('small');
            searchLabel.className = 'page-picker-search';
            search.type = 'search';
            search.placeholder = '화면 이름으로 찾기';
            search.setAttribute('aria-label', '편집 화면 검색');
            count.className = 'page-picker-count';
            count.setAttribute('role', 'status');
            searchLabel.append(search);
            picker.before(searchLabel);
            picker.after(count);
            search.addEventListener('input', () => {
                const query = search.value.trim().toLocaleLowerCase('ko-KR');
                let matches = 0;
                [...picker.options].forEach((option) => {
                    const match = option.textContent.toLocaleLowerCase('ko-KR').includes(query);
                    option.hidden = !match && option.value !== pageKey;
                    option.disabled = !match && option.value !== pageKey;
                    if (match) matches++;
                });
                picker.querySelectorAll('optgroup').forEach((group) => {
                    group.hidden = [...group.children].every((option) => option.hidden);
                });
                count.textContent = query
                    ? matches
                        ? `${matches}개 화면`
                        : '일치하는 화면이 없습니다.'
                    : '';
            });
        }
        const commonToggle = document.querySelector('#canvas-hide-common');
        if (commonToggle && pageKey === 'common-header') {
            commonToggle.checked = false;
            commonToggle.disabled = true;
            commonToggle.closest('label')?.setAttribute('hidden', '');
        }
        const zoomWrap = document.createElement('div');
        zoomWrap.className = 'preview-controls';
        zoomWrap.innerHTML =
            '<button type="button" data-zoom="out" title="축소">-</button><output></output><button type="button" data-zoom="in" title="확대">+</button><button type="button" data-zoom="fit">화면에 맞춤</button>';
        toolbar.prepend(zoomWrap);
        const commonPreviewButton = document.createElement('button');
        commonPreviewButton.type = 'button';
        commonPreviewButton.textContent = '공통 요소 미리보기';
        commonPreviewButton.setAttribute('aria-pressed', 'false');
        commonPreviewButton.hidden = pageKey === 'common-header';
        commonPreviewButton.onclick = () => {
            showCommonPreview = !showCommonPreview;
            commonPreviewButton.setAttribute('aria-pressed', String(showCommonPreview));
            render();
        };
        toolbar.append(commonPreviewButton);
        const propertyToggle = document.createElement('button');
        propertyToggle.type = 'button';
        propertyToggle.textContent = '속성 패널';
        propertyToggle.dataset.propertyToggle = '';
        document.querySelector('.editor-properties').id = 'editor-property-panel';
        propertyToggle.setAttribute('aria-controls', 'editor-property-panel');
        propertyToggle.setAttribute('aria-expanded', 'false');
        propertyToggle.onclick = () =>
            propertyToggle.setAttribute('aria-expanded', String(root.classList.toggle('properties-open')));
        toolbar.append(propertyToggle);
        zoomWrap.querySelector('[data-zoom="out"]').onclick = () => setZoom(zoom - 0.1);
        zoomWrap.querySelector('[data-zoom="in"]').onclick = () => setZoom(zoom + 0.1);
        zoomWrap.querySelector('[data-zoom="fit"]').onclick = fitZoom;

        const viewWrap = document.createElement('div');
        viewWrap.className = 'viewport-controls';
        viewWrap.innerHTML =
            '<button type="button" data-view="desktop">PC</button><button type="button" data-view="tablet">태블릿</button><button type="button" data-view="mobile">모바일</button>';
        actions.prepend(viewWrap);
        viewWrap.querySelector('[data-view="desktop"]').onclick = () => {
            viewport = 'desktop';
            selected = null;
            fitZoom();
            render();
        };
        viewWrap.querySelector('[data-view="tablet"]').onclick = () => {
            viewport = 'tablet';
            doc.tablet.enabled = true;
            doc.blocks.forEach(ensureTabletLayout);
            selected = null;
            snapshot();
            fitZoom();
            render();
        };
        viewWrap.querySelector('[data-view="mobile"]').onclick = () => {
            viewport = 'mobile';
            doc.mobile.enabled = true;
            doc.blocks.forEach(ensureMobileLayout);
            selected = null;
            snapshot();
            fitZoom();
            render();
        };

        const meta = sitePages[pageKey] || {};
        const isTemplate =
            ['template', 'menu-template'].includes(meta.kind) || (meta.path || '').includes('{');
        const path =
            pageKey === 'common-header'
                ? '/home'
                : isTemplate
                  ? `/preview/template/${encodeURIComponent(pageKey)}`
                  : meta.path || '/home';
        const preview = document.createElement('a');
        preview.className = 'header-settings-link';
        preview.textContent = isTemplate
            ? '템플릿 미리보기'
            : pageKey === 'common-header'
              ? '홈에서 공통 요소 보기'
              : '공개 화면 보기';
        preview.href = `/preview/draft/${encodeURIComponent(pageKey)}`;
        preview.textContent = '초안 미리보기';
        preview.target = '_blank';
        preview.rel = 'noopener';
        preview.addEventListener('click', async (event) => {
            event.preventDefault();
            const popup = window.open('about:blank', '_blank');
            if (popup) popup.opener = null;
            if (await save()) {
                if (popup) popup.location.replace(preview.href);
                else window.location.assign(preview.href);
            } else popup?.close();
        });
        toolbar.append(preview);

        const headerLink = document.createElement('a');
        headerLink.href = '/admin/pages/?page=common-header';
        headerLink.className = 'template-path';
        headerLink.textContent = '공통 요소 편집';
        const menuLink = document.createElement('a');
        menuLink.href = '/admin/menus';
        menuLink.className = 'template-path';
        menuLink.textContent = '사이트 메뉴 관리';
        const help = document.createElement('p');
        help.className = 'image-drop-help';
        help.textContent =
            '이미지 블록을 다시 누르거나 캔버스에 이미지 파일을 끌어 놓으면 첨부할 수 있습니다.';
        const seo = document.createElement('section');
        seo.className = 'editor-seo';
        seo.innerHTML =
            '<h2>검색·공유 정보</h2><label>페이지 제목<input maxlength="80" data-seo="title"></label><label>페이지 설명<textarea maxlength="160" rows="3" data-seo="description"></textarea></label>';
        const seoTitle = seo.querySelector('[data-seo="title"]'),
            seoDescription = seo.querySelector('[data-seo="description"]');
        seoTitle.value = doc.seo.title || '';
        seoDescription.value = doc.seo.description || '';
        seoTitle.addEventListener('input', () => {
            doc.seo.title = seoTitle.value;
            scheduleSnapshot();
        });
        seoDescription.addEventListener('input', () => {
            doc.seo.description = seoDescription.value;
            scheduleSnapshot();
        });
        library.append(headerLink, menuLink, help, seo);
    }

    function bind() {
        const configureNumber = (input) => {
            const ranges = {'canvas-width':[720,2560], 'canvas-height':[viewport==='mobile'?400:480,20000], 'prop-x':[0,size().width], 'prop-y':[0,size().height], 'prop-width':[getBlock()?.type==='image'?1:40,10000], 'prop-height':[getBlock()?.type==='image'?1:20,20000]};
            if (ranges[input.id]) [input.min,input.max]=ranges[input.id].map(String);
        };
        root.addEventListener('focusin',(event)=>{
            const input=event.target;
            if(input.type!=='number')return;
            configureNumber(input);
            if(input.value!==''&&Number.isFinite(Number(input.value))&&input.validity.valid)input.dataset.lastValidNumber=input.value;
        });
        const validateNumber = (event) => {
            const input=event.target;
            if(input.type!=='number')return;
            configureNumber(input);
            if(input.value!==''&&Number.isFinite(Number(input.value))&&input.validity.valid){input.dataset.lastValidNumber=input.value;return;}
            event.stopImmediatePropagation();
            if(event.type==='change'){
                saveState.textContent=`숫자 범위를 확인해 주세요 (${input.min||'제한 없음'} ~ ${input.max||'제한 없음'}).`;
                input.reportValidity();
                input.value=input.dataset.lastValidNumber??input.min??'0';
            }
        };
        root.addEventListener('input',validateNumber,true);
        root.addEventListener('change',validateNumber,true);
        root.querySelector('.page-picker')?.addEventListener('change', switchPage);
        frame.addEventListener('pointerdown', startPan);
        frame.addEventListener(
            'wheel',
            (event) => {
                if (event.shiftKey) {
                    event.preventDefault();
                    frame.scrollLeft += event.deltaY || event.deltaX;
                }
            },
            { passive: false },
        );
        document.addEventListener('keydown', (event) => {
            if (event.code === 'Space' && !event.target.closest('input,textarea,select,button,a,[contenteditable]')) {
                spacePressed = true;
                event.preventDefault();
            }
        });
        document.addEventListener('keyup', (event) => {
            if (event.code === 'Space') spacePressed = false;
        });
        window.addEventListener('blur', () => {
            spacePressed = false;
            endPan();
        });
        window.addEventListener('pagehide', () => {
            if (imagePreviewURL) URL.revokeObjectURL(imagePreviewURL);
        });
        document.querySelector('#layout-mode').onchange = (e) => {
            doc.mode = e.target.value === 'grid' ? 'grid' : 'free';
            snapshot();
            render();
        };
        document.querySelector('#canvas-width').onchange = (e) => {
            doc.canvas.width = Math.max(720, Math.min(2560, Number(e.target.value) || 1920));
            snapshot();
            render();
        };
        document.querySelector('#canvas-height').onchange = (e) => {
            (viewport === 'desktop' ? doc.canvas : doc[viewport]).height = Math.max(
                480,
                Number(e.target.value) || 1080,
            );
            snapshot();
            render();
        };
        document.querySelector('#canvas-overflow').onchange = (e) => {
            doc.canvas.overflow = e.target.checked ? 'visible' : 'hidden';
            snapshot();
            render();
        };
        document.querySelector('#canvas-hide-common').onchange = (e) => {
            doc.canvas.hideCommon = e.target.checked;
            snapshot();
            render();
        };
        fields.locked.onchange = () => {
            const b = getBlock();
            if (!b) return;
            b.locked = fields.locked.checked;
            snapshot();
            render();
        };
        root.querySelectorAll('[data-add]').forEach(
            (button) =>
                (button.onclick = () => addBlock(button.dataset.add || 'text', button.dataset.content || '')),
        );
        root.querySelector('[data-action="delete"]').onclick = deleteSelected;
        root.querySelector('[data-action="undo"]').onclick = undo;
        root.querySelector('[data-action="redo"]').onclick = redo;
        root.querySelector('[data-action="save"]').onclick = async () => {
            if (saveInFlight && !(await savePromise)) return;
            await save(false, false);
        };
        root.querySelector('[data-action="publish"]').onclick = async () => {
            if (saveInFlight && !(await savePromise)) return;
            await save(false, true);
        };
        window.addEventListener('beforeunload', (event) => {
            if (lastSavedDocument !== JSON.stringify(doc)) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        Object.entries(fields).forEach(([key, input]) => {
            if (!input || key === 'backgroundEnabled') return;
            input.addEventListener(key === 'content' ? 'input' : 'change', () =>
                applyField(key, input.value, key === 'content'),
            );
            if (
                [
                    'width',
                    'height',
                    'x',
                    'y',
                    'fontSize',
                    'lineHeight',
                    'letterSpacing',
                    'radius',
                    'color',
                    'background',
                ].includes(key)
            )
                input.addEventListener('input', () => applyField(key, input.value, true));
        });
        fields.backgroundEnabled.onchange = () => {
            const b = getBlock();
            if (!b) return;
            b.style.background = fields.backgroundEnabled.checked ? fields.background.value : 'transparent';
            if (b.token && doc.tokens[b.token]) doc.tokens[b.token].style.background = b.style.background;
            snapshot();
            render();
        };
        borderEnabled.onchange = () => {
            const b = getBlock();
            if (!b) return;
            b.style.borderWidth = borderEnabled.checked ? Math.max(1, Number(borderWidth.value) || 1) : 0;
            if (b.token && doc.tokens[b.token]) doc.tokens[b.token].style.borderWidth = b.style.borderWidth;
            snapshot();
            render();
        };
        borderWidth.oninput = () => applyField('borderWidth', borderWidth.value, true);
        borderColor.oninput = () => applyField('borderColor', borderColor.value, true);
        borderWidth.onchange = () => applyField('borderWidth', borderWidth.value);
        borderColor.onchange = () => applyField('borderColor', borderColor.value);
        linkInput.onchange = () => applyField('link', linkInput.value);
        pageSelect.onchange = () => {
            if (pageSelect.value) {
                linkInput.value = pageSelect.value;
                applyField('link', pageSelect.value);
            }
        };
        fontSelect.onchange = () => {
            previewSelectedFont();
            const b = getBlock();
            if (!b) return;
            b.style.fontFamily = fontSelect.value;
            if (b.token && doc.tokens[b.token]) doc.tokens[b.token].style.fontFamily = fontSelect.value;
            snapshot();
            render();
        };
        uploadInput.onchange = () => {
            const file = uploadInput.files?.[0],
                target = uploadTarget || getBlock();
            uploadInput.value = '';
            uploadTarget = null;
            if (file && target?.type === 'image') uploadImage(target, file);
        };
        canvas.onclick = (e) => {
            if (e.target === canvas) {
                selected = null;
                render();
            }
        };
        canvas.ondragover = (e) => {
            e.preventDefault();
            canvas.classList.add('is-drop-target');
        };
        canvas.ondragleave = (e) => {
            if (e.target === canvas) canvas.classList.remove('is-drop-target');
        };
        canvas.ondrop = (e) => {
            e.preventDefault();
            canvas.classList.remove('is-drop-target');
            const file = [...(e.dataTransfer?.files || [])].find((item) => item.type.startsWith('image/'));
            if (!file) return;
            const dropEl = e.target.closest?.('[data-id]');
            const dropped = dropEl ? doc.blocks.find((x) => x.id === dropEl.dataset.id) : null;
            let b = dropped && dropped.type === 'image' && !dropped.locked ? dropped : null;
            if (!b) {
                b = addBlock('image', '');
                const rect = canvas.getBoundingClientRect(),
                    layout = getLayout(b);
                layout.x = Math.max(0, Math.round((e.clientX - rect.left) / zoom - 150));
                layout.y = Math.max(0, Math.round((e.clientY - rect.top) / zoom - 100));
            }
            uploadImage(b, file);
        };
        document.onkeydown = handleKeys;
        window.addEventListener('resize', debounce(fitZoom, 150));
    }

    function addInput(after, labelText, id, type, placeholder) {
        const label = document.createElement('label'),
            input = document.createElement('input');
        label.textContent = labelText;
        input.id = id;
        input.type = type;
        input.placeholder = placeholder;
        label.append(input);
        after.after(label);
        return input;
    }
    function addSelect(after, labelText, options) {
        const label = document.createElement('label'),
            select = document.createElement('select');
        label.textContent = labelText;
        options.forEach(([value, text]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            select.append(option);
        });
        label.append(select);
        after.after(label);
        return select;
    }
    function pageOptions() {
        const options = [['', '연결할 페이지 선택']];
        Object.values(sitePages)
            .filter((page) => page.path?.startsWith('/') && !page.path.includes('{'))
            .forEach((page) => options.push([page.path, `${page.label} - ${page.path}`]));
        return options;
    }
    function desktopWidth() {
        return Math.max(720, Math.min(2560, Number(doc.canvas.width) || 1920));
    }
    function desktopHeight() {
        return Math.max(480, Number(doc.canvas.height) || 1080);
    }
    function size() {
        if (viewport === 'mobile') return { width: 390, height: Number(doc.mobile.height) || 1080 };
        if (viewport === 'tablet') return { width: 1024, height: Number(doc.tablet.height) || 1080 };
        return { width: desktopWidth(), height: desktopHeight() };
    }
    function getBlock() {
        return doc.blocks.find((block) => block.id === selected) || null;
    }
    function getLayout(block) {
        if (viewport === 'mobile' || viewport === 'tablet') {
            const layout = viewport === 'mobile' ? ensureMobileLayout(block) : ensureTabletLayout(block);
            layout.fontSize ??= Math.max(
                14,
                Math.round((block.style.fontSize * size().width) / desktopWidth()),
            );
            layout.lineHeight ??= (layout.fontSize * block.style.lineHeight) / block.style.fontSize;
            layout.letterSpacing ??= (block.style.letterSpacing * size().width) / desktopWidth();
            return layout;
        }
        return block;
    }
    function selectBlock(block, additive = false) {
        if (!additive) selection.clear();
        if (additive && selection.has(block.id)) selection.delete(block.id);
        else {
            selection.add(block.id);
            if (!additive && block.groupId)
                doc.blocks.filter((b) => b.groupId === block.groupId).forEach((b) => selection.add(b.id));
        }
        selected = selection.has(block.id) ? block.id : [...selection].pop() || null;
    }
    function selectedBlocks() {
        return doc.blocks.filter((b) => (selection.has(b.id) || b.id === selected) && !b.locked);
    }
    function installAdvancedTools() {
        const tools = document.createElement('div');
        tools.className = 'selection-tools';
        tools.innerHTML =
            '<button type="button" data-group>그룹</button><button type="button" data-ungroup>그룹 해제</button><button type="button" data-align="left">왼쪽 정렬</button><button type="button" data-align="top">위 정렬</button><button type="button" data-align="horizontal">가로 간격</button><button type="button" data-align="vertical">세로 간격</button><label><input type="checkbox" data-snap checked>스냅</label>';
        toolbar.append(tools);
        tools.querySelector('[data-snap]').onchange = (e) => (snapEnabled = e.target.checked);
        tools.querySelector('[data-group]').onclick = () => {
            const blocks = selectedBlocks();
            if (blocks.length < 2) return;
            const id = 'group-' + Date.now();
            blocks.forEach((b) => (b.groupId = id));
            snapshot();
            render();
        };
        tools.querySelector('[data-ungroup]').onclick = () => {
            selectedBlocks().forEach((b) => (b.groupId = ''));
            snapshot();
            render();
        };
        tools.querySelectorAll('[data-align]').forEach(
            (button) =>
                (button.onclick = () => {
                    const blocks = selectedBlocks(),
                        layouts = blocks.map(getLayout);
                    if (layouts.length < 2 || doc.mode === 'grid') return;
                    const box = window.NamyuEditorTools.bounds(layouts),
                        direction = button.dataset.align;
                    if (direction === 'left' || direction === 'top')
                        layouts.forEach(
                            (l) =>
                                (l[direction === 'left' ? 'x' : 'y'] = direction === 'left' ? box.x : box.y),
                        );
                    else if (layouts.length > 2) {
                        const axis = direction === 'horizontal' ? 'x' : 'y',
                            dimension = axis === 'x' ? 'width' : 'height';
                        layouts.sort((a, b) => a[axis] - b[axis]);
                        const span = layouts.at(-1)[axis] + layouts.at(-1)[dimension] - layouts[0][axis];
                        const gap =
                            (span - layouts.reduce((sum, l) => sum + l[dimension], 0)) / (layouts.length - 1);
                        let position = layouts[0][axis];
                        layouts.forEach((l) => {
                            l[axis] = Math.round(position);
                            position += l[dimension] + gap;
                        });
                    }
                    snapshot();
                    render();
                }),
        );
        const grid = document.createElement('section');
        grid.className = 'editor-grid-settings';
        grid.innerHTML =
            '<h2>그리드</h2><label>열 수<input type="number" data-grid-columns min="1" max="12"></label><label>간격<input type="number" data-grid-gap min="0" max="200"></label><label>행 높이<input type="number" data-grid-height min="40" max="2000"></label>';
        library.append(grid);
        grid.querySelectorAll('input').forEach(
            (input) =>
                (input.onchange = () => {
                    const key = input.hasAttribute('data-grid-columns')
                        ? viewport === 'mobile'
                            ? 'mobileColumns'
                            : viewport === 'tablet'
                              ? 'tabletColumns'
                              : 'columns'
                        : input.hasAttribute('data-grid-gap')
                          ? 'gap'
                          : 'rowHeight';
                    doc.grid[key] = Math.max(
                        Number(input.min),
                        Math.min(Number(input.max), Number(input.value) || Number(input.min)),
                    );
                    snapshot();
                    render();
                }),
        );
        const tokens = document.createElement('section');
        tokens.className = 'editor-token-settings';
        tokens.innerHTML =
            '<h3>스타일 토큰</h3><label>토큰<select data-token><option value="">개별 스타일</option></select></label><label>토큰 이름<input data-token-name maxlength="40" placeholder="예: 본문, 강조 버튼"></label><button type="button" data-token-save>현재 스타일로 토큰 저장</button><small>같은 토큰을 사용하는 블록에 함께 적용됩니다.</small>';
        propertyTabs.panels.design.append(tokens);
        const placeholders = document.createElement('section');
        placeholders.className = 'editor-token-settings';
        const heading = document.createElement('h3');
        heading.textContent = '내용 토큰';
        placeholders.append(heading);
        for (const [key, label] of [
            ['site.name', '사이트 이름'],
            ['site.description', '사이트 소개'],
            ['member.name', '회원 이름'],
            ['character.name', '캐릭터 이름'],
            ['character.stage', '성장 단계'],
        ]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.onclick = () => {
                const b = getBlock();
                if (b && !b.locked) {
                    b.content += '{{' + key + '}}';
                    snapshot();
                    render();
                }
            };
            placeholders.append(button);
        }
        propertyTabs.panels.content.append(placeholders);
        tokens.querySelector('[data-token]').onchange = (e) => {
            const b = getBlock();
            if (b && !b.locked) {
                if (b.token && doc.tokens[b.token]) b.style = { ...b.style, ...doc.tokens[b.token].style };
                b.token = e.target.value;
                snapshot();
                render();
            }
        };
        tokens.querySelector('[data-token-save]').onclick = () => {
            const b = getBlock(),
                name = tokens.querySelector('[data-token-name]').value.trim();
            if (!b || b.locked || !name) return;
            const id = b.token || 'token-' + Date.now();
            doc.tokens[id] = { label: name, style: { ...b.style, ...(doc.tokens[b.token]?.style || {}) } };
            b.token = id;
            snapshot();
            render();
        };
    }
    function ensureMobileLayout(block) {
        if (!doc.mobile.blocks[block.id])
            doc.mobile.blocks[block.id] = {
                x: Math.round((block.x * 390) / desktopWidth()),
                y: Math.round((block.y * (Number(doc.mobile.height) || 1080)) / desktopHeight()),
                width: Math.max(20, Math.round((block.width * 390) / desktopWidth())),
                height: Math.max(
                    20,
                    Math.round((block.height * (Number(doc.mobile.height) || 1080)) / desktopHeight()),
                ),
                hidden: false,
            };
        return doc.mobile.blocks[block.id];
    }
    function ensureTabletLayout(block) {
        if (!doc.tablet.blocks[block.id])
            doc.tablet.blocks[block.id] = {
                x: Math.round((block.x * 1024) / desktopWidth()),
                y: Math.round((block.y * (Number(doc.tablet.height) || 1080)) / desktopHeight()),
                width: Math.max(20, Math.round((block.width * 1024) / desktopWidth())),
                height: Math.max(
                    20,
                    Math.round((block.height * (Number(doc.tablet.height) || 1080)) / desktopHeight()),
                ),
                hidden: false,
            };
        return doc.tablet.blocks[block.id];
    }

    function render() {
        if (!selected) selection.clear();
        selection = new Set([...selection].filter((id) => doc.blocks.some((b) => b.id === id)));
        const s = size();
        canvas.replaceChildren();
        canvas.className = `editor-canvas${doc.mode === 'flow' ? ' flow-mode' : ''}${viewport === 'mobile' ? ' mobile-canvas' : ''}${viewport === 'tablet' ? ' tablet-canvas' : ''}`;
        Object.assign(canvas.style, {
            width: `${s.width}px`,
            height: `${s.height}px`,
            minHeight: `${s.height}px`,
            background: doc.canvas.background || '#f0e9f5',
            backgroundImage: doc.canvas.backgroundImage ? `url("${doc.canvas.backgroundImage}")` : 'none',
            backgroundSize: 'cover',
            backgroundPosition: 'center',
            overflow: doc.canvas.overflow || 'hidden',
            transform: `scale(${zoom})`,
            transformOrigin: 'top left',
        });
        const scaledWidth = s.width * zoom;
        const padding = 48;
        stage.style.width = `${Math.max(frame.clientWidth, scaledWidth + padding * 2)}px`;
        stage.style.height = `${s.height * zoom + padding * 2}px`;
        canvas.style.left = `${padding + Math.max(0, (frame.clientWidth - scaledWidth - padding * 2) / 2)}px`;
        canvas.style.top = `${padding}px`;
        canvas.style.translate = 'none';
        frame.style.setProperty('--canvas-zoom', zoom);
        frame.style.setProperty('--canvas-width', `${s.width}px`);
        frame.style.setProperty('--canvas-height', `${s.height}px`);
        document.querySelector('#layout-mode').value = doc.mode;
        document.querySelector('#canvas-overflow').checked = doc.canvas.overflow === 'visible';
        document.querySelector('#canvas-hide-common').checked = doc.canvas.hideCommon === true;
        document.querySelector('#canvas-width').value = s.width;
        document.querySelector('#canvas-width').disabled = viewport !== 'desktop';
        document.querySelector('#canvas-height').value = s.height;
        document.querySelector('#canvas-size-label').textContent = `${s.width} × ${s.height} 기준`;
        document
            .querySelectorAll('[data-view]')
            .forEach((button) => button.classList.toggle('active', button.dataset.view === viewport));
        document.querySelector('.preview-controls output').value = `${Math.round(zoom * 100)}%`;
        [...doc.blocks].sort((a, b) => a.zIndex - b.zIndex).forEach(renderBlock);
        if (doc.mode === 'grid') {
            const columns =
                doc.grid[
                    viewport === 'mobile'
                        ? 'mobileColumns'
                        : viewport === 'tablet'
                          ? 'tabletColumns'
                          : 'columns'
                ];
            Object.assign(canvas.style, {
                display: 'grid',
                gridTemplateColumns: `repeat(${columns},minmax(0,1fr))`,
                gap: `${doc.grid.gap}px`,
                gridAutoRows: `minmax(${doc.grid.rowHeight}px,auto)`,
                alignContent: 'start',
                height: 'auto',
            });
            canvas.querySelectorAll(':scope > .canvas-block').forEach((el) =>
                Object.assign(el.style, {
                    position: 'relative',
                    left: 'auto',
                    top: 'auto',
                    width: '100%',
                    height: 'auto',
                    minHeight: `${doc.grid.rowHeight}px`,
                }),
            );
        } else canvas.style.display = 'block';
        if (doc.mode === 'grid' || doc.mode === 'flow') {
            canvas.style.height = 'auto';
            canvas.style.minHeight = '0';
            const contentHeight = canvas.offsetHeight;
            stage.style.height = `${contentHeight * zoom + padding * 2}px`;
            frame.style.setProperty('--canvas-height', `${contentHeight}px`);
        }
        fitHeightButton.disabled = doc.mode === 'grid' || doc.mode === 'flow';
        root.querySelector('[data-grid-columns]').value =
            doc.grid[
                viewport === 'mobile' ? 'mobileColumns' : viewport === 'tablet' ? 'tabletColumns' : 'columns'
            ];
        root.querySelector('[data-grid-gap]').value = doc.grid.gap;
        root.querySelector('[data-grid-height]').value = doc.grid.rowHeight;
        renderCommonPreview();
        for (const [key, input] of Object.entries(canvasInputs))
            input.value =
                doc.canvas[key] ??
                { effect: 'none', effectSpeed: 5, effectOpacity: 55, background: '#ffffff' }[key];
        canvasEffects.querySelector('[data-canvas-bg-clear]').hidden = !doc.canvas.backgroundImage;
        rainOptions.hidden = doc.canvas.effect !== 'rain';
        rainOptions.querySelector('[data-rain-splat]').checked = doc.canvas.rainSplat !== false;
        rainOptions.querySelector('[data-rain-back-row]').checked = doc.canvas.rainBackRow !== false;
        window.NamyuWeather?.render(
            canvas,
            doc.canvas.effect || 'none',
            doc.canvas.effectSpeed || 5,
            (doc.canvas.effectOpacity ?? 55) / 100,
            { splat: doc.canvas.rainSplat !== false, backRow: doc.canvas.rainBackRow !== false },
        );
        renderLayers();
        renderProps();
        syncNumericControls();
        syncColorControls();
    }
    function renderCommonPreview() {
        if (
            !showCommonPreview ||
            pageKey === 'common-header' ||
            doc.canvas.hideCommon === true ||
            root.dataset.commonEnabled === '0'
        )
            return;
        const layer = document.createElement('div');
        layer.className = 'common-preview-layer';
        layer.style.width = `${commonDoc.canvas.width}px`;
        layer.style.height = `${commonDoc.canvas.height}px`;
        layer.style.transformOrigin = 'top left';
        layer.style.transform = `scale(${size().width / commonDoc.canvas.width})`;
        const badge = document.createElement('span');
        badge.className = 'common-preview-badge';
        badge.textContent = '공통 표시 요소 · 잠김';
        layer.append(badge);
        [...commonDoc.blocks]
            .sort((a, b) => a.zIndex - b.zIndex)
            .forEach((block) => {
                const el = document.createElement('div');
                el.dataset.id = block.id;
                el.className = `canvas-block type-${block.type} font-${block.style.fontFamily || 'body'}`;
                Object.assign(el.style, {
                    left: `${block.x}px`,
                    top: `${block.y}px`,
                    width: `${block.width}px`,
                    height: `${block.height}px`,
                    zIndex: String(block.zIndex),
                    fontSize: `${block.style.fontSize}px`,
                    lineHeight: `${block.style.lineHeight}px`,
                    letterSpacing: `${block.style.letterSpacing}px`,
                    color: block.style.color,
                    background: block.style.background,
                    borderRadius: `${block.style.borderRadius}px`,
                    border: `${block.style.borderWidth || 0}px solid ${block.style.borderColor || '#ded3e4'}`,
                });
                if (block.type === 'code') el.append(createCodeFrame(block));
                else if (block.type === 'image' && block.source) {
                    const image = document.createElement('img');
                    image.src = block.source;
                    image.alt = block.content || '';
                    el.append(image);
                } else if (block.type === 'navigation') el.innerHTML = root.dataset.menuHtml || '<ul></ul>';
                else {
                    const text = document.createElement('span');
                    text.className = 'block-content';
                    text.textContent =
                        block.type === 'image'
                            ? '이미지'
                            : block.type === 'navigation'
                              ? '공통 메뉴'
                              : block.content || (block.type === 'shape' ? '' : labelFor(block.type));
                    el.append(text);
                }
                layer.append(el);
            });
        canvas.append(layer);
    }
    function renderBlock(block) {
        const layout = getLayout(block);
        if (layout.hidden && block.id !== selected) return;
        const effectiveStyle = { ...block.style, ...(doc.tokens[block.token]?.style || {}) };
        const el = document.createElement('div');
        el.className = `canvas-block type-${block.type} font-${effectiveStyle.fontFamily || 'body'} effect-${previewEffects ? block.effect.name || 'none' : 'none'} hover-${previewEffects ? block.hover.name || 'none' : 'none'}${block.effect.iteration === 'infinite' ? ' effect-infinite' : ''}${block.id === selected ? ' selected' : ''}${block.locked ? ' is-locked' : ''}`;
        el.dataset.id = block.id;
        el.classList.toggle('selected', selection.has(block.id) || block.id === selected);
        if (layout.hidden || block.visibility === 'hidden') el.classList.add('editor-hidden-block');
        const viewportWidth = viewport === 'mobile' ? 390 : viewport === 'tablet' ? 1024 : desktopWidth();
        Object.assign(el.style, {
            left: `${layout.x}px`,
            top: `${layout.y}px`,
            width: `${layout.width}px`,
            height: `${layout.height}px`,
            zIndex: String(block.zIndex),
            fontSize: `${viewport === 'desktop' ? effectiveStyle.fontSize : layout.fontSize}px`,
            lineHeight: `${viewport === 'desktop' ? effectiveStyle.lineHeight : layout.lineHeight}px`,
            letterSpacing: `${viewport === 'desktop' ? effectiveStyle.letterSpacing : layout.letterSpacing}px`,
            padding: `${(12 * viewportWidth) / desktopWidth()}px`,
            color: effectiveStyle.color,
            textAlign: effectiveStyle.textAlign || 'left',
            background: effectiveStyle.background,
            borderRadius: `${effectiveStyle.borderRadius}px`,
            border: `${effectiveStyle.borderWidth || 0}px solid ${effectiveStyle.borderColor || '#ded3e4'}`,
        });
        el.style.setProperty('--effect-distance', `${block.effect.distance ?? 30}px`);
        el.style.animationDuration = `${block.effect.duration ?? 700}ms`;
        el.style.animationDelay = `${block.effect.delay ?? 0}ms`;
        el.style.setProperty('--hover-distance', `${block.hover.distance ?? 8}px`);
        el.style.setProperty('--hover-duration', `${block.hover.duration ?? 220}ms`);
        el.style.setProperty('--hover-color', block.hover.color || '#ffffff');
        el.style.setProperty('--hover-background', block.hover.background || '#816d8e');
        if (block.link) el.dataset.linked = '1';
        if (isBoardRegion(block)) {
            el.classList.add('is-board-region');
            const preview = document.createElement('div');
            preview.className = 'board-region-preview';
            const title = document.createElement('strong');
            title.textContent = '게시글 영역';
            const hint = document.createElement('p');
            hint.textContent = '이 영역을 끌어 이동하거나 모서리로 크기를 조절하세요.';
            preview.append(title, hint);
            const detail = (root.dataset.templateSource || pageKey) === 'board-detail';
            const write = (root.dataset.templateSource || pageKey) === 'board-write';
            for (const label of (detail ? ['게시글 제목 · 작성자 · 작성일', '게시글 본문과 첨부파일', '댓글과 게시글 관리'] : write ? ['제목 입력', '본문 작성 · 첨부파일', '등록 · 취소'] : ['게시판 검색 · 글쓰기', '게시글 목록', '페이지 이동'])) {
                const row = document.createElement('div');
                row.className = 'board-region-preview-row';
                row.textContent = label;
                preview.append(row);
            }
            el.append(preview);
        }
        else if (block.type === 'code') el.append(createCodeFrame(block));
        else if (block.type === 'image' && block.source) {
            const img = document.createElement('img');
            img.src = block.source;
            img.alt = block.content || '';
            img.onload = () => {
                if (
                    !img.naturalWidth ||
                    !img.naturalHeight ||
                    !doc.blocks.includes(block) ||
                    block.naturalWidth > 0
                )
                    return;
                block.naturalWidth = img.naturalWidth;
                block.naturalHeight = img.naturalHeight;
                for (const target of [block, doc.mobile.blocks[block.id], doc.tablet.blocks[block.id]])
                    if (target)
                        target.height = Math.max(
                            1,
                            Math.round((target.width * img.naturalHeight) / img.naturalWidth),
                        );
                snapshot();
                render();
            };
            el.append(img);
        } else if (block.type === 'navigation') el.innerHTML = root.dataset.menuHtml || '<ul></ul>';
        else {
            const text = document.createElement('span');
            text.className = 'block-content';
            text.textContent =
                block.type === 'image'
                    ? '누르거나 파일을 끌어 이미지 첨부'
                    : block.type === 'navigation'
                      ? '공통 메뉴'
                      : block.content || (block.type === 'shape' ? '' : labelFor(block.type));
            el.append(text);
        }
        if (block.id === selected && doc.mode === 'free' && !block.locked) {
            const h = document.createElement('span');
            h.className = 'resize-handle';
            h.title = '크기 조절';
            h.onpointerdown = startResize;
            el.append(h);
        }
        el.tabIndex = 0;
        el.onpointerdown = startDrag;
        el.ondblclick = (e) => {
            if (e.target.isContentEditable) return;
            selectBlock(block, e.shiftKey || e.ctrlKey || e.metaKey);
            if (block.type === 'image' && !block.locked) {
                uploadTarget = block;
                uploadInput.click();
            } else if (!block.locked && ['text', 'button', 'card', 'shape'].includes(block.type)) {
                render();
                beginInlineEdit(block);
                return;
            }
            render();
        };
        el.onclick = (e) => {
            e.stopPropagation();
            if (e.target.isContentEditable) return;
            e.preventDefault();
            if (suppressClick && suppressClick.id === block.id && Date.now() < suppressClick.until) {
                suppressClick = false;
                return;
            }
            if (e.shiftKey || e.ctrlKey || e.metaKey) {
                selectBlock(block, true);
                render();
                return;
            }
            if (!selection.has(block.id)) selectBlock(block);
            else selected = block.id;
            render();
        };
        canvas.append(el);
    }
    function beginInlineEdit(block) {
        const text = canvas.querySelector(`[data-id="${block.id}"] .block-content`);
        if (!text) return;
        const original = block.content || '';
        text.textContent = original;
        text.contentEditable = 'plaintext-only';
        text.setAttribute('role', 'textbox');
        text.setAttribute('aria-label', '캔버스 텍스트 편집');
        text.setAttribute('aria-multiline', 'true');
        text.closest('.canvas-block').classList.add('is-editing-text');
        text.oninput = () => {
            block.content = text.innerText.replace(/\r\n/g, '\n');
            fields.content.value = block.content;
            saveState.textContent = '수정됨';
            scheduleAutoSave();
        };
        text.onkeydown = (event) => {
            if (event.key === 'Escape' && !event.isComposing) {
                event.preventDefault();
                text.blur();
                canvas.querySelector(`[data-id="${block.id}"]`)?.focus();
            }
        };
        text.onblur = () => {
            text.removeAttribute('contenteditable');
            text.closest('.canvas-block')?.classList.remove('is-editing-text');
            if (block.content !== original) snapshot();
        };
        text.focus();
        const range = document.createRange();
        range.selectNodeContents(text);
        range.collapse(false);
        const caret = window.getSelection();
        caret.removeAllRanges();
        caret.addRange(range);
    }
    function createCodeFrame(block) {
        const iframe = document.createElement('iframe');
        iframe.className = 'namyu-code-frame';
        iframe.title = '격리된 코드 블록';
        iframe.setAttribute('sandbox', 'allow-scripts');
        iframe.setAttribute('credentialless', '');
        iframe.referrerPolicy = 'no-referrer';
        iframe.setAttribute('allow', "camera 'none'; microphone 'none'; geolocation 'none'; fullscreen 'none'; clipboard-read 'none'; clipboard-write 'none'");
        const execute = runningCode.has(block.id);
        iframe.src = '/code-frame#' + encodeURIComponent(JSON.stringify({...block.code, execute}));
        iframe.classList.toggle('is-running', execute);
        return iframe;
    }
    function isBoardRegion(block) {
        return block.type === 'board-region' || (boardTemplate && block.id === 'template-content');
    }
    function renderLayers() {
        layerList.replaceChildren();
        const ordered = [...doc.blocks].sort((a, b) => b.zIndex - a.zIndex);
        ordered.forEach((block, index) => {
            const li = document.createElement('li');
            li.className = 'layer-row';
            li.draggable = true;
            li.dataset.layerId = block.id;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'layer-select' + (block.id === selected ? ' active' : '');
            const thumb = document.createElement('span');
            thumb.className = 'layer-thumbnail';
            if (block.type === 'image' && block.source) {
                const image = document.createElement('img');
                image.src = block.source;
                image.alt = '';
                image.draggable = false;
                thumb.append(image);
            } else {
                thumb.textContent =
                    {
                        text: 'T',
                        card: '□',
                        button: '↗',
                        shape: '●',
                        navigation: '☰',
                        board: '≡',
                        'board-region': '▤',
                        profile: '○',
                        calendar: '▦',
                    }[block.type] || '□';
                thumb.style.background = block.style.background;
            }
            const name = document.createElement('span');
            name.className = 'layer-name';
            name.textContent = summary(block);
            name.title = block.content || labelFor(block.type);
            button.append(thumb, name);
            button.onclick = (event) => {
                selectBlock(block, event.shiftKey || event.ctrlKey || event.metaKey);
                render();
            };
            const controls = document.createElement('span');
            controls.className = 'layer-order-controls';
            const position = document.createElement('input');
            position.type = 'number';
            position.min = '-100';
            position.max = '1000';
            position.value = block.zIndex;
            position.title = '앞뒤 순서';
            position.setAttribute('aria-label', `${summary(block)} 앞뒤 순서`);
            position.onchange = () => {
                block.zIndex = Math.max(-100, Math.min(1000, Math.round(Number(position.value) || 0)));
                snapshot();
                render();
            };
            for (const [delta, label, symbol] of [
                [-1, '앞으로', '↑'],
                [1, '뒤로', '↓'],
            ]) {
                const move = document.createElement('button');
                move.type = 'button';
                move.textContent = symbol;
                move.title = label;
                move.setAttribute('aria-label', `${summary(block)} ${label}`);
                move.disabled = index + delta < 0 || index + delta >= ordered.length;
                move.onclick = () => reorderLayers(block.id, ordered[index + delta].id);
                controls.append(move);
            }
            controls.prepend(position);
            li.append(button, controls);
            li.ondragstart = (event) => {
                if (event.target.closest('input')) {
                    event.preventDefault();
                    return;
                }
                event.dataTransfer.setData('text/plain', block.id);
                event.dataTransfer.effectAllowed = 'move';
            };
            li.ondragover = (event) => {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            };
            li.ondrop = (event) => {
                event.preventDefault();
                event.stopPropagation();
                reorderLayers(event.dataTransfer.getData('text/plain'), block.id);
            };
            layerList.append(li);
        });
    }
    function reorderLayers(fromId, toId) {
        const ordered = [...doc.blocks].sort((a, b) => b.zIndex - a.zIndex),
            from = ordered.findIndex((block) => block.id === fromId),
            to = ordered.findIndex((block) => block.id === toId);
        if (from < 0 || to < 0 || from === to) return;
        const [block] = ordered.splice(from, 1);
        ordered.splice(to, 0, block);
        ordered.forEach((entry, index) => {
            entry.zIndex = ordered.length - index;
        });
        selected = fromId;
        snapshot();
        render();
    }
    function renderProps() {
        const b = getBlock();
        props.hidden = !b;
        emptyProps.hidden = Boolean(b);
        if (!b) return;
        alignSelect.value = b.style.textAlign || 'left';
        visibilitySelect.value = b.visibility || 'all';
        hiddenInput.disabled = viewport === 'desktop';
        hiddenInput.checked = viewport !== 'desktop' && getLayout(b).hidden === true;
        const tokenPicker = root.querySelector('[data-token]');
        tokenPicker.replaceChildren();
        for (const [id, label] of [
            ['', '개별 스타일'],
            ...Object.entries(doc.tokens).map(([id, token]) => [id, token.label]),
        ]) {
            const option = document.createElement('option');
            option.value = id;
            option.textContent = label;
            tokenPicker.append(option);
        }
        tokenPicker.value = b.token || '';
        const l = getLayout(b);
        if (document.activeElement !== fields.content) fields.content.value = b.content;
        fields.x.value = l.x;
        fields.y.value = l.y;
        fields.width.value = l.width;
        fields.height.value = l.height;
        fields.zIndex.value = b.zIndex;
        fields.locked.checked = b.locked === true;
        fields.fontSize.value = viewport === 'desktop' ? b.style.fontSize : l.fontSize;
        fields.lineHeight.value = viewport === 'desktop' ? b.style.lineHeight : l.lineHeight;
        fields.letterSpacing.value = viewport === 'desktop' ? b.style.letterSpacing : l.letterSpacing;
        fields.radius.value = b.style.borderRadius;
        fields.color.value = b.style.color;
        fields.background.value = b.style.background === 'transparent' ? '#ffffff' : b.style.background;
        fields.backgroundEnabled.checked = b.style.background !== 'transparent';
        fields.background.disabled = !fields.backgroundEnabled.checked;
        borderEnabled.checked = (b.style.borderWidth || 0) > 0;
        borderWidth.value = b.style.borderWidth || 0;
        borderWidth.disabled = !borderEnabled.checked;
        borderColor.value = b.style.borderColor || '#ded3e4';
        borderColor.disabled = !borderEnabled.checked;
        const isImage = b.type === 'image';
        const isCode = b.type === 'code';
        const isRegion = isBoardRegion(b);
        codePanel.hidden = !isCode;
        fields.content.closest('label').hidden = isCode || isRegion;
        if (isCode) for (const key of ['html', 'css', 'js']) codeFields[key].value = b.code[key];
        imagePreview.hidden = !isImage || !b.source;
        if (isImage && b.source) imagePreview.src = b.source;
        for (const field of [
            fields.fontSize,
            fields.lineHeight,
            fields.letterSpacing,
            fields.color,
            fields.background,
            fields.radius,
            fields.backgroundEnabled,
        ])
            field.closest('label').hidden = isImage;
        borderLabel.hidden = isImage;
        borderGrid.hidden = isImage;
        fields.content.closest('label').firstChild.textContent = isImage ? '대체 텍스트' : '내용';
        linkInput.closest('label').hidden = isImage || isCode || isRegion;
        pageSelect.closest('label').hidden = isImage || isCode || isRegion;
        imageUploadRow.hidden = !isImage;
        linkInput.value = b.link || '';
        pageSelect.value = [...pageSelect.options].some((option) => option.value === b.link) ? b.link : '';
        fontSelect.value = b.style.fontFamily || 'body';
        previewSelectedFont();
        fontSelect.closest('label').hidden = isImage;
        for (const [key, input] of Object.entries(effectInputs)) {
            const source = key.startsWith('hover') || key === 'block-hover' ? b.hover : b.effect;
            const property = key.startsWith('block-') ? 'name' : key.split('-')[1];
            if (property === 'repeat') input.checked = source.iteration === 'infinite';
            else
                input.value =
                    source[property] ??
                    {
                        name: 'none',
                        duration: 220,
                        delay: 0,
                        distance: 8,
                        color: '#ffffff',
                        background: '#816d8e',
                    }[property];
        }
        syncNumericControls();
        syncColorControls();
    }
    function installNumericControls() {
        root.querySelectorAll('input[type="number"]').forEach((input) => {
            for (const node of [...input.closest('label').childNodes])
                if (node.nodeType === 3 && node.textContent.trim() === 'px') node.remove();
            const row = document.createElement('span');
            row.className = 'numeric-control';
            const slider = document.createElement('input');
            slider.type = 'range';
            slider.className = 'numeric-slider';
            slider.setAttribute(
                'aria-label',
                `${input.closest('label')?.textContent.trim() || input.id} 조절`,
            );
            const unit = document.createElement('span');
            unit.className = 'numeric-unit';
            unit.textContent = input.hasAttribute('data-grid-columns')
                ? '열'
                : input.id === 'prop-z'
                  ? ''
                  : input.hasAttribute('data-canvas-opacity')
                    ? '%'
                    : input.hasAttribute('data-canvas-speed')
                      ? ''
                      : [...input.attributes].some(
                              (attribute) =>
                                  attribute.name.endsWith('duration') || attribute.name.endsWith('delay'),
                          )
                        ? 'ms'
                        : 'px';
            input.before(row);
            row.append(slider, input, unit);
            slider.addEventListener('input', () => {
                input.value = slider.value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
            slider.addEventListener('change', () =>
                input.dispatchEvent(new Event('change', { bubbles: true })),
            );
            input.addEventListener('input', syncNumericControls);
            input.addEventListener('change', syncNumericControls);
            input.addEventListener('focus', () => input.select());
        });
        syncNumericControls();
    }
    function installColorControls() {
        root.querySelectorAll('input[type="color"]').forEach((input) => {
            const row = document.createElement('span');
            row.className = 'color-control';
            const text = document.createElement('input');
            text.type = 'text';
            text.maxLength = 7;
            text.setAttribute('aria-label', '색상 코드');
            text.placeholder = '#ffffff';
            input.before(row);
            row.append(input, text);
            const normalize = (raw) => {
                let v = String(raw).trim().toLowerCase();
                if (v !== '' && v[0] !== '#') v = '#' + v;
                if (/^#[0-9a-f]{3}$/.test(v)) {
                    v =
                        '#' +
                        v
                            .slice(1)
                            .split('')
                            .map((c) => c + c)
                            .join('');
                }
                return /^#[0-9a-f]{6}$/.test(v) ? v : null;
            };
            text.addEventListener('input', () => {
                const v = normalize(text.value);
                if (v) {
                    input.value = v;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            const commit = () => {
                const v = normalize(text.value);
                if (v) {
                    input.value = v;
                    text.value = v;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    text.value = input.value;
                }
            };
            text.addEventListener('change', commit);
            text.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    commit();
                }
            });
            input.addEventListener('input', syncColorControls);
        });
        syncColorControls();
    }
    function syncColorControls() {
        root.querySelectorAll('.color-control').forEach((row) => {
            const color = row.querySelector('input[type="color"]'),
                text = row.querySelector('input[type="text"]');
            if (document.activeElement !== text) {
                text.value = color.value;
            }
            text.disabled = color.disabled;
        });
    }
    function syncNumericControls() {
        root.querySelectorAll('.numeric-control').forEach((row) => {
            const input = row.querySelector('input[type="number"]'),
                slider = row.querySelector('input[type="range"]');
            const value = Number(input.value) || 0;
            slider.min = ['prop-x', 'prop-y'].includes(input.id)
                ? '0'
                : input.min || (input.id === 'prop-z' ? '-100' : '0');
            slider.max =
                input.id === 'prop-x'
                    ? String(size().width)
                    : input.id === 'prop-y'
                      ? String(size().height)
                      : input.max ||
                        String(
                            Math.max(
                                input.id.includes('height') || input.id.includes('width') ? 3000 : 300,
                                Math.ceil(value * 1.5),
                            ),
                        );
            slider.step = input.step || '1';
            slider.disabled = input.disabled;
            slider.value = input.value;
        });
    }
    function addBlock(type, content = '') {
        if (type === 'board-region') {
            const existing = doc.blocks.find(isBoardRegion);
            if (existing) { selectBlock(existing); render(); return existing; }
        }
        const presets = {
            text: ['텍스트', 320, 90, 32, 'transparent', 0],
            card: ['카드', 340, 170, 18, '#ffffff', 18],
            button: ['버튼', 170, 58, 16, '#816d8e', 28],
            image: ['', 320, 220, 16, 'transparent', 16],
            board: [content || '게시글 목록', 440, 240, 18, '#ffffff', 18],
            shape: ['', 180, 120, 16, '#816d8e', 0],
            profile: ['프로필', 310, 300, 17, '#ffffff', 24],
            calendar: ['일정', 700, 270, 15, '#ffffff', 22],
            navigation: ['공통 메뉴', 760, 84, 18, 'transparent', 0],
            code: ['', 480, 300, 18, 'transparent', 0],
            'board-region': ['', 900, 560, 18, '#ffffff', 12],
        };
        const p = presets[type] || presets.text,
            maxZ = Math.max(0, ...doc.blocks.map((block) => block.zIndex));
        const b = normalizeBlock(
            {
                id: `block-${Date.now()}-${++blockSequence}`,
                type,
                content: content || p[0],
                x: 90 + (doc.blocks.length % 5) * 30,
                y: 90 + (doc.blocks.length % 5) * 30,
                width: p[1],
                height: p[2],
                zIndex: maxZ + 1,
                style: {
                    fontSize: p[3],
                    color: type === 'button' || type === 'shape' ? '#ffffff' : '#403747',
                    background: p[4],
                    borderRadius: p[5],
                    borderWidth: ['card', 'board', 'profile', 'calendar'].includes(type) ? 1 : 0,
                    borderColor: '#ded3e4',
                    fontFamily: type === 'text' ? 'display' : 'body',
                },
            },
            doc.blocks.length,
        );
        doc.blocks.push(b);
        if (type === 'board-region' && doc.mode === 'free') {
            doc.canvas.height = Math.max(desktopHeight(), b.y + b.height + 48);
            if (viewport !== 'desktop') {
                const layout = getLayout(b);
                doc[viewport].height = Math.max(size().height, layout.y + layout.height + 48);
            }
        }
        selectBlock(b);
        snapshot();
        render();
        return b;
    }
    function applyField(key, value, live = false) {
        const b = getBlock();
        if (!b) return;
        const l = getLayout(b);
        if (['x', 'y', 'width', 'height'].includes(key)) {
            const ratio = b.type === 'image' ? b.naturalWidth / b.naturalHeight || l.width / l.height : 0;
            l[key] = ['x', 'y'].includes(key)
                ? Math.max(
                      0,
                      Math.min(key === 'x' ? size().width : size().height, Math.round(Number(value) || 0)),
                  )
                : Math.max(20, Math.min(key==='width'?10000:20000, Math.round(Number(value) || 0)));
            if (ratio > 0 && key === 'width') l.height = Math.max(1, Math.round(l.width / ratio));
            if (ratio > 0 && key === 'height') l.width = Math.max(1, Math.round(l.height * ratio));
            if (ratio>0 && Number.isFinite(ratio)) {
                if(l.height>20000){l.height=20000;l.width=Math.max(1,Math.round(l.height*ratio));}
                if(l.width>10000){l.width=10000;l.height=Math.max(1,Math.round(l.width/ratio));}
            }
        } else if (viewport !== 'desktop' && ['fontSize', 'lineHeight', 'letterSpacing'].includes(key)) {
            l[key] =
                key === 'fontSize'
                    ? Math.max(10, Math.min(160, Number(value) || 14))
                    : key === 'lineHeight'
                      ? Math.max(1, Math.min(10000, Number(value) || 1))
                      : Math.max(-20, Math.min(100, Number(value) || 0));
        } else if (key === 'zIndex')
            b.zIndex = Math.max(-100, Math.min(1000, Math.round(Number(value) || 0)));
        else if (key === 'fontSize')
            b.style.fontSize = Math.max(10, Math.min(160, Math.round(Number(value) || 16)));
        else if (key === 'letterSpacing')
            b.style.letterSpacing = Math.max(-20, Math.min(100, Number(value) || 0));
        else if (key === 'lineHeight') b.style.lineHeight = Math.max(1, Math.min(10000, Number(value) || 1));
        else if (key === 'radius')
            b.style.borderRadius = Math.max(0, Math.min(200, Math.round(Number(value) || 0)));
        else if (key === 'borderWidth')
            b.style.borderWidth = borderEnabled.checked
                ? Math.max(0, Math.min(30, Math.round(Number(value) || 0)))
                : 0;
        else if (key === 'borderColor') b.style.borderColor = value;
        else if (key === 'color') b.style.color = value;
        else if (key === 'background')
            b.style.background = fields.backgroundEnabled.checked ? value : 'transparent';
        else if (key === 'content') b.content = value;
        else if (key === 'link') b.link = value;
        if (
            b.token &&
            doc.tokens[b.token] &&
            !['content', 'link', 'x', 'y', 'width', 'height', 'zIndex'].includes(key)
        )
            doc.tokens[b.token].style = { ...b.style };
        live ? scheduleSnapshot() : snapshot();
        render();
    }
    function startDrag(e) {
        if (e.target.isContentEditable) return;
        if (e.button !== 0 || doc.mode !== 'free' || e.target.classList.contains('resize-handle')) return;
        const b = doc.blocks.find((item) => item.id === e.currentTarget.dataset.id);
        if (!b) return;
        if (e.shiftKey || e.ctrlKey || e.metaKey) return;
        if (!selection.has(b.id)) selectBlock(b);
        else selected = b.id;
        if (b.locked) {
            renderProps();
            return;
        }
        const l = getLayout(b);
        dragState = {
            id: b.id,
            layout: l,
            startX: e.clientX,
            startY: e.clientY,
            x: l.x,
            y: l.y,
            moved: false,
        };
        dragState.items = selectedBlocks().map((block) => {
            const layout = getLayout(block);
            return { id: block.id, layout, x: layout.x, y: layout.y };
        });
        e.currentTarget.setPointerCapture(e.pointerId);
        e.currentTarget.addEventListener('pointermove', moveDrag);
        e.currentTarget.addEventListener('pointerup', endDrag, { once: true });
        e.currentTarget.addEventListener('pointercancel', endDrag, { once: true });
        renderProps();
    }
    function startPan(e) {
        if (e.button !== 1 && !(e.button === 0 && spacePressed)) return;
        e.preventDefault();
        panState = { startX: e.clientX, startY: e.clientY, left: frame.scrollLeft, top: frame.scrollTop };
        frame.classList.add('is-panning');
        window.addEventListener('pointermove', movePan);
        window.addEventListener('pointerup', endPan, { once: true });
        window.addEventListener('pointercancel', endPan, { once: true });
    }
    function movePan(e) {
        if (!panState) return;
        frame.scrollLeft = panState.left - (e.clientX - panState.startX);
        frame.scrollTop = panState.top - (e.clientY - panState.startY);
    }
    function endPan() {
        window.removeEventListener('pointermove', movePan);
        frame.classList.remove('is-panning');
        panState = null;
    }
    function moveDrag(e) {
        if (!dragState) return;
        const dx = (e.clientX - dragState.startX) / zoom,
            dy = (e.clientY - dragState.startY) / zoom;
        const box = window.NamyuEditorTools.bounds(
            dragState.items.map((item) => ({ ...item.layout, x: item.x, y: item.y })),
        );
        const tentative = {
            x: box.x + dx,
            y: box.y + dy,
            width: box.right - box.x,
            height: box.bottom - box.y,
        };
        const peers = doc.blocks
            .filter((b) => !dragState.items.some((item) => item.id === b.id))
            .map(getLayout);
        const snapped =
            snapEnabled && !e.altKey
                ? window.NamyuEditorTools.snap(tentative, peers, size(), 8 / zoom)
                : { ...tentative, guides: [] };
        const deltaX = Math.max(-box.x, Math.min(size().width - box.right, snapped.x - box.x));
        const deltaY = Math.max(-box.y, Math.min(size().height - box.bottom, snapped.y - box.y));
        canvas.querySelectorAll('.snap-guide').forEach((el) => el.remove());
        for (const guide of snapped.guides) {
            const el = document.createElement('span');
            el.className = 'snap-guide snap-' + guide.axis;
            el.style[guide.axis === 'x' ? 'left' : 'top'] = guide.value + 'px';
            canvas.append(el);
        }
        for (const item of dragState.items) {
            item.layout.x = Math.round(item.x + deltaX);
            item.layout.y = Math.round(item.y + deltaY);
            const element = [...canvas.querySelectorAll('[data-id]')].find((el) => el.dataset.id === item.id);
            if (element) {
                element.style.left = item.layout.x + 'px';
                element.style.top = item.layout.y + 'px';
            }
        }
        dragState.moved = Math.abs(dx) + Math.abs(dy) > 2;
        const el = canvas.querySelector(`[data-id="${dragState.id}"]`);
        if (el) {
            el.style.left = `${dragState.layout.x}px`;
            el.style.top = `${dragState.layout.y}px`;
        }
        renderProps();
    }
    function endDrag(e) {
        e.currentTarget.removeEventListener('pointermove', moveDrag);
        e.currentTarget.removeEventListener('pointerup', endDrag);
        e.currentTarget.removeEventListener('pointercancel', endDrag);
        suppressClick = dragState?.moved ? { id: dragState.id, until: Date.now() + 300 } : false;
        const moved = dragState?.moved;
        if (dragState?.moved) snapshot();
        dragState = null;
        if (moved || e.type === 'pointercancel') render();
    }
    function startResize(e) {
        e.preventDefault();
        e.stopPropagation();
        const b = getBlock();
        if (!b || b.locked || doc.mode !== 'free') return;
        const l = getLayout(b);
        resizeState = {
            layout: l,
            startX: e.clientX,
            startY: e.clientY,
            width: l.width,
            height: l.height,
            ratio: b.type === 'image' ? b.naturalWidth / b.naturalHeight || l.width / l.height : 0,
            moved: false,
        };
        e.currentTarget.setPointerCapture(e.pointerId);
        e.currentTarget.addEventListener('pointermove', moveResize);
        e.currentTarget.addEventListener('pointerup', endResize, { once: true });
    }
    function moveResize(e) {
        if (!resizeState) return;
        const dx = (e.clientX - resizeState.startX) / zoom,
            dy = (e.clientY - resizeState.startY) / zoom;
        resizeState.layout.width = Math.max(20, Math.round((resizeState.width + dx) / 5) * 5);
        resizeState.layout.height = Math.max(20, Math.round((resizeState.height + dy) / 5) * 5);
        if (e.shiftKey && resizeState.ratio) {
            const width =
                Math.abs(dx) >= Math.abs(dy * resizeState.ratio)
                    ? resizeState.width + dx
                    : (resizeState.height + dy) * resizeState.ratio;
            resizeState.layout.width = Math.max(20, Math.round(width));
            resizeState.layout.height = Math.max(1, Math.round(resizeState.layout.width / resizeState.ratio));
        }
        resizeState.moved = Math.abs(dx) + Math.abs(dy) > 2;
        const el = canvas.querySelector(`[data-id="${selected}"]`);
        if (el) {
            el.style.width = `${resizeState.layout.width}px`;
            el.style.height = `${resizeState.layout.height}px`;
        }
        renderProps();
    }
    function endResize(e) {
        e.stopPropagation();
        e.currentTarget.removeEventListener('pointermove', moveResize);
        if (resizeState?.moved) {
            suppressClick = { id: selected, until: Date.now() + 300 };
            snapshot();
        }
        resizeState = null;
        render();
    }
    async function uploadCanvasBackground(file) {
        if (!file || !file.type.startsWith('image/')) return;
        if (file.size > 100 * 1024 * 1024) {
            saveState.textContent = '이미지는 100MB 이하로 선택해 주세요.';
            return;
        }
        saveState.textContent = '배경 이미지 업로드 중…';
        const form = new FormData();
        form.append('csrf_token', root.dataset.csrf);
        form.append('image', file);
        try {
            const response = await fetch('/admin/upload/', { method: 'POST', body: form });
            const result = await response.json();
            if (!response.ok || !result.ok)
                throw new Error(result.message || '배경 이미지 업로드에 실패했습니다.');
            doc.canvas.backgroundImage = result.url;
            snapshot();
            render();
            saveState.textContent = '배경 이미지 적용됨';
        } catch (error) {
            saveState.textContent = error.message || '배경 이미지 업로드에 실패했습니다.';
        }
    }
    async function uploadImage(block, file) {
        if (!file || !file.type.startsWith('image/') || !doc.blocks.includes(block) || block.locked) return;
        if (file.size > 100 * 1024 * 1024) {
            saveState.textContent =
                '\uC774\uBBF8\uC9C0\uB294 100MB \uC774\uD558\uB85C \uC120\uD0DD\uD574 \uC8FC\uC138\uC694.';
            return;
        }
        const token = Symbol();
        uploadTokens.set(block.id, token);
        if (imagePreviewURL) URL.revokeObjectURL(imagePreviewURL);
        imagePreviewURL = URL.createObjectURL(file);
        imagePreview.src = imagePreviewURL;
        imagePreview.hidden = false;
        saveState.textContent = '\uC774\uBBF8\uC9C0 \uC5C5\uB85C\uB4DC \uC911\u2026';
        const form = new FormData();
        form.append('csrf_token', root.dataset.csrf);
        form.append('image', file);
        try {
            const response = await fetch('/admin/upload/', { method: 'POST', body: form }),
                result = await response.json();
            if (uploadTokens.get(block.id) !== token || !doc.blocks.includes(block)) return;
            if (!response.ok || !result.ok) throw new Error(result.message || '이미지 첨부에 실패했습니다.');
            if (!(result.width > 0 && result.height > 0))
                throw new Error('이미지 크기를 확인할 수 없습니다.');
            block.source = result.url;
            block.naturalWidth = result.width;
            block.naturalHeight = result.height;
            block.width = Math.max(20, Math.min(result.width, desktopWidth()));
            block.height = Math.max(1, Math.round((block.width * result.height) / result.width));
            doc.canvas.height = Math.max(desktopHeight(), block.y + block.height + 48);
            for (const device of ['mobile', 'tablet']) {
                const target = doc[device].blocks[block.id];
                if (target)
                    target.height = Math.max(1, Math.round((target.width * result.height) / result.width));
            }
            Object.assign(block.style, { background: 'transparent', borderRadius: 0, borderWidth: 0 });
            block.content = block.content || file.name.replace(/\.[^.]+$/, '');
            selected = block.id;
            snapshot();
            render();
            saveState.textContent = '\uC774\uBBF8\uC9C0 \uCD94\uAC00\uB428';
        } catch (error) {
            if (uploadTokens.get(block.id) === token)
                saveState.textContent = error.message || '이미지 첨부에 실패했습니다.';
        }
    }
    function deleteSelected() {
        const current = getBlock();
        if (!current || current.locked) return;
        const ids = new Set(selectedBlocks().map((b) => b.id));
        doc.blocks = doc.blocks.filter((block) => !ids.has(block.id));
        [doc.mobile.blocks, doc.tablet.blocks].forEach((layouts) =>
            Object.keys(layouts).forEach((id) => {
                if (!doc.blocks.some((block) => block.id === id)) delete layouts[id];
            }),
        );
        selected = null;
        snapshot();
        render();
    }
    function snapshot() {
        clearTimeout(dirtyTimer);
        history = history.slice(0, historyIndex + 1);
        history.push(JSON.stringify(doc));
        historyIndex = history.length - 1;
        saveState.textContent = '저장 전';
        scheduleAutoSave();
    }
    function scheduleSnapshot() {
        saveState.textContent = '저장 전';
        clearTimeout(dirtyTimer);
        dirtyTimer = setTimeout(snapshot, 350);
    }
    function undo() {
        if (historyIndex <= 0) return;
        historyIndex--;
        doc = normalizeDoc(parseJson(history[historyIndex], doc));
        selected = null;
        render();
    }
    function redo() {
        if (historyIndex >= history.length - 1) return;
        historyIndex++;
        doc = normalizeDoc(parseJson(history[historyIndex], doc));
        selected = null;
        render();
    }
    function scheduleAutoSave() {
        // 자동 저장 비활성화: 삭제·수정은 명시적 '저장' 또는 '공개하기' 전까지 서버에 반영되지 않습니다.
        // (페이지 전환 시에는 switchPage에서 작업 손실을 막기 위해 저장합니다.)
        clearTimeout(autoSaveTimer);
    }
    async function save(automatic = false, publish = false) {
        if (saveInFlight) {
            if (automatic) autoSavePending = true;
            return savePromise;
        }
        clearTimeout(autoSaveTimer);
        saveInFlight = true;
        saveState.textContent = automatic ? '자동 저장 중…' : '저장 중…';
        const documentJson = JSON.stringify(doc);
        const body = new URLSearchParams({
            csrf_token: root.dataset.csrf,
            page_key: pageKey,
            document: documentJson,
            revision: root.dataset.revision || '',
            publish: publish ? '1' : '0',
        });
        savePromise = (async () => {
            try {
                const response = await fetch(`/admin/pages/?page=${encodeURIComponent(pageKey)}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body,
                });
                const result = await response.json();
                if (!response.ok || !result.ok) {
                    saveState.textContent = result.message || '저장하지 못했습니다.';
                    return false;
                }
                lastSavedDocument = documentJson;
                if (result.revision) root.dataset.revision = result.revision;
                saveState.textContent = publish ? '공개됨' : automatic ? '초안 자동 저장됨' : '초안 저장됨';
                return true;
            } catch {
                saveState.textContent = '저장하지 못했습니다. 연결 상태를 확인해 주세요.';
                return false;
            } finally {
                saveInFlight = false;
                savePromise = null;
                if (autoSavePending) {
                    autoSavePending = false;
                    scheduleAutoSave();
                }
            }
        })();
        return savePromise;
    }
    async function switchPage(event) {
        const picker = event.currentTarget,
            nextPage = picker.value;
        if (!nextPage || nextPage === pageKey || !Object.prototype.hasOwnProperty.call(sitePages, nextPage))
            return;
        picker.disabled = true;
        clearTimeout(autoSaveTimer);
        try {
            if (saveInFlight && !(await savePromise)) {
                picker.value = pageKey;
                return;
            }
            while (lastSavedDocument !== JSON.stringify(doc)) {
                if (!(await save())) {
                    picker.value = pageKey;
                    return;
                }
            }
            clearTimeout(autoSaveTimer);
            window.location.assign(`/admin/pages/?page=${encodeURIComponent(nextPage)}`);
        } finally {
            picker.disabled = false;
        }
    }
    function handleKeys(e) {
        if (e.defaultPrevented) return;
        const t = e.target;
        if (
            t instanceof HTMLInputElement ||
            t instanceof HTMLTextAreaElement ||
            t instanceof HTMLSelectElement ||
            t?.isContentEditable
        )
            return;
        const mod = e.ctrlKey || e.metaKey;
        if ((e.key === 'Delete' || e.key === 'Backspace') && selected) {
            e.preventDefault();
            deleteSelected();
        } else if (mod && e.key.toLowerCase() === 'z') {
            e.preventDefault();
            e.shiftKey ? redo() : undo();
        } else if (mod && e.key.toLowerCase() === 'y') {
            e.preventDefault();
            redo();
        } else if (mod && e.key.toLowerCase() === 'c' && selected) {
            e.preventDefault();
            clipboard = JSON.parse(JSON.stringify(selectedBlocks()));
        } else if (mod && e.key.toLowerCase() === 'v' && clipboard) {
            e.preventDefault();
            selection.clear();
            const groupMap = new Map();
            for (const [index, item] of clipboard.entries()) {
                const copy = normalizeBlock(JSON.parse(JSON.stringify(item)), doc.blocks.length);
                copy.id = `copy-${Date.now()}-${index}`;
                if (copy.groupId) {
                    if (!groupMap.has(copy.groupId))
                        groupMap.set(copy.groupId, 'group-' + Date.now() + '-' + index);
                    copy.groupId = groupMap.get(copy.groupId);
                }
                copy.x = Math.min(desktopWidth(), copy.x + 24);
                copy.y = Math.min(desktopHeight(), copy.y + 24);
                copy.zIndex = Math.max(0, ...doc.blocks.map((block) => block.zIndex)) + 1;
                doc.blocks.push(copy);
                selection.add(copy.id);
                selected = copy.id;
            }
            snapshot();
            render();
        } else if (mod && e.key.toLowerCase() === 'a') {
            e.preventDefault();
            selection = new Set(doc.blocks.filter((b) => !b.locked).map((b) => b.id));
            selected = [...selection].pop() || null;
            render();
        } else if (e.key === 'Escape') {
            selected = null;
            selection.clear();
            render();
        }
    }
    function setZoom(value) {
        const oldZoom = zoom,
            oldLeft = Number.parseFloat(canvas.style.left) || 48,
            cx = (frame.scrollLeft + frame.clientWidth / 2 - oldLeft) / oldZoom,
            cy = (frame.scrollTop + frame.clientHeight / 2 - 48) / oldZoom;
        zoom = Math.max(0.1, Math.min(4, Math.round(value * 100) / 100));
        render();
        frame.scrollLeft = Math.max(
            0,
            cx * zoom + (Number.parseFloat(canvas.style.left) || 48) - frame.clientWidth / 2,
        );
        frame.scrollTop = Math.max(0, cy * zoom + 48 - frame.clientHeight / 2);
    }
    function fitZoom() {
        const s = size(),
            available = Math.max(320, frame.clientWidth - 110);
        setZoom(Math.min(1, available / s.width));
    }
    function summary(block) {
        if (isBoardRegion(block)) return '게시글 영역';
        const text = String(block.content || '')
            .replace(/\s+/g, ' ')
            .trim();
        return text ? text.slice(0, 24) : labelFor(block.type);
    }
    function labelFor(type) {
        return (
            {
                text: '텍스트',
                card: '카드',
                button: '버튼',
                image: '이미지',
                board: '게시판',
                shape: '도형',
                profile: '프로필',
                calendar: '달력',
                navigation: '메뉴',
                code: '코드',
                'board-region': '게시글 영역',
            }[type] || '블록'
        );
    }
    function debounce(fn, delay) {
        let timer = 0;
        return () => {
            clearTimeout(timer);
            timer = setTimeout(fn, delay);
        };
    }
})();
