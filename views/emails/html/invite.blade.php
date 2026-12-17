<x-mail::html.notification>
    <x-slot:body>
        {!! $formatter->convert($blueprint->body($translator, $url)) !!}
    </x-slot:body>
</x-mail::html.notification>
