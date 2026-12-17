<?php

namespace App\Support;

use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded logo into a clean file ready to store. The uploaded bytes
 * are never kept: PNG/JPG are decoded and re-encoded with GD (no metadata, no
 * hidden payloads) and SVG goes through enshrined/svg-sanitize.
 */
final class LogoProcessor
{
    public const MAX_SIDE = 1024;

    /** Largest side accepted before decoding, so a tiny but huge-dimension image cannot exhaust memory. */
    public const MAX_SOURCE_SIDE = 4000;

    /**
     * @return array{contents: string, extension: 'png'|'jpg'|'svg'}
     */
    public function process(UploadedFile $file, string $field = 'logo'): array
    {
        $bytes = $this->read($file, $field);

        if ($this->looksLikeSvg($bytes)) {
            return ['contents' => $this->sanitizeSvg($bytes, $field), 'extension' => 'svg'];
        }

        return $this->reencode($bytes, $field);
    }

    /**
     * PNG companion of an SVG logo (mails, PDF, favicon): validated and
     * re-encoded like any PNG. Anything else is rejected.
     *
     * @return array{contents: string, extension: 'png'}
     */
    public function processRaster(UploadedFile $file, string $field = 'logo_raster'): array
    {
        $result = $this->reencode($this->read($file, $field), $field);

        if ($result['extension'] !== 'png') {
            $this->fail($field);
        }

        return $result;
    }

    private function read(UploadedFile $file, string $field): string
    {
        $bytes = @file_get_contents($file->getRealPath());

        if ($bytes === false || $bytes === '') {
            $this->fail($field);
        }

        return $bytes;
    }

    private function looksLikeSvg(string $bytes): bool
    {
        return preg_match('/<svg[\s>]/i', substr($bytes, 0, 4096)) === 1
            && ! str_starts_with($bytes, "\x89PNG")
            && ! str_starts_with($bytes, "\xFF\xD8");
    }

    private function sanitizeSvg(string $bytes, string $field): string
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(true);

        $clean = $sanitizer->sanitize($bytes);

        if (! is_string($clean) || preg_match('/^\s*<svg[\s>]/i', $clean) !== 1) {
            $this->fail($field);
        }

        // A logo rarely needs <style>, and CSS can load remote resources: drop it.
        $clean = preg_replace('#<style\b[^>]*>.*?</style\s*>|<style\b[^>]*/>#is', '', $clean);

        if (! is_string($clean) || stripos($clean, '<style') !== false) {
            $this->fail($field);
        }

        return $clean;
    }

    /**
     * @return array{contents: string, extension: 'png'|'jpg'}
     */
    private function reencode(string $bytes, string $field): array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            $this->fail($field);
        }

        if (max($info[0], $info[1]) > self::MAX_SOURCE_SIDE) {
            $this->fail($field);
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            $this->fail($field);
        }

        $isPng = $info[2] === IMAGETYPE_PNG;
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);

        if ($isPng) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        } else {
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $isPng ? imagepng($canvas) : imagejpeg($canvas, null, 90);
        $contents = (string) ob_get_clean();

        if ($contents === '') {
            $this->fail($field);
        }

        return ['contents' => $contents, 'extension' => $isPng ? 'png' : 'jpg'];
    }

    private function fail(string $field): never
    {
        throw ValidationException::withMessages([$field => __('business.validation.logo_invalid')]);
    }
}
