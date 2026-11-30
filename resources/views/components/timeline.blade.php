<section class="panel">
    @include('agentic-admin::components.heading-text', ['title' => filled($props['title'] ?? null) ? $props['title'] : $bindingLabels['events']])
    @if ($props['events'] === [])
        <p class="muted">No events to show.</p>
    @else
        <ol class="timeline" role="list">
            @foreach ($props['events'] as $event)
                <li class="tone-{{ $event['tone'] ?? 'neutral' }}">
                    @if ($event['at'] instanceof \DateTimeInterface)
                        <time class="muted" datetime="{{ $event['at']->format(DATE_ATOM) }}">{{ $event['at']->format('Y-m-d H:i T') }}</time>
                    @else
                        <span class="muted">{{ $event['at'] }}</span>
                    @endif
                    <strong>{{ $event['title'] }}</strong>
                    @isset($event['detail'])
                        <p class="component-text">{{ $event['detail'] }}</p>
                    @endisset
                </li>
            @endforeach
        </ol>
    @endif
</section>
