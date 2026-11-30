<section class="panel">
    @include('agentic-admin::components.heading-text', ['title' => $props['title'] ?? 'Record detail'])
    @if ($props['record'] === null)
        <p class="muted">{{ $consumesSelection && $workspace['fields'] !== [] ? 'Select a record to inspect it.' : 'No record to show.' }}</p>
    @else
        @php($record = $props['record'])
        <dl class="record-detail record-detail--{{ $props['layout'] ?? 'one-column' }}">
            @foreach ($props['fields'] ?? array_keys($record['display']) as $field)
                @isset($record['display'][$field])
                    <div>
                        <dt>{{ $workspace['fields'][$field] }}</dt>
                        <dd>{{ $record['display'][$field] }}</dd>
                    </div>
                @endisset
            @endforeach
        </dl>
        @isset($record['url'])
            <a class="record-open" href="{{ $record['url'] }}">Open</a>
        @endisset
    @endif
</section>
