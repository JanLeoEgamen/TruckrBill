<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

// A schedule file the person is not ready to submit: its rows, kept until they submit or delete it.
// Always asked with the user's id: a draft is never read by anyone but the person who saved it.
class ScheduleDraft
{
    public const TABLE = 'schedule_drafts';

    // A draft holds up to 2000 rows, so the number kept per person is limited.
    public const MAX_PER_USER = 20;

    // The list: no rows, they are big.
    public static function listFor(int $userId): array
    {
        return DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->get(['id', 'name', 'row_count', 'updated_at'])
            ->all();
    }

    public static function count(int $userId): int
    {
        return DB::table(self::TABLE)->where('user_id', $userId)->count();
    }

    public static function findFor(int $id, int $userId): ?object
    {
        return DB::table(self::TABLE)->where('id', $id)->where('user_id', $userId)->first();
    }

    // Rows of a draft, or null when it is not this person's.
    public static function rows(int $id, int $userId): ?array
    {
        $draft = self::findFor($id, $userId);

        return $draft ? json_decode($draft->rows, true) : null;
    }

    // Keep the rows: a new draft, or the one the person opened ($id), when it is theirs. Returns the id.
    public static function put(int $userId, string $name, array $rows, ?int $id = null): int
    {
        $values = ['name' => $name, 'rows' => json_encode($rows, JSON_UNESCAPED_UNICODE), 'row_count' => count($rows), 'updated_at' => now()];

        if ($id !== null && self::findFor($id, $userId)) {
            DB::table(self::TABLE)->where('id', $id)->where('user_id', $userId)->update($values);

            return $id;
        }

        return (int) DB::table(self::TABLE)->insertGetId($values + ['user_id' => $userId, 'created_at' => now()]);
    }

    public static function remove(int $id, int $userId): bool
    {
        return DB::table(self::TABLE)->where('id', $id)->where('user_id', $userId)->delete() > 0;
    }
}
