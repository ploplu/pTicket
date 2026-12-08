<?php

namespace App\Http\Controllers;

use App\Support\Documentation;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Help: the Markdown documentation in docs/, rendered as pages.
 */
class HelpController extends Controller
{
    public function __construct(private readonly Documentation $docs) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $query = trim((string) ($data['q'] ?? ''));

        if ($query !== '') {
            return view('help.search', [
                'navigation' => $this->docs->navigation($request->user()),
                'query' => $query,
                'results' => $this->docs->search($query, $request->user()),
                'current' => null,
            ]);
        }

        return $this->show($request, $this->docs->home());
    }

    public function show(Request $request, string $path): View
    {
        abort_if($this->docs->file($path) === null || ! str_ends_with($path, '.md'), 404);
        abort_unless($this->docs->allowed($path, $request->user()), 403);

        return view('help.show', [
            'navigation' => $this->docs->navigation($request->user()),
            'page' => $this->docs->render($path, $request->user()),
            'current' => $path,
            'query' => '',
        ]);
    }

    public function asset(Request $request, string $path): BinaryFileResponse
    {
        $file = $this->docs->file($path);
        $type = Documentation::ASSETS[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        abort_if($file === null || $type === null, 404);
        abort_unless($this->docs->allowed($path, $request->user()), 403);

        return response()->file($file, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
