<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */

namespace App\Addons\SocialAuth\Console;

use App\Models\Account\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeRefreshTokensCommand extends Command
{
    protected $signature = 'socialauth:purge-refresh-tokens
        {--dry-run : Count the stored tokens without removing them}
        {--force : Remove them without asking for confirmation}';

    protected $description = 'Remove the provider refresh tokens stored by earlier versions, which nothing reads';

    public function handle(): int
    {
        $tokens = DB::table('metadata')
            ->where('model_type', (new Customer)->getMorphClass())
            ->where('key', 'like', 'social\_%\_refresh\_token');
        $count = $tokens->count();

        if ($this->option('dry-run')) {
            $this->info($count.' stored refresh token(s) would be removed.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Remove '.$count.' stored refresh token(s)? This cannot be undone.')) {
            $this->warn('Nothing was removed.');

            return self::FAILURE;
        }

        $removed = 0;
        $tokens->select('id')->chunkById(500, function ($rows) use (&$removed) {
            $removed += DB::table('metadata')->whereIn('id', $rows->pluck('id'))->delete();
        });
        $this->info($removed.' stored refresh token(s) removed.');

        return self::SUCCESS;
    }
}
