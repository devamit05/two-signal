{{-- Chip-based message field. Expects: $fieldId, $fieldName, $value, optional $multiline, $required, $placeholder --}}
@php
    $fieldId = $fieldId ?? 'body';
    $fieldName = $fieldName ?? $fieldId;
    $value = old($fieldName, $value ?? '');
    $multiline = $multiline ?? false;
    $required = $required ?? false;
    $placeholder = $placeholder ?? '';
    $allowLinks = $allowLinks ?? false;
    $sourceEditor = $sourceEditor ?? ($multiline && \App\Support\EmailHtml::isHtmlFragment($value));
    $dynamicValues = $dynamicValues ?? \App\Support\DynamicValueCatalog::active();
    $chipMap = $dynamicValues->mapWithKeys(fn ($v) => [$v->key => $v->label])->all();
    $deepLinkPrefix = \App\Support\EmailLink::prefix();
    $deepLinkJs = [
        'scheme' => config('deeplinks.scheme', 'bricksearchapp'),
        'prefix' => $deepLinkPrefix,
        'schemes' => \App\Support\EmailLink::schemes(),
        'example' => rtrim($deepLinkPrefix, '/').'/72037',
    ];
@endphp

<div class="chip-field" data-chip-field="{{ $fieldId }}" @if($allowLinks) data-allow-links="1" @endif @if($sourceEditor) data-source-editor="1" @endif>
    @if($sourceEditor)
        <textarea
            id="{{ $fieldId }}"
            name="{{ $fieldName }}"
            class="chip-field-value chip-field-source"
            rows="16"
            @if($required) required @endif
        >{{ $value }}</textarea>
    @elseif($multiline)
        <textarea
            id="{{ $fieldId }}"
            name="{{ $fieldName }}"
            class="chip-field-value chip-field-sync"
            hidden
            tabindex="-1"
            @if($required) required @endif
        >{{ $value }}</textarea>
        <div
            id="{{ $fieldId }}-editor"
            class="chip-editor chip-editor-multi"
            contenteditable="true"
            role="textbox"
            data-placeholder="{{ $placeholder }}"
            data-multiline="1"
        ></div>
    @else
        <input
            type="hidden"
            id="{{ $fieldId }}"
            name="{{ $fieldName }}"
            value="{{ $value }}"
            @if($required) required @endif
            class="chip-field-value"
        >
        <div
            id="{{ $fieldId }}-editor"
            class="chip-editor chip-editor-single"
            contenteditable="true"
            role="textbox"
            data-placeholder="{{ $placeholder }}"
        ></div>
    @endif

    <div class="dyn-insert" data-target="{{ $fieldId }}">
        <div class="dyn-insert-label">
            Insert tag
            <a href="{{ route('dynamic-values.index') }}" class="muted" style="font-weight:500;margin-left:0.35rem">Manage</a>
        </div>
        <div class="liquid-chip-row">
            @forelse($dynamicValues as $dyn)
                <button
                    type="button"
                    class="liquid-chip dyn-insert-btn"
                    data-key="{{ $dyn->key }}"
                    data-label="{{ $dyn->label }}"
                    title="Inserts as a tag · resolves from {{ $dyn->source }}"
                >
                    {{ $dyn->label }}
                </button>
            @empty
                <span class="muted" style="font-size:0.85rem">No tags — <a href="{{ route('dynamic-values.index') }}">set them up</a></span>
            @endforelse
        </div>
    </div>

    @if($allowLinks)
        <div class="link-insert" data-target="{{ $fieldId }}">
            <div class="dyn-insert-label">Insert link</div>
            <div class="liquid-chip-row">
                <button type="button" class="liquid-chip insert-link-btn" data-link-kind="web">Add hyperlink</button>
                <button type="button" class="liquid-chip insert-link-btn" data-link-kind="deeplink">Add deeplink</button>
                <button type="button" class="liquid-chip insert-image-btn">Add image</button>
            </div>
            <p class="hint" style="margin:0.35rem 0 0">Select text first for a labelled link, or add an image by URL. Images can optionally open a web link or app deeplink.</p>
            <div class="link-popover" hidden>
                <div class="field" style="margin-bottom:0.65rem">
                    <label>Link text</label>
                    <input type="text" class="link-popover-label" placeholder="View the deal">
                </div>
                <div class="field" style="margin-bottom:0.65rem">
                    <label class="link-popover-url-label">URL</label>
                    <input type="text" class="link-popover-url" placeholder="https://">
                </div>
                <p class="hint link-popover-hint" style="margin:0 0 0.65rem"></p>
                <div class="actions" style="margin:0">
                    <button type="button" class="btn primary link-popover-save">Add link</button>
                    <button type="button" class="btn link-popover-cancel">Cancel</button>
                </div>
            </div>
            <div class="image-popover" hidden>
                <div class="field" style="margin-bottom:0.65rem">
                    <label>Image URL</label>
                    <input type="text" class="image-popover-src" placeholder="https://…/image.jpg">
                    <button type="button" class="btn image-popover-library" style="margin-top:0.4rem">Choose from library</button>
                </div>
                <div class="field" style="margin-bottom:0.65rem">
                    <label>Alt text (optional)</label>
                    <input type="text" class="image-popover-alt" placeholder="LEGO set photo">
                </div>
                <div class="field" style="margin-bottom:0.65rem">
                    <label>Link when tapped (optional)</label>
                    <input type="text" class="image-popover-href" placeholder="https:// or bricksearchapp://">
                </div>
                <p class="hint" style="margin:0 0 0.65rem">Hosted https image only. Recipients see the picture in the email; the optional link can be a website or app deeplink.</p>
                <div class="actions" style="margin:0">
                    <button type="button" class="btn primary image-popover-save">Add image</button>
                    <button type="button" class="btn image-popover-cancel">Cancel</button>
                </div>
            </div>
        </div>
    @endif
</div>

@once
<style>
    .chip-editor {
        width: 100%;
        border: 1px solid var(--line);
        background: #fff;
        border-radius: 8px;
        padding: 0.7rem 0.8rem;
        font: inherit;
        color: var(--ink);
        line-height: 1.45;
        min-height: 2.6rem;
    }
    .chip-editor-multi { min-height: 140px; white-space: pre-wrap; }
    .chip-field-source {
        width: 100%;
        border: 1px solid var(--line);
        background: #fff;
        border-radius: 8px;
        padding: 0.7rem 0.8rem;
        font: 0.82rem/1.45 ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        color: var(--ink);
        min-height: 140px;
        resize: vertical;
    }
    .chip-field-source:focus {
        outline: 2px solid var(--accent-soft);
        border-color: var(--accent);
    }
    .chip-field-source.chip-editor-error { border-color: var(--danger); }
    .chip-editor:focus {
        outline: 2px solid var(--accent-soft);
        border-color: var(--accent);
    }
    .chip-editor-error { border-color: var(--danger); }
    .chip-editor:empty:before {
        content: attr(data-placeholder);
        color: var(--muted);
        pointer-events: none;
    }
    .msg-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.2rem;
        vertical-align: baseline;
        margin: 0 0.12rem;
        padding: 0.12rem 0.55rem;
        border-radius: 999px;
        background: var(--accent-soft);
        color: var(--accent);
        border: 1px solid transparent;
        font-size: 0.82em;
        font-weight: 700;
        line-height: 1.4;
        user-select: none;
        cursor: default;
        white-space: nowrap;
    }
    .msg-tag::before {
        content: '';
        width: 0.4rem;
        height: 0.4rem;
        border-radius: 50%;
        background: var(--accent);
        opacity: 0.7;
    }
    .dyn-insert { margin: 0.45rem 0 0.25rem; }
    .dyn-insert-label {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--muted);
        margin-bottom: 0.4rem;
    }
    .liquid-chip-row { display: flex; flex-wrap: wrap; gap: 0.4rem; }
    .liquid-chip {
        border: 1px solid var(--line);
        background: #fff;
        color: var(--ink);
        font: inherit;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 0.35rem 0.65rem;
        border-radius: 999px;
        cursor: pointer;
    }
    .liquid-chip:hover { border-color: var(--accent); color: var(--accent); }
    .msg-link {
        color: var(--accent);
        font-weight: 600;
        text-decoration: underline;
        cursor: pointer;
    }
    .link-insert { margin: 0.65rem 0 0.25rem; }
    .link-popover, .image-popover {
        margin-top: 0.65rem;
        padding: 0.85rem;
        border: 1px solid var(--line);
        border-radius: 8px;
        background: var(--bg-2);
        max-width: 28rem;
    }
    .msg-image {
        display: block;
        margin: 0.55rem 0;
        max-width: 22rem;
        border: 1px solid var(--line);
        border-radius: 8px;
        overflow: hidden;
        background: #fff;
        cursor: pointer;
    }
    .msg-image img {
        display: block;
        width: 100%;
        height: auto;
    }
    .msg-image-link {
        display: block;
        padding: 0.35rem 0.55rem;
        font-size: 0.75rem;
        color: var(--accent);
        word-break: break-all;
    }
</style>
<script>
(() => {
    if (window.__chipComposerBound) return;
    window.__chipComposerBound = true;

    const chipLabels = @json($chipMap);
    const deepLink = @json($deepLinkJs);
    const linkSchemeRe = deepLink.schemes.map(s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');

    function liquidForKey(key) {
        return '{' + '{ ' + key + ' }}';
    }

    function createChip(key, label) {
        const span = document.createElement('span');
        span.className = 'msg-tag';
        span.contentEditable = 'false';
        span.dataset.key = key;
        span.textContent = label || chipLabels[key] || key;
        return span;
    }

    function createLink(label, url) {
        const a = document.createElement('a');
        a.className = 'msg-link';
        a.href = url;
        a.dataset.href = url;
        a.contentEditable = 'false';
        a.target = '_blank';
        a.rel = 'noopener';
        a.textContent = label || url;
        a.title = url;
        return a;
    }

    function createImage(src, alt, href) {
        const wrap = document.createElement('span');
        wrap.className = 'msg-image';
        wrap.contentEditable = 'false';
        wrap.dataset.src = src;
        wrap.dataset.alt = alt || '';
        wrap.dataset.href = href || '';
        wrap.title = href ? src + ' → ' + href : src;
        const img = document.createElement('img');
        img.src = src;
        img.alt = alt || '';
        wrap.appendChild(img);
        if (href) {
            const cap = document.createElement('span');
            cap.className = 'msg-image-link';
            cap.textContent = href;
            wrap.appendChild(cap);
        }
        return wrap;
    }

    function parseToEditor(editor, raw) {
        editor.innerHTML = '';
        if (!raw) return;
        const re = new RegExp(
            [
                '\\[\\!\\[([^\\]]*)\\]\\((https?:\\/\\/[^)\\s]+)\\)\\]\\(((?:' + linkSchemeRe + '):\\/\\/[^)\\s]+)\\)',
                '!\\[([^\\]]*)\\]\\((https?:\\/\\/[^)\\s]+)\\)',
                '\\{\\{\\s*([a-zA-Z0-9_.]+)(?:\\s*\\|[^}]*)?\\s*\\}\\}',
                '\\[([^\\]]+)\\]\\(((?:' + linkSchemeRe + '):\\/\\/[^)\\s]+)\\)',
            ].join('|'),
            'g'
        );
        let last = 0;
        let match;
        while ((match = re.exec(raw)) !== null) {
            if (match.index > last) {
                editor.appendChild(document.createTextNode(raw.slice(last, match.index)));
            }
            if (match[2]) {
                editor.appendChild(createImage(match[2], match[1] || '', match[3] || ''));
            } else if (match[5]) {
                editor.appendChild(createImage(match[5], match[4] || '', ''));
            } else if (match[6]) {
                editor.appendChild(createChip(match[6], chipLabels[match[6]] || match[6]));
            } else if (match[8]) {
                editor.appendChild(createLink(match[7], match[8]));
            }
            last = match.index + match[0].length;
        }
        if (last < raw.length) {
            editor.appendChild(document.createTextNode(raw.slice(last)));
        }
    }

    function serializeEditor(editor) {
        let out = '';
        const walk = (node) => {
            if (node.nodeType === Node.TEXT_NODE) {
                out += node.nodeValue || '';
                return;
            }
            if (node.nodeType !== Node.ELEMENT_NODE) return;
            if (node.classList?.contains('msg-tag')) {
                out += liquidForKey(node.dataset.key || node.textContent.trim());
                return;
            }
            if (node.classList?.contains('msg-image')) {
                const src = node.dataset.src || '';
                const alt = node.dataset.alt || '';
                const href = node.dataset.href || '';
                const md = '![' + alt + '](' + src + ')';
                out += href ? '[' + md + '](' + href + ')' : md;
                return;
            }
            if (node.classList?.contains('msg-link')) {
                const label = (node.textContent || '').trim();
                const href = node.dataset.href || node.getAttribute('href') || '';
                out += '[' + label + '](' + href + ')';
                return;
            }
            if (node.tagName === 'BR') {
                out += '\n';
                return;
            }
            if (node.tagName === 'DIV' || node.tagName === 'P') {
                if (out.length && !out.endsWith('\n')) out += '\n';
            }
            node.childNodes.forEach(walk);
        };
        editor.childNodes.forEach(walk);
        return out.replace(/\u00a0/g, ' ');
    }

    function syncField(wrap) {
        if (wrap?.dataset.sourceEditor) return;
        const input = wrap.querySelector('.chip-field-value');
        const editor = wrap.querySelector('.chip-editor');
        if (!input || !editor) return;
        input.value = serializeEditor(editor);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function insertIntoTextarea(textarea, text) {
        if (!textarea) return;
        const start = textarea.selectionStart ?? textarea.value.length;
        const end = textarea.selectionEnd ?? start;
        const val = textarea.value || '';
        textarea.value = val.slice(0, start) + text + val.slice(end);
        const pos = start + text.length;
        textarea.selectionStart = pos;
        textarea.selectionEnd = pos;
        textarea.focus();
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function validateChipFields(form) {
        let ok = true;
        form.querySelectorAll('[data-chip-field]').forEach(wrap => {
            syncField(wrap);
            const input = wrap.querySelector('.chip-field-value');
            const editor = wrap.querySelector('.chip-editor');
            const source = wrap.querySelector('.chip-field-source');
            if (input?.required && !(input.value || '').trim()) {
                ok = false;
                editor?.classList.add('chip-editor-error');
                source?.classList.add('chip-editor-error');
            } else {
                editor?.classList.remove('chip-editor-error');
                source?.classList.remove('chip-editor-error');
            }
        });
        return ok;
    }

    function placeCaretAfter(node) {
        const range = document.createRange();
        const sel = window.getSelection();
        range.setStartAfter(node);
        range.collapse(true);
        sel.removeAllRanges();
        sel.addRange(range);
    }

    function insertChip(editor, key, label) {
        editor.focus();
        const sel = window.getSelection();
        let range;
        if (sel.rangeCount && editor.contains(sel.anchorNode)) {
            range = sel.getRangeAt(0);
            range.deleteContents();
        } else {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        }
        const chip = createChip(key, label);
        const space = document.createTextNode(' ');
        range.insertNode(space);
        range.insertNode(chip);
        placeCaretAfter(space);
        editor.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function initField(wrap) {
        if (wrap.dataset.sourceEditor) {
            const textarea = wrap.querySelector('.chip-field-value');
            if (!textarea || textarea.dataset.ready) return;
            textarea.dataset.ready = '1';
            wrap.closest('form')?.addEventListener('submit', (e) => {
                if (!validateChipFields(wrap.closest('form'))) {
                    e.preventDefault();
                }
            });
            return;
        }

        const input = wrap.querySelector('.chip-field-value');
        const editor = wrap.querySelector('.chip-editor');
        if (!input || !editor || editor.dataset.ready) return;
        editor.dataset.ready = '1';
        parseToEditor(editor, input.value || '');

        editor.addEventListener('input', () => syncField(wrap));
        editor.addEventListener('blur', () => syncField(wrap));

        // Block Enter in single-line editors
        editor.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !editor.dataset.multiline) {
                e.preventDefault();
            }
            // Backspace deletes whole chip
            if (e.key === 'Backspace') {
                const sel = window.getSelection();
                if (!sel.rangeCount) return;
                const range = sel.getRangeAt(0);
                if (!range.collapsed) return;
                const node = range.startContainer;
                if (node.nodeType === Node.TEXT_NODE && range.startOffset === 0) {
                    const prev = node.previousSibling;
                    if (prev?.classList?.contains('msg-tag') || prev?.classList?.contains('msg-link') || prev?.classList?.contains('msg-image')) {
                        e.preventDefault();
                        prev.remove();
                        syncField(wrap);
                    }
                }
            }
        });

        wrap.closest('form')?.addEventListener('submit', (e) => {
            if (!validateChipFields(wrap.closest('form'))) {
                e.preventDefault();
            }
        });
    }

    // This script is emitted with the first chip field, before later fields
    // (the email body) exist. Init again once the rest of the form is parsed.
    function initAllChipFields() {
        document.querySelectorAll('[data-chip-field]').forEach(initField);
    }

    initAllChipFields();
    document.addEventListener('DOMContentLoaded', initAllChipFields);

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.dyn-insert-btn');
        if (!btn) return;
        const wrap = btn.closest('.dyn-insert');
        const targetId = wrap?.dataset.target;
        const field = document.querySelector(`[data-chip-field="${targetId}"]`);
        if (field?.dataset.sourceEditor) {
            const textarea = field.querySelector('.chip-field-value');
            if (!textarea) return;
            insertIntoTextarea(textarea, liquidForKey(btn.dataset.key));
            return;
        }
        const editor = field?.querySelector('.chip-editor');
        if (!editor) return;
        insertChip(editor, btn.dataset.key, btn.dataset.label);
        syncField(field);
    });

    function allowedScheme(url) {
        const match = String(url || '').match(/^([a-z][a-z0-9+.-]*):\/\//i);
        return match ? deepLink.schemes.includes(match[1].toLowerCase()) : false;
    }

    function normalizeUrl(raw, kind) {
        let url = (raw || '').trim();
        if (!url) return '';
        const hasScheme = /^[a-z][a-z0-9+.-]*:/i.test(url);
        if (!hasScheme) {
            url = kind === 'deeplink'
                ? deepLink.prefix + url.replace(/^\/+/, '')
                : 'https://' + url;
        }
        return allowedScheme(url) ? url : '';
    }

    function applyLinkKind(field, kind, url) {
        const isDeep = kind === 'deeplink' || (url && String(url).toLowerCase().startsWith(deepLink.scheme + '://'));
        const labelEl = field.querySelector('.link-popover-label');
        const urlEl = field.querySelector('.link-popover-url');
        const urlLabel = field.querySelector('.link-popover-url-label');
        const hint = field.querySelector('.link-popover-hint');
        field.dataset.linkKind = isDeep ? 'deeplink' : 'web';
        if (labelEl) labelEl.placeholder = isDeep ? 'Open in Brick Search' : 'View the deal';
        if (urlLabel) urlLabel.textContent = isDeep ? 'Deeplink' : 'URL';
        if (urlEl) urlEl.placeholder = isDeep ? deepLink.example : 'https://';
        if (hint) {
            hint.textContent = isDeep
                ? 'Opens the Brick Search app. Paste a full deeplink or just the set path, e.g. 72037.'
                : 'https links open in the browser.';
        }
        return isDeep ? 'deeplink' : 'web';
    }

    function closeLinkPopovers() {
        document.querySelectorAll('.link-popover, .image-popover').forEach(el => { el.hidden = true; });
    }

    function normalizeImageSrc(raw) {
        let url = (raw || '').trim();
        if (!url) return '';
        if (!/^https?:\/\//i.test(url)) url = 'https://' + url;
        return /^https?:\/\/\S+$/i.test(url) ? url : '';
    }

    function insertNodeAt(editor, node, replace) {
        if (replace && editor.contains(replace)) {
            replace.replaceWith(node);
            placeCaretAfter(node);
            editor.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        editor.focus();
        const sel = window.getSelection();
        let range = editor.__savedLinkRange || null;
        if (!range && sel.rangeCount && editor.contains(sel.anchorNode)) {
            range = sel.getRangeAt(0);
        }
        if (!range || !editor.contains(range.commonAncestorContainer)) {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        }
        range.deleteContents();
        const space = document.createTextNode(' ');
        range.insertNode(space);
        range.insertNode(node);
        placeCaretAfter(space);
        editor.__savedLinkRange = null;
        editor.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function openImagePopover(field, { src = '', alt = '', href = '', replace = null } = {}) {
        const pop = field.querySelector('.image-popover');
        const srcEl = field.querySelector('.image-popover-src');
        const altEl = field.querySelector('.image-popover-alt');
        const hrefEl = field.querySelector('.image-popover-href');
        if (!pop || !srcEl) return;
        closeLinkPopovers();
        srcEl.value = src;
        if (altEl) altEl.value = alt;
        if (hrefEl) hrefEl.value = href;
        pop.hidden = false;
        field.__replaceImage = replace || null;
        const saveBtn = field.querySelector('.image-popover-save');
        if (saveBtn) saveBtn.textContent = replace ? 'Update image' : 'Add image';
        srcEl.focus();
    }

    function openLinkPopover(field, { label = '', url = '', replace = null, kind = 'web' } = {}) {
        const pop = field.querySelector('.link-popover');
        const labelEl = field.querySelector('.link-popover-label');
        const urlEl = field.querySelector('.link-popover-url');
        if (!pop || !labelEl || !urlEl) return;
        closeLinkPopovers();
        const resolvedKind = applyLinkKind(field, kind, url);
        labelEl.value = label;
        urlEl.value = url || (resolvedKind === 'deeplink' ? deepLink.prefix : '');
        pop.hidden = false;
        pop.dataset.replace = replace ? '1' : '';
        field.__replaceLink = replace || null;
        if (resolvedKind === 'deeplink' && urlEl.value === deepLink.prefix) {
            urlEl.focus();
            urlEl.setSelectionRange(urlEl.value.length, urlEl.value.length);
        } else {
            (label ? urlEl : labelEl).focus();
        }
    }

    function insertLinkAt(editor, label, url, replace) {
        insertNodeAt(editor, createLink(label, url), replace);
    }

    document.addEventListener('click', (e) => {
        const imageBtn = e.target.closest('.insert-image-btn');
        if (imageBtn) {
            const field = imageBtn.closest('[data-chip-field]');
            const editor = field?.querySelector('.chip-editor');
            if (!field || !editor) return;
            editor.__savedLinkRange = null;
            const sel = window.getSelection();
            if (sel.rangeCount && editor.contains(sel.anchorNode)) {
                editor.__savedLinkRange = sel.getRangeAt(0).cloneRange();
            }
            openImagePopover(field);
            return;
        }

        const existingImage = e.target.closest('.msg-image');
        const imageField = existingImage?.closest('[data-allow-links][data-chip-field]');
        if (existingImage && imageField) {
            e.preventDefault();
            const editor = imageField.querySelector('.chip-editor');
            if (editor) editor.__savedLinkRange = null;
            openImagePopover(imageField, {
                src: existingImage.dataset.src || '',
                alt: existingImage.dataset.alt || '',
                href: existingImage.dataset.href || '',
                replace: existingImage,
            });
            return;
        }

        const openBtn = e.target.closest('.insert-link-btn');
        if (openBtn) {
            const field = openBtn.closest('[data-chip-field]');
            const editor = field?.querySelector('.chip-editor');
            if (!field || !editor) return;
            const kind = openBtn.dataset.linkKind || 'web';
            const sel = window.getSelection();
            let label = '';
            let url = '';
            if (sel.rangeCount && editor.contains(sel.anchorNode)) {
                editor.__savedLinkRange = sel.getRangeAt(0).cloneRange();
                label = sel.toString().trim();
                if (new RegExp('^(?:' + linkSchemeRe + '):\\/\\/', 'i').test(label)) url = label;
            } else {
                editor.__savedLinkRange = null;
            }
            const saveBtn = field.querySelector('.link-popover-save');
            if (saveBtn) saveBtn.textContent = kind === 'deeplink' ? 'Add deeplink' : 'Add link';
            openLinkPopover(field, { label, url, kind });
            return;
        }

        const existing = e.target.closest('.msg-link');
        const field = existing?.closest('[data-allow-links][data-chip-field]');
        if (existing && field) {
            e.preventDefault();
            const editor = field.querySelector('.chip-editor');
            if (editor) editor.__savedLinkRange = null;
            const currentUrl = existing.dataset.href || existing.getAttribute('href') || '';
            const saveBtn = field.querySelector('.link-popover-save');
            if (saveBtn) saveBtn.textContent = 'Update link';
            openLinkPopover(field, {
                label: (existing.textContent || '').trim(),
                url: currentUrl,
                replace: existing,
                kind: String(currentUrl).toLowerCase().startsWith(deepLink.scheme + '://') ? 'deeplink' : 'web',
            });
            return;
        }

        if (
            !e.target.closest('.link-popover')
            && !e.target.closest('.image-popover')
            && !e.target.closest('.insert-link-btn')
            && !e.target.closest('.insert-image-btn')
            && !e.target.closest('.media-modal')
        ) {
            closeLinkPopovers();
        }
    });

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.image-popover-library');
        if (!btn) return;
        const field = btn.closest('[data-chip-field]');
        if (!field || !window.openMediaPicker) return;
        window.openMediaPicker((asset) => {
            const srcEl = field.querySelector('.image-popover-src');
            const altEl = field.querySelector('.image-popover-alt');
            if (srcEl) srcEl.value = asset.url;
            if (altEl && !altEl.value.trim()) altEl.value = asset.alt || asset.name || '';
            field.querySelector('.image-popover')?.removeAttribute('hidden');
        });
    });

    document.addEventListener('click', (e) => {
        const imageSave = e.target.closest('.image-popover-save');
        const imageCancel = e.target.closest('.image-popover-cancel');
        if (imageSave || imageCancel) {
            const field = e.target.closest('[data-chip-field]');
            const editor = field?.querySelector('.chip-editor');
            const pop = field?.querySelector('.image-popover');
            if (imageCancel) {
                if (pop) pop.hidden = true;
                return;
            }
            if (!field || !editor) return;
            const src = normalizeImageSrc(field.querySelector('.image-popover-src')?.value || '');
            if (!src) {
                field.querySelector('.image-popover-src')?.focus();
                return;
            }
            const alt = (field.querySelector('.image-popover-alt')?.value || '').trim();
            const hrefRaw = (field.querySelector('.image-popover-href')?.value || '').trim();
            const href = hrefRaw
                ? normalizeUrl(hrefRaw, hrefRaw.toLowerCase().startsWith(deepLink.scheme + '://') ? 'deeplink' : 'web')
                : '';
            if (hrefRaw && !href) {
                field.querySelector('.image-popover-href')?.focus();
                return;
            }
            insertNodeAt(editor, createImage(src, alt, href), field.__replaceImage || null);
            field.__replaceImage = null;
            if (pop) pop.hidden = true;
            syncField(field);
            return;
        }

        const save = e.target.closest('.link-popover-save');
        const cancel = e.target.closest('.link-popover-cancel');
        if (!save && !cancel) return;
        const field = e.target.closest('[data-chip-field]');
        const editor = field?.querySelector('.chip-editor');
        const pop = field?.querySelector('.link-popover');
        if (cancel) {
            if (pop) pop.hidden = true;
            return;
        }
        if (!save || !field || !editor) return;
        const label = (field.querySelector('.link-popover-label')?.value || '').trim();
        const url = normalizeUrl(
            field.querySelector('.link-popover-url')?.value || '',
            field.dataset.linkKind || 'web'
        );
        if (!url) {
            field.querySelector('.link-popover-url')?.focus();
            return;
        }
        insertLinkAt(editor, label || url, url, field.__replaceLink || null);
        field.__replaceLink = null;
        if (pop) pop.hidden = true;
        syncField(field);
    });

    window.initChipFields = initAllChipFields;
})();
</script>
@include('partials.media-picker')
@endonce
