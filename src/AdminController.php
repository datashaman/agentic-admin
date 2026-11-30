<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use stdClass;

final class AdminController
{
    public function __construct(private readonly ViewNotes $viewNotes) {}

    public function index(Request $request, SavedViews $savedViews): View
    {
        return view('agentic-admin::admin', [
            'workspace' => null,
            'savedViewSuggestion' => $savedViews->pending($request->user(), $request->old('suggestion')),
        ]);
    }

    public function catalog(Catalog $catalog): JsonResponse
    {
        return response()->json($catalog->describe());
    }

    public function proposals(CapabilityProposals $proposals, Catalog $catalog): Response
    {
        return response()->view('agentic-admin::capability-proposals', [
            'proposals' => $proposals->recent($catalog->describe()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function dismissProposal(string $proposal, CapabilityProposals $proposals): RedirectResponse
    {
        $id = filter_var($proposal, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $proposals->dismiss($id);

        return redirect()->route('agentic-admin.capability-proposals');
    }

    public function saveView(Request $request, SavedViews $savedViews): Response
    {
        try {
            $input = $request->validate([
                'suggestion' => 'required|uuid',
                'decision' => 'required|in:save,decline',
                'name' => 'exclude_unless:decision,save|required|string|max:120',
            ]);
            $savedViews->respond($request->user(), $input['suggestion'], $input['name'] ?? null);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('agentic-admin.index'));
        }

        return response()->view('agentic-admin::admin', [
            'workspace' => null,
            'savedViewNotice' => $input['decision'] === 'save' ? 'Saved View created.' : 'Save suggestion declined.',
        ]);
    }

    public function savedViews(Request $request, SavedViews $savedViews): Response
    {
        return response()->view('agentic-admin::saved-views', [
            'savedViews' => $savedViews->ownedViews($request->user()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function openSavedView(Request $request, string $savedView, Workspace $workspace, SavedViews $savedViews): Response
    {
        $saved = $savedViews->find($savedView);
        abort_unless($savedViews->owns($request->user(), $saved), 404);

        return $this->renderSavedView($request, $saved, $workspace, $savedViews);
    }

    public function saveCurrentView(Request $request, Workspace $workspace, SavedViews $savedViews): RedirectResponse|Response
    {
        $input = $request->validate([
            'definition' => 'required|json|max:32768',
            'view_task' => 'required|string|max:2048',
            'view_note_context' => 'sometimes|required|string',
        ]);
        $definition = json_decode($input['definition'], true, 32);
        if (!is_array($definition)) {
            throw ValidationException::withMessages(['definition' => 'Provide a valid View definition.']);
        }

        $operator = $request->user();
        $definition = $workspace->validateDefinition($definition);

        try {
            $name = $request->validate(['name' => 'required|string|max:120'])['name'];
            $id = $savedViews->saveCurrent($operator, $input['view_task'], $definition, $name);
        } catch (ValidationException $exception) {
            $nameError = $exception->errors()['name'][0] ?? null;
            if ($nameError === null || $request->expectsJson()) {
                throw $exception;
            }

            $data = $workspace->resolve($definition, $operator, null, 1);
            $data['viewTask'] = $input['view_task'];

            return response()->view('agentic-admin::admin', [
                'workspace' => $data,
                'savedViewNameError' => $nameError,
                'viewNoteOrigin' => $this->viewNotes->origin($operator, $input['view_note_context'] ?? null),
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        return redirect()->route('agentic-admin.saved-views.open', ['savedView' => $id])
            ->with('savedViewNotice', 'Saved View created.');
    }

    public function submit(
        Request $request,
        Agent $agent,
        Catalog $catalog,
        Workspace $workspace,
        CapabilityProposals $proposals,
        SavedViews $savedViews,
    ): Response
    {
        $operator = $request->user();

        if (!$request->has('definition')) {
            $input = $request->validate([
                'task' => 'required|string|max:2000',
                'saved_view' => 'sometimes|required|uuid|prohibits:fresh_view',
                'fresh_view' => 'sometimes|in:1',
            ]);
            $task = $input['task'];
            $noteOrigin = ['task' => $task];
            $taskKey = $savedViews->taskKey($task);

            if (!isset($input['fresh_view'])) {
                $matches = $savedViews->matches($operator, $taskKey, $input['saved_view'] ?? null);
                abort_if(isset($input['saved_view']) && $matches->isEmpty(), 404);

                if ($matches->count() > 1) {
                    return response()->view('agentic-admin::admin', [
                        'workspace' => null,
                        'savedViewMatches' => $matches,
                        'savedViewTask' => $task,
                    ]);
                }

                if ($saved = $matches->first()) {
                    return $this->renderSavedView($request, $saved, $workspace, $savedViews, $task);
                }
            }

            $available = $catalog->describe();
            $brief = config('agentic-admin.application_brief');
            if (is_string($brief) && filled($brief)) {
                $available['application_brief'] = $brief;
            }
            $definition = $agent->compose($task, $available);

            if (array_key_exists('unsupported_task', $definition)) {
                return $this->unsupportedTask($available, $task, $definition);
            }

            if (array_key_exists('missing_capability', $definition)) {
                if (!$proposals->record($definition['missing_capability'], $available)) {
                    return $this->unsupportedTask($available, $task);
                }

                return response()->view('agentic-admin::admin', [
                    'workspace' => null,
                    'proposalRecorded' => true,
                    'viewNoteOrigin' => $noteOrigin,
                    'viewNoteOutcome' => [
                        'status' => 'missing_capability',
                        'capability' => $definition['missing_capability'],
                    ],
                ])->header('Cache-Control', 'no-store, private');
            }

            $viewTask = $savedViews->taskToken($operator, $taskKey);
        } else {
            $input = $request->validate([
                'definition' => 'required|json|max:32768',
                'inputs' => 'sometimes|array',
                'sort' => 'sometimes|array:field,direction',
                'sort.field' => 'present_with:sort|nullable|string|max:80',
                'sort.direction' => 'required_with:sort|in:asc,desc',
                'selected_record' => 'sometimes|required|string|max:128',
                'page' => 'sometimes|integer|min:1|max:10000',
                'go_to_page' => 'sometimes|integer|min:1|max:10000',
                'apply_filters' => 'sometimes|in:1',
                'view_task' => 'sometimes|required|string|max:2048',
                'view_note_context' => 'sometimes|required|string',
            ]);

            $viewTask = $input['view_task'] ?? null;
            $noteOrigin = $this->viewNotes->origin($operator, $input['view_note_context'] ?? null);
            $definition = json_decode($input['definition'], true, 32);

            if (!is_array($definition)) {
                throw ValidationException::withMessages(['definition' => 'Provide a valid View definition.']);
            }

            if (isset($input['apply_filters'])) {
                $definition['inputs'] = $input['inputs'] ?? $definition['inputs'] ?? [];

                if (isset($input['sort'])) {
                    $definition['sort'] = $input['sort']['field'] === null ? null : $input['sort'];
                }
            }
        }

        $applying = isset($input['apply_filters']);
        $page = $applying ? 1 : (int) ($input['go_to_page'] ?? $input['page'] ?? 1);
        $selection = $applying ? null : ($input['selected_record'] ?? null);
        $data = $workspace->resolve($definition, $operator, $selection, $page);
        $data['viewTask'] = $viewTask;

        return response()->view('agentic-admin::admin', [
            'workspace' => $data,
            'viewNoteOrigin' => $noteOrigin,
        ], $data['selectionUnavailable'] ? 404 : 200)->header('Cache-Control', 'no-store, private');
    }

    private function renderSavedView(
        Request $request,
        stdClass $saved,
        Workspace $workspace,
        SavedViews $savedViews,
        ?string $task = null,
    ): Response {
        $operator = $request->user();
        try {
            $data = $workspace->resolve($savedViews->definition($saved), $operator, null, 1);
        } catch (ValidationException|DecryptException|\JsonException $exception) {
            return response()->view('agentic-admin::admin', [
                'workspace' => null,
                'savedViewTask' => $task,
                'savedViewUnavailable' => $exception instanceof ValidationException
                    ? $exception->getMessage()
                    : 'Its stored definition is unavailable.',
            ]);
        }

        $data['viewTask'] = $savedViews->taskToken($operator, $saved->task_key);

        return response()->view('agentic-admin::admin', [
            'workspace' => $data,
            'savedViewName' => $saved->name,
            'viewNoteOrigin' => ['task' => $task, 'saved_view_name' => $saved->name],
            'savedViewNotice' => $request->session()->get('savedViewNotice'),
            'savedViewShare' => $savedViews->allowsDisclosure('share-saved-view', $operator, $saved, $data['definition'])
                ? route('agentic-admin.saved-views.share', $saved->id)
                : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function unsupportedTask(array $catalog, string $task, array $outcome = []): Response
    {
        $reason = $outcome['unsupported_task'] ?? null;
        $reason = is_string($reason) ? trim($reason) : '';
        $query = $outcome['alternative_query'] ?? null;
        $reason = $reason !== '' && mb_strlen($reason) <= 240
            ? $reason
            : 'This admin can’t complete the requested task with its current capabilities.';
        $alternative = is_string($query) ? ($catalog['queries'][$query]['label'] ?? null) : null;

        return response()->view('agentic-admin::admin', [
            'workspace' => null,
            'unsupportedTaskReason' => $reason,
            'alternativeQueryLabel' => $alternative,
            'viewNoteOrigin' => ['task' => $task],
            'viewNoteOutcome' => [
                'status' => 'unsupported_task',
                'reason' => $reason,
                'alternative_query_label' => $alternative,
            ],
        ], 422)->header('Cache-Control', 'no-store, private');
    }
}
