<?php

namespace App\Console\Commands;

use App\Services\DemoSite;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/** Every night on the public demo (routes/console.php), and after every deploy. */
#[Signature('mizarel:demo-reset')]
#[Description('Empty the public demo and fill it again (only with MIZAREL_DEMO=true)')]
class DemoReset extends Command
{
    public function handle(DemoSite $demo): int
    {
        try {
            $demo->rebuild();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('The demo is ready.');

        return self::SUCCESS;
    }
}
