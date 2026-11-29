<section class="panel">
    <h2>{{ $props['title'] ?? 'Records' }}</h2>
    @if ($props['rows'] === [])
        <p class="muted">No records match these filters.</p>
    @else
        <div class="table-scroll" role="region" aria-label="{{ $props['title'] ?? 'Records' }}" tabindex="0">
            <table>
                <caption class="visually-hidden">{{ $props['title'] ?? 'Records' }}</caption>
                <thead>
                    <tr>
                        @foreach ($workspace['fields'] as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                        <th scope="col">Inspect</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($props['rows'] as $row)
                        <tr @class(['selected' => $workspace['selected'] === $row['key']])>
                            @foreach ($workspace['fields'] as $field => $label)
                                <td>{{ $row['fields'][$field] ?? '' }}</td>
                            @endforeach
                            <td>
                                <button type="submit" class="secondary" name="selected_record" value="{{ $row['key'] }}"
                                    aria-label="{{ $workspace['selected'] === $row['key'] ? 'Selected record' : 'Inspect record' }} {{ $row['key'] }}">
                                    {{ $workspace['selected'] === $row['key'] ? 'Selected' : 'Inspect' }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if ($workspace['page'] > 1 || $workspace['hasMore'])
        <nav class="controls" aria-label="Result pages">
            @if ($workspace['page'] > 1)
                <button type="submit" class="secondary" name="go_to_page" value="{{ $workspace['page'] - 1 }}">Previous</button>
            @endif
            @if ($workspace['hasMore'])
                <button type="submit" class="secondary" name="go_to_page" value="{{ $workspace['page'] + 1 }}">Next</button>
            @endif
        </nav>
    @endif
</section>
