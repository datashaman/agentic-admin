<?php

declare(strict_types=1);

namespace Datashaman\AgenticAdmin;

final class ComponentLibrary
{
    /** @return array<string, Component> */
    public static function components(): array
    {
        $title = ['type' => 'string', 'description' => 'Short heading above the content.'];
        $rows = ['accepts' => 'records', 'required' => true, 'description' => 'Records from the active Query page.'];
        $selection = ['select-record'];

        return [
            'stack' => new Component('agentic-admin::components.stack', [
                'gap' => self::options('Space between children.', ['small', 'medium', 'large']),
            ], acceptsChildren: true),
            'columns' => new Component('agentic-admin::components.columns', [
                'ratio' => self::options('Relative widths for the two children, from left to right.', ['equal', '2:1', '1:2', '3:1', '1:3']),
            ], acceptsChildren: true, maxChildren: 2),
            'grid' => new Component('agentic-admin::components.grid', [
                'minWidth' => self::options('Smallest preferred width of a grid cell.', ['narrow', 'medium', 'wide']),
            ], acceptsChildren: true),
            'section' => new Component('agentic-admin::components.section', [
                'title' => $title + ['required' => true],
                'description' => ['type' => 'text', 'description' => 'A short introduction to this section.'],
            ], acceptsChildren: true),
            'panel' => new Component('agentic-admin::components.panel', [
                'title' => $title,
            ], acceptsChildren: true),
            'disclosure' => new Component('agentic-admin::components.disclosure', [
                'title' => ['type' => 'string', 'required' => true, 'description' => 'Label of the expandable group.'],
                'open' => ['type' => 'boolean', 'description' => 'Whether the group starts expanded.'],
            ], acceptsChildren: true),
            'divider' => new Component('agentic-admin::components.divider'),
            'heading' => new Component('agentic-admin::components.heading', [
                'text' => ['type' => 'string', 'required' => true, 'description' => 'Heading text. The renderer chooses its level.'],
            ]),
            'text' => new Component('agentic-admin::components.text', [
                'body' => ['type' => 'text', 'required' => true, 'description' => 'Plain-text paragraph.'],
            ]),
            'callout' => new Component('agentic-admin::components.callout', [
                'tone' => ['type' => 'tone', 'description' => 'Semantic emphasis for the message.'],
                'title' => $title,
                'body' => ['type' => 'text', 'required' => true, 'description' => 'Plain-text message.'],
            ]),
            'table' => new Component('agentic-admin::components.table', [
                'title' => $title,
                'rows' => $rows,
                'columns' => ['type' => 'fields', 'description' => 'Ordered columns. The first displayed column can select its row.'],
                'density' => self::options('Vertical spacing in rows.', ['comfortable', 'compact']),
            ], interactions: $selection),
            'list' => new Component('agentic-admin::components.list', [
                'title' => $title,
                'rows' => $rows,
                'primary' => ['type' => 'field', 'required' => true, 'description' => 'Main value and selection label for each item.'],
                'secondary' => ['type' => 'field', 'description' => 'Supporting value beneath the main value.'],
                'badge' => ['type' => 'field', 'description' => 'Short supplementary value displayed as a badge.'],
            ], interactions: $selection),
            'detail' => new Component('agentic-admin::components.detail', [
                'title' => $title,
                'record' => ['accepts' => 'record', 'required' => true, 'description' => 'Record to display, commonly the selected record.'],
                'fields' => ['type' => 'fields', 'description' => 'Ordered fields. Defaults to all fields visible on this record.'],
                'layout' => self::options('Number of columns for field-value pairs.', ['one-column', 'two-column']),
            ]),
            'stats' => new Component('agentic-admin::components.stats', [
                'title' => $title,
                'metrics' => ['accepts' => 'metrics', 'required' => true, 'description' => 'Labeled summary values from a registered Binding.'],
            ]),
            'bar-chart' => new Component('agentic-admin::components.bar-chart', [
                'title' => $title,
                'series' => ['accepts' => 'series', 'required' => true, 'description' => 'Labeled numeric comparisons from a registered Binding.'],
            ]),
            'timeline' => new Component('agentic-admin::components.timeline', [
                'title' => $title,
                'events' => ['accepts' => 'events', 'required' => true, 'description' => 'Events in the order supplied by the Binding.'],
            ]),
        ];
    }

    private static function options(string $description, array $options): array
    {
        return ['type' => 'enum', 'description' => $description, 'options' => $options];
    }
}
