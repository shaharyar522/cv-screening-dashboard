<?php

namespace Tests\Support;

use ZipArchive;

/** Builds small, real files containing invented CVs. */
class Files
{
    public static function pdf(string $text): string
    {
        $stream = "BT /F1 11 Tf 50 800 Td 14 TL\n";
        foreach (explode("\n", $text) as $line) {
            $stream .= '('.addcslashes(mb_convert_encoding($line, 'Windows-1252', 'UTF-8'), '()\\').") Tj T*\n";
        }

        return self::assemble([
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}ET\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ], strlen("ET\n") - 1, strlen($stream));
    }

    /** A PDF that only contains a picture of the text, like a scan. */
    public static function scannedPdf(string $text): string
    {
        $im = self::picture($text);
        ob_start();
        imagejpeg($im, null, 92);
        $jpeg = ob_get_clean();
        [$w, $h] = [imagesx($im), imagesy($im)];
        $draw = "q 595 0 0 842 0 0 cm /I Do Q\n";

        return self::assemble([
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /XObject << /I 5 0 R >> >> >>',
            '<< /Length '.strlen($draw)." >>\nstream\n{$draw}endstream",
            "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n$jpeg\nendstream",
        ]);
    }

    public static function png(string $text): string
    {
        ob_start();
        imagepng(self::picture($text));

        return ob_get_clean();
    }

    private static function picture(string $text): \GdImage
    {
        $small = imagecreatetruecolor(620, 877);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        foreach (explode("\n", $text) as $i => $line) {
            imagestring($small, 5, 30, 30 + $i * 24, $line, imagecolorallocate($small, 0, 0, 0));
        }

        return imagescale($small, 1860, 2631, IMG_BICUBIC);
    }

    public static function docx(string $text): string
    {
        $body = implode('', array_map(fn ($l) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($l, ENT_XML1).'</w:t></w:r></w:p>', explode("\n", $text)));

        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>',
        ]);
    }

    /** @param array<string,string> $files */
    public static function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return tap(file_get_contents($path), fn () => @unlink($path));
    }

    public static function cv(string $name, string $jobs, string $rest = ''): string
    {
        $email = strtolower(str_replace(' ', '.', $name)).'@example.com';

        return "$name\nLahore, Pakistan\n$email\n\nWork Experience\n$jobs\n\n$rest\nReferences\nReferences are available on request from previous employers and colleagues.";
    }

    private static function assemble(array $objects, int $extra = 0, int $length = 0): string
    {
        if ($length) { // "ET" is written after the counted text
            $objects[3] = str_replace("/Length $length", '/Length '.($length + $extra), $objects[3]);
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn ($o) => sprintf("%010d 00000 n \n", $o), $offsets));

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
