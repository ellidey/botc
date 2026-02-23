<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

class PruneExpiredSanctumTokensCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sanctum:prune-expired {--dry-run : Show how many tokens will be deleted}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete Sanctum personal access tokens that are expired by expires_at';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = now();
        $sessionTtlMinutes = (int) config('sanctum.session_ttl_minutes', 1_440);
        $rememberTtlMinutes = (int) config('sanctum.remember_me_ttl_minutes', 43_200);
        $sessionDeadline = now()->subMinutes($sessionTtlMinutes);
        $rememberDeadline = now()->subMinutes($rememberTtlMinutes);

        $query = PersonalAccessToken::query()
            ->where(function ($query) use ($now): void {
                $query->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $now);
            })
            ->orWhere(function ($query) use ($rememberDeadline): void {
                // Legacy remember-me tokens without expires_at.
                $query->whereNull('expires_at')
                    ->where('abilities', 'like', '%"remember"%')
                    ->where(function ($query) use ($rememberDeadline): void {
                        $query->where(function ($query) use ($rememberDeadline): void {
                            $query->whereNotNull('last_used_at')
                                ->where('last_used_at', '<=', $rememberDeadline);
                        })->orWhere(function ($query) use ($rememberDeadline): void {
                            $query->whereNull('last_used_at')
                                ->where('created_at', '<=', $rememberDeadline);
                        });
                    });
            })
            ->orWhere(function ($query) use ($sessionDeadline): void {
                // Legacy non-remember tokens without expires_at.
                $query->whereNull('expires_at')
                    ->where(function ($query): void {
                        $query->whereNull('abilities')
                            ->orWhere('abilities', 'not like', '%"remember"%');
                    })
                    ->where(function ($query) use ($sessionDeadline): void {
                        $query->where(function ($query) use ($sessionDeadline): void {
                            $query->whereNotNull('last_used_at')
                                ->where('last_used_at', '<=', $sessionDeadline);
                        })->orWhere(function ($query) use ($sessionDeadline): void {
                            $query->whereNull('last_used_at')
                                ->where('created_at', '<=', $sessionDeadline);
                        });
                    });
            });

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('No expired Sanctum tokens found.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("Expired Sanctum tokens to delete: {$count}.");

            return self::SUCCESS;
        }

        $deleted = $query->delete();
        $this->info("Expired Sanctum tokens deleted: {$deleted}.");

        return self::SUCCESS;
    }
}
