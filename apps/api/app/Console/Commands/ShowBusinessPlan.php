<?php
namespace App\Console\Commands;
use App\Models\Business;
use App\Support\Entitlements;
use Illuminate\Console\Command;
class ShowBusinessPlan extends Command {
 protected $signature='mirror:plans:show {business}';protected $description='Show current plan version, period, limits and usage for a business.';
 public function handle(): int {if(!Business::whereKey($this->argument('business'))->exists()){$this->error('Business not found.');return self::FAILURE;}$this->line(json_encode(Entitlements::overview($this->argument('business')),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return self::SUCCESS;}
}
