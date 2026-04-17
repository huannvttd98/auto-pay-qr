<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Models\Merchant;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MerchantApiKeyCommand extends Command
{
    protected $signature = 'merchant:api-key {merchant : Merchant ID or code}';

    protected $description = 'Create a new API key for a merchant (the secret is shown only once)';

    public function handle(): int
    {
        $merchantArg = $this->argument('merchant');
        $merchant = is_numeric($merchantArg)
            ? Merchant::find($merchantArg)
            : Merchant::where('code', $merchantArg)->first();

        if (! $merchant) {
            $this->error("Merchant not found: {$merchantArg}");
            return self::FAILURE;
        }

        $key = 'apk_' . Str::random(32);
        $secret = Str::random(64);

        $apiKey = ApiKey::create([
            'merchant_id' => $merchant->id,
            'key' => $key,
            'secret_encrypted' => $secret,
        ]);

        $this->info("API key created for merchant [{$merchant->code}].");
        $this->newLine();
        $this->table(['Field', 'Value'], [
            ['Key', $key],
            ['Secret', $secret],
            ['Created at', $apiKey->created_at->toDateTimeString()],
        ]);
        $this->warn('Save the secret NOW — it will not be shown again.');

        return self::SUCCESS;
    }
}
