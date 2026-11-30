<div class="component-grid component-grid--{{ $props['minWidth'] ?? 'medium' }}">
    @include('agentic-admin::components.render', ['nodes' => $children])
</div>
