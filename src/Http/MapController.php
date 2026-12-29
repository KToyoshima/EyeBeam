<?php

namespace EyeBeam\Http;

use EyeBeam\MapLayout\MapLayoutFile;
use EyeBeam\SavedFiles\UnreadableSavedFile;
use EyeBeam\Scanning\ProjectScanner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class MapController
{
    public function showPage(): View
    {
        return view('eyebeam::page', [
            'projectName' => config('app.name'),
            'styleAddress' => PageFileController::addressOf('eyebeam.css'),
            'scriptAddress' => PageFileController::addressOf('eyebeam.js'),
        ]);
    }

    public function scanProject(ProjectScanner $projectScanner): JsonResponse
    {
        return response()->json($projectScanner->scan());
    }

    public function readLayout(MapLayoutFile $mapLayoutFile): JsonResponse
    {
        try {
            return response()->json($mapLayoutFile->read());
        } catch (UnreadableSavedFile $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        }
    }

    public function saveLayout(SaveLayoutRequest $request, MapLayoutFile $mapLayoutFile): JsonResponse
    {
        $mapLayoutFile->save($request->validated());

        return response()->json(['message' => 'The layout is saved.']);
    }
}
