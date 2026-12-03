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
use App\Services\PollStatisticsService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->admin = User::query()->where('login', 'admin')->firstOrFail();
        $this->category = Category::query()->create(['title' => 'Статистика']);
        $this->actingAs($this->admin);
    }

    public function test_largest_remainder_method_gives_34_33_33_for_three_equal_options(): void
    {
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Наибольший остаток',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $q = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SINGLE,
            'text' => 'Три равных варианта',
            'is_required' => true,
            'position' => 1,
        ]);
        $o1 = QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Вариант 1', 'position' => 1]);
        $o2 = QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Вариант 2', 'position' => 2]);
        $o3 = QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Вариант 3', 'position' => 3]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkn', 'name' => 'Link']);

        foreach ([$o1, $o2, $o3] as $opt) {
            $resp = PollResponse::query()->create([
                'poll_id' => $poll->id,
                'short_link_id' => $link->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Agent',
                'duration_seconds' => 10,
            ]);
            $ans = ResponseAnswer::query()->create([
                'poll_response_id' => $resp->id,
                'question_id' => $q->id,
                'question_text_snapshot' => $q->text,
                'question_type_snapshot' => 'single',
            ]);
            ResponseAnswerOption::query()->create([
                'response_answer_id' => $ans->id,
                'question_option_id' => $opt->id,
                'option_text_snapshot' => $opt->text,
            ]);
        }

        $stats = app(PollStatisticsService::class)->getStatistics($poll);
        $percentages = array_column($stats['questions'][0]['options'], 'percent');

        $this->assertSame([34, 33, 33], $percentages);
        $this->assertSame(100, array_sum($percentages));
    }

    public function test_excluded_responses_are_ignored_and_option_edit_keeps_response_snapshots(): void
    {
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Снимки и исключения',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $qSingle = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SINGLE,
            'text' => 'Вопрос',
            'is_required' => true,
            'position' => 1,
        ]);
        $o1 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Старый текст А', 'position' => 1]);
        $o2 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Старый текст Б', 'position' => 2]);
        $qScale = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SCALE,
            'text' => 'Оценка',
            'is_required' => false,
            'position' => 2,
            'scale_max' => 5,
        ]);
        $link = ShortLink::query()->create(['poll_id' => $poll->id, 'code' => 'bcdfghjkp', 'name' => 'Link']);

        // Response 1 (active)
        $r1 = PollResponse::query()->create([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Agent',
            'duration_seconds' => 15,
        ]);
        $a1 = ResponseAnswer::query()->create([
            'poll_response_id' => $r1->id,
            'question_id' => $qSingle->id,
            'question_text_snapshot' => 'Вопрос',
            'question_type_snapshot' => 'single',
        ]);
        ResponseAnswerOption::query()->create([
            'response_answer_id' => $a1->id,
            'question_option_id' => $o1->id,
            'option_text_snapshot' => 'Старый текст А',
        ]);
        ResponseAnswer::query()->create([
            'poll_response_id' => $r1->id,
            'question_id' => $qScale->id,
            'question_text_snapshot' => 'Оценка',
            'question_type_snapshot' => 'scale',
            'scale_value' => 4,
        ]);

        // Response 2 (excluded)
        $r2 = PollResponse::query()->create([
            'poll_id' => $poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.2',
            'user_agent' => 'Agent',
            'duration_seconds' => 15,
            'is_excluded' => true,
        ]);
        $a2 = ResponseAnswer::query()->create([
            'poll_response_id' => $r2->id,
            'question_id' => $qSingle->id,
            'question_text_snapshot' => 'Вопрос',
            'question_type_snapshot' => 'single',
        ]);
        ResponseAnswerOption::query()->create([
            'response_answer_id' => $a2->id,
            'question_option_id' => $o2->id,
            'option_text_snapshot' => 'Старый текст Б',
        ]);

        // Edit option text after submission
        $o1->update(['text' => 'Новый текст А']);

        $stats = app(PollStatisticsService::class)->getStatistics($poll);
        $this->assertSame(1, $stats['poll']['responses_count']);
        $this->assertSame('Новый текст А', $stats['questions'][0]['options'][0]['text']);
        $this->assertSame(100, $stats['questions'][0]['options'][0]['percent']);
        $this->assertSame(0, $stats['questions'][0]['options'][1]['count']);
        $this->assertSame(4.0, $stats['questions'][1]['average']);
        $this->assertSame(4, $stats['questions'][1]['median']);

        // Saved response view must STILL show the old snapshot text
        $this->get("/admin/polls/{$poll->id}/responses")
            ->assertOk()
            ->assertSee('Старый текст А');
    }

    public function test_statistics_sql_query_count_is_independent_of_question_count(): void
    {
        $createPollWithNQuestions = function (int $numQuestions) {
            $poll = Poll::query()->create([
                'category_id' => $this->category->id,
                'title' => "Опрос {$numQuestions}",
                'description' => 'Описание',
                'status' => Poll::STATUS_PUBLISHED,
            ]);
            for ($i = 1; $i <= $numQuestions; $i++) {
                $q = Question::query()->create([
                    'poll_id' => $poll->id,
                    'type' => Question::TYPE_SINGLE,
                    'text' => "Вопрос {$i}",
                    'is_required' => true,
                    'position' => $i,
                ]);
                QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Да', 'position' => 1]);
                QuestionOption::query()->create(['question_id' => $q->id, 'text' => 'Нет', 'position' => 2]);
            }
            return $poll;
        };

        $smallPoll = $createPollWithNQuestions(2);
        $largePoll = $createPollWithNQuestions(20);

        $statsService = app(PollStatisticsService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $statsService->getStatistics($smallPoll);
        $smallCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $statsService->getStatistics($largePoll);
        $largeCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($smallCount, $largeCount);
        $this->assertLessThanOrEqual(10, $largeCount);
    }
}
