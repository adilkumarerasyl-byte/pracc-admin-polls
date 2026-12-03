<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\ShortLink;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShortLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Poll $poll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
        $this->admin = User::query()->where('login', 'admin')->firstOrFail();
        $cat = Category::query()->create(['title' => 'Тест']);
        $this->poll = Poll::query()->create([
            'category_id' => $cat->id,
            'title' => 'Опрос для ссылок',
            'description' => 'Описание',
            'status' => Poll::STATUS_PUBLISHED,
        ]);
        Question::query()->create([
            'poll_id' => $this->poll->id,
            'type' => Question::TYPE_TEXT,
            'text' => 'Комментарий',
            'is_required' => false,
            'position' => 1,
        ]);
        $this->actingAs($this->admin);
    }

    public function test_short_link_code_matches_variant_4_alphabet_and_length(): void
    {
        $response = $this->post("/admin/polls/{$this->poll->id}/links", [
            'name' => 'Рассылка в Telegram',
            'max_responses' => 50,
            'expires_at' => now()->addDays(5)->timezone('Asia/Novosibirsk')->format('Y-m-d\TH:i'),
        ]);

        $response->assertRedirect("/admin/polls/{$this->poll->id}/links");
        $response->assertSessionHas('created_short_link_url');

        $link = ShortLink::query()->firstOrFail();
        // Variant 4: 9 chars, lowercase Latin consonants only
        $this->assertMatchesRegularExpression('/^[bcdfghjklmnpqrstvwxz]{9}$/', $link->code);
        $this->assertSame('активна', $link->computed_status);
    }

    public function test_short_link_toggle_and_delete_preserve_responses_and_show_conversion(): void
    {
        $link = ShortLink::query()->create([
            'poll_id' => $this->poll->id,
            'code' => 'bcdfghjkl',
            'name' => 'Канал А',
            'is_active' => true,
            'clicks_count' => 15,
            'responses_count' => 5,
        ]);

        $responseRecord = PollResponse::query()->create([
            'poll_id' => $this->poll->id,
            'short_link_id' => $link->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Agent',
            'duration_seconds' => 10,
        ]);

        $this->get("/admin/polls/{$this->poll->id}/links")
            ->assertOk()
            ->assertSee('33.3 %');

        $this->post("/admin/polls/{$this->poll->id}/links/{$link->id}/toggle")->assertRedirect();
        $this->assertFalse($link->fresh()->is_active);
        $this->assertSame('неактивна', $link->fresh()->computed_status);

        $this->delete("/admin/polls/{$this->poll->id}/links/{$link->id}")->assertRedirect();
        $this->assertSoftDeleted('short_links', ['id' => $link->id]);

        // Response must remain intact
        $this->assertDatabaseHas('poll_responses', ['id' => $responseRecord->id]);
        $this->get("/admin/polls/{$this->poll->id}/responses")
            ->assertOk()
            ->assertSee('ссылка удалена');
    }
}
