<x-mail::plain.notification>
<x-slot:body>
{!! $blueprint->body($translator, $url) !!}
</x-slot:body>
</x-mail::plain.notification>
