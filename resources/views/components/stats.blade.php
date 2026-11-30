<section class="panel">
    @isset($props['title'])
        @include('agentic-admin::components.heading-text', ['title' => $props['title']])
    @endisset
    @if ($props['metrics'] === [])
        <p class="muted">No summary values.</p>
    @else
        <dl class="component-grid component-grid--narrow metrics">
            @foreach ($props['metrics'] as $metric)
                <div class="metric tone-{{ $metric['tone'] ?? 'neutral' }}">
                    <dt>{{ $metric['label'] }}</dt>
                    <dd>{{ $metric['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
</section>
