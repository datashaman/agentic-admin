<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ViewNoteController
{
    public function __construct(private ViewNotes $notes) {}

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'view_note_context' => 'required|string',
            'note' => 'required|string|max:4000',
        ]);
        $this->notes->record($request->user(), $input['view_note_context'], $input['note']);
        $message = 'View Note saved.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : redirect()->route('agentic-admin.index', status: 303)->with('viewNoteNotice', $message);
    }

    public function index(): Response
    {
        abort_unless($this->notes->canReview(), 403);

        return response()->view('agentic-admin::view-notes', [
            'notes' => $this->notes->recent(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
