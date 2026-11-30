<section class="panel">
    @isset($props['title'])
        @include('agentic-admin::components.heading-text', ['title' => $props['title']])
    @endisset
    @if ($props['series'] === [])
        <p class="muted">No values to compare.</p>
    @else
        @php($maximum = max(array_map(static fn ($item) => abs($item['value']), $props['series'])))
        <table class="bar-chart">
            <caption class="visually-hidden">{{ $props['title'] ?? 'Comparison' }}</caption>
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
