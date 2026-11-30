<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ViewNoteController
{
    public function __construct(private ViewNotes $notes) {}

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'view_note_context' => 'required|string',
            'note' => 'required|string|max:4000',
        ]);
        $this->notes->record($request->user(), $input['view_note_context'], $input['note']);

        return redirect()->route('agentic-admin.index', status: 303)->with('viewNoteNotice', 'View Note saved.');
    }

    public function index(): Response
    {
        abort_unless($this->notes->canReview(), 403);

        return response()->view('agentic-admin::view-notes', [
            'notes' => $this->notes->recent(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
