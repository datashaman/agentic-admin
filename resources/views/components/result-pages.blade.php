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
