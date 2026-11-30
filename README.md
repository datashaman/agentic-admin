<img src="assets/icon.svg" width="64" height="64" alt="">

# agentic-admin

Created in [T3 Code](https://t3.codes).

Agentic Admin is an AI-managed admin layer for Laravel. An Operator describes a task, the agent composes a declarative View, and Laravel renders registered Components over authorized Query results.

## Run the example

Use PHP 8.3 or newer, Composer, and the PDO SQLite extension. Run these commands from the repository root.

```sh
composer install
cp examples/review-queue/.env.example examples/review-queue/.env
touch examples/review-queue/database/database.sqlite
php examples/review-queue/artisan key:generate
php examples/review-queue/artisan migrate
php examples/review-queue/artisan db:seed --class='ReviewQueue\DemoSeeder'
```

Set `OPENAI_API_KEY` in the example's `.env`, then run `php examples/review-queue/artisan serve --host=127.0.0.1`. The local demo uses seeded credentials. Sign in as `operator@review.test` with `review-queue-demo`, then ask the agent to show your open reviews. Select a record to inspect it, choose a resolution, and request **Close review**. The confirmation shows the review and resolution. Once the Action completes, the admin reports the chosen resolution. Ask for closed reviews to inspect the updated record. `supervisor@review.test` uses the same demo password and can see additional records and fields.

The example sends the submitted task and catalog to OpenAI through the [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk). Laravel queries and renders review records locally.

To keep a View, apply your filters and sort order, give it a name, and select **Save View**. You can also accept or decline a save suggestion after confirming an Action. Open **My Saved Views** and select a name, or ask for the same task in a fresh session. The reopened View uses current data and starts with an empty record selection. When multiple Views match a task, choose one or compose a fresh View.

In the example, sign in as the supervisor, save a generic View as **Review queue**, then repeat the task and select **Share View**. Copy the link and open it while signed in as an Operations Operator to see their own authorized results.

Ask the agent to count reviews by status to record a proposal for that missing Query. Sign in as `developer@review.test` with the same demo password and open **Capability Proposals** to see the request count and last request for each capability. Dismissing a group hides it until another request arrives. The queue shows **Shipped** when a capability is registered in the catalog.

Use **Leave a note about this result** below a View or an outcome to record feedback. In the example, sign in as the supervisor and open **View Notes** to review submissions.

## Host app integration

- Register `Datashaman\AgenticAdmin\AdminRoutes::register()` in your web routes. The routes use Laravel's web and authentication middleware. Add any host-specific admin access middleware on the enclosing route group.
- Bind the package's `Agent` contract to your agent. It receives the task and catalog and returns a View definition, a `missing_capability` gap key, or an `unsupported_task` explanation. Keep explanations to 240 characters and omit record values. An optional `alternative_query` names a registered Query the Operator can ask to see.
- Register a `Resource` and named `Query` with the `Catalog` in a service provider. The Resource defines record and field access. List columns for sorting only when their ordering is safe for every Operator who can see the record.
- Register an `Action` with its Resource, argument rules, authorization, and handler. Set its confirmation policy with `requiresConfirmation` and optionally restrict which requesting Operators may confirm with `authorizeConfirmation`. Run `php artisan migrate` to install the pending invocation table.
- Associate a Blade Component with an Action using the Component's `action` parameter. In the View form, submit the `$componentPath` as `request_action` to `route('agentic-admin.actions.request')` and use `arguments[{{ $componentPath }}][name]` for the Action's inputs. The package resolves the selected record and Action from the validated View and the host's Component registration.
- Pass the catalog's `grammar` to the host agent alongside the available Resources, Queries, Components, and Bindings. The same metadata is available at the authenticated `/agentic-admin/catalog` endpoint. See the [0.2 upgrade guide](docs/upgrading-to-0.2.md) for the Component library, typed Bindings, and Resource presentation.
- Set `application_brief` in the host's `config/agentic-admin.php` to explain the application's purpose, terminology, and workflows. It reaches `Agent::compose()` as optional `application_brief` metadata alongside the catalog. Keep it suitable for the model provider and exclude record values and secrets. Laravel still validates capabilities and resolves data under the Operator's permissions.
- Register approved gap descriptions with `CapabilityProposals::register($kind, $name, $taskSummary, $enables)` using `query`, `action`, or `component` as the kind. Give the agent the gap keys from `candidates($catalog)` and have it return `['missing_capability' => '<gap key>']` when a gap matches. Use generic, record-free wording in each description. Define the `review-capability-proposals` Gate and run the app migrations to enable the developer queue.
- Run `php artisan migrate` to store View Notes. Define the `review-view-notes` Gate for people authorized to read all submitted notes and their View context. A note can contain protected record values. Notes, task text and View context are encrypted in storage. The review page is separate from Capability Proposals, and the agent never receives notes. A View opened directly from a Saved View records its name because the Saved View stores only a hash of the original task.
- Enable Saved View sharing by defining the `share-saved-view` and `open-shared-saved-view` Gates. The Gates receive the current Operator and an array with the View's `id`, hashed `owner`, and `name`. Configure `SavedViews::authorizeDisclosureUsing()` in the host service provider with a callback accepting the Operator, that metadata array, and the stored definition. Approve the name, literal Component inputs at every depth, and Query filter values for that Operator. Include typed literals such as field lists in the approval. The callback runs on both link creation and every open, including when no records match. Prefer an allowlist of safe values and resolve record-derived values through Bindings.
- Saved View ownership uses the authenticated account's model class and ID by default. Apps can configure `SavedViews::identifyOperatorsUsing()` with a callback returning a stable, unique key for each Operator in their ownership scope. Configure this before saving Views. A change to the identity scheme requires migrating existing ownership keys.

Run `composer test` to exercise the example through Laravel's admin routes with a deterministic agent.
