# Claim Action confirmations before execution

A confirmation form posts to a signed URL for one pending invocation. The database stores the requesting Operator, Action, Resource, target key, and encrypted validated arguments. The URL expires after 15 minutes. Laravel resolves the current registration and target, validates the stored arguments, and rechecks the app's authorization before executing the Action.

The confirmation endpoint claims the invocation with a conditional database update. Only the request that updates the unconsumed row invokes the handler. Run the endpoint outside a surrounding database transaction so the claim commits before any handler effects. If execution fails after the claim, another attempt requires a new invocation.
