// Visual editor for blog posts and campaign emails. Website HTML is cleaned in an inert document before it is shown,
// so nothing from a post can run inside this application.
const ALLOWED_TAGS = new Set('P,H1,H2,H3,H4,H5,H6,UL,OL,LI,A,STRONG,B,EM,I,U,S,BLOCKQUOTE,BR,HR,IMG,FIGURE,FIGCAPTION,DIV,SPAN,CODE,PRE,TABLE,THEAD,TBODY,TFOOT,TR,TH,TD,SUP,SUB,CITE,FONT'.split(','));
const KEPT_ATTRIBUTES = new Set('href,src,alt,title,class,id,target,rel,width,height,colspan,rowspan,srcset,sizes,loading,decoding,style,color'.split(','));
const PASTED_ATTRIBUTES = new Set(['href', 'src', 'alt', 'colspan', 'rowspan']);

function isSafeAddress(value) {
    const address = value.replace(/[\u0000-\u0020]+/g, '');
    return !/^[a-z][a-z0-9+.-]*:/i.test(address) || /^(https?|mailto|tel):/i.test(address);
}

function clean(html, attributes = KEPT_ATTRIBUTES) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    let removed = false;
    [...parsed.body.querySelectorAll('*')].forEach((element) => {
        if (!parsed.body.contains(element)) return;
        if (!ALLOWED_TAGS.has(element.tagName)) {
            removed = true;
            if (/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|SVG|MATH|TEMPLATE|NOSCRIPT)$/i.test(element.tagName)) element.remove();
            else element.replaceWith(...element.childNodes);
            return;
        }
        [...element.attributes].forEach(({ name, value }) => {
            if (!attributes.has(name) || (['href', 'src'].includes(name) && !isSafeAddress(value))) {
                removed = true;
                element.removeAttribute(name);
            }
        });
    });
    return { html: parsed.body.innerHTML, removed };
}

function escapeText(text) {
    const holder = document.createElement('div');
    holder.textContent = text;
    return holder.innerHTML;
}

// Photos straight from a phone are too large for email. Small images and GIFs are left as they are.
async function shrinkImage(file) {
    if (file.size < 300_000 || file.type === 'image/gif') return file;
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 1200 / bitmap.width);
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(bitmap.width * scale), height: Math.round(bitmap.height * scale) });
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
    return blob ? new File([blob], 'image.jpg', { type: 'image/jpeg' }) : file;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('blogEditor', () => ({
        mode: 'visual',
        blocked: false,
        dirty: false,
        active: {},
        range: null,
        linkOpen: false,
        linkUrl: '',
        linkError: '',
        uploading: false,

        init() {
            if (this.$refs.visual) this.showHtml(this.$wire.content || '');
            this.warnBeforeLeaving = (event) => { if (this.dirty) event.preventDefault(); };
            this.trackSelection = () => this.readFormats();
            window.addEventListener('beforeunload', this.warnBeforeLeaving);
            document.addEventListener('selectionchange', this.trackSelection);
        },
        destroy() {
            window.removeEventListener('beforeunload', this.warnBeforeLeaving);
            document.removeEventListener('selectionchange', this.trackSelection);
        },
        showHtml(html) {
            const result = clean(html);
            // Showing only part of a post would lose the rest on save, so such posts stay in HTML mode.
            this.blocked = result.removed;
            this.mode = result.removed ? 'html' : 'visual';
            this.$refs.html.value = html;
            if (!result.removed) this.$refs.visual.innerHTML = result.html;
        },
        toggleMode() {
            if (this.mode === 'visual') { this.$refs.html.value = this.$wire.content || ''; this.mode = 'html'; return; }
            this.showHtml(this.$refs.html.value);
        },
        store(value) {
            this.dirty = true;
            this.$wire.$set('content', value, false);
        },
        storeVisual() {
            const { visual } = this.$refs;
            this.store(visual.textContent.trim() === '' && !visual.querySelector('img,hr') ? '' : visual.innerHTML);
        },
        format(command, value = null) {
            this.$refs.visual.focus();
            document.execCommand('defaultParagraphSeparator', false, 'p');
            document.execCommand(command, false, value);
            this.storeVisual();
            this.readFormats();
        },
        block(tag) {
            this.format('formatBlock', this.active.block === tag ? 'p' : tag);
        },
        readFormats() {
            const selection = document.getSelection();
            if (!selection?.anchorNode || !this.$refs.visual?.contains(selection.anchorNode)) return;
            this.rememberSelection();
            this.active = {
                bold: document.queryCommandState('bold'), italic: document.queryCommandState('italic'), underline: document.queryCommandState('underline'),
                ul: document.queryCommandState('insertUnorderedList'), ol: document.queryCommandState('insertOrderedList'),
                block: document.queryCommandValue('formatBlock').toLowerCase(),
            };
        },
        paste(event) {
            const image = [...event.clipboardData.files].find((file) => file.type.startsWith('image/'));
            if (image && this.$refs.imageFile) { this.uploadImage(image); return; }
            const html = event.clipboardData.getData('text/html');
            const text = event.clipboardData.getData('text/plain');
            const value = html ? clean(html, PASTED_ATTRIBUTES).html : text.split(/\n{2,}/).map((part) => escapeText(part).replace(/\n/g, '<br>')).join('</p><p>');
            document.execCommand('insertHTML', false, !html && /\n{2,}/.test(text) ? `<p>${value}</p>` : value);
            this.storeVisual();
        },
        // The colour picker takes the focus, so the last selection in the text is used.
        rememberSelection() {
            const selection = document.getSelection();
            if (selection.rangeCount && this.$refs.visual?.contains(selection.anchorNode)) this.range = selection.getRangeAt(0).cloneRange();
        },
        colour(value) {
            this.restoreSelection();
            this.format('foreColor', value);
        },
        insertTag(name) {
            const field = document.activeElement?.matches('[data-tag-target]') ? document.activeElement : this.$root.querySelector('textarea[data-tag-target]');
            if (!field) { this.restoreSelection(); this.format('insertText', `{{${name}}}`); this.$wire.$refresh(); return; }
            field.setRangeText(`{{${name}}}`, field.selectionStart, field.selectionEnd, 'end');
            field.focus();
            field.dispatchEvent(new Event('input', { bubbles: true }));
        },
        async uploadImage(file) {
            if (!file) return;
            this.rememberSelection();
            this.uploading = true;
            try {
                const ready = await shrinkImage(file);
                await new Promise((resolve, reject) => this.$wire.upload('image', ready, resolve, reject));
                const address = await this.$wire.addImage();
                if (address) { const { width } = await createImageBitmap(ready); this.restoreSelection(); this.format('insertHTML', `<img src="${address}" alt="" width="${Math.min(600, width)}">`); }
            } catch { window.alert('The image could not be added. Use a JPG, PNG or GIF under 2.5 MB.'); } finally { this.uploading = false; }
        },
        openLink() {
            const selection = document.getSelection();
            this.range = selection.rangeCount && this.$refs.visual.contains(selection.anchorNode) ? selection.getRangeAt(0).cloneRange() : null;
            this.linkUrl = selection.anchorNode?.parentElement?.closest('a')?.getAttribute('href') || '';
            this.linkError = '';
            this.linkOpen = true;
            this.$nextTick(() => this.$refs.link.focus());
        },
        applyLink() {
            const address = this.linkUrl.trim();
            if (!/^(https?:\/\/|mailto:|tel:)\S+$/i.test(address)) { this.linkError = 'Start the address with https://'; return; }
            this.restoreSelection();
            if (!this.range || this.range.collapsed) this.format('insertHTML', `<a href="${escapeText(address).replace(/"/g, '&quot;')}">${escapeText(address)}</a>`);
            else this.format('createLink', address);
            this.linkOpen = false;
        },
        restoreSelection() {
            this.$refs.visual.focus();
            if (!this.range) return;
            const selection = document.getSelection();
            selection.removeAllRanges();
            selection.addRange(this.range);
        },
    }));
});
