# Keep View Notes outside agent context

**Status** Accepted

An Operator can leave a View Note on the result they saw, including an unsupported task or missing capability. Saving a View or invoking an Action is optional.

Laravel seals the validated definition or the displayed outcome in an encrypted snapshot bound to the Operator's Saved View identity. It stores the snapshot context with the note only on submission. The snapshot includes the task when available and the page and selection when a View is rendered. Resolved records and Binding values stay in the workspace. Saved Views opened directly provide their name because Saved View storage keeps a task hash.

Notes and snapshot context are encrypted at rest. A host must define the separate `review-view-notes` Gate to allow reading the complete queue because Operators can quote protected values. Capability Proposal review continues to use the record-free descriptions in [ADR 0001](0001-disclose-capability-proposals-from-code.md). View Notes are excluded from the catalog and all agent prompts.
