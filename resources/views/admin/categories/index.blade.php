@extends('layouts.admin')

@section('title', 'Категории')

@section('content')
<div class="page-header">
    <h1>Категории опросов</h1>
</div>

@if(auth()->user()->isAdmin())
<div class="card">
    <h2 style="margin-top:0; font-size: 16px;">Новая категория</h2>
    <form method="POST" action="{{ route('admin.categories.store') }}" class="filter-bar">
        @csrf
        <div class="form-group" style="flex: 1; min-width: 260px;">
            <label for="title">Название категории</label>
            <input id="title" type="text" name="title" value="{{ old('title') }}" class="form-control" minlength="3" maxlength="255" required>
            @error('title')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Создать</button>
        </div>
    </form>
</div>
@endif

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Заголовок</th>
                <th>Количество опросов</th>
                @if(auth()->user()->isAdmin())
                    <th>Действия</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($categories as $category)
                <tr>
                    <td>{{ $category->id }}</td>
                    <td>{{ $category->title }}</td>
                    <td>{{ $category->polls_count }}</td>
                    @if(auth()->user()->isAdmin())
                        <td>
                            <div class="actions">
                                <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-sm">Редактировать</a>
                                <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="inline-form" onsubmit="return confirm('Удалить категорию?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                                </form>
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="4">Категорий пока нет.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
