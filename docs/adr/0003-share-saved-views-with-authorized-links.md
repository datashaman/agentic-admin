# Share Saved Views with authorized links

**Status** Accepted

An owner explicitly creates a signed link to share a Saved View. Laravel Gates control who can create a link and who can open it. The host app separately approves the stored name, literal Component inputs, and Query filter values at both points. This approval happens before the recipient's Query runs because the definition can disclose values even when it returns zero rows.

The signature proves the app issued the link for that Saved View. Each open still requires an authenticated Operator and current approval from the host app. After approval, Laravel validates the definition and resolves its Bindings using the recipient's record and field access.

The owner retains the private Saved View for recurring tasks. Recipients enter through the link, so the host can revoke reopening through its current rules. Once an authorized recipient opens the View, its definition travels as client Context. Later interactions resolve record access and authorize Actions for the current Operator.
