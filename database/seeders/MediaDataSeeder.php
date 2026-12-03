<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class MediaDataSeeder extends Seeder
{
    public function run(): void
    {
        $categoriesPath = base_path('media/categories.json');
        $pollsPath = base_path('media/polls.json');

        if (!File::exists($categoriesPath) || !File::exists($pollsPath)) {
            throw new RuntimeException('Media seed files not found in media/ directory.');
        }

        $categoriesData = json_decode(File::get($categoriesPath), true, 512, JSON_THROW_ON_ERROR);
        $pollsData = json_decode(File::get($pollsPath), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($categoriesData, $pollsData): void {
            $categoryMap = [];

            foreach ($categoriesData as $item) {
                $title = trim((string) ($item['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $normalized = Category::normalizeTitle($title);
                $category = Category::query()->firstOrCreate(
                    ['normalized_title' => $normalized],
                    ['title' => $title]
                );

                $categoryMap[$normalized] = $category;
            }

            foreach ($pollsData as $pollItem) {
                $categoryTitle = trim((string) ($pollItem['category'] ?? ''));
                $normalizedCategory = Category::normalizeTitle($categoryTitle);

                $category = $categoryMap[$normalizedCategory]
                    ?? Category::query()->firstOrCreate(
                        ['normalized_title' => $normalizedCategory],
                        ['title' => $categoryTitle]
                    );

                $categoryMap[$normalizedCategory] = $category;

                $poll = Poll::query()->create([
                    'category_id' => $category->id,
                    'title' => $pollItem['title'],
                    'description' => $pollItem['description'],
                    'status' => $pollItem['status'] ?? Poll::STATUS_DRAFT,
                    'starts_at' => !empty($pollItem['starts_at'])
                        ? Carbon::parse($pollItem['starts_at'])->utc()
                        : null,
                    'ends_at' => !empty($pollItem['ends_at'])
                        ? Carbon::parse($pollItem['ends_at'])->utc()
                        : null,
                    'shuffle_options' => (bool) ($pollItem['shuffle_options'] ?? false),
                ]);

                foreach ($pollItem['questions'] ?? [] as $qIndex => $qData) {
                    $question = Question::query()->create([
                        'poll_id' => $poll->id,
                        'type' => $qData['type'],
                        'text' => $qData['text'],
                        'is_required' => (bool) ($qData['required'] ?? true),
                        'position' => $qIndex + 1,
                        'min_choices' => $qData['min_choices'] ?? null,
                        'max_choices' => $qData['max_choices'] ?? null,
                        'scale_max' => $qData['scale_max'] ?? null,
                    ]);

                    foreach ($qData['options'] ?? [] as $oIndex => $optionText) {
                        QuestionOption::query()->create([
                            'question_id' => $question->id,
                            'text' => $optionText,
                            'position' => $oIndex + 1,
                        ]);
                    }
                }
            }
        });
    }
}
