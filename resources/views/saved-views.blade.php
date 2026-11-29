@extends('agentic-admin::admin')

@section('content')
    <p><a href="{{ route('agentic-admin.index') }}">Back to admin</a></p>
    <section class="panel" aria-labelledby="my-saved-views">
        <h2 id="my-saved-views">My Saved Views</h2>
        @if ($savedViews->isEmpty())
            <p class="muted">No Saved Views on this page.</p>
        @else
            <ul>
                @foreach ($savedViews as $savedView)
                    <li><a href="{{ route('agentic-admin.saved-views.open', $savedView->id) }}">{{ $savedView->name }}</a></li>
                @endforeach
            </ul>
        @endif
        @if ($savedViews->hasPages())
            <nav class="controls" aria-label="Saved View pages">
                @if ($savedViews->previousPageUrl())
                    <a href="{{ $savedViews->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
                @if ($savedViews->nextPageUrl())
                    <a href="{{ $savedViews->nextPageUrl() }}" rel="next">Next</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
