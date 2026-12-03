<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\ShortLink;
use App\Support\FormatHelper;
use Illuminate\Database\QueryException;
use RuntimeException;

class ShortLinkService
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function generateCode(): string
    {
        $alphabet = (string) config('polls.code_alphabet', 'bcdfghjklmnpqrstvwxz');
        $length = (int) config('polls.code_length', 9);
        $maxIndex = strlen($alphabet) - 1;

        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        return $code;
    }

    public function createLink(Poll $poll, array $data): ShortLink
    {
        $maxAttempts = (int) config('polls.max_code_attempts', 5);
        $expiresAt = FormatHelper::parseLocalToUtc($data['expires_at'] ?? null);

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = $this->generateCode();

            try {
                return ShortLink::query()->create([
                    'poll_id' => $poll->id,
                    'code' => $code,
                    'name' => trim((string) $data['name']),
                    'is_active' => true,
                    'max_responses' => isset($data['max_responses']) && $data['max_responses'] !== ''
                        ? (int) $data['max_responses']
                        : null,
                    'expires_at' => $expiresAt,
                ]);
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e) && $attempt < $maxAttempts) {
                    continue;
                }
                if ($this->isUniqueViolation($e)) {
                    throw new RuntimeException('Не удалось сгенерировать уникальный код короткой ссылки после 5 попыток.');
                }
                throw $e;
            }
        }

        throw new RuntimeException('Не удалось создать короткую ссылку.');
    }

    public function toggleActive(ShortLink $shortLink): ShortLink
    {
        $this->auditService->withAction('toggled', function () use ($shortLink): void {
            $shortLink->update([
                'is_active' => !$shortLink->is_active,
            ]);
        });

        return $shortLink;
    }

    public function deleteLink(ShortLink $shortLink): void
    {
        $shortLink->delete();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $driverCode === 1062;
    }
}
