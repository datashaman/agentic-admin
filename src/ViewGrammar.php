<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

final class ViewGrammar
{
    public const MAX_CHILDREN = 12;

    public const MAX_NODES = 24;

    public const MAX_DEPTH = 5;

    public static function describe(): array
    {
        return [
            'rules' => [
                'A View is {query, inputs, sort?, components}. Choose a registered Query and its Resource fields. Supply inputs as an object, even when empty. A sort is {field, direction}, with asc or desc and a field from the Query sort options.',
                'A node is {type, props?, children?}. Only Components with a children slot may nest nodes. Layout Components group children, while content and data Components are leaves. Columns accepts at most two children.',
                'Give every data display an explicit {"bind":"binding.name"} prop. Choose a registered Binding whose shape matches the input accepts value. Never supply records or aggregates as literal props. Keep literal labels and explanations generic.',
                'Title every data display and state its scope when it differs from the filtered Query. Use Binding labels and descriptions to tell the Operator what the values represent.',
                'A selected-record consumer requires a Component with the select-record interaction anywhere in the View. A consumer binds context.selectedRecord or a Binding that depends on it. Table and list render a primary-field selection button only when the View contains a consumer.',
                'Place task-relevant summary stats above the list or table. Use columns for related results and detail. Group related content in sections and let the renderer choose heading levels.',
                'The examples use illustrative Query, field and Binding names. Replace them with registered names and supply any inputs your Query requires.',
            ],
            'limits' => ['nodes' => self::MAX_NODES, 'depth' => self::MAX_DEPTH, 'siblings' => self::MAX_CHILDREN],
            'literalTypes' => [
                'string' => 'Plain text, up to 120 characters.',
                'text' => 'Plain-text paragraph, up to 500 characters.',
                'boolean' => 'JSON true or false.',
                'integer' => 'JSON integer, subject to the input min and max when present.',
                'enum' => 'One of the input options, exactly.',
                'field' => 'One field name from the active Resource.',
                'fields' => 'An ordered list of 1 to 12 distinct field names from the active Resource.',
                'tone' => Component::TONES,
            ],
            'bindingShapes' => [
                'records' => 'An ordered list of authorized projections from the active Query page.',
                'record' => 'One authorized projection from the active Query page, or null.',
                'metrics' => 'A list of {label, value, tone?}. Values are numbers or text.',
                'series' => 'A list of {label, value}. Values are finite numbers.',
                'events' => 'A list of {at, title, tone?, detail?}. Preserve the intended display order.',
            ],
            'examples' => [
                [
                    'query' => 'example-items',
                    'inputs' => (object) [],
                    'components' => [
                        ['type' => 'section', 'props' => ['title' => 'Items'], 'children' => [
                            ['type' => 'stats', 'props' => ['metrics' => ['bind' => 'items.summary']]],
                            ['type' => 'table', 'props' => ['rows' => ['bind' => 'query.records'], 'columns' => ['name', 'status']]],
                        ]],
                    ],
                ],
                [
                    'query' => 'example-items',
                    'inputs' => (object) [],
                    'sort' => ['field' => 'name', 'direction' => 'asc'],
                    'components' => [
                        ['type' => 'columns', 'props' => ['ratio' => '1:2'], 'children' => [
                            ['type' => 'list', 'props' => ['rows' => ['bind' => 'query.records'], 'primary' => 'name', 'badge' => 'status']],
                            ['type' => 'detail', 'props' => ['record' => ['bind' => 'context.selectedRecord'], 'fields' => ['name', 'status']]],
                        ]],
                    ],
                ],
            ],
        ];
    }
}
