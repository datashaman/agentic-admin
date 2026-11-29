<section class="panel" aria-labelledby="saved-view-suggestion-title">
    <h2 id="saved-view-suggestion-title">Save this View</h2>
    <form class="controls" method="post" action="{{ route('agentic-admin.saved-views.save') }}">
        @csrf
        <input type="hidden" name="suggestion" value="{{ $savedViewSuggestion['id'] }}">
        <div class="control">
            <label for="saved-view-name">View name</label>
            <input id="saved-view-name" name="name" value="{{ is_string(old('name')) ? old('name') : $savedViewSuggestion['name'] }}" maxlength="120" required>
        </div>
        <button type="submit" name="decision" value="save">Save View</button>
        <button type="submit" name="decision" value="decline" class="secondary" formnovalidate>Decline</button>
    </form>
</section>
