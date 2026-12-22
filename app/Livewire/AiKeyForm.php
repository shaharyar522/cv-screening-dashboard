<?php

namespace App\Livewire;

use App\Contracts\AiProvider;
use App\Exceptions\AiUnavailable;
use App\Exceptions\InvalidAiResponse;
use App\Models\ActivityLog;
use App\Models\JobFunction;
use App\Models\Setting;
use App\Services\Ai\AiGateway;
use App\Support\AiKey;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

/** Paste, test or remove the AI key. The key is never a property here, so it is never sent back to the browser. */
class AiKeyForm extends Component
{
    public string $message = '';

    public bool $ok = false;

    public function boot(): void
    {
        $this->authorize('manage settings');
    }

    public function save(#[\SensitiveParameter] string $key, AiProvider $provider)
    {
        $key = trim($key);
        if (! preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,300}$/', $key)) {
            $this->say(false, 'This does not look like a Claude API key. It is one long line that starts with sk-ant-. Copy it again and paste all of it.');

            return null;
        }
        $note = 'Key saved. AI is on.';
        try {
            if ($problem = $provider->checkKey($key)) {
                $this->say(false, "$problem The key was not saved.");

                return null;
            }
        } catch (AiUnavailable) {
            $note = 'Key saved, but it could not be checked because the AI service did not answer. Press Test AI in a minute.';
        }
        AiKey::save($key);
        Setting::write('ai_enabled', true);
        Cache::forget('ai.down');
        ActivityLog::record('Changed settings', null, 'AI key saved');
        session()->flash('status', $note.' Press Test AI to make sure the account also has credit.');

        return $this->redirectRoute('settings', ['tab' => 'ai']);
    }

    /** One small real question. It shows whether the account has credit, which checking the key alone cannot. */
    public function test(AiGateway $ai): void
    {
        Cache::forget('ai.down');
        try {
            $functions = JobFunction::orderBy('id')->pluck('name', 'slug')->all();
            $ai->run('query', fn ($p) => $p->understandQuery('accounts, minimum 2 years', $functions), ['required_functions' => 'present|array']);
            $this->say(true, 'AI is working.');
        } catch (AiUnavailable $e) {
            $this->say(false, $e->getMessage());
        } catch (InvalidAiResponse) {
            $this->say(false, 'The AI answered, but not in a usable way. Try again, or choose another model.');
        }
        $this->dispatch('ai-changed');
    }

    public function remove()
    {
        AiKey::forget();
        Cache::forget('ai.down');
        ActivityLog::record('Changed settings', null, 'AI key removed');
        session()->flash('status', 'The key was removed from this system.');

        return $this->redirectRoute('settings', ['tab' => 'ai']);
    }

    private function say(bool $ok, string $message): void
    {
        $this->ok = $ok;
        $this->message = $message;
    }

    public function render()
    {
        return view('livewire.ai-key-form', ['saved' => AiKey::saved() !== null, 'configured' => AiKey::get() !== null]);
    }
}
