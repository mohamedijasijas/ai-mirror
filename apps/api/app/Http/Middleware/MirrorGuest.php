<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class MirrorGuest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()) return response()->json(['message' => 'You are already signed in. Refresh or sign out before continuing.'], 409);
        return $next($request);
    }
}
