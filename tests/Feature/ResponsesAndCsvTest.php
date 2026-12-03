<?php

namespace Tests\Feature;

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
use Tests\TestCase;

class ResponsesAndCsvTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->admin = User::query()->where('login', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_responses_list_uses_novosibirsk_timezone_for_display_and_date_filters(): void
    {
        $cat = Category::query()->create(['title' => 'Тест']);
        $poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'Часовой пояс',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_TEXT,
            'text' => 'Вопрос',
            'is_required' => true,
            'position' => 1,
        ]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkl', 'name' => 'Link']);

        // 2026-05-10 19:00:00 UTC is 2026-05-11 02:00:00 Asia/Novosibirsk (+7)
        $response = PollResponse::query()->forceCreate([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '1.2.3.4',
            'user_agent' => 'MozillaTest',
            'duration_seconds' => 65,
            'is_suspicious' => false,
            'created_at' => '2026-05-10 19:00:00',
            'updated_at' => '2026-05-10 19:00:00',
        ]);
        ResponseAnswer::query()->create([
            'poll_response_id' => $response->id,
            'question_id' => $q->id,
            'question_text_snapshot' => $q->text,
            'question_type_snapshot' => 'text',
            'text_value' => 'Привет из Новосибирска',
        ]);

        // Filtering for 2026-05-11 (Novosibirsk) MUST find this response
        $found = $this->get("/admin/polls/{$poll->id}/responses?date_from=2026-05-11&date_to=2026-05-11");
        $found->assertOk()
            ->assertSee('11.05.2026 02:00:00')
            ->assertSee('01:05')
            ->assertSee('Привет из Новосибирска');

        // Filtering for 2026-05-10 (Novosibirsk) MUST NOT find it
        $notFound = $this->get("/admin/polls/{$poll->id}/responses?date_from=2026-05-10&date_to=2026-05-10");
        $notFound->assertOk()->assertDontSee('Привет из Новосибирска');
    }

    public function test_csv_export_uses_utf8_bom_semicolon_pipe_and_snapshots(): void
    {
        $cat = Category::query()->create(['title' => 'Экспорт']);
        $poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'CSV опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $qMult = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_MULTIPLE,
            'text' => 'Выбор',
            'is_required' => true,
            'position' => 1,
            'min_choices' => 1,
            'max_choices' => 2,
        ]);
        $o1 = QuestionOption::query()->create(['question_id' => $qMult->id, 'text' => 'Старый вариант 1', 'position' => 1]);
        $o2 = QuestionOption::query()->create(['question_id' => $qMult->id, 'text' => 'Старый вариант 2', 'position' => 2]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkm', 'name' => 'TG']);

        $resp = PollResponse::query()->create([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser',
            'duration_seconds' => 25,
        ]);
        $ans = ResponseAnswer::query()->create([
            'poll_response_id' => $resp->id,
            'question_id' => $qMult->id,
            'question_text_snapshot' => 'Выбор',
            'question_type_snapshot' => 'multiple',
        ]);
        ResponseAnswerOption::query()->create([
            'response_answer_id' => $ans->id,
            'question_option_id' => $o1->id,
            'option_text_snapshot' => 'Старый вариант 1',
        ]);
        ResponseAnswerOption::query()->create([
            'response_answer_id' => $ans->id,
            'question_option_id' => $o2->id,
            'option_text_snapshot' => 'Старый вариант 2',
        ]);

        // Edit option text after response was saved
        $o1->update(['text' => 'Переименованный вариант 1']);

        $csvResponse = $this->get("/admin/polls/{$poll->id}/responses/export");
        $csvResponse->assertOk();
        $content = $csvResponse->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString(';', $content);
        $this->assertStringContainsString('Старый вариант 1 | Старый вариант 2', $content);
        $this->assertStringNotContainsString('Переименованный вариант 1', $content);
    }

    public function test_fake_responses_command_generates_valid_responses(): void
    {
        $cat = Category::query()->create(['title' => 'Генератор']);
        $poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'Опрос для команды',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q1 = Question::query()->create(['poll_id' => $poll->id, 'type' => 'single', 'text' => 'Q1', 'is_required' => true, 'position' => 1]);
        QuestionOption::query()->create(['question_id' => $q1->id, 'text' => 'A', 'position' => 1]);
        QuestionOption::query()->create(['question_id' => $q1->id, 'text' => 'B', 'position' => 2]);
        Question::query()->create(['poll_id' => $poll->id, 'type' => 'scale', 'text' => 'Q2', 'is_required' => true, 'position' => 2, 'scale_max' => 5]);

        $this->artisan("polls:fake-responses {$poll->id} 25")
            ->assertExitCode(0);

        $this->assertSame(25, PollResponse::query()->where('poll_id', $poll->id)->count());
    }
}
