<section class="panel" aria-labelledby="saved-view-options-title">
    @isset($savedViewUnavailable)
        <h2 id="saved-view-options-title">This Saved View cannot open</h2>
        <p role="alert">{{ $savedViewUnavailable }}</p>
    @else
        <h2 id="saved-view-options-title">Choose a Saved View</h2>
    @endisset
    @isset($savedViewTask)
        <form class="controls" method="post" action="{{ route('agentic-admin.submit') }}">
            @csrf
            <input type="hidden" name="task" value="{{ $savedViewTask }}">
            @foreach ($savedViewMatches ?? [] as $savedView)
                <button type="submit" name="saved_view" value="{{ $savedView->id }}">{{ $savedView->name }}</button>
            @endforeach
            <button type="submit" name="fresh_view" value="1" class="secondary">Compose a fresh View</button>
        </form>
    @endisset
</section>
