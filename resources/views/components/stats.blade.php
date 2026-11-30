<section class="panel">
    @include('agentic-admin::components.heading-text', ['title' => filled($props['title'] ?? null) ? $props['title'] : $bindingLabels['metrics']])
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
