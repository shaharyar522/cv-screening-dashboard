<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** The AI key: the one pasted on the dashboard, saved encrypted, or else ANTHROPIC_API_KEY from .env. */
class AiKey
{
    private const SETTING = 'ai_key';

    public static function get(): ?string
    {
        return self::saved() ?? (filled(config('cv.ai.key')) ? config('cv.ai.key') : null);
    }

    /** Null when nothing was pasted, or when APP_KEY changed and the saved key can no longer be read. */
    public static function saved(): ?string
    {
        $value = Setting::read(self::SETTING);
        try {
            return filled($value) ? Crypt::decryptString($value) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    public static function save(#[\SensitiveParameter] string $key): void
    {
        Setting::write(self::SETTING, Crypt::encryptString($key));
    }

    public static function forget(): void
    {
        Setting::whereKey(self::SETTING)->delete();
    }

    /** The model chosen in Settings, or the one from .env. */
    public static function model(string $purpose): string
    {
        $chosen = Setting::read('ai_model');

        return isset(config('cv.ai.models')[$chosen]) ? $chosen : config("cv.ai.model_$purpose");
    }
}
