<section class="panel">
    @php($title = filled($props['title'] ?? null) ? $props['title'] : $bindingLabels['series'])
    @include('agentic-admin::components.heading-text', ['title' => $title])
    @if ($props['series'] === [])
        <p class="muted">No values to compare.</p>
    @else
        @php($maximum = max(array_map(static fn ($item) => abs($item['value']), $props['series'])))
        <table class="bar-chart">
            <caption class="visually-hidden">{{ $title }}</caption>
            <thead><tr><th scope="col">Label</th><th scope="col">Value</th></tr></thead>
            <tbody>
                @foreach ($props['series'] as $item)
                    @php($width = $maximum > 0 ? round((abs($item['value']) / $maximum) * 100, 2) : 0)
                    <tr>
                        <th scope="row">{{ $item['label'] }}</th>
                        <td>
                            <div class="bar-value">
                                <span class="bar-track" aria-hidden="true">
                                    <span @class(['bar-fill', 'bar-negative' => $item['value'] < 0]) style="width: {{ $width }}%"></span>
                                </span>
                                <span>{{ $item['value'] }}</span>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
