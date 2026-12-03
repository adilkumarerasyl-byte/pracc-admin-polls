@extends('layouts.public')

@section('title', $poll->title)

@section('content')
<div class="card">
    <div class="card-preview-head" style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
        <span class="badge badge-info">{{ $poll->category?->title }}</span>
        <span class="help-text" style="margin:0;">{{ $poll->questions->count() }} вопросов</span>
    </div>
    <h1 style="margin: 0 0 8px; font-size: 24px; font-weight: 700; letter-spacing: -0.025em;">{{ $poll->title }}</h1>
    <p style="margin: 0; color: var(--text-secondary);">{{ $poll->description }}</p>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        Пожалуйста, исправьте ошибки в форме и отправьте ответы повторно.
    </div>
@endif

<form method="POST" action="{{ route('public.poll.submit', ['code' => $link->code]) }}" id="public-poll-form">
    @csrf
    <input type="hidden" name="form_token" value="{{ $formToken->token }}">

    @foreach($poll->questions as $qIndex => $question)
        @php
            $errorKey = 'answers.' . $question->id;
            $oldAnswer = old('answers.' . $question->id);
        @endphp
        <div class="card question-card" data-question-id="{{ $question->id }}" data-type="{{ $question->type }}" data-required="{{ $question->is_required ? '1' : '0' }}">
            <div style="font-weight: 600; margin-bottom: 10px;">
                {{ $qIndex + 1 }}. {{ $question->text }}
                @if($question->is_required)
                    <span class="required-star">*</span>
                @endif
            </div>

            @if($question->type === 'single')
                @php $opts = $orderedOptions[$question->id] ?? $question->options; @endphp
                @foreach($opts as $opt)
                    <label class="choice-label">
                        <input type="radio"
                               name="answers[{{ $question->id }}]"
                               value="{{ $opt->id }}"
                               @checked((string) $oldAnswer === (string) $opt->id)>
                        <span>{{ $opt->text }}</span>
                    </label>
                @endforeach
            @elseif($question->type === 'multiple')
                @php
                    $opts = $orderedOptions[$question->id] ?? $question->options;
                    $selectedArr = is_array($oldAnswer) ? array_map('strval', $oldAnswer) : [];
                @endphp
                <div class="help-text" style="margin-bottom: 8px;">
                    Выберите от {{ $question->min_choices }} до {{ $question->max_choices }} вариантов.
                </div>
                @foreach($opts as $opt)
                    <label class="choice-label">
                        <input type="checkbox"
                               name="answers[{{ $question->id }}][]"
                               value="{{ $opt->id }}"
                               @checked(in_array((string) $opt->id, $selectedArr, true))>
                        <span>{{ $opt->text }}</span>
                    </label>
                @endforeach
            @elseif($question->type === 'scale')
                <div class="scale-group">
                    @for($i = 1; $i <= (int) $question->scale_max; $i++)
                        <label class="scale-item">
                            <input type="radio"
                                   name="answers[{{ $question->id }}]"
                                   value="{{ $i }}"
                                   @checked((string) $oldAnswer === (string) $i)>
                            <span>{{ $i }}</span>
                        </label>
                    @endfor
                </div>
            @elseif($question->type === 'text')
                <textarea name="answers[{{ $question->id }}]"
                          rows="3"
                          maxlength="500"
                          class="form-control"
                          placeholder="Введите ваш ответ (до 500 символов)">{{ is_string($oldAnswer) ? $oldAnswer : '' }}</textarea>
            @endif

            @error($errorKey)
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
    @endforeach

    <div style="margin-top: 20px;">
        <button type="submit" class="btn btn-primary btn-pill" id="submit-poll-btn">Завершить опрос</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('public-poll-form');
    const submitBtn = document.getElementById('submit-poll-btn');
    const cards = Array.from(document.querySelectorAll('.question-card'));

    function isQuestionAnswered(card) {
        const type = card.dataset.type;
        if (type === 'single' || type === 'scale') {
            return card.querySelector('input[type="radio"]:checked') !== null;
        }
        if (type === 'multiple') {
            return card.querySelectorAll('input[type="checkbox"]:checked').length > 0;
        }
        if (type === 'text') {
            const ta = card.querySelector('textarea');
            return ta !== null && ta.value.trim().length > 0;
        }
        return true;
    }

    function updateSubmitState() {
        const allRequiredOk = cards
            .filter(c => c.dataset.required === '1')
            .every(isQuestionAnswered);
        submitBtn.disabled = !allRequiredOk;
    }

    form.addEventListener('input', updateSubmitState);
    form.addEventListener('change', updateSubmitState);
    updateSubmitState();
})();
</script>
@endpush
