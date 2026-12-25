<?php

namespace App\Console\Commands;

use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use Illuminate\Console\Command;

class ExpireBusinessTrials extends Command
{
    protected $signature = 'business:expire-trials';
    protected $description = 'Expire trial subscriptions for businesses and branches past their trial period';

    public function handle(): int
    {
        $expiredBusinesses = Business::where('subscription_status', 'trial')
            ->where('trial_ends_at', '<', now())
            ->update([
                'subscription_status' => 'expired',
                'is_active' => false,
            ]);

        $expiredBranches = BusinessBranch::where('subscription_status', 'trial')
            ->where('trial_ends_at', '<', now())
            ->update([
                'subscription_status' => 'expired',
                'is_active' => false,
            ]);

        $this->info("Expired {$expiredBusinesses} business trial(s) and {$expiredBranches} branch trial(s).");

        return Command::SUCCESS;
    }
}