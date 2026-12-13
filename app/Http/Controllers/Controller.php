<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;

abstract class Controller
{
    /**
     * Browsers submit file inputs even when the user did not choose a file.
     * PHP reports that as UPLOAD_ERR_NO_FILE, which fails image validation
     * and rejects the rest of the form. Drop those empty inputs so optional
     * images stay optional and existing files are left in place.
     */
    protected function ignoreEmptyFileInputs(Request $request, string ...$keys): void
    {
        foreach ($keys as $key) {
            $files = $request->files->get($key);

            if ($files === null) {
                continue;
            }

            if (! is_array($files)) {
                if ($this->isUnselectedUpload($files)) {
                    $request->files->remove($key);
                }

                continue;
            }

            $selected = array_filter(
                $files,
                fn ($file) => ! $this->isUnselectedUpload($file)
            );

            if ($selected === []) {
                $request->files->remove($key);
            } else {
                $request->files->set($key, $selected);
            }
        }

        // Request::allFiles() caches the converted upload list. Clear it so
        // validation sees the bag after the empty inputs were removed.
        $converted = new ReflectionProperty($request, 'convertedFiles');
        $converted->setValue($request, null);
    }

    private function isUnselectedUpload(mixed $file): bool
    {
        return $file instanceof UploadedFile
            && $file->getError() === \UPLOAD_ERR_NO_FILE;
    }
}
