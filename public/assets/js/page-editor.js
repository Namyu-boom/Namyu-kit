(() => {
  const root = document.querySelector('#page-editor');
  if (!root) return;

  const canvas = document.querySelector('#editor-canvas');
  const frame = document.querySelector('.canvas-frame');
  const layerList = document.querySelector('#layer-list');
  const props = document.querySelector('#block-properties');
  const emptyProps = document.querySelector('#empty-properties');
  const saveState = document.querySelector('#save-state');
  const toolbar = document.querySelector('.workspace-toolbar');
  const actions = document.querySelector('.editor-actions');
  const library = document.querySelector('.editor-library');
  const pageKey = root.dataset.pageKey || 'home';
  const sitePages = parseJson(root.dataset.pages, {});
  let doc = normalizeDoc(parseJson(root.dataset.document, {}));
  const commonDoc = normalizeDoc(parseJson(root.dataset.commonDocument, {}));
  let selected = null, viewport = 'desktop', zoom = 0.62, clipboard = null;
  let dragState = null, resizeState = null, panState = null, uploadTarget = null, suppressClick = false, dirtyTimer = 0, autoSaveTimer = 0, saveInFlight = false, autoSavePending = false;
  let history = [JSON.stringify(doc)], historyIndex = 0;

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
    backgroundEnabled: document.querySelector('#prop-background-enabled')
  };

  const linkInput = addInput(fields.content.closest('label'), '링크 주소', 'prop-link', 'text', '/home 또는 외부 주소');
  const pageSelect = addSelect(linkInput.closest('label'), '페이지 연결', pageOptions());
  const fontSelect = addSelect(pageSelect.closest('label'), '글꼴', [['body','본문'],['ui','화면용'],['display','제목용'],['nexon','넥슨'],['score','에스코어'],['kopub','코펍']]);
  const imageUploadRow = document.createElement('div');
  imageUploadRow.className = 'image-upload-control';
  imageUploadRow.innerHTML = '<button type="button">이미지 파일 선택</button><small>PNG, JPEG, WebP, GIF · 최대 5MB</small>';
  fontSelect.closest('label').after(imageUploadRow);
  const borderEnabled = document.createElement('input');
  borderEnabled.type = 'checkbox';
  const borderLabel = document.createElement('label');
  borderLabel.append(borderEnabled, document.createTextNode(' Use border'));
  fields.backgroundEnabled.closest('label').after(borderLabel);
  const borderGrid = document.createElement('div');
  borderGrid.className = 'property-grid';
  borderGrid.innerHTML = '<label>Border width<input id="prop-border-width" type="number" min="0" max="30"></label><label>Border color<input id="prop-border-color" type="color"></label>';
  borderLabel.after(borderGrid);
  const borderWidth = borderGrid.querySelector('#prop-border-width');
  const borderColor = borderGrid.querySelector('#prop-border-color');
  const uploadInput = document.createElement('input');
  uploadInput.type = 'file';
  uploadInput.accept = 'image/png,image/jpeg,image/webp,image/gif';
  uploadInput.hidden = true;
  document.body.append(uploadInput);
  imageUploadRow.querySelector('button').onclick = () => { const block = getBlock(); if (block?.type === 'image' && !block.locked) { uploadTarget = block; uploadInput.click(); } };

  installChrome();
  bind();
  render();

  function parseJson(value, fallback) { try { return JSON.parse(value || ''); } catch { return fallback; } }
  function finite(value, fallback) { const n = Number(value); return Number.isFinite(n) ? n : fallback; }
  function normalizeDoc(value) {
    const base = value && typeof value === 'object' ? value : {};
    const commonLayer = pageKey === 'common-header';
    base.canvas = Object.assign({ width: 1920, height: 1080, background: commonLayer ? 'transparent' : '#f0e9f5', overflow: 'hidden', showHeader: pageKey !== 'intro' && !commonLayer }, base.canvas || {});
    base.mobile = Object.assign({ enabled: false, width: 390, height: 844, blocks: {} }, base.mobile || {});
    base.mobile.blocks = base.mobile.blocks || {};
    base.tablet = Object.assign({ enabled: false, width: 1024, height: 900, blocks: {} }, base.tablet || {});
    base.tablet.blocks = base.tablet.blocks || {};
    base.seo = Object.assign({ title: '', description: '' }, base.seo || {});
    base.mode = base.mode === 'flow' ? 'flow' : 'free';
    base.blocks = Array.isArray(base.blocks) ? base.blocks.map(normalizeBlock) : [];
    return base;
  }
  function normalizeBlock(block, index = 0) {
    const style = block.style || {};
    return {
      id: String(block.id || `block-${Date.now()}-${index}`),
      type: String(block.type || 'text'),
      content: String(block.content || ''),
      source: String(block.source || ''),
      link: block.type === 'image' ? '' : String(block.link || ''),
      binding: String(block.binding || ''),
      locked: block.locked === true,
      x: finite(block.x, 80 + index * 20),
      y: finite(block.y, 80 + index * 20),
      width: Math.max(20, finite(block.width, 320)),
      height: Math.max(20, finite(block.height, 120)),
      zIndex: finite(block.zIndex, index + 1),
      effect: block.effect || { name: 'none', duration: 700, delay: 0, distance: 30, iteration: 'once' },
      hover: block.hover || { name: 'none', duration: 220, distance: 8, color: '#ffffff', background: '#816d8e' },
      style: {
        fontSize: finite(style.fontSize, block.type === 'text' ? 32 : 18),
        color: String(style.color || '#403747'),
        background: String(style.background || 'transparent'),
        borderRadius: finite(style.borderRadius, block.type === 'button' ? 28 : 12),
        borderWidth: Math.max(0, finite(style.borderWidth, 0)),
        borderColor: String(style.borderColor || '#ded3e4'),
        fontFamily: String(style.fontFamily || (block.type === 'text' ? 'display' : 'body'))
      }
    };
  }

  function installChrome() {
    const commonToggle = document.querySelector('#canvas-show-header');
    if (commonToggle && pageKey === 'common-header') { commonToggle.checked = false; commonToggle.disabled = true; commonToggle.closest('label')?.setAttribute('hidden', ''); }
    const zoomWrap = document.createElement('div');
    zoomWrap.className = 'preview-controls';
    zoomWrap.innerHTML = '<button type="button" data-zoom="out" title="Zoom out">-</button><output></output><button type="button" data-zoom="in" title="Zoom in">+</button><button type="button" data-zoom="fit">Fit</button>';
    toolbar.prepend(zoomWrap);
    zoomWrap.querySelector('[data-zoom="out"]').onclick = () => setZoom(zoom - 0.1);
    zoomWrap.querySelector('[data-zoom="in"]').onclick = () => setZoom(zoom + 0.1);
    zoomWrap.querySelector('[data-zoom="fit"]').onclick = fitZoom;

    const viewWrap = document.createElement('div');
    viewWrap.className = 'viewport-controls';
    viewWrap.innerHTML = '<button type="button" data-view="desktop">PC</button><button type="button" data-view="tablet">Tablet</button><button type="button" data-view="mobile">Mobile</button>';
    actions.prepend(viewWrap);
    viewWrap.querySelector('[data-view="desktop"]').onclick = () => { viewport = 'desktop'; selected = null; fitZoom(); render(); };
    viewWrap.querySelector('[data-view="tablet"]').onclick = () => { viewport = 'tablet'; doc.tablet.enabled = true; doc.blocks.forEach(ensureTabletLayout); selected = null; snapshot(); fitZoom(); render(); };
    viewWrap.querySelector('[data-view="mobile"]').onclick = () => { viewport = 'mobile'; doc.mobile.enabled = true; doc.blocks.forEach(ensureMobileLayout); selected = null; snapshot(); fitZoom(); render(); };

    const path = sitePages[pageKey]?.path || '/home';
    const preview = document.createElement(path.includes('{') ? 'span' : 'a');
    preview.className = 'header-settings-link';
    preview.textContent = path.includes('{') ? 'Dynamic template' : 'Preview page';
    if (!path.includes('{')) { preview.href = path; preview.target = '_blank'; preview.rel = 'noopener'; }
    toolbar.append(preview);

    const headerLink = document.createElement('a');
    headerLink.href = '/admin/pages/?page=common-header';
    headerLink.className = 'template-path';
    headerLink.textContent = 'Header settings';
    const menuLink = document.createElement('a');
    menuLink.href = '/admin/menus';
    menuLink.className = 'template-path';
    menuLink.textContent = 'Menu settings';
    const help = document.createElement('p');
    help.className = 'image-drop-help';
    help.textContent = 'Select an image block, click it again, or drop an image file on the canvas to upload.';
    const seo = document.createElement('section');
    seo.className = 'editor-seo';
    seo.innerHTML = '<h2>검색·공유 정보</h2><label>페이지 제목<input maxlength="80" data-seo="title"></label><label>페이지 설명<textarea maxlength="160" rows="3" data-seo="description"></textarea></label>';
    const seoTitle = seo.querySelector('[data-seo="title"]'), seoDescription = seo.querySelector('[data-seo="description"]');
    seoTitle.value = doc.seo.title || ''; seoDescription.value = doc.seo.description || '';
    seoTitle.addEventListener('input', () => { doc.seo.title = seoTitle.value; scheduleSnapshot(); });
    seoDescription.addEventListener('input', () => { doc.seo.description = seoDescription.value; scheduleSnapshot(); });
    library.append(headerLink, menuLink, help, seo);
  }

  function bind() {
    frame.addEventListener('pointerdown', startPan);
    document.querySelector('#layout-mode').onchange = e => { doc.mode = e.target.value === 'flow' ? 'flow' : 'free'; snapshot(); render(); };
    document.querySelector('#canvas-width').onchange = e => { doc.canvas.width = Math.max(720, Math.min(2560, Number(e.target.value) || 1920)); snapshot(); render(); };
    document.querySelector('#canvas-height').onchange = e => { doc.canvas.height = Math.max(480, Math.min(6000, Number(e.target.value) || 1080)); snapshot(); render(); };
    document.querySelector('#canvas-overflow').onchange = e => { doc.canvas.overflow = e.target.checked ? 'visible' : 'hidden'; snapshot(); render(); };
    document.querySelector('#canvas-show-header').onchange = e => { doc.canvas.showHeader = e.target.checked; snapshot(); render(); };
    fields.locked.onchange = () => { const b = getBlock(); if (!b) return; b.locked = fields.locked.checked; snapshot(); render(); };
    root.querySelectorAll('[data-add]').forEach(button => button.onclick = () => addBlock(button.dataset.add || 'text', button.dataset.content || ''));
    root.querySelector('[data-action="delete"]').onclick = deleteSelected;
    root.querySelector('[data-action="undo"]').onclick = undo;
    root.querySelector('[data-action="redo"]').onclick = redo;
    root.querySelector('[data-action="save"]').onclick = save;
    Object.entries(fields).forEach(([key, input]) => {
      if (!input || key === 'backgroundEnabled') return;
      input.addEventListener(key === 'content' ? 'input' : 'change', () => applyField(key, input.value));
      if (['width','height','x','y','fontSize','radius','color','background'].includes(key)) input.addEventListener('input', () => applyField(key, input.value, true));
    });
    fields.backgroundEnabled.onchange = () => { const b = getBlock(); if (!b) return; b.style.background = fields.backgroundEnabled.checked ? fields.background.value : 'transparent'; snapshot(); render(); };
    borderEnabled.onchange = () => { const b = getBlock(); if (!b) return; b.style.borderWidth = borderEnabled.checked ? Math.max(1, Number(borderWidth.value) || 1) : 0; snapshot(); render(); };
    borderWidth.oninput = () => applyField('borderWidth', borderWidth.value, true);
    borderColor.oninput = () => applyField('borderColor', borderColor.value, true);
    borderWidth.onchange = () => applyField('borderWidth', borderWidth.value);
    borderColor.onchange = () => applyField('borderColor', borderColor.value);
    linkInput.onchange = () => applyField('link', linkInput.value);
    pageSelect.onchange = () => { if (pageSelect.value) { linkInput.value = pageSelect.value; applyField('link', pageSelect.value); } };
    fontSelect.onchange = () => { const b = getBlock(); if (!b) return; b.style.fontFamily = fontSelect.value; snapshot(); render(); };
    uploadInput.onchange = () => { const file = uploadInput.files?.[0], target = uploadTarget || getBlock(); uploadInput.value = ''; if (file && target?.type === 'image') uploadImage(target, file); };
    canvas.onclick = e => { if (e.target === canvas) { selected = null; render(); } };
    canvas.ondragover = e => { e.preventDefault(); canvas.classList.add('is-drop-target'); };
    canvas.ondragleave = e => { if (e.target === canvas) canvas.classList.remove('is-drop-target'); };
    canvas.ondrop = e => {
      e.preventDefault(); canvas.classList.remove('is-drop-target');
      const file = [...(e.dataTransfer?.files || [])].find(item => item.type.startsWith('image/'));
      if (!file) return;
      let b = getBlock();
      if (!b || b.type !== 'image') {
        b = addBlock('image', '');
        const rect = canvas.getBoundingClientRect(), layout = getLayout(b);
        layout.x = Math.max(0, Math.round((e.clientX - rect.left) / zoom - 150));
        layout.y = Math.max(0, Math.round((e.clientY - rect.top) / zoom - 100));
      }
      uploadImage(b, file);
    };
    document.onkeydown = handleKeys;
    window.addEventListener('resize', debounce(fitZoom, 150));
  }

  function addInput(after, labelText, id, type, placeholder) {
    const label = document.createElement('label'), input = document.createElement('input');
    label.textContent = labelText; input.id = id; input.type = type; input.placeholder = placeholder; label.append(input); after.after(label); return input;
  }
  function addSelect(after, labelText, options) {
    const label = document.createElement('label'), select = document.createElement('select');
    label.textContent = labelText;
    options.forEach(([value, text]) => { const option = document.createElement('option'); option.value = value; option.textContent = text; select.append(option); });
    label.append(select); after.after(label); return select;
  }
  function pageOptions() {
    const options = [['', 'Choose a site page']];
    Object.values(sitePages).filter(page => page.path && !page.path.includes('{')).forEach(page => options.push([page.path, `${page.label} - ${page.path}`]));
    return options;
  }
  function desktopWidth() { return Math.max(720, Math.min(2560, Number(doc.canvas.width) || 1920)); }
  function desktopHeight() { return Math.max(480, Math.min(6000, Number(doc.canvas.height) || 1080)); }
  function size() { if (viewport === 'mobile') return { width: 390, height: Number(doc.mobile.height) || 844 }; if (viewport === 'tablet') return { width: 1024, height: Number(doc.tablet.height) || 900 }; return { width: desktopWidth(), height: desktopHeight() }; }
  function getBlock() { return doc.blocks.find(block => block.id === selected) || null; }
  function getLayout(block) { if (viewport === 'mobile') return ensureMobileLayout(block); if (viewport === 'tablet') return ensureTabletLayout(block); return block; }
  function ensureMobileLayout(block) {
    if (!doc.mobile.blocks[block.id]) doc.mobile.blocks[block.id] = { x: Math.round(block.x * 390 / desktopWidth()), y: Math.round(block.y * (Number(doc.mobile.height) || 844) / desktopHeight()), width: Math.max(20, Math.round(block.width * 390 / desktopWidth())), height: Math.max(20, Math.round(block.height * (Number(doc.mobile.height) || 844) / desktopHeight())), hidden: false };
    return doc.mobile.blocks[block.id];
  }
  function ensureTabletLayout(block) {
    if (!doc.tablet.blocks[block.id]) doc.tablet.blocks[block.id] = { x: Math.round(block.x * 1024 / desktopWidth()), y: Math.round(block.y * (Number(doc.tablet.height) || 900) / desktopHeight()), width: Math.max(20, Math.round(block.width * 1024 / desktopWidth())), height: Math.max(20, Math.round(block.height * (Number(doc.tablet.height) || 900) / desktopHeight())), hidden: false };
    return doc.tablet.blocks[block.id];
  }

  function render() {
    const s = size();
    canvas.replaceChildren();
    canvas.className = `editor-canvas${doc.mode === 'flow' ? ' flow-mode' : ''}${viewport === 'mobile' ? ' mobile-canvas' : ''}${viewport === 'tablet' ? ' tablet-canvas' : ''}`;
    Object.assign(canvas.style, { width: `${s.width}px`, height: `${s.height}px`, minHeight: `${s.height}px`, background: doc.canvas.background || '#f0e9f5', overflow: doc.canvas.overflow || 'hidden', transform: `scale(${zoom})`, transformOrigin: 'top center' });
    frame.style.setProperty('--canvas-zoom', zoom);
    frame.style.setProperty('--canvas-width', `${s.width}px`);
    frame.style.setProperty('--canvas-height', `${s.height}px`);
    document.querySelector('#layout-mode').value = doc.mode;
    document.querySelector('#canvas-overflow').checked = doc.canvas.overflow === 'visible';
    document.querySelector('#canvas-show-header').checked = pageKey !== 'common-header' && doc.canvas.showHeader !== false;
    document.querySelector('#canvas-width').value = desktopWidth();
    document.querySelector('#canvas-height').value = desktopHeight();
    document.querySelector('#canvas-size-label').textContent = `${desktopWidth()} × ${desktopHeight()} 기준`;
    document.querySelectorAll('[data-view]').forEach(button => button.classList.toggle('active', button.dataset.view === viewport));
    document.querySelector('.preview-controls output').value = `${Math.round(zoom * 100)}%`;
    [...doc.blocks].sort((a,b) => a.zIndex - b.zIndex).forEach(renderBlock);
    renderCommonPreview();
    renderLayers(); renderProps();
  }
  function renderCommonPreview() {
    if (pageKey === 'common-header' || doc.canvas.showHeader === false) return;
    const layer = document.createElement('div');
    layer.className = 'common-preview-layer';
    const badge = document.createElement('span');
    badge.className = 'common-preview-badge';
    badge.textContent = '공통 표시 요소 · 잠김';
    layer.append(badge);
    [...commonDoc.blocks].sort((a, b) => a.zIndex - b.zIndex).forEach(block => {
      const el = document.createElement('div');
      el.className = `canvas-block type-${block.type} font-${block.style.fontFamily || 'body'}`;
      Object.assign(el.style, { left:`${block.x}px`, top:`${block.y}px`, width:`${block.width}px`, height:`${block.height}px`, zIndex:String(block.zIndex), fontSize:`${block.style.fontSize}px`, color:block.style.color, background:block.style.background, borderRadius:`${block.style.borderRadius}px`, border:`${block.style.borderWidth || 0}px solid ${block.style.borderColor || '#ded3e4'}` });
      if (block.type === 'image' && block.source) { const image = document.createElement('img'); image.src = block.source; image.alt = block.content || ''; el.append(image); }
      else el.textContent = block.type === 'image' ? '이미지' : (block.type === 'navigation' ? '공통 메뉴' : (block.content || labelFor(block.type)));
      layer.append(el);
    });
    canvas.append(layer);
  }
  function renderBlock(block) {
    const layout = getLayout(block); if (layout.hidden) return;
    const el = document.createElement('div');
    el.className = `canvas-block type-${block.type} font-${block.style.fontFamily || 'body'}${block.id === selected ? ' selected' : ''}${block.locked ? ' is-locked' : ''}`;
    el.dataset.id = block.id;
    const viewportWidth = viewport === 'mobile' ? 390 : viewport === 'tablet' ? 1024 : desktopWidth();
    Object.assign(el.style, { left: `${layout.x}px`, top: `${layout.y}px`, width: `${layout.width}px`, height: `${layout.height}px`, zIndex: String(block.zIndex), fontSize: `${viewport === 'desktop' ? block.style.fontSize : Math.max(10, block.style.fontSize * viewportWidth / desktopWidth())}px`, color: block.style.color, background: block.style.background, borderRadius: `${block.style.borderRadius}px`, border: `${block.style.borderWidth || 0}px solid ${block.style.borderColor || '#ded3e4'}` });
    if (block.link) el.dataset.linked = '1';
    if (block.type === 'image' && block.source) { const img = document.createElement('img'); img.src = block.source; img.alt = block.content || ''; el.append(img); }
    else el.textContent = block.type === 'image' ? 'Click or drop to upload image' : (block.type === 'navigation' ? 'Global menu' : (block.content || labelFor(block.type)));
    if (block.id === selected && doc.mode === 'free' && !block.locked) { const h = document.createElement('span'); h.className = 'resize-handle'; h.title = 'Resize'; h.onpointerdown = startResize; el.append(h); }
    el.tabIndex = 0; el.onpointerdown = startDrag; el.ondblclick = () => { selected = block.id; if (block.type === 'image' && !block.locked) { uploadTarget = block; uploadInput.click(); } render(); };
    el.onclick = e => { e.stopPropagation(); if (suppressClick) { suppressClick = false; return; } const was = selected === block.id; selected = block.id; if (was && block.type === 'image' && !block.locked) { uploadTarget = block; uploadInput.click(); return; } render(); };
    canvas.append(el);
  }
  function renderLayers() {
    layerList.replaceChildren();
    [...doc.blocks].sort((a,b) => b.zIndex - a.zIndex).forEach(block => { const li = document.createElement('li'), button = document.createElement('button'); button.type = 'button'; button.className = block.id === selected ? 'active' : ''; button.textContent = `${summary(block)} (${labelFor(block.type)})`; button.onclick = () => { selected = block.id; render(); }; li.append(button); layerList.append(li); });
  }
  function renderProps() {
    const b = getBlock(); props.hidden = !b; emptyProps.hidden = Boolean(b); if (!b) return;
    const l = getLayout(b);
    fields.content.value = b.content; fields.x.value = l.x; fields.y.value = l.y; fields.width.value = l.width; fields.height.value = l.height; fields.zIndex.value = b.zIndex; fields.locked.checked = b.locked === true; fields.fontSize.value = b.style.fontSize; fields.radius.value = b.style.borderRadius; fields.color.value = b.style.color; fields.background.value = b.style.background === 'transparent' ? '#ffffff' : b.style.background; fields.backgroundEnabled.checked = b.style.background !== 'transparent'; fields.background.disabled = !fields.backgroundEnabled.checked;
    borderEnabled.checked = (b.style.borderWidth || 0) > 0; borderWidth.value = b.style.borderWidth || 0; borderWidth.disabled = !borderEnabled.checked; borderColor.value = b.style.borderColor || '#ded3e4'; borderColor.disabled = !borderEnabled.checked;
    const isImage = b.type === 'image';
    fields.content.closest('label').firstChild.textContent = isImage ? '대체 텍스트' : '내용';
    linkInput.closest('label').hidden = isImage; pageSelect.closest('label').hidden = isImage; imageUploadRow.hidden = !isImage;
    linkInput.value = b.link || ''; pageSelect.value = [...pageSelect.options].some(option => option.value === b.link) ? b.link : ''; fontSelect.value = b.style.fontFamily || 'body';
  }
  function addBlock(type, content = '') {
    const presets = { text:['Text',320,90,32,'transparent',0], card:['Card',340,170,18,'#ffffff',18], button:['Button',170,58,16,'#816d8e',28], image:['',320,220,16,'transparent',16], board:[content || 'Board list',440,240,18,'#ffffff',18], shape:['',180,120,16,'#816d8e',0], profile:['Profile',310,300,17,'#ffffff',24], calendar:['Schedule',700,270,15,'#ffffff',22], navigation:['Global menu',760,84,18,'transparent',0] };
    const p = presets[type] || presets.text, maxZ = Math.max(0, ...doc.blocks.map(block => block.zIndex));
    const b = normalizeBlock({ id:`block-${Date.now()}`, type, content:content || p[0], x:90 + (doc.blocks.length % 5) * 30, y:90 + (doc.blocks.length % 5) * 30, width:p[1], height:p[2], zIndex:maxZ + 1, style:{ fontSize:p[3], color:type === 'button' || type === 'shape' ? '#ffffff' : '#403747', background:p[4], borderRadius:p[5], borderWidth:['card','board','profile','calendar'].includes(type) ? 1 : 0, borderColor:'#ded3e4', fontFamily:type === 'text' ? 'display' : 'body' } }, doc.blocks.length);
    doc.blocks.push(b); selected = b.id; snapshot(); render(); return b;
  }
  function applyField(key, value, live = false) {
    const b = getBlock(); if (!b) return; const l = getLayout(b);
    if (['x','y','width','height'].includes(key)) l[key] = Math.max(key === 'width' || key === 'height' ? 20 : -5000, Math.round(Number(value) || 0));
    else if (key === 'zIndex') b.zIndex = Math.round(Number(value) || 0);
    else if (key === 'fontSize') b.style.fontSize = Math.max(8, Math.round(Number(value) || 16));
    else if (key === 'radius') b.style.borderRadius = Math.max(0, Math.round(Number(value) || 0));
    else if (key === 'borderWidth') b.style.borderWidth = borderEnabled.checked ? Math.max(0, Math.min(30, Math.round(Number(value) || 0))) : 0;
    else if (key === 'borderColor') b.style.borderColor = value;
    else if (key === 'color') b.style.color = value;
    else if (key === 'background') b.style.background = fields.backgroundEnabled.checked ? value : 'transparent';
    else if (key === 'content') b.content = value;
    else if (key === 'link') b.link = value;
    live ? scheduleSnapshot() : snapshot(); render();
  }
  function startDrag(e) {
    if (e.button !== 0 || doc.mode !== 'free' || e.target.classList.contains('resize-handle')) return;
    const b = doc.blocks.find(item => item.id === e.currentTarget.dataset.id); if (!b) return; selected = b.id; if (b.locked) { renderProps(); return; }
    const l = getLayout(b); dragState = { id:b.id, layout:l, startX:e.clientX, startY:e.clientY, x:l.x, y:l.y, moved:false };
    e.currentTarget.setPointerCapture(e.pointerId); e.currentTarget.addEventListener('pointermove', moveDrag); e.currentTarget.addEventListener('pointerup', endDrag, { once:true }); renderProps();
  }
  function startPan(e) {
    if (e.button !== 1) return;
    e.preventDefault();
    panState = { startX:e.clientX, startY:e.clientY, left:frame.scrollLeft, top:frame.scrollTop };
    frame.classList.add('is-panning');
    window.addEventListener('pointermove', movePan);
    window.addEventListener('pointerup', endPan, { once:true });
    window.addEventListener('pointercancel', endPan, { once:true });
  }
  function movePan(e) { if (!panState) return; frame.scrollLeft = panState.left - (e.clientX - panState.startX); frame.scrollTop = panState.top - (e.clientY - panState.startY); }
  function endPan() { window.removeEventListener('pointermove', movePan); frame.classList.remove('is-panning'); panState = null; }
  function moveDrag(e) { if (!dragState) return; const dx = (e.clientX - dragState.startX) / zoom, dy = (e.clientY - dragState.startY) / zoom; dragState.layout.x = Math.round((dragState.x + dx) / 5) * 5; dragState.layout.y = Math.round((dragState.y + dy) / 5) * 5; dragState.moved = Math.abs(dx) + Math.abs(dy) > 2; const el = canvas.querySelector(`[data-id="${dragState.id}"]`); if (el) { el.style.left = `${dragState.layout.x}px`; el.style.top = `${dragState.layout.y}px`; } renderProps(); }
  function endDrag(e) { e.currentTarget.removeEventListener('pointermove', moveDrag); suppressClick = Boolean(dragState?.moved); if (dragState?.moved) snapshot(); dragState = null; render(); }
  function startResize(e) { e.preventDefault(); e.stopPropagation(); const b = getBlock(); if (!b || b.locked || doc.mode !== 'free') return; const l = getLayout(b); resizeState = { layout:l, startX:e.clientX, startY:e.clientY, width:l.width, height:l.height, moved:false }; e.currentTarget.setPointerCapture(e.pointerId); e.currentTarget.addEventListener('pointermove', moveResize); e.currentTarget.addEventListener('pointerup', endResize, { once:true }); }
  function moveResize(e) { if (!resizeState) return; const dx = (e.clientX - resizeState.startX) / zoom, dy = (e.clientY - resizeState.startY) / zoom; resizeState.layout.width = Math.max(20, Math.round((resizeState.width + dx) / 5) * 5); resizeState.layout.height = Math.max(20, Math.round((resizeState.height + dy) / 5) * 5); resizeState.moved = Math.abs(dx) + Math.abs(dy) > 2; const el = canvas.querySelector(`[data-id="${selected}"]`); if (el) { el.style.width = `${resizeState.layout.width}px`; el.style.height = `${resizeState.layout.height}px`; } renderProps(); }
  function endResize(e) { e.stopPropagation(); e.currentTarget.removeEventListener('pointermove', moveResize); if (resizeState?.moved) snapshot(); resizeState = null; render(); }
  async function uploadImage(block, file) {
    if (!file || !file.type.startsWith('image/')) return; saveState.textContent = 'Uploading image...';
    const form = new FormData(); form.append('csrf_token', root.dataset.csrf); form.append('image', file);
    try { const response = await fetch('/admin/upload/', { method:'POST', body:form }); const result = await response.json(); if (!result.ok) throw new Error(result.message || 'Upload failed'); block.source = result.url; block.content = block.content || file.name.replace(/\.[^.]+$/, ''); selected = block.id; snapshot(); render(); saveState.textContent = 'Image added'; }
    catch (error) { saveState.textContent = error.message || 'Upload failed'; }
  }
  function deleteSelected() { const current = getBlock(); if (!current || current.locked) return; doc.blocks = doc.blocks.filter(block => block.id !== selected); [doc.mobile.blocks,doc.tablet.blocks].forEach(layouts => Object.keys(layouts).forEach(id => { if (!doc.blocks.some(block => block.id === id)) delete layouts[id]; })); selected = null; snapshot(); render(); }
  function snapshot() { clearTimeout(dirtyTimer); history = history.slice(0, historyIndex + 1); history.push(JSON.stringify(doc)); historyIndex = history.length - 1; saveState.textContent = 'Unsaved'; scheduleAutoSave(); }
  function scheduleSnapshot() { saveState.textContent = 'Unsaved'; clearTimeout(dirtyTimer); dirtyTimer = setTimeout(snapshot, 350); }
  function undo() { if (historyIndex <= 0) return; historyIndex--; doc = normalizeDoc(parseJson(history[historyIndex], doc)); selected = null; render(); }
  function redo() { if (historyIndex >= history.length - 1) return; historyIndex++; doc = normalizeDoc(parseJson(history[historyIndex], doc)); selected = null; render(); }
  function scheduleAutoSave() { clearTimeout(autoSaveTimer); autoSaveTimer = setTimeout(() => { if (saveInFlight) { autoSavePending = true; return; } save(true); }, 1200); }
  async function save(automatic = false) { if (saveInFlight) { if (automatic) autoSavePending = true; return; } clearTimeout(autoSaveTimer); saveInFlight = true; saveState.textContent = automatic ? 'Auto saving...' : 'Saving...'; const body = new URLSearchParams({ csrf_token:root.dataset.csrf, page_key:pageKey, document:JSON.stringify(doc) }); try { const response = await fetch(`/admin/pages/?page=${encodeURIComponent(pageKey)}`, { method:'POST', headers:{ 'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8' }, body }); const result = await response.json(); saveState.textContent = result.ok ? (automatic ? 'Auto saved' : 'Saved') : result.message || 'Save failed'; } catch { saveState.textContent = 'Save failed'; } finally { saveInFlight = false; if (autoSavePending) { autoSavePending = false; scheduleAutoSave(); } } }
  function handleKeys(e) {
    const t = e.target; if (t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement || t instanceof HTMLSelectElement || t?.isContentEditable) return;
    const mod = e.ctrlKey || e.metaKey;
    if ((e.key === 'Delete' || e.key === 'Backspace') && selected) { e.preventDefault(); deleteSelected(); }
    else if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); }
    else if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
    else if (mod && e.key.toLowerCase() === 'c' && selected) { e.preventDefault(); clipboard = JSON.parse(JSON.stringify(getBlock())); }
    else if (mod && e.key.toLowerCase() === 'v' && clipboard) { e.preventDefault(); const copy = normalizeBlock(JSON.parse(JSON.stringify(clipboard)), doc.blocks.length); copy.id = `copy-${Date.now()}`; copy.x += 24; copy.y += 24; copy.zIndex = Math.max(0, ...doc.blocks.map(block => block.zIndex)) + 1; doc.blocks.push(copy); selected = copy.id; snapshot(); render(); }
  }
  function setZoom(value) { zoom = Math.max(0.2, Math.min(1.4, Math.round(value * 100) / 100)); render(); }
  function fitZoom() { const s = size(), available = Math.max(320, frame.clientWidth - 110); setZoom(Math.min(1, available / s.width)); }
  function summary(block) { const text = String(block.content || '').replace(/\s+/g, ' ').trim(); return text ? text.slice(0, 24) : labelFor(block.type); }
  function labelFor(type) { return ({ text:'Text', card:'Card', button:'Button', image:'Image', board:'Board', shape:'Shape', profile:'Profile', calendar:'Calendar', navigation:'Menu' })[type] || 'Block'; }
  function debounce(fn, delay) { let timer = 0; return () => { clearTimeout(timer); timer = setTimeout(fn, delay); }; }
})();
