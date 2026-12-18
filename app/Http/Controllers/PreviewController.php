<?php

namespace App\Http\Controllers;

use App\Support\Markdown;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The «Preview» tab of the editor: Markdown rendered exactly like the pages do. */
class PreviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = (string) ($request->validate(['body' => ['nullable', 'string', 'max:2000000']])['body'] ?? '');

        $html = trim($body) === '' ? '<p class="hint">'.e(__('Nothing to show.')).'</p>' : Markdown::render($body);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
