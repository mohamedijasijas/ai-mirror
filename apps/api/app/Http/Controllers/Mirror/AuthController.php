<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
class AuthController extends Controller
{
    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
    }
    public function register(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'business_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()],
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $business = Business::create(['name' => $data['business_name']]);
            $user->businesses()->attach($business->id, ['role' => 'owner', 'status' => 'active']);
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        // The account transaction stays successful even if SMTP is temporarily unavailable.
        $sent = true;
        try { event(new Registered($user)); } catch (\Throwable $error) { report($error); $sent = false; }
        return response()->json(['user' => $this->userData($user), 'verification_sent' => $sent], 201);
    }
    public function login(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'mirror-login:'.hash('sha256', $data['email'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 6)) return response()->json(['message' => 'Too many attempts. Try again shortly.'], 429)->header('Retry-After', RateLimiter::availableIn($key));
        if (!Auth::attempt($data, false)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('mirror_business_id');
        return response()->json(['user' => $this->userData($request->user())]);
    }
    public function me(Request $request) { return response()->json(['user' => $this->userData($request->user())]); }
    public function profile(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $request->user()->update($data);
        return response()->json(['user' => $this->userData($request->user())]);
    }
    public function logout(Request $request)
    {
        Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return response()->noContent();
    }
    public function resend(Request $request)
    {
        if (!$request->user()->hasVerifiedEmail()) $request->user()->sendEmailVerificationNotification();
        return response()->json(['message' => 'Verification email requested. Check your inbox.']);
    }
    public function verify(EmailVerificationRequest $request)
    {
        $request->fulfill();
        return redirect(rtrim(config('mirror.frontend_url'), '/').'/?verified=1');
    }
    public function forgot(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        Password::sendResetLink($data);
        return response()->json(['message' => 'If that email is registered, a reset link will be sent.']);
    }
    public function reset(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()]]);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) throw ValidationException::withMessages(['email' => __($status)]);
        return response()->json(['message' => 'Password updated. Sign in with your new password.']);
    }
    private function userData(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'email_verified_at' => $user->email_verified_at];
    }
}
