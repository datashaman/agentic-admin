@foreach ($nodes as $node)
    @include($node['template'], [
        'props' => $node['props'],
        'children' => $node['children'],
        'componentPath' => $node['path'],
        'headingLevel' => $headingLevel ?? 2,
        'consumesSelection' => $node['consumesSelection'],
    ])
@endforeach
