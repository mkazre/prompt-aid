<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Files sent from the mobile app (slips, documents): checked and stored on the private disk under a random name. */
class AppUploads
{
    /** @return array{0: ?string, 1: ?string} [path, original name] */
    public static function store(?UploadedFile $f, string $dir = 'hr-receipts', array $types = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'webp'], int $maxMb = 8, string $field = 'file'): array
    {
        if (! $f) {
            return [null, null];
        }
        $ext = strtolower($f->getClientOriginalExtension() ?: $f->extension() ?: '');
        if (! in_array($ext, $types, true)) {
            throw ValidationException::withMessages([$field => 'Attach a PDF or a photo.']);
        }
        if ($f->getSize() > $maxMb * 1024 * 1024) {
            throw ValidationException::withMessages([$field => 'The file can be up to '.$maxMb.' MB.']);
        }
        $name = trim(basename(str_replace('\\', '/', (string) $f->getClientOriginalName())));
        if ($name === '' || ! mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $name = 'document.'.$ext;
        }

        return [$f->storeAs($dir, Str::uuid().'.'.$ext, 'local'), mb_substr($name, 0, 190)];
    }
}
