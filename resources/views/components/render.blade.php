@foreach ($nodes as $node)
    @include($node['template'], ['props' => $node['props'], 'children' => $node['children']])
@endforeach
