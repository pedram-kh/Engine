<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Brands\Models\Brand;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Waves\Models\Wave;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * PL-5.1 S8: the writes of comments, each in one transaction that takes the wave lock first (like every strategy write), then the
 * listeners run AFTER the commit, each wrapped so a failed notification never fails a comment that is already stored (ruling 14).
 * The rules of the thread (depth one, who may edit, resolve, remove) are in {@see ClientComments}; this class is the door.
 */
final class ClientCommentService
{
    /** @var list<Closure(WaveClientComment, Wave): void> run after a comment or reply is committed */
    private static array $afterCommit = [];

    public static function afterCommit(Closure $listener): void
    {
        self::$afterCommit[] = $listener;
    }

    /** @internal tests only */
    public static function forgetListeners(): void
    {
        self::$afterCommit = [];
    }

    /**
     * A new thread. `$anchor` is resolved ({@see ClientComments::resolveAnchor()}); the caller has already decided the person may see it.
     *
     * @param  array<string, mixed>  $anchor
     */
    public function post(Brand $brand, Wave $wave, array $anchor, string $body, ClientActor $actor, ?string $requestId = null): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);
        $text = $this->text($body);

        /** @var WaveClientComment $row */
        $row = DB::transaction(static fn (): WaveClientComment => ClientComments::post(StrategyGuard::lockWave($wave), $anchor, $text, $actor, null, $requestId));
        $this->notify($row, $wave);

        return $row;
    }

    public function reply(Brand $brand, Wave $wave, string $commentUlid, string $body, ClientActor $actor, ?string $requestId = null): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);
        $text = $this->text($body);

        /** @var WaveClientComment $row */
        $row = DB::transaction(function () use ($wave, $commentUlid, $text, $actor, $requestId): WaveClientComment {
            $locked = StrategyGuard::lockWave($wave);

            return ClientComments::post($locked, null, $text, $actor, $this->find($locked, $commentUlid), $requestId);
        });
        $this->notify($row, $wave);

        return $row;
    }

    public function edit(Brand $brand, Wave $wave, string $commentUlid, string $body, ClientActor $actor): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);
        $text = $this->text($body);

        return DB::transaction(function () use ($wave, $commentUlid, $text, $actor): WaveClientComment {
            $locked = StrategyGuard::lockWave($wave);

            return ClientComments::edit($locked, $this->find($locked, $commentUlid), $text, $actor);
        });
    }

    public function delete(Brand $brand, Wave $wave, string $commentUlid, ClientActor $actor): void
    {
        StrategyGuard::assertBrandWritable($brand);
        DB::transaction(function () use ($wave, $commentUlid, $actor): void {
            $locked = StrategyGuard::lockWave($wave);
            ClientComments::delete($locked, $this->find($locked, $commentUlid), $actor);
        });
    }

    public function resolve(Brand $brand, Wave $wave, string $commentUlid, ClientActor $actor): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($wave, $commentUlid, $actor): WaveClientComment {
            $locked = StrategyGuard::lockWave($wave);

            return ClientComments::resolve($locked, $this->find($locked, $commentUlid), $actor);
        });
    }

    public function reopen(Brand $brand, Wave $wave, string $commentUlid, ClientActor $actor): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($wave, $commentUlid, $actor): WaveClientComment {
            $locked = StrategyGuard::lockWave($wave);

            return ClientComments::reopen($locked, $this->find($locked, $commentUlid), $actor);
        });
    }

    /** An admin blanks one comment's text. */
    public function removeText(Brand $brand, Wave $wave, string $commentUlid, ClientActor $actor): WaveClientComment
    {
        StrategyGuard::assertBrandWritable($brand);

        return DB::transaction(function () use ($wave, $commentUlid, $actor): WaveClientComment {
            $locked = StrategyGuard::lockWave($wave);

            return ClientComments::removeText($locked, $this->find($locked, $commentUlid), $actor);
        });
    }

    public function find(Wave $wave, string $ulid): WaveClientComment
    {
        return WaveClientComment::query()->where('wave_id', $wave->id)->where('ulid', $ulid)->first() ?? throw StrategyRuleViolation::conflict404();
    }

    private function text(string $body): string
    {
        $clean = CommentText::clean($body);
        if ($clean === null) {
            throw StrategyRuleViolation::commentInvalid('A comment needs some text.');
        }
        if (! CommentText::valid($clean)) {
            throw StrategyRuleViolation::commentInvalid('The comment is too long.');
        }

        return $clean;
    }

    private function notify(WaveClientComment $row, Wave $wave): void
    {
        if (! $row->wasRecentlyCreated) {
            return;
        }
        // After the outermost commit; dropped when a caller's own transaction rolls back (PL-5.1 threat T20).
        DB::afterCommit(static function () use ($row, $wave): void {
            foreach (self::$afterCommit as $listener) {
                try {
                    $listener($row, $wave);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }
}
