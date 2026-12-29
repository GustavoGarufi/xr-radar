<?php

namespace App\Console\Commands;

use App\Models\GithubAccount;
use App\Services\AccountClassifier;
use Illuminate\Console\Command;

class RadarReclassifyAccountsCommand extends Command
{
    protected $signature = 'radar:reclassify-accounts';

    protected $description = 'Recompute stored account identity classifications from GitHub type, the verified registry, and overrides.';

    public function handle(AccountClassifier $classifier): int
    {
        $classifier->seedRegistry();
        $updated = 0;
        GithubAccount::query()->orderBy('id')->chunkById(200, function ($accounts) use ($classifier, &$updated) {
            foreach ($accounts as $account) {
                $classifier->persist($account);
                $updated++;
            }
        });
        $this->info('Reclassified '.$updated.' stored accounts. Contribution history was left unchanged.');

        return self::SUCCESS;
    }
}
