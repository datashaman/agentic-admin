@foreach ($nodes as $node)
    @php($componentId = 'component-'.$node['path'])
    @include($node['template'], [
        'props' => $node['props'],
        'bindingLabels' => $node['bindingLabels'],
        'children' => $node['children'],
        'componentPath' => $node['path'],
        'componentAction' => $workspaceAction.'#'.$componentId,
        'headingLevel' => $headingLevel ?? 2,
        'consumesSelection' => $node['consumesSelection'],
    ])
@endforeach
