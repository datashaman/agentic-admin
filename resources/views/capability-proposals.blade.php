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
                            <th scope="col">Capability</th>
                            <th scope="col">What it would enable</th>
                            <th scope="col">Requests</th>
                            <th scope="col">Last requested</th>
                            <th scope="col">Status</th>
                            <th scope="col">Triage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($proposals as $proposal)
                            <tr>
                                <td>{{ $proposal->task_summary }}</td>
                                <td>{{ ucfirst($proposal->kind) }} <code>{{ $proposal->capability }}</code></td>
                                <td>{{ $proposal->enables }}</td>
                                <td>{{ $proposal->request_count }}</td>
                                <td><time datetime="{{ $proposal->created_at }}">{{ $proposal->created_at }}</time></td>
                                <td>{{ $proposal->shipped ? 'Shipped' : 'Open' }}</td>
                                <td>
                                    <form class="controls" method="post" action="{{ route('agentic-admin.capability-proposals.dismiss', $proposal->id) }}">
                                        @csrf
                                        <button type="submit" class="secondary" aria-label="Dismiss {{ $proposal->kind }} {{ $proposal->capability }}">Dismiss</button>
                                    </form>
                                </td>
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
