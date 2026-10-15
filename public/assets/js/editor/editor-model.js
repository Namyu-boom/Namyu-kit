(() => {
    function parseJson(value, fallback) {
        try {
            return JSON.parse(value || '');
        } catch {
            return fallback;
        }
    }
    function finite(value, fallback) {
        const n = Number(value);
        return Number.isFinite(n) ? n : fallback;
    }
    function normalizeDoc(value, pageKey = 'home') {
        const base = value && typeof value === 'object' ? value : {};
        const commonLayer = pageKey === 'common-header';
        base.canvas = Object.assign(
            {
                width: 1920,
                height: 1080,
                background: commonLayer ? 'transparent' : '#f0e9f5',
                backgroundImage: '',
                overflow: 'hidden',
                hideCommon: false,
            },
            base.canvas || {},
        );
        delete base.canvas.showHeader;
        base.mobile = Object.assign(
            { enabled: false, width: 390, height: 1080, blocks: {} },
            base.mobile || {},
        );
        base.mobile.blocks = base.mobile.blocks || {};
        base.tablet = Object.assign(
            { enabled: false, width: 1024, height: 1080, blocks: {} },
            base.tablet || {},
        );
        base.tablet.blocks = base.tablet.blocks || {};
        base.seo = Object.assign({ title: '', description: '' }, base.seo || {});
        base.grid = Object.assign(
            { columns: 3, tabletColumns: 2, mobileColumns: 1, gap: 24, rowHeight: 240 },
            base.grid || {},
        );
        base.tokens = base.tokens && typeof base.tokens === 'object' ? base.tokens : {};
        base.mode = base.mode === 'grid' ? 'grid' : 'free';
        base.blocks = Array.isArray(base.blocks) ? base.blocks.map(normalizeBlock) : [];
        return base;
    }
    function normalizeBlock(block, index = 0) {
        const style = block.style || {};
        return {
            id: String(block.id || `block-${Date.now()}-${index}`),
            type: String(block.type || 'text'),
            content: String(block.content || ''),
            code: Object.fromEntries(['html', 'css', 'js'].map(key => [key, String(block.code?.[key] || '').slice(0, 16384)])),
            source: String(block.source || ''),
            naturalWidth: Math.max(0, finite(block.naturalWidth, 0)),
            naturalHeight: Math.max(0, finite(block.naturalHeight, 0)),
            link: ['image', 'code'].includes(block.type) ? '' : String(block.link || ''),
            binding: String(block.binding || ''),
            locked: block.locked === true,
            visibility: ['all', 'guest', 'member', 'admin', 'owner', 'hidden'].includes(block.visibility)
                ? block.visibility
                : 'all',
            groupId: String(block.groupId || ''),
            token: String(block.token || ''),
            x: finite(block.x, 80 + index * 20),
            y: finite(block.y, 80 + index * 20),
            width: Math.max(20, finite(block.width, 320)),
            height: Math.max(block.type === 'image' ? 1 : 20, finite(block.height, 120)),
            zIndex: finite(block.zIndex, index + 1),
            effect: block.effect || {
                name: 'none',
                duration: 700,
                delay: 0,
                distance: 30,
                iteration: 'once',
            },
            hover: block.hover || {
                name: 'none',
                duration: 220,
                distance: 8,
                color: '#ffffff',
                background: '#816d8e',
            },
            style: {
                textAlign: ['left', 'center', 'right', 'justify'].includes(style.textAlign)
                    ? style.textAlign
                    : 'left',
                letterSpacing: finite(style.letterSpacing, 0),
                lineHeight: Math.max(
                    1,
                    finite(style.lineHeight, finite(style.fontSize, block.type === 'text' ? 32 : 18) * 1.5),
                ),
                fontSize: finite(style.fontSize, block.type === 'text' ? 32 : 18),
                color: String(style.color || '#403747'),
                background:
                    block.type === 'image' ? 'transparent' : String(style.background || 'transparent'),
                borderRadius:
                    block.type === 'image'
                        ? 0
                        : finite(style.borderRadius, block.type === 'button' ? 28 : 12),
                borderWidth: block.type === 'image' ? 0 : Math.max(0, finite(style.borderWidth, 0)),
                borderColor: String(style.borderColor || '#ded3e4'),
                fontFamily: ['nexon', 'score', 'kopub'].includes(style.fontFamily)
                    ? 'noto-sans'
                    : String(style.fontFamily || (block.type === 'text' ? 'display' : 'body')),
            },
        };
    }

    window.NamyuEditorModel = { parseJson, finite, normalizeDoc, normalizeBlock };
})();
