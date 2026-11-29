@extends('agentic-admin::admin')

@section('content')
    <p><a href="{{ route('agentic-admin.index') }}">Back to admin</a></p>
    <section class="panel" aria-labelledby="proposal-heading">
        <h2 id="proposal-heading">Capability Proposals</h2>
        @if ($proposals->isEmpty())
            <p class="muted">No Capability Proposals on this page.</p>
        @else
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Task summary</th>
                            <th scope="col">Missing capability</th>
                            <th scope="col">What it would enable</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($proposals as $proposal)
                            <tr>
                                <td>{{ $proposal->task_summary }}</td>
                                <td>{{ ucfirst($proposal->kind) }} <code>{{ $proposal->capability }}</code></td>
                                <td>{{ $proposal->enables }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($proposals->hasPages())
            <nav class="controls" aria-label="Capability Proposal pages">
                @if ($proposals->previousPageUrl())
                    <a href="{{ $proposals->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
                @if ($proposals->nextPageUrl())
                    <a href="{{ $proposals->nextPageUrl() }}" rel="next">Next</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
