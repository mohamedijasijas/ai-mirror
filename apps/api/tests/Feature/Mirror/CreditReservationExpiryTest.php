<?php

namespace Tests\Feature\Mirror;

use App\Models\{Business, CreditReservation};
use App\Support\{CreditAudit, CreditWallet};
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreditReservationExpiryTest extends MirrorTestCase
{
    private function fundedShop(): Business
    {
        $shop = Business::create(['name' => 'Expiry regression', 'currency' => 'LKR']);
        CreditWallet::adjust($shop->id, 'grant', 50, 0, (string) Str::uuid(), 'EXPIRY-TEST', 'Test operator', 'Expiry regression setup');
        return $shop;
    }

    public function test_deadline_stays_fixed_across_processing_capture_refund_and_retries(): void
    {
        $this->freezeTime();
        $shop = $this->fundedShop();
        $hold = CreditWallet::reserve($shop->id, (string) Str::uuid(), 3, 'local_test', 'Test operator', 'Reserve test credits')['reservation'];
        $deadline = $hold->fresh()->getRawOriginal('expires_at');
        foreach (['start', 'capture', 'refund'] as $action) {
            $this->travel(1)->minutes();
            $result = CreditWallet::settle($shop->id, $hold->id, $action, 'Test operator', 'Lifecycle regression test');
            $this->assertSame($deadline, $result['reservation']->fresh()->getRawOriginal('expires_at'));
            $retry = CreditWallet::settle($shop->id, $hold->id, $action, 'Test operator', 'Exact lifecycle retry');
            $this->assertTrue($retry['replayed']);
            $this->assertSame($deadline, $retry['reservation']->fresh()->getRawOriginal('expires_at'));
        }
        $audit = CreditAudit::inspect($shop->id);
        $this->assertTrue($audit['consistent']);
        $this->assertSame(50, $audit['available']);
        $this->assertSame(0, $audit['reserved']);
    }

    public function test_migration_preserves_existing_deadline_and_credit_records(): void
    {
        $shop = $this->fundedShop();
        $hold = CreditWallet::reserve($shop->id, (string) Str::uuid(), 3, 'local_test', 'Test operator', 'Reserve migration fixture')['reservation'];
        $before = DB::table('credit_reservations')->where('id', $hold->id)->first();
        $wallet = DB::table('credit_wallets')->where('business_id', $shop->id)->first();
        $ledger = DB::table('credit_ledger')->where('business_id', $shop->id)->orderBy('wallet_version')->get()->toJson();
        $migration = require database_path('migrations/2026_11_03_000100_fix_credit_reservation_expiry.php');
        $migration->up();
        $this->assertEquals($before, DB::table('credit_reservations')->where('id', $hold->id)->first());
        $this->assertEquals($wallet, DB::table('credit_wallets')->where('business_id', $shop->id)->first());
        $this->assertSame($ledger, DB::table('credit_ledger')->where('business_id', $shop->id)->orderBy('wallet_version')->get()->toJson());
    }

    public function test_mysql_schema_uses_datetime_without_automatic_timestamp_modifiers(): void
    {
        $connection = new MySqlConnection(new \PDO('sqlite::memory:'), '', '', ['driver' => 'mysql']);
        $connection->useDefaultSchemaGrammar();
        $original = Schema::getFacadeRoot();
        try {
            Schema::swap($connection->getSchemaBuilder());
            $migration = require database_path('migrations/2026_11_03_000100_fix_credit_reservation_expiry.php');
            $queries = $connection->pretend(fn () => $migration->up());
        } finally {
            Schema::swap($original);
        }
        $sql = strtolower(implode(' ', array_column($queries, 'query')));
        $this->assertStringContainsString('`expires_at` datetime not null', $sql);
        $this->assertStringNotContainsString('current_timestamp', $sql);
        $this->assertStringNotContainsString('on update', $sql);
    }
}
