<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use JsonException;

final readonly class SavedViewSharingController
{
    public function __construct(private SavedViews $savedViews) {}

    public function share(Request $request, string $savedView, Workspace $workspace): Response
    {
        $operator = $request->user();
        $saved = $this->savedViews->find($savedView);
        abort_unless($this->savedViews->owns($operator, $saved), 404);

        try {
            $definition = $this->savedViews->definition($saved);
        } catch (DecryptException|JsonException) {
            abort(404);
        }
        abort_unless($this->savedViews->allowsDisclosure('share-saved-view', $operator, $saved, $definition), 403);

        try {
            $workspace->validateDefinition($definition);
        } catch (ValidationException) {
            abort(422, 'The stored definition uses unavailable capabilities or inputs.');
        }

        return response()->view('agentic-admin::admin', [
            'workspace' => null,
            'savedViewLink' => URL::signedRoute('agentic-admin.saved-views.shared', $saved->id),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function open(Request $request, string $savedView, Workspace $workspace): Response
    {
        $operator = $request->user();
        $saved = $this->savedViews->find($savedView);

        try {
            $definition = $this->savedViews->definition($saved);
            abort_unless($this->savedViews->allowsDisclosure('open-shared-saved-view', $operator, $saved, $definition), 404);
        } catch (ValidationException|DecryptException|JsonException) {
            abort(404);
        }

        try {
            $data = ['workspace' => $workspace->resolve($definition, $operator, null, 1), 'savedViewName' => $saved->name];
        } catch (ValidationException) {
            $data = [
                'workspace' => null,
                'savedViewUnavailable' => 'The stored definition uses unavailable capabilities or inputs. Describe a task to compose a fresh View.',
            ];
        }

        return response()->view('agentic-admin::admin', $data)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
