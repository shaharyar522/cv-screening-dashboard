// Sends files in small pieces so large ZIPs survive a weak connection. If one file fails, the others continue.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('uploader', (config) => ({
        items: [],
        active: 0,
        over: null,

        get busy() {
            return this.items.some((i) => i.state === 'waiting' || i.state === 'sending');
        },

        init() {
            window.addEventListener('beforeunload', (e) => {
                if (this.busy) e.preventDefault();
            });
            this.$watch('busy', (busy) => (window.uploading = busy));
        },

        add(fileList) {
            for (const file of fileList) {
                const isZip = /\.zip$/i.test(file.name);
                const item = { key: crypto.randomUUID?.() ?? this.uuid(), name: file.name, size: file.size, sent: 0, state: 'waiting', error: null };
                const limit = isZip ? config.maxZip : config.maxCv;
                if (!/\.(pdf|docx?|jpe?g|png|zip)$/i.test(file.name)) item.error = 'This is not a CV or ZIP file. Use PDF, DOC, DOCX, JPG, PNG or ZIP.';
                else if (file.size === 0) item.error = 'This file is empty.';
                else if (file.size > limit) item.error = `This file is larger than the limit of ${Math.round(limit / 1048576)} MB.`;
                if (item.error) item.state = 'failed';
                this.items.push(item);
                // Kept outside the reactive data, because proxies break File objects.
                files.set(item.key, file);
            }
            const bad = this.items.filter((i) => i.state === 'failed').length;
            if (bad) window.toast(`${bad} ${bad === 1 ? 'file was' : 'files were'} not accepted. The reason is beside each one.`, 'error', { title: 'Upload failed' });
            this.next();
        },

        next() {
            while (this.active < 2) {
                const item = this.items.find((i) => i.state === 'waiting');
                if (!item) return;
                item.state = 'sending';
                this.active++;
                this.send(item).finally(() => {
                    this.active--;
                    this.next();
                });
            }
        },

        async send(item) {
            const file = files.get(item.key);
            const total = Math.ceil(file.size / config.chunk);
            const uploadId = crypto.randomUUID?.() ?? this.uuid();
            try {
                for (let index = 0; index < total; index++) {
                    if (item.state === 'removed') return;
                    const body = new FormData();
                    const piece = file.slice(index * config.chunk, (index + 1) * config.chunk);
                    for (const [k, v] of Object.entries({ upload_id: uploadId, name: file.name, size: file.size, index, total })) body.append(k, v);
                    body.append('chunk', piece, 'chunk');
                    await this.post(body);
                    item.sent = Math.min(file.size, (index + 1) * config.chunk);
                }
                await this.$wire.$refresh();
                this.forget(item);
            } catch (error) {
                item.state = 'failed';
                item.error = error.message;
                window.toast(`${item.name}: ${error.message}`, 'error', { title: 'Upload failed' });
            }
        },

        async post(body, attempt = 1) {
            let response;
            try {
                response = await fetch(config.url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.token } });
            } catch {
                response = null;
            }
            if (response?.ok) return response.json();
            if (response?.status === 422) throw new Error((await response.json()).message);
            if (response?.status === 401 || response?.status === 419) throw new Error('You were signed out. Refresh the page and sign in again.');
            if (attempt >= 4) throw new Error('The connection failed. Press Try again.');
            await new Promise((r) => setTimeout(r, 1000 * 2 ** attempt));
            return this.post(body, attempt + 1);
        },

        retry(item) {
            item.error = null;
            item.sent = 0;
            item.state = 'waiting';
            this.next();
        },

        forget(item) {
            item.state = 'removed';
            files.delete(item.key);
            this.items = this.items.filter((i) => i.key !== item.key);
        },

        size(bytes) {
            return bytes < 1048576 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1048576).toFixed(1)} MB`;
        },

        // crypto.randomUUID only exists on https and localhost.
        uuid() {
            const b = crypto.getRandomValues(new Uint8Array(16));
            b[6] = (b[6] & 0x0f) | 0x40;
            b[8] = (b[8] & 0x3f) | 0x80;
            const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
            return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
        },
    }));
});

const files = new Map();

// Messages in the corner. type: success, info, warning or error.
window.toast = (text, type = 'success', extra = {}) => window.dispatchEvent(new CustomEvent('toast', { detail: { text, type, ...extra } }));

document.addEventListener('alpine:init', () => {
    let next = 0;
    window.Alpine.data('toasts', () => ({
        items: [],
        init() {
            const flash = document.getElementById('flash');
            if (flash) this.add({ text: flash.textContent.trim() });
        },
        add({ text, type = 'success', title, url = null, action = null }) {
            if (this.items.some((i) => i.text === text)) return;
            const item = { id: next++, text, type, url, action, title: title ?? { success: 'Done', info: 'In progress', warning: 'Please check', error: 'That did not work' }[type] };
            this.items = [...this.items.slice(-3), item];
            this.wait(item);
        },
        wait(item) {
            item.timer = setTimeout(() => this.drop(item.id), item.type === 'success' && !item.url ? 5000 : 10000);
        },
        hold(id, on) {
            const item = this.items.find((i) => i.id === id);
            clearTimeout(item?.timer);
            if (item && !on) this.wait(item);
        },
        drop(id) {
            this.items = this.items.filter((i) => i.id !== id);
        },
    }));
});

// The app's own dialog. Resolves to true, or to the typed word when `word` is given; false when cancelled.
// The first sentence is the question and the rest explains it.
window.ask = (message, { ok, cancel = 'Cancel', word, tone } = {}) =>
    new Promise((resolve) => {
        const [, title, text = ''] = message.match(/^(.*?[?.])(?:\s+([\s\S]*))?$/) ?? [null, message];
        const verb = title.split(' ')[0];
        const danger = /^(Delete|Remove)/.test(verb);
        const dialog = document.getElementById('ask');
        const input = dialog.querySelector('input');
        const button = dialog.querySelector('[data-ok]');
        const back = dialog.querySelector('[data-cancel]');
        if (dialog.open) dialog.close();
        dialog.querySelector('[data-tone]').dataset.tone = tone ?? (danger ? 'danger' : 'question');
        dialog.querySelector('h2').textContent = title.replace(/\.$/, '');
        dialog.querySelector('[data-text]').textContent = text;
        dialog.querySelector('[data-word]').hidden = !word;
        dialog.querySelector('[data-word] span').textContent = word ?? '';
        button.textContent = ok ?? { Take: 'Take off list', Join: 'Join records', Save: 'Save rule', Read: 'Read again' }[verb] ?? verb;
        button.className = `btn flex-1 ${danger ? 'btn-danger-solid' : 'btn-primary'}`;
        back.textContent = cancel;
        input.value = '';
        button.disabled = !!word;
        input.oninput = () => (button.disabled = !!word && input.value.trim() !== word);
        dialog.returnValue = '';
        dialog.onclose = () => resolve(dialog.returnValue === 'ok' && (word ? input.value.trim() : true));
        back.onclick = () => dialog.close();
        dialog.showModal();
        (word ? input : back).focus();
    });

document.addEventListener('livewire:init', () => {
    // wire:ask="Question?" on an element with wire:click or wire:submit asks before the action runs.
    window.Livewire.directive('ask', ({ el, directive }) => {
        el.__livewire_confirm = (action, instead) => window.ask(directive.expression).then((yes) => (yes ? action() : instead()));
    });

    // Plain messages instead of the framework's own error window.
    let told = false;
    const tellOnce = (show) => {
        if (told) return;
        told = true;
        Promise.resolve(show()).finally(() => setTimeout(() => (told = false), 20000));
    };
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            preventDefault();
            if (response.status === 401 || response.status === 419)
                tellOnce(() => window.ask('You were signed out. Sign in again to continue.', { tone: 'idle', ok: 'Sign in', cancel: 'Stay here' }).then((yes) => yes && location.reload()));
            else if (response.status === 403) window.toast('Your account is not allowed to do this. Ask your Admin.', 'error');
            else if (response.status === 404) window.toast('This item no longer exists. Refresh the page.', 'error');
            else if (response.status === 429) window.toast('Too many requests. Wait a minute and try again.', 'warning', { title: 'Slow down' });
            else tellOnce(() => window.ask('Something went wrong. Your last change may not be saved. Refresh the page and try again.', { tone: 'error', ok: 'Refresh page', cancel: 'Close' }).then((yes) => yes && location.reload()));
        });
        onFailure(() => tellOnce(() => window.toast('The system cannot be reached. Check that it is still running, then try again.', 'error', { title: 'No connection' })));
    });
});

// Show or hide a password on the sign-in pages.
document.addEventListener('click', (e) => {
    const button = e.target.closest('[data-reveal]');
    if (!button) return;
    const input = document.getElementById(button.dataset.reveal);
    input.type = input.type === 'password' ? 'text' : 'password';
    button.textContent = input.type === 'password' ? 'Show' : 'Hide';
});

// Fold the menu to icons, and remember it.
document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-fold]')) return;
    const folded = document.documentElement.classList.toggle('rail');
    localStorage.setItem('rail', folded ? '1' : '');
});

// Sign out a computer that was left alone. The bell asks the server for news every few seconds,
// so the server alone can never tell that nobody is there. All open tabs share one clock.
const idleMs = Number(document.body.dataset.idle ?? 0) * 60000;
if (idleMs) {
    let warned = false;
    let written = 0;
    let leaving = false;
    const leave = () => {
        if (!leaving) document.getElementById('idle-out').submit();
        leaving = true;
    };
    const touch = () => {
        if (Date.now() - written > 3000) localStorage.setItem('active', (written = Date.now()));
    };
    const dialog = document.getElementById('ask');
    touch();
    for (const event of ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart']) addEventListener(event, () => warned || touch(), { passive: true });
    setInterval(() => {
        if (window.uploading) touch();
        const left = idleMs - (Date.now() - Number(localStorage.getItem('active') ?? 0));
        if (left <= 0) return leave();
        if (left > 60000) {
            if (warned) dialog.close('ok'); // another tab is in use
            return;
        }
        if (warned) return;
        warned = true;
        window.ask('Are you still there? You will be signed out in one minute to protect the CVs.', { tone: 'idle', ok: 'Stay signed in', cancel: 'Sign out' }).then((stay) => {
            warned = false;
            if (!stay) return leave();
            written = 0;
            touch();
        });
    }, 2000);
}
