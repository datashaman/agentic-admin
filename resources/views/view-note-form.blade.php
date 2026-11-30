<form id="view-note-form" class="view-note" method="post" action="{{ route('agentic-admin.view-notes.store') }}">
    @csrf
    <input type="hidden" name="view_note_context" value="{{ $viewNoteContext }}">
    <label for="view-note">Leave a note about this result</label>
    <textarea id="view-note" name="note" rows="3" required maxlength="4000"></textarea>
    <button type="submit" class="secondary">Save note</button>
    <p role="status"></p>
</form>

<script>
    if (typeof fetch === 'function') {
        const form = document.getElementById('view-note-form');
        const note = form.elements.note;
        const button = form.querySelector('button');
        const status = form.querySelector('[role="status"]');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (button.disabled) return;

            button.disabled = true;
            note.readOnly = true;
            status.textContent = 'Saving note…';
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {Accept: 'application/json'},
                    body: new FormData(form),
                    redirect: 'error',
                });
                if (response.status !== 201 && response.status !== 422) {
                    throw new Error('Unexpected note response');
                }

                const {message} = await response.json();
                status.textContent = message;
                if (response.status === 201) note.value = '';
            } catch {
                status.textContent = 'Could not save the note. Your text is still here.';
            } finally {
                button.disabled = false;
                note.readOnly = false;
            }
        });
    }
</script>
