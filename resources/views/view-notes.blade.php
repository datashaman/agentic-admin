@extends('agentic-admin::admin')

@section('content')
    <p><a href="{{ route('agentic-admin.index') }}">Back to admin</a></p>
    <section aria-labelledby="view-notes-heading">
        <h2 id="view-notes-heading">View Notes</h2>
        <div class="stack">
            @forelse ($notes as $note)
                <article class="panel">
                    <p class="muted"><time>{{ $note->created_at }}</time></p>
                    <dl>
                        @isset($note->payload['task'])
                            <dt>Task</dt>
                            <dd class="note-text">{{ $note->payload['task'] }}</dd>
                        @endisset
                        @isset($note->payload['saved_view_name'])
                            <dt>Saved View</dt>
                            <dd>{{ $note->payload['saved_view_name'] }}</dd>
                        @endisset
                        <dt>Note</dt>
                        <dd class="note-text">{{ $note->payload['note'] }}</dd>
                    </dl>
                    <details>
                        <summary>{{ $note->payload['outcome'] === null ? 'View definition' : 'Outcome' }}</summary>
                        <pre class="note-text">{{ json_encode(
                            $note->payload['outcome'] ?? array_intersect_key($note->payload, ['definition' => true, 'page' => true, 'selected_record' => true]),
                            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
                        ) }}</pre>
                    </details>
                </article>
            @empty
                <p class="muted">No View Notes on this page.</p>
            @endforelse
        </div>
        @if ($notes->hasPages())
            <nav class="controls" aria-label="View Note pages">
                @if ($notes->previousPageUrl())
                    <a href="{{ $notes->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
                @if ($notes->nextPageUrl())
                    <a href="{{ $notes->nextPageUrl() }}" rel="next">Next</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
