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
            --space-small: .5rem;
            --space-medium: 1rem;
            --space-large: 1.5rem;
            font: 100%/1.5 system-ui, sans-serif;
            color: var(--ink);
            background: var(--canvas);
        }

        * { box-sizing: border-box; }
        body { margin: 0; }
        main { width: min(100% - 2rem, 85rem); margin: 3rem auto; }
        h1, h2, .component-heading { font-family: Georgia, serif; font-weight: 600; line-height: 1.15; }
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
        .workspace, .stack { display: grid; gap: var(--space-medium); min-width: 0; }
        .stack--small { gap: var(--space-small); }
        .stack--large { gap: var(--space-large); }
        .columns { --column-first: 1fr; --column-second: 1fr; container-type: inline-size; min-width: 0; }
        .columns-inner { display: grid; gap: var(--space-medium); align-items: start; }
        .columns-inner > :only-child { grid-column: 1 / -1; }
        .columns--2-1 { --column-first: 2fr; }
        .columns--1-2 { --column-second: 2fr; }
        .columns--3-1 { --column-first: 3fr; }
        .columns--1-3 { --column-second: 3fr; }
        @container (min-width: 34rem) {
            .columns-inner { grid-template-columns: minmax(0, var(--column-first, 1fr)) minmax(0, var(--column-second, 1fr)); }
        }
        .component-grid { --cell-width: 16rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, var(--cell-width)), 1fr)); gap: var(--space-medium); }
        .component-grid--narrow { --cell-width: 9rem; }
        .component-grid--wide { --cell-width: 24rem; }
        .panel { min-width: 0; padding: 1rem; background: var(--paper); border: 1px solid var(--line); border-radius: .625rem; }
        .component-heading { margin: 0; overflow-wrap: anywhere; }
        :is(h3, h4, h5, h6).component-heading { font-size: 1.15rem; }
        .panel > .component-heading { margin-bottom: var(--space-small); }
        .stack > .component-heading { margin-bottom: 0; }
        .component-text { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
        :is(header, .callout) > .component-heading + .component-text { margin-top: var(--space-small); }
        .component-divider { width: 100%; margin: 0; border: 0; border-block-start: 1px solid var(--line); }
        .disclosure > summary { cursor: pointer; font-weight: 650; }
        .disclosure[open] > .stack { margin-top: var(--space-medium); }
        .tone-info { --tone-ink: #1d4e68; --tone-paper: #e5f0f5; }
        .tone-success { --tone-ink: #21593f; --tone-paper: #e3f1e8; }
        .tone-warning { --tone-ink: #694b18; --tone-paper: #f8efd9; }
        .tone-danger { --tone-ink: var(--alert); --tone-paper: #f9e7e3; }
        .callout { padding: var(--space-medium); background: var(--tone-paper, var(--paper)); border-inline-start: .25rem solid var(--tone-ink, var(--accent)); color: var(--tone-ink, var(--ink)); }
        .muted { color: var(--muted); }
        .notice { border-inline-start: .25rem solid var(--alert); padding-inline: .75rem; color: var(--alert); margin-block: 1rem; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        th, td { text-align: left; padding: .5rem; border-block-end: 1px solid var(--line); overflow-wrap: anywhere; }
        th { color: var(--muted); font-size: .875rem; }
        .density-compact :is(th, td) { padding-block: .25rem; }
        .selected { background: var(--selected); }
        .record-selector { min-height: 1.75rem; min-width: 1.5rem; padding: 0; border: 0; background: transparent; color: var(--accent); text-align: start; text-decoration: underline; text-underline-offset: .2em; overflow-wrap: anywhere; }
        .record-selector[aria-pressed="true"] { text-decoration-thickness: .15em; }
        .record-open { color: var(--accent); text-underline-offset: .2em; }
        .record-list, .timeline { margin: 0; padding: 0; list-style: none; }
        .record-list > li { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-small); padding: .625rem; overflow-wrap: anywhere; border-block-end: 1px solid var(--line); }
        .record-meta, .bar-value { display: flex; flex-wrap: wrap; gap: var(--space-small); align-items: center; }
        .record-badge { padding: .125rem .5rem; background: var(--selected); border: 1px solid var(--line); border-radius: .375rem; font-size: .875rem; }
        .record-detail { display: grid; gap: var(--space-small) var(--space-medium); }
        .record-detail--two-column { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .metrics { margin: 0; }
        .metric { padding: var(--space-small) var(--space-medium); background: var(--tone-paper, var(--canvas)); border-radius: .375rem; }
        .metric dd { margin: 0; font-size: 1.375rem; font-weight: 650; color: var(--tone-ink, var(--ink)); font-variant-numeric: tabular-nums; }
        .bar-track { flex: 1; min-width: 3rem; height: .5rem; background: var(--canvas); border-radius: .25rem; overflow: hidden; }
        .bar-fill { display: block; height: 100%; background: var(--accent); }
        .bar-negative { background: var(--alert); }
        .timeline > li { display: grid; gap: .125rem; border-inline-start: .125rem solid var(--tone-ink, var(--line)); padding: 0 var(--space-medium) var(--space-medium); overflow-wrap: anywhere; }
        .timeline > li:last-child { padding-bottom: 0; }
        dt { font-size: .875rem; color: var(--muted); font-weight: 650; }
        dd { margin: 0 0 .75rem; overflow-wrap: anywhere; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        @media (max-width: 36rem) {
            main { margin-block: 1.5rem; }
            .task { grid-template-columns: 1fr; }
            .record-detail--two-column { grid-template-columns: 1fr; }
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
