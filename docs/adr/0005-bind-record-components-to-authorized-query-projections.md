# Bind record Components to authorized Query projections

A View's selection key identifies a row on its active Query page. A `record` or `records` Binding can choose from those projections, which keeps the selected row, visible detail, and Action target tied to the same scoped Query. Host Bindings can derive metrics, series, and events from additional data under their own Operator checks.

A Binding can declare `query.matching` to aggregate the filtered, authorized set before pagination. Each resolver receives its own builder over that set. This keeps added aggregate predicates and other resolvers' builder changes from affecting the View's scope and page.

The server validates the component tree for both a selector and an input that consumes selection. The catalog exposes the same rule to agents. Shared Saved Views continue to require host approval of their complete literal content, including ordered field lists.
