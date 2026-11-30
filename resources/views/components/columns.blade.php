<div class="columns columns--{{ str_replace(':', '-', $props['ratio'] ?? 'equal') }}">
    <div class="columns-inner">
        @include('agentic-admin::components.render', ['nodes' => $children])
    </div>
</div>
