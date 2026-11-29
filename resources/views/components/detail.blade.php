<section class="panel">
    <h2>{{ $props['title'] ?? 'Record detail' }}</h2>
    @if ($props['record'] === null)
        <p class="muted">Select a record to inspect it.</p>
    @else
        <dl>
            @foreach ($props['record']['fields'] as $field => $value)
                <dt>{{ $workspace['fields'][$field] }}</dt>
                <dd>{{ $value }}</dd>
            @endforeach
        </dl>
    @endif
</section>
