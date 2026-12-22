<div class="space-y-4">
    @if ($message)
        <p @class(['rounded-lg border px-4 py-3 text-sm', 'border-emerald-200 bg-emerald-50 text-emerald-900' => $ok, 'border-red-200 bg-red-50 text-red-900' => ! $ok]) role="status">{{ $message }}</p>
    @endif

    @if ($configured)
        <div class="flex flex-wrap items-center gap-3">
            <span class="chip chip-yes">{{ $saved ? 'A key is saved' : 'The key comes from the .env file' }}</span>
            <button type="button" class="btn btn-sm" wire:click="test" wire:loading.attr="disabled"><span wire:loading.remove wire:target="test">Test AI</span><span wire:loading wire:target="test">Testing</span></button>
            @if ($saved)<button type="button" class="btn btn-sm btn-danger" wire:click="remove" wire:confirm="Remove the saved AI key?">Remove key</button>@endif
        </div>
    @endif

    <form x-data="{ key: '', show: false }" x-on:submit.prevent="const k = key; key = ''; $wire.save(k)">
        <label class="field-label" for="ai-key">{{ $configured ? 'Replace the key' : 'Paste your Claude API key' }}</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input id="ai-key" class="field font-mono sm:flex-1" :type="show ? 'text' : 'password'" type="password" x-model="key" autocomplete="off" spellcheck="false" placeholder="sk-ant-...">
            <div class="flex gap-2">
                <button type="button" class="btn" @click="show = !show" x-text="show ? 'Hide' : 'Show'">Show</button>
                <button class="btn btn-primary flex-1" :disabled="!key.trim()" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save key</span><span wire:loading wire:target="save">Checking</span></button>
            </div>
        </div>
        <p class="hint mt-1">The key is saved encrypted and is never shown again. With AI on, the text of each CV is sent to Anthropic to be read.</p>
    </form>

    <details @if (! $configured) open @endif class="text-sm">
        <summary class="link">Where do I get a key?</summary>
        <ol class="mt-2 list-decimal space-y-1.5 pl-5">
            <li>Open <a class="link" href="https://platform.claude.com" target="_blank" rel="noopener noreferrer">platform.claude.com</a> and sign in or create an account.</li>
            <li>Open <a class="link" href="https://platform.claude.com/spending/billing" target="_blank" rel="noopener noreferrer">Billing</a>, press <strong>Buy credits</strong> and pay by card. Credit lasts one year and is not refunded, so start with a small amount.</li>
            <li>Open <a class="link" href="https://platform.claude.com/keys/api-keys" target="_blank" rel="noopener noreferrer">API keys</a> and press <strong>Create key</strong>. If it offers other ways to connect, choose <strong>Somewhere else</strong>.</li>
            <li>Copy the key straight away, because it is shown only once, and paste it above.</li>
        </ol>
        <p class="hint mt-2">Treat the key like a password. Anyone who has it can spend your credit.</p>
    </details>
</div>
