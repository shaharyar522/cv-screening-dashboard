<?php

namespace App\Support;

use App\Models\CvFile;

class DownloadName
{
    private const EXTENSIONS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'application/msword' => 'doc'];

    public static function for(CvFile $cv): string
    {
        $extension = self::EXTENSIONS[$cv->mime] ?? 'docx';
        $name = self::safe((string) $cv->candidate?->full_name);
        if ($name === '') {
            return (self::safe(pathinfo($cv->original_name, PATHINFO_FILENAME)) ?: 'CV').'.'.$extension;
        }
        $title = self::safe((string) $cv->candidate->current_title);

        return trim(mb_substr($title === '' ? $name : "$name - $title", 0, 120)).'.'.$extension;
    }

    /** @param array<string,true> $used lower-case names already taken */
    public static function unique(string $name, array &$used): string
    {
        $info = pathinfo($name);
        $candidate = $name;
        for ($i = 2; isset($used[mb_strtolower($candidate)]); $i++) {
            $candidate = "{$info['filename']} ($i).{$info['extension']}";
        }
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    public static function safe(string $value): string
    {
        $value = preg_replace('~[\\\\/:*?"<>|\x00-\x1F\x7F\x{200E}\x{200F}\x{202A}-\x{202E}]+~u', ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', $value), ' .');
    }
}
