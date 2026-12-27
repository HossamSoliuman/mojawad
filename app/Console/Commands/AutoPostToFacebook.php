<?php

namespace App\Console\Commands;

use App\Services\FacebookAutoPoster;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoPostToFacebook extends Command
{
    protected $signature = 'content:auto-post';

    protected $description = 'Send approved content whose slot is near to the Facebook page, when auto posting is on';

    public function handle(FacebookAutoPoster $poster): int
    {
        $report = $poster->run();

        if ($report['problem'] !== null) {
            Log::warning('[content:auto-post] on hold, the Facebook page connection failed.', ['error' => $report['problem']]);
            $this->error('On hold, the Facebook page connection failed: '.$report['problem']);

            return self::FAILURE;
        }

        $this->info("{$report['sent']} sent, {$report['failed']} failed.");

        return $report['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
