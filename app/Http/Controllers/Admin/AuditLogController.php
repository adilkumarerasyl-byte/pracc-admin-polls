<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\FormatHelper;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $query = AuditLog::query()
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $userId = $request->input('user_id');
        if ($userId !== null && $userId !== '') {
            $query->where('user_id', (int) $userId);
        }

        $entityType = $request->input('entity_type');
        if ($entityType !== null && $entityType !== '') {
            $query->where('entity_type', $entityType);
        }

        $dateFrom = $request->input('date_from');
        if ($dateFrom !== null && $dateFrom !== '') {
            $query->where('created_at', '>=', FormatHelper::parseDateBoundaryStartUtc($dateFrom));
        }

        $dateTo = $request->input('date_to');
        if ($dateTo !== null && $dateTo !== '') {
            $query->where('created_at', '<=', FormatHelper::parseDateBoundaryEndUtc($dateTo));
        }

        $logs = $query->paginate(25)->withQueryString();
        $users = User::query()->orderBy('name')->get(['id', 'name', 'login']);
        $entityTypes = [
            'Category' => 'Категория',
            'Poll' => 'Опрос',
            'Question' => 'Вопрос',
            'QuestionOption' => 'Вариант ответа',
            'ShortLink' => 'Короткая ссылка',
            'PollResponse' => 'Ответ пользователя',
            'ApiToken' => 'API-токен',
        ];

        return view('admin.audit.index', compact('logs', 'users', 'entityTypes'));
    }
}
