<?php

namespace App\Modules\Reports;

use Illuminate\Http\UploadedFile;

class AttachmentGuard
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_FILES = 3;

    /**
     * @return array{ok: true, mime: string, extension: string}|array{ok: false, message: string}
     */
    public function inspect(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return ['ok' => false, 'message' => 'Le fichier n\'a pas pu être lu.'];
        }

        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            return ['ok' => false, 'message' => 'Chaque fichier doit faire 5 Mo au maximum.'];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'message' => 'Le fichier n\'a pas pu être lu.'];
        }
        $header = (string) fread($handle, 16);
        fclose($handle);

        $detected = $this->detect($header);
        if ($detected === null) {
            return ['ok' => false, 'message' => 'Le type réel du fichier n\'est pas autorisé.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($path);
        if ($mime !== $detected['mime'] && ! ($detected['mime'] === 'image/jpeg' && in_array($mime, ['image/jpeg', 'image/jpg'], true))) {
            return ['ok' => false, 'message' => 'Le type MIME réel ne correspond pas à un format autorisé.'];
        }

        $clientExtension = strtolower((string) $file->getClientOriginalExtension());
        if ($clientExtension !== '' && ! in_array($clientExtension, $detected['extensions'], true)) {
            return ['ok' => false, 'message' => 'L\'extension du fichier ne correspond pas à son contenu réel.'];
        }

        return ['ok' => true, 'mime' => $detected['mime'], 'extension' => $detected['extension']];
    }

    /**
     * @return array{mime: string, extension: string, extensions: list<string>}|null
     */
    private function detect(string $header): ?array
    {
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return ['mime' => 'image/jpeg', 'extension' => 'jpg', 'extensions' => ['jpg', 'jpeg']];
        }

        if (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            return ['mime' => 'image/png', 'extension' => 'png', 'extensions' => ['png']];
        }

        if (str_starts_with($header, '%PDF-')) {
            return ['mime' => 'application/pdf', 'extension' => 'pdf', 'extensions' => ['pdf']];
        }

        return null;
    }
}
