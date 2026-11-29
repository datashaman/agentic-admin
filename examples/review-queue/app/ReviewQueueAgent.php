<?php

declare(strict_types=1);

namespace ReviewQueue;

use Datashaman\AgenticAdmin\Agent;
use Datashaman\AgenticAdmin\CapabilityProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Exceptions\AiException;

use function Laravel\Ai\agent;

final class ReviewQueueAgent implements Agent
{
    public function __construct(private readonly CapabilityProposals $proposals) {}

    public function compose(string $task, array $catalog): array
    {
        if (blank(config('ai.providers.openai.key'))) {
            throw ValidationException::withMessages(['task' => 'Set OPENAI_API_KEY in the example app to ask the agent.']);
        }

        $catalogJson = json_encode($catalog, JSON_THROW_ON_ERROR);
        $gapsJson = json_encode($this->proposals->candidates($catalog), JSON_THROW_ON_ERROR);
        $instructions = <<<PROMPT
            Compose an admin View for the Operator's review task. Use only the registered capabilities below.
            Use the application_brief in the catalog to interpret the Operator's vocabulary and workflow.
            Return a JSON object with one "definition" string containing the View as JSON.
            The View has "query", "inputs", optional "sort", and "components".
            Use catalog names and input values. Keep View labels generic and put records in Bindings.
            Example definition:
            {"query":"review-queue","inputs":{"status":"open"},"sort":{"field":"title","direction":"asc"},"components":[{"type":"table","props":{"title":"Review queue","rows":{"bind":"query.records"}}},{"type":"detail","props":{"record":{"bind":"context.selectedRecord"}}},{"type":"close-review","props":{"record":{"bind":"context.selectedRecord"}}}]}
            Component children belong in a "children" array where the catalog allows it.
            Catalog: {$catalogJson}

            If the task is blocked by a missing capability that matches a gap below, the "definition"
            string may instead contain {"missing_capability":"<exact gap key>"} as its entire JSON value.
            Choose a gap only if its description matches the task. Supply only the gap key in that outcome.
            Gaps: {$gapsJson}

            If the task cannot be completed with the catalog and no listed gap matches, return an
            unsupported-task outcome instead of a View or a gap key. Explain what is unavailable in
            one plain-text sentence, up to 240 characters. Do not copy record values or task text.
            You may include an "alternative_query" with the exact key of a relevant registered Query.
            Example unsupported task:
            {"unsupported_task":"CSV export is unavailable in this admin.","alternative_query":"review-queue"}
            PROMPT;

        try {
            $response = agent(
                instructions: $instructions,
                schema: fn (JsonSchema $schema): array => ['definition' => $schema->string()->required()],
            )->prompt($task, provider: 'openai');
        } catch (AiException|ConnectionException|RequestException) {
            throw ValidationException::withMessages(['task' => 'The agent is unavailable. Try again in a moment.']);
        }

        $json = $response['definition'] ?? null;
        $definition = is_string($json) && strlen($json) <= 32768 ? json_decode($json, true, 32) : null;

        if (!is_array($definition)) {
            throw ValidationException::withMessages(['task' => 'The agent did not return a valid result. Try describing the task again.']);
        }

        return $definition;
    }
}
