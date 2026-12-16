<?php

namespace App\Http\Controllers;

use App\Services\OpenApiSpecService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ApiDocController extends Controller
{
    /**
     * Render the Swagger UI documentation interface.
     */
    public function index(): View
    {
        return view('docs.swagger');
    }

    /**
     * Return the complete OpenAPI 3.0.3 specification JSON (cached by spec file mtime).
     */
    public function json(OpenApiSpecService $specService): Response
    {
        $specPath = app_path('Services/OpenApiSpecService.php');
        $mtime = file_exists($specPath) ? (int) filemtime($specPath) : 0;
        $cacheKey = "openapi:spec_json:v{$mtime}";

        $json = Cache::remember($cacheKey, 3600, function () use ($specService) {
            return (string) json_encode(
                $specService->build(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        });

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
