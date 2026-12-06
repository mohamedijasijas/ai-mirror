<?php
namespace App\Support;
use App\Models\Business;
final class BusinessBranding
{
    public static function card(Business $business): array
    {
        return ['brand_primary' => $business->brand_primary, 'brand_accent' => $business->brand_accent,
            'preferred_language' => $business->preferred_language,
            'logo_url' => $business->logo_path ? '/api/v1/businesses/'.$business->id.'/branding/logo?v='.$business->branding_version : null,
            'setup_confirmed' => $business->setup_confirmed_at !== null];
    }
    public static function detailsReady(Business $business): bool
    {
        return filled($business->name) && filled($business->country_code) && filled($business->contact_email)
            && filled($business->contact_phone) && filled($business->timezone) && filled($business->currency);
    }
    public static function payload(Business $business): array
    {
        $checks = [
            ['key' => 'details', 'label' => 'Business contact details', 'complete' => self::detailsReady($business)],
            ['key' => 'branding', 'label' => 'Brand preferences reviewed', 'complete' => $business->branding_reviewed_at !== null],
            ['key' => 'confirmation', 'label' => 'Setup confirmed', 'complete' => $business->setup_confirmed_at !== null],
        ];
        $done = count(array_filter($checks, fn ($check) => $check['complete']));
        return ['business' => array_merge(['id' => $business->id, 'name' => $business->name, 'timezone' => $business->timezone, 'currency' => $business->currency,
            'country_code' => $business->country_code, 'contact_email' => $business->contact_email, 'contact_phone' => $business->contact_phone,
            'address' => $business->address, 'website_url' => $business->website_url, 'version' => (int) $business->branding_version], self::card($business)),
            'progress' => ['checks' => $checks, 'percent' => (int) round($done / 3 * 100), 'ready_to_confirm' => self::detailsReady($business) && $business->branding_reviewed_at !== null, 'confirmed_at' => $business->setup_confirmed_at],
            'countries' => config('mirror-countries'),
            'can_edit' => in_array('settings.update', WorkspaceAccess::permissions($business->pivot->role), true)];
    }
}
