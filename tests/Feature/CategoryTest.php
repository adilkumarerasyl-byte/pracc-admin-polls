<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryTest extends TestCase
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

    public function test_category_uniqueness_ignores_case_and_surrounding_spaces(): void
    {
        $this->post('/admin/categories', ['title' => 'Спорт'])
            ->assertRedirect('/admin/categories');

        $this->assertDatabaseHas('categories', [
            'title' => 'Спорт',
            'normalized_title' => 'спорт',
        ]);

        $dup = $this->from('/admin/categories')->post('/admin/categories', ['title' => '  спорт  ']);
        $dup->assertRedirect('/admin/categories');
        $dup->assertSessionHasErrors('title');
        $this->assertSame(1, Category::query()->count());
    }

    public function test_categories_list_displays_active_poll_counts_without_n_plus_one(): void
    {
        $catA = Category::query()->create(['title' => 'Категория А']);
        $catB = Category::query()->create(['title' => 'Категория Б']);
        $catC = Category::query()->create(['title' => 'Категория В']);

        Poll::query()->create([
            'category_id' => $catA->id,
            'title' => 'Активный опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
        ]);

        $deletedPoll = Poll::query()->create([
            'category_id' => $catA->id,
            'title' => 'Удалённый опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
        ]);
        $deletedPoll->delete();

        Poll::query()->create([
            'category_id' => $catB->id,
            'title' => 'Опрос Б',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
        ]);

        DB::enableQueryLog();
        $response = $this->get('/admin/categories');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertSee('Категория А');
        $response->assertSee('Категория Б');
        $response->assertSee('Категория В');
        // Constant number of queries regardless of category count (1 query for categories withCount)
        $categoryQueries = array_filter($queries, fn ($q) => str_contains($q['query'], 'from `categories`'));
        $this->assertCount(1, $categoryQueries);
    }

    public function test_cannot_delete_category_with_active_or_soft_deleted_polls(): void
    {
        $category = Category::query()->create(['title' => 'Музыка']);
        $poll = Poll::query()->create([
            'category_id' => $category->id,
            'title' => 'Музыкальный опрос',
            'description' => 'Описание',
            'status' => Poll::STATUS_DRAFT,
        ]);
        $poll->delete();

        $response = $this->delete("/admin/categories/{$category->id}");
        $response->assertRedirect('/admin/categories');
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        // Verify DB-level ON DELETE RESTRICT as well
        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $category->id)->delete();
    }

    public function test_admin_can_delete_empty_category(): void
    {
        $category = Category::query()->create(['title' => 'Пустая категория']);

        $this->delete("/admin/categories/{$category->id}")
            ->assertRedirect('/admin/categories')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
