<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Support\Markdown;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The map: every active entry and document as a node, a line for every time
 * one cites another (the `scope/name` addresses in the text).
 */
class MapController extends Controller
{
    public function __invoke(): Response
    {
        $nodes = [];
        $bodies = [];

        foreach (MemoryEntry::query()->active()->with('scope')->get() as $entry) {
            $nodes[$entry->address()] = [
                'id' => $entry->address(),
                'kind' => 'entry',
                'scope' => $entry->scope->key,
                'type' => $entry->type,
                'title' => $entry->description,
                'always' => $entry->always,
                'url' => route('memory.show', [$entry->scope->key, $entry->name]),
            ];
            $bodies[$entry->address()] = $entry->body;
        }

        foreach (Document::query()->active()->with('scope')->get() as $document) {
            $nodes[$document->address()] ??= [
                'id' => $document->address(),
                'kind' => 'document',
                'scope' => $document->scope->key,
                'type' => null,
                'title' => $document->title,
                'always' => false,
                'url' => route('documents.show', [$document->scope->key, $document->slug]),
            ];

            if ($document->kind === 'text') {
                $bodies[$document->address()] = $document->body;
            }
        }

        $links = [];

        foreach ($bodies as $from => $body) {
            foreach (Markdown::citedAddresses($body) as $to) {
                $to = strtolower($to);

                if ($to !== $from && isset($nodes[$to])) {
                    $links["{$from}>{$to}"] = ['source' => $from, 'target' => $to];
                }
            }
        }

        return Inertia::render('Map', [
            'nodes' => array_values($nodes),
            'links' => array_values($links),
        ]);
    }
}
