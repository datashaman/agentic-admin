<div class="panel stack">
    @isset($props['title'])
        @include('agentic-admin::components.heading-text', ['title' => $props['title']])
    @endisset
    @include('agentic-admin::components.render', ['nodes' => $children, 'headingLevel' => $headingLevel + (int) isset($props['title'])])
</div>
