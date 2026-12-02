<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

#[Signature('push:keys {--plain : Print only the two .env lines}')]
#[Description('Generate the VAPID key pair used to send goal alerts (Web Push)')]
class GeneratePushKeys extends Command
{
    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $lines = "VAPID_PUBLIC_KEY={$keys['publicKey']}\nVAPID_PRIVATE_KEY={$keys['privateKey']}";

        if ($this->option('plain')) {
            $this->line($lines);

            return self::SUCCESS;
        }

        $this->components->info('Add these to your .env and keep them. Changing them drops every goal-alert subscription.');
        $this->line($lines);

        return self::SUCCESS;
    }
}
