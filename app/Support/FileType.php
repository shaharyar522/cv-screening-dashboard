<?php

namespace App\Support;

use ZipArchive;

/** Finds the real type of a file from its content, never from its name. */
class FileType
{
    public const CV_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

    private const ARCHIVES = ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'];

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public static function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function isArchiveName(string $name): bool
    {
        return in_array(self::extension($name), self::ARCHIVES, true);
    }

    public static function isZip(string $path): bool
    {
        return file_get_contents($path, false, null, 0, 4) === "PK\x03\x04" && ! self::isDocx($path);
    }

    /** The real MIME type if this is an accepted CV whose content agrees with its extension, otherwise null. */
    public static function cvMime(string $path, string $name): ?string
    {
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        // PDF readers accept a few stray bytes before the header.
        if (str_contains((string) file_get_contents($path, false, null, 0, 1024), '%PDF-')) {
            $real = 'application/pdf';
        }

        return match (self::extension($name)) {
            'pdf' => $real === 'application/pdf' ? $real : null,
            'docx' => self::isDocx($path) ? self::DOCX : null,
            'doc' => in_array($real, ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'], true) ? 'application/msword' : null,
            'jpg', 'jpeg', 'png' => in_array($real, ['image/jpeg', 'image/png'], true) ? $real : null,
            default => null,
        };
    }

    private static function isDocx(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        $found = $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $found;
    }
}
