<?php
namespace App\Console\Commands;
use App\Support\CreditAudit;
use Illuminate\Console\Command;
class AuditCredits extends Command {
 protected $signature='mirror:credits:audit {business}';protected $description='Read-only credit ledger, running-balance and reservation-lifecycle reconciliation.';
 public function handle(): int {try{$r=CreditAudit::inspect($this->argument('business'));$this->line(json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return $r['consistent']?self::SUCCESS:self::FAILURE;}catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}}
}
