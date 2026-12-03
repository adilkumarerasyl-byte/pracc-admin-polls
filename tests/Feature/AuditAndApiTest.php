<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\ResponseAnswer;
use App\Models\ResponseAnswerOption;
use App\Models\ShortLink;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Tests\TestCase;

class AuditAndApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->admin = User::query()->where('login', 'admin')->firstOrFail();
    }

    public function test_audit_log_records_only_changed_fields_via_observers_and_is_immutable(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/categories', ['title' => 'Кино'])->assertRedirect();
        $category = Category::query()->firstOrFail();

        $this->put("/admin/categories/{$category->id}", ['title' => 'Кино и театр'])->assertRedirect();

        $updateLog = AuditLog::query()
            ->where('entity_type', 'Category')
            ->where('entity_id', $category->id)
            ->where('action', 'updated')
            ->firstOrFail();

        $this->assertSame(['title' => 'Кино', 'normalized_title' => 'кино'], $updateLog->old_values);
        $this->assertSame(['title' => 'Кино и театр', 'normalized_title' => 'кино и театр'], $updateLog->new_values);
        $this->assertArrayNotHasKey('updated_at', $updateLog->new_values);

        $this->get('/admin/audit')->assertOk()->assertSee('Кино и театр');

        $this->expectException(LogicException::class);
        $updateLog->delete();
    }

    public function test_api_returns_401_without_or_with_revoked_token_and_404_for_missing_or_deleted_poll(): void
    {
        $cat = Category::query()->create(['title' => 'API']);
        $poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'API опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);

        // No token -> 401
        $this->getJson("/api/polls/{$poll->id}/stats")->assertStatus(401);

        // Revoked token -> 401
        $plainRevoked = 'ap_revoked_token_123';
        ApiToken::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Revoked',
            'token_hash' => hash('sha256', $plainRevoked),
            'revoked_at' => now(),
        ]);
        $this->withToken($plainRevoked)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(401);

        // Active token
        $plainActive = 'ap_active_token_456';
        ApiToken::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Active',
            'token_hash' => hash('sha256', $plainActive),
        ]);

        // Missing poll -> 404
        $this->withToken($plainActive)->getJson('/api/polls/999999/stats')->assertStatus(404);

        // Soft-deleted poll -> 404
        $poll->delete();
        $this->withToken($plainActive)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(404);
    }

    public function test_api_returns_exact_stats_json_and_enforces_60_rpm_limit(): void
    {
        $cat = Category::query()->create(['title' => 'API Статистика']);
        $poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'Публичный API опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q1 = Question::query()->create(['poll_id' => $poll->id, 'type' => 'single', 'text' => 'Выбор', 'is_required' => true, 'position' => 1]);
        $o1 = QuestionOption::query()->create(['question_id' => $q1->id, 'text' => 'Опция 1', 'position' => 1]);
        $o2 = QuestionOption::query()->create(['question_id' => $q1->id, 'text' => 'Опция 2', 'position' => 2]);
        $q2 = Question::query()->create(['poll_id' => $poll->id, 'type' => 'scale', 'text' => 'Шкала', 'is_required' => true, 'position' => 2, 'scale_max' => 5]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkr', 'name' => 'Link']);

        $resp = PollResponse::query()->create([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Agent',
            'duration_seconds' => 15,
        ]);
        $a1 = ResponseAnswer::query()->create([
            'poll_response_id' => $resp->id,
            'question_id' => $q1->id,
            'question_text_snapshot' => $q1->text,
            'question_type_snapshot' => 'single',
        ]);
        ResponseAnswerOption::query()->create([
            'response_answer_id' => $a1->id,
            'question_option_id' => $o1->id,
            'option_text_snapshot' => $o1->text,
        ]);
        ResponseAnswer::query()->create([
            'poll_response_id' => $resp->id,
            'question_id' => $q2->id,
            'question_text_snapshot' => $q2->text,
            'question_type_snapshot' => 'scale',
            'scale_value' => 4,
        ]);

        $plain = 'ap_valid_stats_token';
        $apiToken = ApiToken::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Stats Consumer',
            'token_hash' => hash('sha256', $plain),
        ]);
        RateLimiter::clear('api-token:' . $apiToken->id);

        $jsonResp = $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats");
        $jsonResp->assertOk()
            ->assertJsonStructure([
                'poll' => ['id', 'title', 'status', 'responses_count'],
                'questions' => [
                    ['id', 'type', 'text', 'answered', 'options' => [['id', 'text', 'count', 'percent']]],
                    ['id', 'type', 'text', 'answered', 'average', 'median', 'distribution'],
                ],
            ])
            ->assertJsonPath('poll.id', $poll->id)
            ->assertJsonPath('poll.status', 'published')
            ->assertJsonPath('poll.responses_count', 1)
            ->assertJsonPath('questions.0.options.0.percent', 100)
            ->assertJsonPath('questions.0.options.1.percent', 0)
            ->assertJsonPath('questions.1.average', 4)
            ->assertJsonPath('questions.1.median', 4)
            ->assertJsonPath('questions.1.distribution.4', 1);

        // Hit remaining 59 requests -> 61st returns 429
        for ($i = 0; $i < 59; $i++) {
            $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertOk();
        }
        $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(429);
    }
}
