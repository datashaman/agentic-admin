<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class AdminController
{
    public function index(): View
    {
        return view('agentic-admin::admin', ['workspace' => null]);
    }

    public function catalog(Catalog $catalog): JsonResponse
    {
        return response()->json($catalog->describe());
    }

    public function proposals(CapabilityProposals $proposals): Response
    {
        return response()->view('agentic-admin::capability-proposals', ['proposals' => $proposals->recent()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function submit(Request $request, Agent $agent, Catalog $catalog, Workspace $workspace, CapabilityProposals $proposals): Response
    {
        if (!$request->has('definition')) {
            $input = $request->validate(['task' => 'required|string|max:2000']);
            $available = $catalog->describe();
            $definition = $agent->compose($input['task'], $available);

            if (array_key_exists('missing_capability', $definition)) {
                $recorded = $proposals->record($definition['missing_capability'], $available);

                return response()->view('agentic-admin::admin', [
                    'workspace' => null,
                    'proposalRecorded' => $recorded,
                ], $recorded ? 200 : 422);
            }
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
            ]);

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
        $data = $workspace->resolve($definition, $request->user(), $selection, $page);

        return response()->view('agentic-admin::admin', ['workspace' => $data], $data['selectionUnavailable'] ? 404 : 200);
    }
}
