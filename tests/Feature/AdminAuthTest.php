<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\ShortLink;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get('/admin/polls')->assertRedirect('/admin/login');
        $this->get('/admin/categories')->assertRedirect('/admin/login');
        $this->get('/admin/audit')->assertRedirect('/admin/login');
        $this->get('/admin/api-tokens')->assertRedirect('/admin/login');
    }

    public function test_admin_login_regenerates_session_and_logout_invalidates_session(): void
    {
        $this->get('/admin/login')->assertOk();
        $oldSessionId = session()->getId();

        $response = $this->post('/admin/login', [
            'login' => 'admin',
            'password' => 'toor',
        ]);

        $response->assertRedirect('/admin/polls');
        $this->assertAuthenticated();
        $this->assertNotSame($oldSessionId, session()->getId());

        $this->get('/admin/logout')->assertStatus(405);

        $logoutResponse = $this->post('/admin/logout');
        $logoutResponse->assertRedirect('/admin/login');
        $this->assertGuest();

        $this->get('/admin/polls')->assertRedirect('/admin/login');
    }

    public function test_login_is_blocked_for_60_seconds_after_5_failed_attempts_and_resets_on_success(): void
    {
        $key = 'admin-login:admin|127.0.0.1';
        RateLimiter::clear($key);

        for ($i = 1; $i <= 5; $i++) {
            $resp = $this->from('/admin/login')->post('/admin/login', [
                'login' => 'admin',
                'password' => 'wrong-password',
            ]);
            $resp->assertRedirect('/admin/login');
            $resp->assertSessionHasErrors('login');
        }

        // 6th attempt even with valid password must be blocked with countdown message
        $blocked = $this->followingRedirects()->from('/admin/login')->post('/admin/login', [
            'login' => 'admin',
            'password' => 'toor',
        ]);
        $blocked->assertOk();
        $blocked->assertSee('Повторите попытку через');
        $this->assertGuest();

        // Successful login after lockout expires resets counter
        $this->travel(61)->seconds();
        $success = $this->post('/admin/login', [
            'login' => 'admin',
            'password' => 'toor',
        ]);
        $success->assertRedirect('/admin/polls');
        $this->assertAuthenticated();
        $this->assertSame(0, RateLimiter::attempts($key));
    }

    public function test_analyst_can_view_allowed_pages_and_gets_403_on_all_mutating_routes(): void
    {
        $analyst = User::query()->where('login', 'analyst')->firstOrFail();
        $category = Category::query()->create(['title' => 'Тест категория']);
        $poll = Poll::query()->create([
            'category_id' => $category->id,
            'title' => 'Тестовый опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
        ]);
        Question::query()->create([
            'poll_id' => $poll->id,
            'type' => Question::TYPE_TEXT,
            'text' => 'Ваш отзыв',
            'is_required' => false,
            'position' => 1,
        ]);
        $link = ShortLink::query()->create([
            'poll_id' => $poll->id,
            'code' => 'bcdfghjkm',
            'name' => 'Telegram',
        ]);

        $this->actingAs($analyst);

        // Allowed read routes
        $this->get('/admin/polls')->assertOk();
        $this->get("/admin/polls/{$poll->id}/responses")->assertOk();
        $this->get("/admin/polls/{$poll->id}/stats")->assertOk();
        $this->get("/admin/polls/{$poll->id}/responses/export")->assertOk();
        $this->get('/admin/audit')->assertOk();

        // Forbidden mutating routes -> 403
        $this->post('/admin/categories', ['title' => 'Новая категория'])->assertForbidden();
        $this->put("/admin/categories/{$category->id}", ['title' => 'Обновлённая'])->assertForbidden();
        $this->delete("/admin/categories/{$category->id}")->assertForbidden();

        $this->get('/admin/polls/create')->assertForbidden();
        $this->post('/admin/polls', [])->assertForbidden();
        $this->put("/admin/polls/{$poll->id}", [])->assertForbidden();
        $this->post("/admin/polls/{$poll->id}/status", ['status' => 'published'])->assertForbidden();
        $this->post("/admin/polls/{$poll->id}/copy")->assertForbidden();
        $this->delete("/admin/polls/{$poll->id}")->assertForbidden();

        $this->post("/admin/polls/{$poll->id}/links", ['name' => 'Test'])->assertForbidden();
        $this->post("/admin/polls/{$poll->id}/links/{$link->id}/toggle")->assertForbidden();
        $this->delete("/admin/polls/{$poll->id}/links/{$link->id}")->assertForbidden();

        $this->post('/admin/api-tokens', ['name' => 'Token'])->assertForbidden();
    }
}
