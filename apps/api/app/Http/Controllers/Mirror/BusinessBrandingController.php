<?php
namespace App\Http\Controllers\Mirror;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Support\BusinessBranding;
use App\Support\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class BusinessBrandingController extends Controller
{
    public function show(Request $request, string $business)
    {
        return response()->json(BusinessBranding::payload(WorkspaceAccess::business($request, $business)));
    }
    private function locked(Request $request, string $business, int $version): Business
    {
        Business::whereKey($business)->lockForUpdate()->firstOrFail();
        $item = WorkspaceAccess::business($request, $business, 'settings.update');
        abort_if((int) $item->branding_version !== $version, 409, 'Business setup changed in another tab. Reload before saving.');
        return $item;
    }
    public function update(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'settings.update');
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone'], 'currency' => ['required', Rule::in(['LKR','USD','EUR','GBP','INR','AUD','AED'])],
            'country_code' => ['required', 'string', Rule::in(array_keys(config('mirror-countries')))],
            'contact_email' => ['required', 'email', 'max:254'], 'contact_phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9][0-9 ()-]{5,30}$/'],
            'address' => ['nullable', 'string', 'max:500'], 'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'brand_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'brand_accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'preferred_language' => ['required', Rule::in(['en','ta','si'])],
        ]);
        $version = (int) $data['version']; unset($data['version']);
        $data['brand_primary'] = strtoupper($data['brand_primary']); $data['brand_accent'] = strtoupper($data['brand_accent']);
        return DB::transaction(function () use ($request, $business, $version, $data) {
            $item = $this->locked($request, $business, $version);
            $item->forceFill($data);
            if ($item->isDirty() || !$item->branding_reviewed_at) $item->forceFill(['branding_version' => $version + 1, 'branding_reviewed_at' => now(), 'setup_confirmed_at' => null])->save();
            return response()->json(BusinessBranding::payload($item));
        }, 3);
    }
    public function complete(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'settings.update');
        $version = (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        return DB::transaction(function () use ($request, $business, $version) {
            $item = $this->locked($request, $business, $version);
            abort_unless(BusinessBranding::detailsReady($item) && $item->branding_reviewed_at, 422, 'Save complete contact details and review brand preferences first.');
            if (!$item->setup_confirmed_at) $item->forceFill(['setup_confirmed_at' => now(), 'branding_version' => $version + 1])->save();
            return response()->json(BusinessBranding::payload($item));
        }, 3);
    }
    public function uploadLogo(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'settings.update');
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096']]);
        $newPath = null; $oldPath = null;
        try {
            $result = DB::transaction(function () use ($request, $business, $data, &$newPath, &$oldPath) {
                $item = $this->locked($request, $business, (int) $data['version']);
                $file = $request->file('logo');
                $mime = $file->getMimeType();
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
                abort_unless($extension, 422, 'Unsupported image type.');
                $newPath = $file->storeAs('branding/'.$business, Str::uuid().'.'.$extension, 'local');
                abort_unless($newPath, 500, 'Logo could not be stored. Try again.');
                $oldPath = $item->logo_path;
                $item->forceFill(['logo_path' => $newPath, 'logo_mime' => $mime, 'branding_version' => $item->branding_version + 1, 'setup_confirmed_at' => null])->save();
                return response()->json(BusinessBranding::payload($item));
            });
        } catch (\Throwable $error) {
            if ($newPath) Storage::disk('local')->delete($newPath);
            throw $error;
        }
        if ($oldPath && $oldPath !== $newPath) Storage::disk('local')->delete($oldPath);
        return $result;
    }
    public function deleteLogo(Request $request, string $business)
    {
        WorkspaceAccess::business($request, $business, 'settings.update');
        $version = (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        $oldPath = null;
        $result = DB::transaction(function () use ($request, $business, $version, &$oldPath) {
            $item = $this->locked($request, $business, $version); $oldPath = $item->logo_path;
            if ($oldPath) $item->forceFill(['logo_path' => null, 'logo_mime' => null, 'branding_version' => $version + 1, 'setup_confirmed_at' => null])->save();
            return response()->json(BusinessBranding::payload($item));
        });
        if ($oldPath) Storage::disk('local')->delete($oldPath);
        return $result;
    }
    public function logo(Request $request, string $business)
    {
        $item = WorkspaceAccess::business($request, $business);
        abort_unless($item->logo_path && Storage::disk('local')->exists($item->logo_path), 404);
        return Storage::disk('local')->response($item->logo_path, 'logo', ['Content-Type' => $item->logo_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
