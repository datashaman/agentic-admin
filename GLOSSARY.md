# Agentic Admin

An AI-managed admin layer for Laravel apps that grows through use. Developers define its capabilities in Code, and agents and people use those capabilities by supplying validated Data.

## Language

### The split

**Code**:
The half of each primitive that the app developer writes and ships. It sets what can be done.
_Avoid_: Config, schema

**Data**:
The half of each primitive that a client sends or stores at runtime. Code always checks it before it has any effect.
_Avoid_: Code, script, generated code

**Client**:
Whatever sends Data to the admin: an AI agent, a UI, or a person.
_Avoid_: Agent (too narrow), user

**Operator**:
A person who directs the agent's admin work. When an Operator starts a task, the app uses their current permissions to resolve records and authorize Actions.

### Primitives

**Resource**:
An exposed Eloquent model, with its relationships and the rules for which fields and records are visible. The records themselves are Data.
_Avoid_: Model, entity, table

**Query**:
A named, code-defined selection of records for one Resource, with input values supplied by the client. A Query can use relationships to narrow that selection.
_Avoid_: Filter, scope, search

**Action**:
A named operation with its handler, validation, and permission checks defined in code. The app decides when confirmation is required and who may give it, and each confirmation applies to the exact Action and argument values submitted.
_Avoid_: Command, mutation, tool

**View**:
A declarative layout described as Data, composed from named Components with literal inputs or Bindings. Its filters reference named Queries with validated input values, and its sort order uses fields the Resource allows for sorting.
_Avoid_: Page, screen, dashboard

**Component**:
A named building block of a View, with rendering, accepted inputs, and supported interactions defined in Code. A supported interaction may request a registered Action under the app's validation, permission, and confirmation rules.

**Component Library**:
The Component implementations supplied by the package or registered by the app.

**Component Catalog**:
The machine-readable description of the Components available to a client, including their accepted inputs, where they accept child Components, and their supported interactions.

**Binding**:
A reference from a Component input to a value in the View's data, such as a field in a Query result or the selected record in Context. The app resolves those values under the caller's current permissions.

**Saved View**:
A named View definition that preserves the layout, Queries, filter values, and sort order. It is private by default, the app configures ownership and sharing, and each authorized recipient opens it under their current permissions.

**Context**:
The active View, its applied Queries and input values, and the selected record. The client sends it, and code resolves it under the caller's current permissions, including checking the selected record against the Resource's visibility rules.
_Avoid_: Session, state

### Growth

**Capability Proposal**:
A request for developer review that records the task, the missing Query, Action, or Component, and what it would enable. The agent can submit the request when it finds the gap, and the capability becomes available when a developer ships it in Code.
