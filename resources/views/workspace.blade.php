@php($definitionJson = json_encode($workspace['definition'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))
@php($workspaceAction = route('agentic-admin.index'))
@isset($workspace['viewTask'])
    @isset($savedViewNameError)
        <p class="notice" role="alert">{{ $savedViewNameError }}</p>
    @endisset
    <form class="controls" method="post" action="{{ route('agentic-admin.saved-views.current') }}">
        @csrf
        <input type="hidden" name="definition" value="{{ $definitionJson }}">
        <input type="hidden" name="view_task" value="{{ $workspace['viewTask'] }}">
        @isset($viewNoteContext)
            <input type="hidden" name="view_note_context" value="{{ $viewNoteContext }}">
        @endisset
        <label for="save-current-view-name">View name
            <input id="save-current-view-name" name="name" required maxlength="120">
        </label>
        <button type="submit" class="secondary">Save View</button>
    </form>
@endisset
<form method="post" action="{{ $workspaceAction }}">
    @csrf
    <input type="hidden" name="definition" value="{{ $definitionJson }}">
    @isset($viewNoteContext)
        <input type="hidden" name="view_note_context" value="{{ $viewNoteContext }}">
    @endisset
    @isset($workspace['viewTask'])
        <input type="hidden" name="view_task" value="{{ $workspace['viewTask'] }}">
    @endisset
    <input type="hidden" name="page" value="{{ $workspace['page'] }}">
    @if ($workspace['selected'] !== null)
        <input type="hidden" name="action_target" value="{{ $workspace['selected'] }}">
    @endif
    @if ($workspace['selectionUnavailable'])
        <p class="notice" role="alert">That record is no longer in these results. Select a record from the updated list.</p>
    @endif
    @if ($workspace['filters'] !== [] || $workspace['sortOptions'] !== [])
        <fieldset class="controls">
            <legend>Refine results</legend>
            @foreach ($workspace['filters'] as $name => $filter)
                <div class="control">
                    <label for="filter-{{ $name }}">{{ $filter['label'] }}</label>
                    @if (isset($filter['options']))
                        <select id="filter-{{ $name }}" name="inputs[{{ $name }}]">
                            <option value="">Any</option>
                            @foreach ($filter['options'] as $value => $label)
                                <option value="{{ $value }}" @selected((string) ($workspace['definition']['inputs'][$name] ?? '') === (string) $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input id="filter-{{ $name }}" name="inputs[{{ $name }}]" value="{{ $workspace['definition']['inputs'][$name] ?? '' }}">
                    @endif
                </div>
            @endforeach
            @if ($workspace['sortOptions'] !== [])
                <div class="control">
                    <label for="sort-field">Sort by</label>
                    <select id="sort-field" name="sort[field]">
                        <option value="">Default order</option>
                        @foreach ($workspace['sortOptions'] as $field => $label)
                            <option value="{{ $field }}" @selected(($workspace['definition']['sort']['field'] ?? null) === $field)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="control">
                    <label for="sort-direction">Direction</label>
                    <select id="sort-direction" name="sort[direction]">
                        <option value="asc">Ascending</option>
                        <option value="desc" @selected(($workspace['definition']['sort']['direction'] ?? null) === 'desc')>Descending</option>
                    </select>
                </div>
            @endif
            <button type="submit" class="secondary" name="apply_filters" value="1">Apply</button>
        </fieldset>
    @endif
    <div class="workspace">
        @include('agentic-admin::components.render', ['nodes' => $workspace['components']])
    </div>
</form>
