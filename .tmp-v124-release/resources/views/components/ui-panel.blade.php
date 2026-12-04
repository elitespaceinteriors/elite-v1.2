@props(['title' => null])
<section {{ $attributes->class(['panel']) }}>@if($title)<div class="panel-heading"><h2>{{ $title }}</h2>{{ $actions ?? '' }}</div>@endif<div class="panel-content">{{ $slot }}</div></section>
