{{-- $faqs: list of [question, answer] --}}
@foreach($faqs as [$question, $answer])
<details class="mk-faq">
    <summary>{{ $question }}</summary>
    <div><p>{{ $answer }}</p></div>
</details>
@endforeach
