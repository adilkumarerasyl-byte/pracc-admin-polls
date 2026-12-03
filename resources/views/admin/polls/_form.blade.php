@php
    $initialQuestions = old('questions');
    if ($initialQuestions === null) {
        if ($poll) {
            $initialQuestions = $poll->questions->map(function ($q) {
                return [
                    'id' => $q->id,
                    'type' => $q->type,
                    'text' => $q->text,
                    'is_required' => $q->is_required ? 1 : 0,
                    'min_choices' => $q->min_choices,
                    'max_choices' => $q->max_choices,
                    'scale_max' => $q->scale_max,
                    'options' => $q->options->map(fn ($o) => [
                        'id' => $o->id,
                        'text' => $o->text,
                    ])->values()->all(),
                ];
            })->values()->all();
        } else {
            $initialQuestions = [
                [
                    'type' => 'single',
                    'text' => '',
                    'is_required' => 1,
                    'min_choices' => 1,
                    'max_choices' => 2,
                    'scale_max' => 5,
                    'options' => [
                        ['text' => ''],
                        ['text' => ''],
                    ],
                ],
            ];
        }
    }
    $errorMessages = $errors->getMessages();
@endphp

<div class="card">
    <h2 style="margin-top:0; font-size: 16px;">Основные настройки</h2>

    <div class="form-group">
        <label for="title">Заголовок <span class="required-star">*</span></label>
        <input id="title" type="text" name="title" value="{{ old('title', $poll?->title) }}" class="form-control" minlength="3" maxlength="255" required @disabled($isReadOnlyUser)>
        @error('title') <div class="field-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-group">
        <label for="description">Описание <span class="required-star">*</span></label>
        <textarea id="description" name="description" rows="3" class="form-control" maxlength="2000" required @disabled($isReadOnlyUser)>{{ old('description', $poll?->description) }}</textarea>
        @error('description') <div class="field-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="category_id">Категория <span class="required-star">*</span></label>
            @if(!$canReorderAndChangeCategory || $isReadOnlyUser)
                <input type="hidden" name="category_id" value="{{ old('category_id', $poll?->category_id) }}">
            @endif
            <select id="category_id" name="category_id" class="form-control" @disabled(!$canReorderAndChangeCategory || $isReadOnlyUser)>
                <option value="">Выберите категорию</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $poll?->category_id) === (string) $category->id)>
                        {{ $category->title }}
                    </option>
                @endforeach
            </select>
            @error('category_id') <div class="field-error">{{ $message }}</div> @enderror
        </div>

        <div class="form-group">
            <label for="starts_at">Дата и время начала ({{ \App\Support\FormatHelper::timezone() }})</label>
            <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', \App\Support\FormatHelper::formatForInput($poll?->starts_at)) }}" class="form-control" @disabled($isReadOnlyUser)>
            @error('starts_at') <div class="field-error">{{ $message }}</div> @enderror
        </div>

        <div class="form-group">
            <label for="ends_at">Дата и время окончания ({{ \App\Support\FormatHelper::timezone() }})</label>
            <input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', \App\Support\FormatHelper::formatForInput($poll?->ends_at)) }}" class="form-control" @disabled($isReadOnlyUser)>
            @error('ends_at') <div class="field-error">{{ $message }}</div> @enderror
        </div>
    </div>

    <div class="form-group" style="margin-bottom:0;">
        @if(!$canEditStructure || $isReadOnlyUser)
            <input type="hidden" name="shuffle_options" value="{{ old('shuffle_options', $poll?->shuffle_options ? 1 : 0) ? 1 : 0 }}">
        @endif
        <label class="choice-label" style="display:inline-flex; padding:0;">
            <input type="checkbox" name="shuffle_options" value="1" @checked(old('shuffle_options', $poll?->shuffle_options)) @disabled(!$canEditStructure || $isReadOnlyUser)>
            <span>Перемешивать варианты ответа для каждого респондента (вариант 4)</span>
        </label>
        @error('shuffle_options') <div class="field-error">{{ $message }}</div> @enderror
    </div>
</div>

<div class="card">
    <div class="page-header" style="margin-bottom:12px;">
        <h2 style="margin:0; font-size: 16px;">Вопросы</h2>
        @if($canEditStructure && !$isReadOnlyUser)
            <button type="button" class="btn btn-sm btn-primary" id="add-question-btn">+ Добавить вопрос</button>
        @endif
    </div>

    @error('questions')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div id="questions-container"></div>
</div>

@push('scripts')
<script>
(function () {
    const canEditStructure = @json((bool) $canEditStructure && !$isReadOnlyUser);
    const canReorder = @json((bool) $canReorderAndChangeCategory && !$isReadOnlyUser);
    const isReadOnlyUser = @json((bool) $isReadOnlyUser);
    const initialQuestions = @json(array_values($initialQuestions));
    const validationErrors = @json($errorMessages);

    const container = document.getElementById('questions-container');
    const addBtn = document.getElementById('add-question-btn');

    let questions = initialQuestions.map(q => ({
        id: q.id || '',
        type: q.type || 'single',
        text: q.text || '',
        is_required: q.is_required === undefined ? true : Boolean(Number(q.is_required) || q.is_required === true),
        min_choices: q.min_choices || 1,
        max_choices: q.max_choices || 2,
        scale_max: q.scale_max || 5,
        options: Array.isArray(q.options) ? q.options.map(o => ({
            id: o.id || '',
            text: o.text || ''
        })) : []
    }));

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function err(key) {
        if (!validationErrors[key] || !validationErrors[key].length) return '';
        return `<div class="field-error">${esc(validationErrors[key][0])}</div>`;
    }

    function render() {
        container.innerHTML = '';

        questions.forEach((q, qIdx) => {
            const box = document.createElement('div');
            box.className = 'question-box';

            const hasOpts = q.type === 'single' || q.type === 'multiple';
            let optionsHtml = '';
            if (hasOpts) {
                const rows = q.options.map((opt, oIdx) => `
                    <div class="option-row">
                        ${opt.id ? `<input type="hidden" name="questions[${qIdx}][options][${oIdx}][id]" value="${esc(opt.id)}">` : ''}
                        <input type="text"
                               name="questions[${qIdx}][options][${oIdx}][text]"
                               value="${esc(opt.text)}"
                               class="form-control"
                               maxlength="128"
                               placeholder="Вариант ответа ${oIdx + 1}"
                               required
                               ${isReadOnlyUser ? 'disabled' : ''}>
                        ${canReorder && q.options.length > 1 ? `
                            <button type="button" class="btn btn-sm" onclick="window.__pollBuilder.moveOption(${qIdx}, ${oIdx}, -1)">↑</button>
                            <button type="button" class="btn btn-sm" onclick="window.__pollBuilder.moveOption(${qIdx}, ${oIdx}, 1)">↓</button>
                        ` : ''}
                        ${canEditStructure && q.options.length > 2 ? `
                            <button type="button" class="btn btn-sm btn-danger" onclick="window.__pollBuilder.removeOption(${qIdx}, ${oIdx})">×</button>
                        ` : ''}
                    </div>
                    ${err(`questions.${qIdx}.options.${oIdx}.text`)}
                `).join('');

                optionsHtml = `
                    <div class="form-group">
                        <label>Варианты ответа (2–6)</label>
                        ${rows}
                        ${err(`questions.${qIdx}.options`)}
                        ${canEditStructure && q.options.length < 6 ? `
                            <button type="button" class="btn btn-sm" onclick="window.__pollBuilder.addOption(${qIdx})">+ Добавить вариант</button>
                        ` : ''}
                    </div>
                `;
            }

            let extraHtml = '';
            if (q.type === 'multiple') {
                extraHtml = `
                    <div class="form-row">
                        <div class="form-group">
                            <label>Мин. выбор</label>
                            ${!canEditStructure ? `<input type="hidden" name="questions[${qIdx}][min_choices]" value="${esc(q.min_choices)}">` : ''}
                            <input type="number" name="questions[${qIdx}][min_choices]" value="${esc(q.min_choices)}" min="1" max="6" class="form-control" oninput="window.__pollBuilder.updateField(${qIdx}, 'min_choices', this.value)" ${!canEditStructure ? 'disabled' : ''}>
                            ${err(`questions.${qIdx}.min_choices`)}
                        </div>
                        <div class="form-group">
                            <label>Макс. выбор</label>
                            ${!canEditStructure ? `<input type="hidden" name="questions[${qIdx}][max_choices]" value="${esc(q.max_choices)}">` : ''}
                            <input type="number" name="questions[${qIdx}][max_choices]" value="${esc(q.max_choices)}" min="1" max="6" class="form-control" oninput="window.__pollBuilder.updateField(${qIdx}, 'max_choices', this.value)" ${!canEditStructure ? 'disabled' : ''}>
                            ${err(`questions.${qIdx}.max_choices`)}
                        </div>
                    </div>
                `;
            } else if (q.type === 'scale') {
                extraHtml = `
                    <div class="form-group">
                        <label>Максимум шкалы (N)</label>
                        ${!canEditStructure ? `<input type="hidden" name="questions[${qIdx}][scale_max]" value="${esc(q.scale_max)}">` : ''}
                        <select name="questions[${qIdx}][scale_max]" class="form-control" onchange="window.__pollBuilder.updateField(${qIdx}, 'scale_max', Number(this.value))" ${!canEditStructure ? 'disabled' : ''}>
                            <option value="5" ${Number(q.scale_max) === 5 ? 'selected' : ''}>От 1 до 5</option>
                            <option value="10" ${Number(q.scale_max) === 10 ? 'selected' : ''}>От 1 до 10</option>
                        </select>
                        ${err(`questions.${qIdx}.scale_max`)}
                    </div>
                `;
            }

            box.innerHTML = `
                <div class="page-header" style="margin-bottom: 10px;">
                    <strong>Вопрос #${qIdx + 1}</strong>
                    <div class="actions">
                        ${canReorder ? `
                            <button type="button" class="btn btn-sm" onclick="window.__pollBuilder.moveQuestion(${qIdx}, -1)" ${qIdx === 0 ? 'disabled' : ''}>↑</button>
                            <button type="button" class="btn btn-sm" onclick="window.__pollBuilder.moveQuestion(${qIdx}, 1)" ${qIdx === questions.length - 1 ? 'disabled' : ''}>↓</button>
                        ` : ''}
                        ${canEditStructure && questions.length > 1 ? `
                            <button type="button" class="btn btn-sm btn-danger" onclick="window.__pollBuilder.removeQuestion(${qIdx})">Удалить вопрос</button>
                        ` : ''}
                    </div>
                </div>
                ${q.id ? `<input type="hidden" name="questions[${qIdx}][id]" value="${esc(q.id)}">` : ''}
                <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                        <label>Текст вопроса <span class="required-star">*</span></label>
                        <input type="text"
                               name="questions[${qIdx}][text]"
                               value="${esc(q.text)}"
                               class="form-control"
                               minlength="3"
                               maxlength="255"
                               required
                               oninput="window.__pollBuilder.updateField(${qIdx}, 'text', this.value)"
                               ${isReadOnlyUser ? 'disabled' : ''}>
                        ${err(`questions.${qIdx}.text`)}
                    </div>
                    <div class="form-group">
                        <label>Тип вопроса</label>
                        ${!canEditStructure ? `<input type="hidden" name="questions[${qIdx}][type]" value="${esc(q.type)}">` : ''}
                        <select name="questions[${qIdx}][type]" class="form-control" onchange="window.__pollBuilder.changeType(${qIdx}, this.value)" ${!canEditStructure ? 'disabled' : ''}>
                            <option value="single" ${q.type === 'single' ? 'selected' : ''}>Один вариант</option>
                            <option value="multiple" ${q.type === 'multiple' ? 'selected' : ''}>Несколько вариантов</option>
                            <option value="scale" ${q.type === 'scale' ? 'selected' : ''}>Шкала</option>
                            <option value="text" ${q.type === 'text' ? 'selected' : ''}>Свободный ответ</option>
                        </select>
                        ${err(`questions.${qIdx}.type`)}
                    </div>
                </div>
                <div class="form-group">
                    ${!canEditStructure ? `<input type="hidden" name="questions[${qIdx}][is_required]" value="${q.is_required ? 1 : 0}">` : ''}
                    <label class="choice-label" style="display:inline-flex; padding:0;">
                        <input type="checkbox"
                               name="questions[${qIdx}][is_required]"
                               value="1"
                               ${q.is_required ? 'checked' : ''}
                               onchange="window.__pollBuilder.updateField(${qIdx}, 'is_required', this.checked)"
                               ${!canEditStructure ? 'disabled' : ''}>
                        <span>Обязательный вопрос</span>
                    </label>
                    ${err(`questions.${qIdx}.is_required`)}
                </div>
                ${extraHtml}
                ${optionsHtml}
            `;

            container.appendChild(box);
        });
    }

    function syncInputsBeforeMutate() {
        const boxes = container.querySelectorAll('.question-box');
        boxes.forEach((box, qIdx) => {
            if (!questions[qIdx]) return;
            const textInput = box.querySelector(`input[name="questions[${qIdx}][text]"]`);
            if (textInput) questions[qIdx].text = textInput.value;

            const optInputs = box.querySelectorAll(`input[name^="questions[${qIdx}][options]"][name$="[text]"]`);
            optInputs.forEach((inp, oIdx) => {
                if (questions[qIdx].options[oIdx]) {
                    questions[qIdx].options[oIdx].text = inp.value;
                }
            });
        });
    }

    window.__pollBuilder = {
        updateField(qIdx, field, val) {
            questions[qIdx][field] = val;
        },
        changeType(qIdx, newType) {
            syncInputsBeforeMutate();
            questions[qIdx].type = newType;
            if ((newType === 'single' || newType === 'multiple') && questions[qIdx].options.length < 2) {
                while (questions[qIdx].options.length < 2) {
                    questions[qIdx].options.push({ id: '', text: '' });
                }
            }
            if (newType === 'scale' && ![5, 10].includes(Number(questions[qIdx].scale_max))) {
                questions[qIdx].scale_max = 5;
            }
            render();
        },
        addOption(qIdx) {
            syncInputsBeforeMutate();
            if (questions[qIdx].options.length < 6) {
                questions[qIdx].options.push({ id: '', text: '' });
                render();
            }
        },
        removeOption(qIdx, oIdx) {
            syncInputsBeforeMutate();
            if (questions[qIdx].options.length > 2) {
                questions[qIdx].options.splice(oIdx, 1);
                render();
            }
        },
        moveOption(qIdx, oIdx, delta) {
            syncInputsBeforeMutate();
            const target = oIdx + delta;
            const opts = questions[qIdx].options;
            if (target < 0 || target >= opts.length) return;
            [opts[oIdx], opts[target]] = [opts[target], opts[oIdx]];
            render();
        },
        moveQuestion(qIdx, delta) {
            syncInputsBeforeMutate();
            const target = qIdx + delta;
            if (target < 0 || target >= questions.length) return;
            [questions[qIdx], questions[target]] = [questions[target], questions[qIdx]];
            render();
        },
        removeQuestion(qIdx) {
            syncInputsBeforeMutate();
            if (questions.length > 1) {
                questions.splice(qIdx, 1);
                render();
            }
        }
    };

    if (addBtn) {
        addBtn.addEventListener('click', () => {
            syncInputsBeforeMutate();
            questions.push({
                id: '',
                type: 'single',
                text: '',
                is_required: true,
                min_choices: 1,
                max_choices: 2,
                scale_max: 5,
                options: [{ id: '', text: '' }, { id: '', text: '' }]
            });
            render();
        });
    }

    render();
})();
</script>
@endpush
