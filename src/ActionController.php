<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final readonly class ActionController
{
    public function __construct(private Catalog $catalog, private SavedViews $savedViews) {}

    public function requestAction(Request $request, Workspace $workspace): View
    {
        $input = $request->validate([
            'definition' => 'required|json|max:32768',
            'page' => 'sometimes|integer|min:1|max:10000',
            'action_target' => 'required|string|max:128',
            'request_action' => 'required|string|regex:/\A[0-9]{1,2}(?:\.[0-9]{1,2}){0,4}\z/',
            'arguments' => 'sometimes|array',
            'view_task' => 'sometimes|required|string|max:2048',
        ]);
        $definition = json_decode($input['definition'], true, 32);

        if (!is_array($definition)) {
            throw ValidationException::withMessages(['definition' => 'Provide a valid View definition.']);
        }

        $operator = $request->user();
        $context = $workspace->resolve($definition, $operator, $input['action_target'], (int) ($input['page'] ?? 1));
        abort_if($context['selectionUnavailable'], 404);

        $path = $input['request_action'];
        $node = Arr::get($context['definition']['components'], str_replace('.', '.children.', $path));
        $name = $node === null ? null : $this->catalog->component($node['type'])->action;

        if ($name === null) {
            throw ValidationException::withMessages(['request_action' => 'Choose a Component that can request an Action.']);
        }

        $action = $this->catalog->action($name);
        abort_unless($this->catalog->query($definition['query'])->resource === $action->resource, 422);

        $arguments = $action->validateArguments($input['arguments'][$path] ?? []);
        $target = $this->authorizedTarget($action, $context['selected'], $operator, $arguments);

        if (!$action->needsConfirmation($operator, $target, $arguments)) {
            return $this->completed($request, $action, $target, $arguments);
        }

        $action->authorizeConfirmer($operator, $target, $arguments);
        $suggestion = $this->savedViews->snapshot(
            $operator,
            $input['view_task'] ?? null,
            $context['definition'],
            $this->catalog->query($definition['query'])->label,
        );
        $id = (string) Str::uuid();
        DB::table('agentic_admin_invocations')->insert([
            'id' => $id,
            'operator' => (string) $operator->getAuthIdentifier(),
            'action' => $name,
            'resource' => $action->resource,
            'target' => (string) $target->getKey(),
            'arguments' => Crypt::encryptString(json_encode($arguments, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
            'view_suggestion' => $suggestion,
        ]);

        $resource = $this->catalog->resource($action->resource);

        return view('agentic-admin::admin', ['workspace' => null, 'confirmation' => [
            'url' => URL::temporarySignedRoute('agentic-admin.actions.confirm', now()->addMinutes(15), ['invocation' => $id]),
            'label' => $action->label,
            'resource' => $action->resource,
            'target' => $resource->project($target, $operator),
            'fields' => $resource->fields,
            'arguments' => $arguments,
        ]]);
    }

    public function confirm(Request $request, string $invocation): View
    {
        if ($request->except(['_token', 'expires', 'signature']) !== []) {
            throw ValidationException::withMessages(['confirmation' => 'Request a new confirmation to change the Action, target, or arguments.']);
        }

        $operator = $request->user();
        $pending = DB::table('agentic_admin_invocations')->where('id', $invocation)->useWritePdo()->first();
        abort_if($pending === null || $pending->operator !== (string) $operator->getAuthIdentifier(), 404);
        abort_if($pending->consumed_at !== null, 409, 'This confirmation has already been used.');

        $action = $this->catalog->action($pending->action);
        abort_unless($action->resource === $pending->resource, 409, 'Request a new confirmation for this Action.');
        $arguments = json_decode(Crypt::decryptString($pending->arguments), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($action->validateArguments($arguments) === $arguments, 409, 'Request a new confirmation for these arguments.');
        $target = $this->authorizedTarget($action, $pending->target, $operator, $arguments);
        $action->authorizeConfirmer($operator, $target, $arguments);

        // Commit the claim before invoking the handler, which may have effects outside the database.
        abort_if(DB::transactionLevel() !== 0, 500, 'Confirm Actions outside a database transaction.');
        $claimed = DB::table('agentic_admin_invocations')->where('id', $invocation)->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'view_suggestion' => null]);
        abort_unless($claimed === 1, 409, 'This confirmation has already been used.');

        return $this->completed($request, $action, $target, $arguments, $pending);
    }

    private function authorizedTarget(Action $action, string $key, Authenticatable $operator, array $arguments): Model
    {
        $resource = $this->catalog->resource($action->resource);
        $model = $resource->model;
        $visible = $resource->visibleTo($operator);
        $column = $visible->getModel()->getQualifiedKeyName();
        $target = $model::query()->whereKey($key)->whereIn($column, $visible->select($column)->toBase())
            ->useWritePdo()->firstOrFail();
        abort_unless((string) $target->getKey() === $key, 404);
        abort_unless(($action->authorize)($operator, $target, $arguments), 403);

        return $target;
    }

    private function completed(
        Request $request,
        Action $action,
        Model $target,
        array $arguments,
        ?stdClass $invocation = null,
    ): View {
        $message = ($action->handle)($request->user(), $target, $arguments);

        return view('agentic-admin::admin', [
            'workspace' => null,
            'actionMessage' => $message,
            'savedViewSuggestion' => $invocation === null
                ? null
                : $this->savedViews->offer($request->user(), $invocation->id, $invocation->view_suggestion),
        ]);
    }
}
