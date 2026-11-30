<section class="panel" id="{{ $componentId }}" tabindex="-1">
    @include('agentic-admin::components.heading-text', ['title' => $props['title'] ?? 'Records'])
    @php
        $visible = array_reduce($props['rows'], static fn ($fields, $row) => $fields + $row['display'], []);
        $columns = array_intersect($props['columns'] ?? array_keys($workspace['fields']), array_keys($visible));
    @endphp
    @if ($props['rows'] === [])
        <p class="muted">No records match these filters.</p>
    @elseif ($columns === [])
        <p class="muted">None of these columns are visible.</p>
    @else
        <div class="table-scroll" role="region" aria-label="{{ $props['title'] ?? 'Records' }}" tabindex="0">
            <table class="density-{{ $props['density'] ?? 'comfortable' }}">
                <caption class="visually-hidden">{{ $props['title'] ?? 'Records' }}</caption>
                <thead>
                    <tr>
                        @foreach ($columns as $field)
                            <th scope="col">{{ $workspace['fields'][$field] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($props['rows'] as $row)
                        <tr @class(['selected' => $workspace['selectable'] && $workspace['selected'] === $row['key']])>
                            @foreach ($columns as $field)
                                <td>
                                    @if ($loop->first && $workspace['selectable'])
                                        @include('agentic-admin::components.record-selector', ['label' => $row['display'][$field] ?? '—'])
                                    @else
                                        {{ $row['display'][$field] ?? '—' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('agentic-admin::components.result-pages')
</section>
