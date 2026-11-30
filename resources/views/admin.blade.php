<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agentic Admin</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #162f2b;
            --muted: #53645f;
            --canvas: #edf1ec;
            --paper: #fcfdf9;
            --line: #d2dbd3;
            --accent: #125b4c;
            --selected: #e3f1e8;
            --alert: #812a23;
            font: 100%/1.5 system-ui, sans-serif;
            color: var(--ink);
            background: var(--canvas);
        }

        * { box-sizing: border-box; }
        body { margin: 0; }
        main { width: min(100% - 2rem, 85rem); margin: 3rem auto; }
        h1, h2 { font-family: Georgia, serif; font-weight: 600; line-height: 1.15; }
        h1 { font-size: clamp(2rem, 5vw, 3.25rem); margin: 0 0 1.5rem; }
        h2 { margin: 0 0 1rem; font-size: 1.5rem; }
        form { margin: 0 0 1.5rem; }
        label { display: grid; gap: .25rem; font-size: .875rem; font-weight: 650; }
        input, select, textarea, button {
            min-height: 2.75rem;
            max-width: 100%;
            padding: .5rem .75rem;
            border: 1px solid var(--line);
            border-radius: .375rem;
            background: var(--paper);
            color: var(--ink);
            font: inherit;
        }
        button { cursor: pointer; font-weight: 650; background: var(--accent); color: white; border-color: var(--accent); }
        button:hover { filter: brightness(.92); }
        button:active { filter: brightness(.85); }
        button:disabled { cursor: not-allowed; opacity: .6; }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
        .task { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .5rem; max-width: 56rem; }
        .task label { grid-column: 1 / -1; }
        .view-note { max-width: 56rem; margin-top: 1.5rem; }
        .view-note textarea { width: 100%; resize: vertical; margin: .25rem 0 .5rem; }
        .note-text { white-space: pre-wrap; overflow-wrap: anywhere; }
        .secondary { color: var(--ink); background: var(--paper); border-color: var(--line); }
        .controls { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; margin: 0 0 1rem; }
        .control { display: grid; gap: .25rem; }
        fieldset.controls { padding: .75rem 1rem 1rem; border: 1px solid var(--line); border-radius: .5rem; }
        legend { padding-inline: .25rem; font-weight: 650; }
        nav.controls { margin: 1rem 0 0; }
        .workspace { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 27rem), 1fr)); gap: 1rem; align-items: start; }
        .stack { display: grid; gap: 1rem; min-width: 0; }
        .panel { min-width: 0; padding: 1rem; background: var(--paper); border: 1px solid var(--line); border-radius: .625rem; }
        .muted { color: var(--muted); }
        .notice { border-inline-start: .25rem solid var(--alert); padding-inline: .75rem; color: var(--alert); margin-block: 1rem; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        th, td { text-align: left; padding: .5rem; border-block-end: 1px solid var(--line); overflow-wrap: anywhere; }
        th { color: var(--muted); font-size: .875rem; }
        tr.selected { background: var(--selected); }
        dt { font-size: .875rem; color: var(--muted); font-weight: 650; }
        dd { margin: 0 0 .75rem; overflow-wrap: anywhere; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        @media (max-width: 36rem) {
            main { margin-block: 1.5rem; }
            .task { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <main>
        <h1>Agentic Admin</h1>
        @hasSection('content')
            @yield('content')
        @else
        @inject('viewNotes', 'Datashaman\AgenticAdmin\ViewNotes')
        <p><a href="{{ route('agentic-admin.saved-views.index') }}">My Saved Views</a></p>
        @can('review-capability-proposals')
            <p><a href="{{ route('agentic-admin.capability-proposals') }}">Capability Proposals</a></p>
        @endcan
        @if ($viewNotes->canReview())
            <p><a href="{{ route('agentic-admin.view-notes.index') }}">View Notes</a></p>
        @endif
        @isset($proposalRecorded)
            <p role="status">Capability Proposal recorded for developer review.</p>
        @endisset
        @isset($unsupportedTaskReason)
            <p class="notice" role="alert">
                {{ $unsupportedTaskReason }}
                @isset($alternativeQueryLabel)
                    Try asking to see {{ $alternativeQueryLabel }}.
                @endisset
            </p>
        @endisset
        @if ($errors->any())
            <div class="notice" role="alert">
                <ul>
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @isset($actionMessage)
            <p class="notice" role="status">{{ $actionMessage }}</p>
        @endisset
        @isset($savedViewNotice)
            <p role="status">{{ $savedViewNotice }}</p>
        @endisset
        @if (session()->has('viewNoteNotice'))
            <p role="status">{{ session('viewNoteNotice') }}</p>
        @endif
        @isset($savedViewName)
            <h2>{{ $savedViewName }}</h2>
        @endisset
        @isset($savedViewShare)
            <form method="post" action="{{ $savedViewShare }}">
                @csrf
                <button type="submit" class="secondary">Share View</button>
            </form>
        @endisset
        @isset($savedViewLink)
            <p><label>Share link <input name="shared_url" value="{{ $savedViewLink }}" readonly></label></p>
        @endisset
        @isset($savedViewSuggestion)
            @include('agentic-admin::saved-view-suggestion')
        @endisset
        @if (isset($savedViewTask) || isset($savedViewUnavailable))
            @include('agentic-admin::saved-view-options')
        @endif
        @isset($confirmation)
            @include('agentic-admin::confirmation')
        @else
            <form class="task" method="post" action="{{ route('agentic-admin.submit') }}">
                @csrf
                <label for="task">Describe a task</label>
                <input id="task" name="task" value="{{ is_string(old('task')) ? old('task') : '' }}" required maxlength="2000">
                <button type="submit">Ask agent</button>
            </form>
        @endisset
        @if ($workspace !== null || isset($viewNoteOutcome))
            @php($viewNoteContext = $viewNotes->snapshot(request()->user(), $viewNoteOrigin ?? ['saved_view_name' => $savedViewName ?? null], $workspace, $viewNoteOutcome ?? null))
        @endif
        @if ($workspace !== null)
            @include('agentic-admin::workspace')
        @endif
        @isset($viewNoteContext)
            <form class="view-note" method="post" action="{{ route('agentic-admin.view-notes.store') }}">
                @csrf
                <input type="hidden" name="view_note_context" value="{{ $viewNoteContext }}">
                <label for="view-note">Leave a note about this result</label>
                <textarea id="view-note" name="note" rows="3" required maxlength="4000"></textarea>
                <button type="submit" class="secondary">Save note</button>
            </form>
        @endisset
        @endif
    </main>
</body>
</html>
