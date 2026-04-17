<?php

namespace App\Console\Commands;

use App\Models\Merchant;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MerchantCreateCommand extends Command
{
    protected $signature = 'merchant:create
                            {name : Merchant display name}
                            {email : Merchant contact email}
                            {--code= : Merchant code (auto-generated from name if omitted)}
                            {--webhook-url= : Callback URL for this merchant}
                            {--webhook-secret= : Secret used to sign callback payloads (auto-generated if omitted)}';

    protected $description = 'Create a new merchant account';

    public function handle(): int
    {
        $name = $this->argument('name');
        $email = $this->argument('email');

        if (Merchant::where('email', $email)->exists()) {
            $this->error("Merchant with email {$email} already exists.");
            return self::FAILURE;
        }

        $code = $this->option('code') ?: $this->generateUniqueCode($name);
        $webhookSecret = $this->option('webhook-secret') ?: Str::random(48);

        $merchant = Merchant::create([
            'code' => $code,
            'name' => $name,
            'email' => $email,
            'status' => Merchant::STATUS_ACTIVE,
            'webhook_url' => $this->option('webhook-url'),
            'webhook_secret' => $webhookSecret,
        ]);

        $this->info('Merchant created successfully.');
        $this->newLine();
        $this->table(['Field', 'Value'], [
            ['ID', $merchant->id],
            ['Code', $merchant->code],
            ['Name', $merchant->name],
            ['Email', $merchant->email],
            ['Status', $merchant->status],
            ['Webhook URL', $merchant->webhook_url ?: '(none)'],
            ['Webhook Secret', $webhookSecret],
        ]);
        $this->warn('Save the webhook secret — it is used to sign callback payloads.');
        $this->line("Next: php artisan merchant:api-key {$merchant->id}");

        return self::SUCCESS;
    }

    private function generateUniqueCode(string $name): string
    {
        $base = Str::slug($name);
        $code = $base;
        $i = 1;
        while (Merchant::where('code', $code)->exists()) {
            $code = $base . '-' . $i++;
        }
        return $code;
    }
}
