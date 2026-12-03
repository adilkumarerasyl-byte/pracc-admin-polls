<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\PollService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Throwable;

class PollManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->admin = User::query()->where('login', 'admin')->firstOrFail();
        $this->category = Category::query()->create(['title' => 'Образование']);
        $this->actingAs($this->admin);
    }

    public function test_poll_creation_rolls_back_completely_on_error(): void
    {
        $service = app(PollService::class);

        try {
            // Invalid multiple question missing min/max causes DB NOT NULL / validation error or throw inside transaction
            $service->createPoll([
                'category_id' => $this->category->id,
                'title' => 'Откатываемый опрос',
                'description' => 'Описание',
                'questions' => [
                    [
                        'type' => 'single',
                        'text' => 'Первый корректный вопрос',
                        'is_required' => true,
                        'options' => [
                            ['text' => 'Вариант 1'],
                            ['text' => 'Вариант 2'],
                        ],
                    ],
                    [
                        // Duplicate normalized_text on second question triggers unique index violation in DB
                        'type' => 'single',
                        'text' => 'Второй вопрос с дубликатом',
                        'is_required' => true,
                        'options' => [
                            ['text' => 'Одинаково'],
                            ['text' => 'одинаково'],
                        ],
                    ],
                ],
            ]);
            $this->fail('Expected exception due to duplicate option text');
        } catch (Throwable) {
            $this->assertDatabaseMissing('polls', ['title' => 'Откатываемый опрос']);
            $this->assertSame(0, Question::query()->count());
            $this->assertSame(0, QuestionOption::query()->count());
        }
    }

    public function test_cannot_add_question_or_change_type_on_published_poll_by_direct_request(): void
    {
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Опубликованный опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SINGLE,
            'text' => 'Старый вопрос',
            'is_required' => true,
            'position' => 1,
        ]);
        $opt1 = QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Да', 'position' => 1]);
        $opt2 = QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Нет', 'position' => 2]);

        // Attempt to add a 2nd question
        $addResponse = $this->from("/admin/polls/{$poll->id}/edit")->put("/admin/polls/{$poll->id}", [
            'title' => 'Опубликованный опрос',
            'description' => 'Описание',
            'category_id' => $this->category->id,
            'questions' => [
                [
                    'id' => $q->id,
                    'type' => 'single',
                    'text' => 'Старый вопрос',
                    'is_required' => 1,
                    'options' => [
                        ['id' => $opt1->id, 'text' => 'Да'],
                        ['id' => $opt2->id, 'text' => 'Нет'],
                    ],
                ],
                [
                    'type' => 'text',
                    'text' => 'Лишний вопрос',
                    'is_required' => 1,
                ],
            ],
        ]);

        $addResponse->assertSessionHasErrors('questions');
        $this->assertSame(1, $poll->questions()->count());

        // Attempt to change question type from single to text
        $typeChange = $this->from("/admin/polls/{$poll->id}/edit")->put("/admin/polls/{$poll->id}", [
            'title' => 'Опубликованный опрос',
            'description' => 'Описание',
            'category_id' => $this->category->id,
            'questions' => [
                [
                    'id' => $q->id,
                    'type' => 'text',
                    'text' => 'Старый вопрос',
                    'is_required' => 1,
                ],
            ],
        ]);
        $typeChange->assertSessionHasErrors('questions.0.type');
        $this->assertSame('single', $q->fresh()->type);
    }

    public function test_poll_with_responses_allows_text_edits_but_blocks_category_and_reorder(): void
    {
        $cat2 = Category::query()->create(['title' => 'Другая категория']);
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Опрос с ответами',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q1 = Question::query()->create(['poll_id' => $poll->id, 'type' => Question::TYPE_TEXT, 'text' => 'Вопрос 1', 'is_required' => true, 'position' => 1]);
        $q2 = Question::query()->create(['poll_id' => $poll->id, 'type' => Question::TYPE_TEXT, 'text' => 'Вопрос 2', 'is_required' => true, 'position' => 2]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkl', 'name' => 'Link']);
        PollResponse::query()->create([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'duration_seconds' => 15,
        ]);

        // Attempt to change category and swap question order -> rejected
        $bad = $this->from("/admin/polls/{$poll->id}/edit")->put("/admin/polls/{$poll->id}", [
            'title' => 'Опрос с ответами',
            'description' => 'Описание',
            'category_id' => $cat2->id,
            'questions' => [
                ['id' => $q2->id, 'type' => 'text', 'text' => 'Вопрос 2', 'is_required' => 1],
                ['id' => $q1->id, 'type' => 'text', 'text' => 'Вопрос 1', 'is_required' => 1],
            ],
        ]);
        $bad->assertSessionHasErrors(['category_id', 'questions.0.text']);

        // Valid text edit -> succeeds
        $ok = $this->put("/admin/polls/{$poll->id}", [
            'title' => 'Обновлённый заголовок',
            'description' => 'Новое описание',
            'category_id' => $this->category->id,
            'questions' => [
                ['id' => $q1->id, 'type' => 'text', 'text' => 'Вопрос 1 исправленный', 'is_required' => 1],
                ['id' => $q2->id, 'type' => 'text', 'text' => 'Вопрос 2', 'is_required' => 1],
            ],
        ]);
        $ok->assertRedirect("/admin/polls/{$poll->id}/edit");
        $this->assertSame('Обновлённый заголовок', $poll->fresh()->title);
        $this->assertSame('Вопрос 1 исправленный', $q1->fresh()->text);
    }

    public function test_poll_status_transitions_and_copy_naming(): void
    {
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Базовый опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
            'ends_at' => now()->subDay(),
        ]);
        Question::query()->create(['poll_id' => $poll->id, 'type' => Question::TYPE_TEXT, 'text' => 'Вопрос', 'is_required' => true, 'position' => 1]);

        $this->post("/admin/polls/{$poll->id}/status", ['status' => 'published'])->assertRedirect();
        $this->assertSame('published', $poll->fresh()->status);

        // Cannot revert to draft
        $this->post("/admin/polls/{$poll->id}/status", ['status' => 'draft'])->assertSessionHas('error');
        $this->assertSame('published', $poll->fresh()->status);

        // Close poll
        $this->post("/admin/polls/{$poll->id}/status", ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $poll->fresh()->status);

        // Closed poll with past ends_at cannot be republished
        $this->post("/admin/polls/{$poll->id}/status", ['status' => 'published'])->assertSessionHas('error');
        $this->assertSame('closed', $poll->fresh()->status);

        // Copy poll twice -> (копия) then (копия 2)
        $this->post("/admin/polls/{$poll->id}/copy")->assertRedirect();
        $this->assertDatabaseHas('polls', ['title' => 'Базовый опрос (копия)', 'status' => 'draft']);

        $this->post("/admin/polls/{$poll->id}/copy")->assertRedirect();
        $this->assertDatabaseHas('polls', ['title' => 'Базовый опрос (копия 2)', 'status' => 'draft']);
    }

    public function test_poll_list_filters_pagination_and_soft_delete(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            Poll::query()->create([
                'category_id' => $this->category->id,
                'title' => "Опрос номер {$i}",
                'description' => 'Описание',
                'status' => $i <= 6 ? Poll::STATUS_PUBLISHED : Poll::STATUS_DRAFT,
            ]);
        }

        $page1 = $this->get('/admin/polls?status=published&search=' . urlencode('Опрос'));
        $page1->assertOk();
        $page1->assertSee('Опрос номер 1');
        $page1->assertDontSee('Опрос номер 7');

        $target = Poll::query()->where('title', 'Опрос номер 1')->firstOrFail();
        $this->delete("/admin/polls/{$target->id}")->assertRedirect('/admin/polls');
        $this->assertSoftDeleted('polls', ['id' => $target->id]);

        $this->get('/admin/polls/deleted')
            ->assertOk()
            ->assertSee('Опрос номер 1');
    }
}
