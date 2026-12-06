<?php
namespace App\Providers;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
class MirrorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->addToMiddlewarePriorityBefore(\Illuminate\Session\Middleware\StartSession::class, \App\Http\Middleware\MirrorLocale::class);
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) { $schedule->command('mirror:purge-private-media --limit=500')->everyFifteenMinutes()->withoutOverlapping(15); });
        config(['filesystems.disks.mirror_private_media'=>['driver'=>'local','root'=>storage_path('app/private/customer-media'),'visibility'=>'private','throw'=>true,'serve'=>false]]);
        RateLimiter::for('mirror-private-media', fn (Request $r) => [Limit::perMinute(10)->by('private-media:'.$r->user()?->id), Limit::perDay(100)->by('private-media-day:'.$r->user()?->id)]);
        $this->commands([\App\Console\Commands\PurgePrivateMedia::class,\App\Console\Commands\AdjustCredits::class,\App\Console\Commands\SimulateCredits::class,\App\Console\Commands\ReleaseExpiredCredits::class,\App\Console\Commands\AuditCredits::class,\App\Console\Commands\AssignBusinessPlan::class,\App\Console\Commands\ShowBusinessPlan::class,\App\Console\Commands\PurgeCatalogueImports::class,\App\Console\Commands\PurgeProductImages::class]);
        foreach (['preview'=>8,'apply'=>6,'export'=>6] as $action=>$limit) RateLimiter::for('mirror-csv-'.$action, fn (Request $r) => Limit::perMinute($limit)->by('csv-'.$action.':'.$r->user()?->id));
        RateLimiter::for('mirror-inventory-change', fn (Request $r) => Limit::perMinute(30)->by('stock:'.$r->user()?->id));
        RateLimiter::for('mirror-media-change', fn (Request $request) => Limit::perMinute(30)->by('product-media:'.$request->user()?->id));
        RateLimiter::for('mirror-catalogue-change', fn (Request $request) => Limit::perMinute(60)->by('catalogue:'.$request->user()?->id));
        RateLimiter::for('mirror-member-change', fn (Request $request) => Limit::perMinute(20)->by('mirror-member-change:'.$request->user()?->id));
        RateLimiter::for('mirror-branding-change', fn (Request $request) => Limit::perMinute(30)->by('mirror-branding-change:'.$request->user()?->id));
        RateLimiter::for('mirror-branch-change', fn (Request $request) => Limit::perMinute(30)->by('mirror-branch-change:'.$request->user()?->id));
        RateLimiter::for('mirror-invite-public', fn (Request $request) => Limit::perMinute(30)->by('invite-public:'.$request->ip()));
        RateLimiter::for('mirror-invite-register', fn (Request $request) => Limit::perMinute(6)->by('invite-register:'.$request->ip()));
        RateLimiter::for('mirror-invite-manage', fn (Request $request) => Limit::perMinute(10)->by('invite-manage:'.$request->user()?->id));
        RateLimiter::for('mirror-public', fn (Request $request) => Limit::perMinute(30)->by('mirror-public:'.$request->ip()));
        foreach (['register', 'forgot', 'reset', 'verify', 'resend', 'create-workspace'] as $name) {
            RateLimiter::for('mirror-'.$name, fn (Request $request) => Limit::perMinute(6)->by('mirror-'.$name.':'.($request->user()?->id ?? $request->ip())));
        }
        ResetPassword::createUrlUsing(fn (User $user, string $token): string =>
            rtrim(config('mirror.frontend_url'), '/').'/?'.http_build_query([
                'screen' => 'reset-password', 'token' => $token, 'email' => $user->email,
            ])
        );
    }
}
