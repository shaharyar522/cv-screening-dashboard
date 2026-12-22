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
