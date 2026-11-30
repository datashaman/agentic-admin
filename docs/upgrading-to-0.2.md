# Upgrade to Agentic Admin 0.2

## Agent prompt and Views

Include the `grammar` section of `Catalog::describe()` with the rest of the catalog in prompts. It describes the View structure, literal types, Binding shapes, selection, limits, and example Views. Send catalog metadata only. Query results and Binding values are resolved locally under the Operator's permissions.

Use `stack`, `columns`, `grid`, `section`, `panel`, `disclosure`, and `divider` to organize `heading`, `text`, `callout`, `table`, `list`, `detail`, `stats`, `bar-chart`, and `timeline`. Root Components stack vertically. To place two Components side by side, put them in `columns` and set its ratio. Columns stack when their container is narrow.

A View that uses the selected record needs a selector such as `table` or `list`. The primary field becomes the selection button when it has a consumer. A Saved View with an orphaned selection consumer needs a fresh definition. Views that bind a standalone record, such as the first result, can use `detail` on its own.

## Host registration

Declare `accepts` with a Binding shape on Component inputs. Replace old declarations such as `['type' => 'record', 'binding' => 'context.selectedRecord']` with `['accepts' => 'record', 'description' => 'The selected item.']`. View definitions still use `{"bind":"context.selectedRecord"}`. Literal inputs use `type` and a `description`. Enum types take an `options` list, and integer types support `min` and `max`.

Register custom Bindings with a shape and agent-facing description.

```php
$catalog->registerBinding(
    'items.summary',
    'metrics',
    'Count of items matching the active Query filters.',
    static fn (array $data): array => [
        ['label' => 'Matching items', 'value' => $data['query.matching']->count()],
    ],
    dependsOn: ['query.matching'],
    label: 'Filtered item totals',
);
```

Since 0.2.1, `query.matching` is an opt-in resolver dependency. It supplies a separate Eloquent builder over the full filtered Query and Resource scope, with no page or sort applied. Use it to compute aggregates such as counts or grouped totals. Return the declared Binding shape, and use the authorized projections in `query.records` for record or records output. Stats, bar charts, and timelines use the Binding label as their heading when the View supplies no title. Older registrations derive a label from the Binding name.

Declare `dependsOn: ['context.selectedRecord']` when a resolver uses the selection, and handle a null selection. A `record` resolver returns one projection from `query.records` or null. A `records` resolver returns a list of those projections, for example a subset or reorder. `metrics`, `series`, and `events` can use authorized host data. Resolvers that query extra data must apply the Operator's scope. Migrate string-producing Bindings to a typed display, such as a metric with a text value.

Resource field labels can stay strings or use an array such as `['label' => 'Channel', 'format' => 'enum', 'labels' => ['facebook' => 'Facebook']]`. Supported formats are `text`, `enum`, `number`, `percent`, `datetime`, and `boolean`. Use fractional values for percents and cast datetime fields to dates in Eloquent. Null displays as an em dash. Custom Components can read raw scalar values from a projection's `fields` and formatted text from `display`. An optional Resource `link` closure receives the visible model and returns an HTTP(S) or root-relative URL for the Open link in list and detail.

When approving Saved View disclosures, inspect any literal input, including nested paragraphs, enum options, and the field names in ordered lists. A Binding reference is an object with exactly one `bind` key and a registered string name.
