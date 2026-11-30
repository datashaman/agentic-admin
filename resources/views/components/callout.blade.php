<div class="callout tone-{{ $props['tone'] ?? 'neutral' }}">
    @isset($props['title'])
        @include('agentic-admin::components.heading-text', ['title' => $props['title']])
    @endisset
    <p class="component-text">{{ $props['body'] }}</p>
</div>
