@if (($props['record']['fields']['status'] ?? null) === 'open' && $props['record']['key'] === $workspace['selected'])
    <section class="panel controls" aria-label="Close review">
        <div class="control">
            <label for="resolution-{{ $componentPath }}">Resolution</label>
            <select id="resolution-{{ $componentPath }}" name="arguments[{{ $componentPath }}][resolution]">
                <option>Reviewed</option>
                <option>Duplicate</option>
            </select>
        </div>
        <button type="submit" formaction="{{ route('agentic-admin.actions.request') }}" name="request_action" value="{{ $componentPath }}">Close review</button>
    </section>
@endif
