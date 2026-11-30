<details class="panel disclosure" @if ($props['open'] ?? false) open @endif>
    <summary>{{ $props['title'] }}</summary>
    <div class="stack">
        @include('agentic-admin::components.render', ['nodes' => $children])
    </div>
</details>
