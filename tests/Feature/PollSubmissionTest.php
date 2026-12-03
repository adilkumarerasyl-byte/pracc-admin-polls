<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\PollFormToken;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\ShortLink;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PollSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->category = Category::query()->create(['title' => 'Опросы']);
    }

    private function createPublishedPollWithAllQuestionTypes(bool $shuffle = false): array
    {
        $poll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Полный опрос',
            'description' => 'Описание опроса',
            'status' => Poll::STATUS_PUBLISHED,
            'shuffle_options' => $shuffle,
        ]);

        $qSingle = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SINGLE,
            'text' => 'Один вариант',
            'is_required' => true,
            'position' => 1,
        ]);
        $s1 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Первый', 'position' => 1]);
        $s2 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Второй', 'position' => 2]);
        $s3 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Третий', 'position' => 3]);
        $s4 = QuestionOption::query()->create(['question_id' => $qSingle->id, 'text' => 'Четвёртый', 'position' => 4]);

        $qMultiple = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_MULTIPLE,
            'text' => 'Несколько вариантов',
            'is_required' => true,
            'position' => 2,
            'min_choices' => 1,
            'max_choices' => 2,
        ]);
        $m1 = QuestionOption::query()->create(['question_id' => $qMultiple->id, 'text' => 'Альфа', 'position' => 1]);
        $m2 = QuestionOption::query()->create(['question_id' => $qMultiple->id, 'text' => 'Бета', 'position' => 2]);

        $qScale = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_SCALE,
            'text' => 'Шкала',
            'is_required' => true,
            'position' => 3,
            'scale_max' => 5,
        ]);

        $qText = Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_TEXT,
            'text' => 'Комментарий',
            'is_required' => false,
            'position' => 4,
        ]);

        $link = ShortLink::query()->create([
            'poll_id' => $poll->id,
            'code' => 'bcdfghjkl',
            'name' => 'Основная',
            'is_active' => true,
        ]);

        return compact('poll', 'qSingle', 's1', 's2', 's3', 's4', 'qMultiple', 'm1', 'm2', 'qScale', 'qText', 'link');
    }

    public function test_public_access_checks_follow_exact_precedence_and_status_codes(): void
    {
        // Row 1: nonexistent code -> 404
        $this->get('/nonexstnt')->assertNotFound();

        $bundle = $this->createPublishedPollWithAllQuestionTypes();
        /** @var Poll $poll */
        $poll = $bundle['poll'];
        /** @var ShortLink $link */
        $link = $bundle['link'];

        // Row 1: draft poll even with deleted link -> 404 takes precedence over 410!
        $poll->update(['status' => Poll::STATUS_DRAFT]);
        $link->delete();
        $this->get("/{$link->code}")->assertNotFound();

        // Row 2: deleted link on published poll (even if inactive/closed) -> 410 takes precedence over 403!
        $poll->update(['status' => Poll::STATUS_CLOSED]);
        $link->update(['is_active' => false]);
        $this->get("/{$link->code}")->assertStatus(410)->assertSee('Опрос больше не доступен');

        // Restore link, soft-delete poll -> 410
        $link->restore();
        $poll->delete();
        $this->get("/{$link->code}")->assertStatus(410)->assertSee('Опрос больше не доступен');

        // Row 3: inactive or expired link on closed poll -> 403 "Ссылка недействительна" before Row 4!
        $poll->restore();
        $this->get("/{$link->code}")->assertStatus(403)->assertSee('Ссылка недействительна');

        $link->update(['is_active' => true, 'expires_at' => now()->subMinute()]);
        $this->get("/{$link->code}")->assertStatus(403)->assertSee('Ссылка недействительна');

        // Row 4: poll closed or outside period -> 403 "Опрос не проводится"
        $link->update(['expires_at' => now()->addDay()]);
        $this->get("/{$link->code}")->assertStatus(403)->assertSee('Опрос не проводится');

        $poll->update([
            'status' => Poll::STATUS_PUBLISHED,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(5),
        ]);
        $futureStart = $this->get("/{$link->code}");
        $futureStart->assertStatus(403)->assertSee('Опрос не проводится')->assertSee('Начало проведения');

        // Row 5: limit exhausted -> 403 "Лимит прохождений исчерпан"
        $poll->update(['starts_at' => null, 'ends_at' => null]);
        $link->update(['max_responses' => 1, 'responses_count' => 1]);
        $this->get("/{$link->code}")->assertStatus(403)->assertSee('Лимит прохождений исчерпан');

        // Row 7: all checks pass -> 200 form
        $link->update(['max_responses' => 5]);
        $this->get("/{$link->code}")
            ->assertOk()
            ->assertSee($poll->title)
            ->assertSee('Завершить опрос');
    }

    public function test_foreign_option_id_and_unknown_question_id_return_validation_error(): void
    {
        $bundle = $this->createPublishedPollWithAllQuestionTypes();
        $otherPoll = Poll::query()->create([
            'category_id' => $this->category->id,
            'title' => 'Чужой опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        $otherQ = Question::query()->create([
            'poll_id' => $otherPoll->id,
            'type' => Question::TYPE_SINGLE,
            'text' => 'Чужой вопрос',
            'is_required' => true,
            'position' => 1,
        ]);
        $otherOpt = QuestionOption::query()->create(['question_id' => $otherQ->id, 'text' => 'Чужой вариант', 'position' => 1]);
        QuestionOption::query()->create(['question_id' => $otherQ->id, 'text' => 'Чужой вариант 2', 'position' => 2]);

        $link = $bundle['link'];

        // Option belonging to multiple question passed into single question + unknown question ID
        $response = $this->from("/{$link->code}")->post("/{$link->code}", [
            'answers' => [
                $bundle['qSingle']->id => $bundle['m1']->id,
                $bundle['qMultiple']->id => [$otherOpt->id],
                $bundle['qScale']->id => 3,
                999999 => 'garbage',
            ],
        ]);

        $response->assertRedirect("/{$link->code}");
        $response->assertSessionHasErrors([
            'answers.' . $bundle['qSingle']->id,
            'answers.' . $bundle['qMultiple']->id,
            'answers.999999',
        ]);
        $this->assertSame(0, PollResponse::query()->count());
    }

    public function test_link_limit_is_enforced_and_same_browser_cannot_submit_twice(): void
    {
        $bundle = $this->createPublishedPollWithAllQuestionTypes();
        /** @var ShortLink $link */
        $link = $bundle['link'];
        $link->update(['max_responses' => 1]);

        $payload = [
            'answers' => [
                $bundle['qSingle']->id => $bundle['s1']->id,
                $bundle['qMultiple']->id => [$bundle['m1']->id],
                $bundle['qScale']->id => 4,
                $bundle['qText']->id => 'Хорошо',
            ],
        ];

        // First browser submits and succeeds
        $first = $this->post("/{$link->code}", $payload);
        $first->assertRedirect("/{$link->code}/thanks");
        $completedCookie = $first->getCookie("poll_completed_{$link->id}", false);
        $this->assertNotNull($completedCookie);
        $this->assertSame(1, PollResponse::query()->count());
        $this->assertSame(1, $link->fresh()->responses_count);

        // Same browser gets "Вы уже прошли этот опрос" (200) on GET when limit not yet checked?
        // Wait: limit is now 1/1 -> Row 5 (403) comes before Row 6!
        $this->withUnencryptedCookie("poll_completed_{$link->id}", $completedCookie->getValue())
            ->get("/{$link->code}")
            ->assertStatus(403)
            ->assertSee('Лимит прохождений исчерпан');

        // Increase limit to 5 -> same browser now hits Row 6 (200 "Вы уже прошли этот опрос")
        $link->update(['max_responses' => 5]);
        $this->withUnencryptedCookie("poll_completed_{$link->id}", $completedCookie->getValue())
            ->get("/{$link->code}")
            ->assertOk()
            ->assertSee('Вы уже прошли этот опрос');

        // Even direct POST with completion cookie is rejected (200 "Вы уже прошли этот опрос") without creating a 2nd record
        $this->withUnencryptedCookie("poll_completed_{$link->id}", $completedCookie->getValue())
            ->post("/{$link->code}", $payload)
            ->assertOk()
            ->assertSee('Вы уже прошли этот опрос');
        $this->assertSame(1, PollResponse::query()->count());
    }

    public function test_duplicate_form_token_submission_does_not_create_second_response(): void
    {
        $bundle = $this->createPublishedPollWithAllQuestionTypes();
        $link = $bundle['link'];

        $this->get("/{$link->code}")->assertOk();
        $token = PollFormToken::query()->firstOrFail();

        $payload = [
            'form_token' => $token->token,
            'answers' => [
                $bundle['qSingle']->id => $bundle['s1']->id,
                $bundle['qMultiple']->id => [$bundle['m1']->id],
                $bundle['qScale']->id => 5,
            ],
        ];

        // First submission consumes token
        $this->post("/{$link->code}", $payload)->assertRedirect("/{$link->code}/thanks");
        $this->assertSame(1, PollResponse::query()->count());
        $this->assertNotNull($token->fresh()->used_at);

        // Second submission replaying the same token (simulating double-click without cookie) must NOT insert a second record
        $this->flushSession();
        $this->withUnencryptedCookie('poll_completed_' . $link->id, '');
        // Send POST directly with empty cookies to test form_token lock specifically
        $this->call('POST', "/{$link->code}", $payload, [], [], ['REMOTE_ADDR' => '10.0.0.2'])
            ->assertRedirect("/{$link->code}/thanks");

        $this->assertSame(1, PollResponse::query()->count());
    }

    public function test_visit_deduplication_within_30_minutes_and_rate_limit_429(): void
    {
        $bundle = $this->createPublishedPollWithAllQuestionTypes();
        $link = $bundle['link'];

        // First visit increments clicks_count
        $firstGet = $this->get("/{$link->code}");
        $firstGet->assertOk();
        $visitCookie = $firstGet->getCookie("poll_visited_{$link->id}", false);
        $this->assertNotNull($visitCookie);
        $this->assertSame(1, $link->fresh()->clicks_count);

        // Second visit within 30 minutes with same cookie does NOT increment
        $this->withUnencryptedCookie("poll_visited_{$link->id}", $visitCookie->getValue())
            ->get("/{$link->code}")
            ->assertOk();
        $this->assertSame(1, $link->fresh()->clicks_count);

        // After 31 minutes without visit cookie (expired), visit increments again
        $this->travel(31)->minutes();
        $this->call('GET', "/{$link->code}")->assertOk();
        $this->assertSame(2, $link->fresh()->clicks_count);

        // Rate limit 10 submissions/min per IP -> 11th returns 429
        $ip = '10.20.30.40';
        RateLimiter::clear('poll-submit:' . $ip);
        for ($i = 0; $i < 10; $i++) {
            $resp = $this->call('POST', "/{$link->code}", [
                'answers' => [
                    $bundle['qSingle']->id => $bundle['s1']->id,
                    $bundle['qMultiple']->id => [$bundle['m1']->id],
                    $bundle['qScale']->id => 3,
                ],
            ], [], [], ['REMOTE_ADDR' => $ip]);
            $resp->assertRedirect("/{$link->code}/thanks");
        }

        $this->call('POST', "/{$link->code}", [
            'answers' => [
                $bundle['qSingle']->id => $bundle['s1']->id,
                $bundle['qMultiple']->id => [$bundle['m1']->id],
                $bundle['qScale']->id => 3,
            ],
        ], [], [], ['REMOTE_ADDR' => $ip])->assertStatus(429);
    }

    public function test_variant_4_suspicious_threshold_and_option_shuffling_persistence(): void
    {
        $bundle = $this->createPublishedPollWithAllQuestionTypes(shuffle: true);
        $link = $bundle['link'];

        // Poll has 4 questions, Variant 4 threshold = 4 * 4 = 16 seconds
        $firstGet = $this->get("/{$link->code}");
        $firstGet->assertOk();
        $visitorCookie = $firstGet->getCookie('poll_visitor_key', false);
        $this->assertNotNull($visitorCookie);

        $token = PollFormToken::query()->firstOrFail();
        $this->assertIsArray($token->options_order);
        $firstOrder = $token->options_order[(string) $bundle['qSingle']->id];
        $this->assertCount(4, $firstOrder);

        // Reloading the page with same visitor cookie must reuse the same token & order
        $this->withUnencryptedCookie('poll_visitor_key', $visitorCookie->getValue())
            ->get("/{$link->code}")
            ->assertOk();
        $this->assertSame(1, PollFormToken::query()->count());
        $this->assertSame($firstOrder, $token->fresh()->options_order[(string) $bundle['qSingle']->id]);

        // Validation error must preserve the same order
        $this->withUnencryptedCookie('poll_visitor_key', $visitorCookie->getValue())
            ->from("/{$link->code}")
            ->post("/{$link->code}", [
                'form_token' => $token->token,
                'answers' => [],
            ])->assertRedirect("/{$link->code}");
        $this->assertSame($firstOrder, $token->fresh()->options_order[(string) $bundle['qSingle']->id]);

        // Travel 5 seconds (< 16s threshold) -> marked suspicious
        $this->travel(5)->seconds();
        $this->post("/{$link->code}", [
            'form_token' => $token->token,
            'answers' => [
                $bundle['qSingle']->id => $bundle['s2']->id,
                $bundle['qMultiple']->id => [$bundle['m1']->id],
                $bundle['qScale']->id => 4,
            ],
        ])->assertRedirect("/{$link->code}/thanks");

        $resp = PollResponse::query()->firstOrFail();
        $this->assertTrue($resp->is_suspicious);

        $singleAnswer = $resp->answers()->where('question_id', $bundle['qSingle']->id)->firstOrFail();
        $savedOrderIds = array_column($singleAnswer->displayed_options_snapshot, 'id');
        $this->assertSame($firstOrder, $savedOrderIds);

        // Admin response view displays options in the exact order shown to user
        $admin = User::query()->where('login', 'admin')->firstOrFail();
        $this->actingAs($admin);
        $this->get("/admin/polls/{$bundle['poll']->id}/responses")
            ->assertOk()
            ->assertSee('Порядок вариантов у респондента')
            ->assertSee('Подозрительное');
    }
}
