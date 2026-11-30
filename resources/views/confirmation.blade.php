<section class="panel" aria-labelledby="confirmation-title">
    <h2 id="confirmation-title">Confirm {{ $confirmation['label'] }}</h2>
    <dl>
        <dt>Target</dt>
        <dd>{{ $confirmation['resource'] }} #{{ $confirmation['target']['key'] }}</dd>
        @foreach ($confirmation['target']['display'] as $field => $value)
            <dt>{{ $confirmation['fields'][$field] }}</dt>
            <dd>{{ $value }}</dd>
        @endforeach
        @foreach ($confirmation['arguments'] as $name => $value)
            <dt>{{ $name }}</dt>
            <dd>{{ json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) }}</dd>
        @endforeach
    </dl>
    <form class="controls" method="post" action="{{ $confirmation['url'] }}">
        @csrf
        <button type="submit">Confirm {{ $confirmation['label'] }}</button>
        <a href="{{ route('agentic-admin.index') }}">Cancel</a>
    </form>
</section>
