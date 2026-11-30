<button type="submit" class="record-selector" name="selected_record" value="{{ $row['key'] }}"
    aria-pressed="{{ $workspace['selected'] === $row['key'] ? 'true' : 'false' }}">
    {{ $label }}<span class="visually-hidden"> (record {{ $row['key'] }})</span>
</button>
