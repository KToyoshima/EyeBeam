<?php

namespace EyeBeam\Http;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the built page files from the package, so that a project does not have
 * to copy them into its public folder.
 */
class PageFileController
{
    private const array CONTENT_TYPES_BY_FILE_NAME = [
        'eyebeam.css' => 'text/css; charset=utf-8',
        'eyebeam.js' => 'text/javascript; charset=utf-8',
    ];

    public function __invoke(string $fileName): BinaryFileResponse
    {
        abort_unless(isset(self::CONTENT_TYPES_BY_FILE_NAME[$fileName]), 404);

        return response()->file(self::pathOf($fileName), [
            'Content-Type' => self::CONTENT_TYPES_BY_FILE_NAME[$fileName],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * The address includes the time of the last change, so that a browser never
     * keeps using an older version of the file.
     */
    public static function addressOf(string $fileName): string
    {
        return route('eyebeam.file', [
            'fileName' => $fileName,
            'changed' => filemtime(self::pathOf($fileName)),
        ], absolute: false);
    }

    private static function pathOf(string $fileName): string
    {
        return dirname(__DIR__, 2).'/dist/'.$fileName;
    }
}
