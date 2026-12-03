@extends('layouts.admin')

@section('title', 'Редактирование категории')

@section('content')
<div class="page-header">
    <h1>Редактирование категории</h1>
    <a href="{{ route('admin.categories.index') }}" class="btn">Назад к списку</a>
</div>

<div class="card" style="max-width: 540px;">
    <form method="POST" action="{{ route('admin.categories.update', $category) }}">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label for="title">Название категории</label>
            <input id="title" type="text" name="title" value="{{ old('title', $category->title) }}" class="form-control" minlength="3" maxlength="255" required>
            @error('title')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary">Сохранить</button>
    </form>
</div>
@endsection
