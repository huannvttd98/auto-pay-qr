<?php

namespace App\Console\Commands;

use App\Models\Merchant;
use Illuminate\Console\Command;

class MerchantListCommand extends Command
{
    protected $signature = 'merchant:list {--status= : Filter by status}';

    protected $description = 'List all merchants';

    public function handle(): int
    {
        $query = Merchant::query()->withCount('apiKeys');

        if ($status = $this->option('status')) {
            $query->where('status', $status);
        }

        $merchants = $query->orderBy('id')->get();

        if ($merchants->isEmpty()) {
            $this->line('No merchants found.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Code', 'Name', 'Email', 'Status', 'Keys', 'Webhook'],
            $merchants->map(fn ($m) => [
                $m->id,
                $m->code,
                $m->name,
                $m->email,
                $m->status,
                $m->api_keys_count,
                $m->webhook_url ? 'set' : '-',
            ])->all()
        );

        return self::SUCCESS;
    }
}
