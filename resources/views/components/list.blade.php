<section class="panel" id="{{ $componentId }}" tabindex="-1">
    @include('agentic-admin::components.heading-text', ['title' => $props['title'] ?? 'Records'])
    @if ($props['rows'] === [])
        <p class="muted">No records match these filters.</p>
    @else
        <ul class="record-list" role="list">
            @foreach ($props['rows'] as $row)
                @php($primary = $row['display'][$props['primary']] ?? '—')
                <li @class(['selected' => $workspace['selectable'] && $workspace['selected'] === $row['key']])>
                    <div>
                        @if ($workspace['selectable'])
                            @include('agentic-admin::components.record-selector', ['label' => $primary])
                        @else
                            <strong>{{ $primary }}</strong>
                        @endif
                        @isset($row['display'][$props['secondary'] ?? ''])
                            <p class="component-text muted">{{ $row['display'][$props['secondary']] }}</p>
                        @endisset
                    </div>
                    <div class="record-meta">
                        @isset($row['display'][$props['badge'] ?? ''])
                            <span class="record-badge">{{ $row['display'][$props['badge']] }}</span>
                        @endisset
                        @isset($row['url'])
                            <a class="record-open" href="{{ $row['url'] }}" aria-label="Open {{ $primary }}">Open</a>
                        @endisset
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    @include('agentic-admin::components.result-pages')
</section>
