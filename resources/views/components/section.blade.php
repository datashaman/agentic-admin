<section class="stack">
    <header>
        @include('agentic-admin::components.heading-text', ['title' => $props['title']])
        @isset($props['description'])
            <p class="component-text muted">{{ $props['description'] }}</p>
        @endisset
    </header>
    @include('agentic-admin::components.render', ['nodes' => $children, 'headingLevel' => $headingLevel + 1])
</section>
