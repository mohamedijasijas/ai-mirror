<?php
namespace Tests\Feature\Mirror;
use App\Models\Business;
use App\Models\User;
class LanguageSupportTest extends MirrorTestCase
{
    public function test_supported_languages_and_english_default_are_public(): void
    {
        $this->getJson('/api/v1/languages')->assertOk()->assertJsonPath('locale','en')->assertJsonPath('supported',['en','ta','si'])->assertHeader('Content-Language','en');
    }
    public function test_tamil_regional_header_and_cache_headers(): void
    {
        $response=$this->getJson('/api/v1/languages',['Accept-Language'=>'ta-LK, en;q=0.7']);
        $response->assertOk()->assertJsonPath('locale','ta')->assertHeader('Content-Language','ta');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertContains('Accept-Language',$response->getVary());
    }
    public function test_sinhala_quality_preference_is_supported(): void
    {
        $this->getJson('/api/v1/languages',['Accept-Language'=>'en;q=0.2, si-LK;q=0.9'])->assertOk()->assertJsonPath('locale','si')->assertHeader('Content-Language','si');
    }
    public function test_unsupported_language_falls_back_and_query_cannot_inject_locale(): void
    {
        $this->getJson('/api/v1/languages?locale=../../private',['Accept-Language'=>'fr-FR'])->assertOk()->assertJsonPath('locale','en');
    }
    public function test_tamil_validation_retains_machine_keys_and_localizes_errors(): void
    {
        $response=$this->postJson('/api/v1/auth/login',['email'=>'not-email','password'=>''],['Accept-Language'=>'ta']);
        $response->assertUnprocessable()->assertJsonValidationErrors(['email','password'])->assertHeader('Content-Language','ta');
        $this->assertStringContainsString('மின்னஞ்சல்',$response->json('errors.email.0'));
        $this->assertStringContainsString('கடவுச்சொல்',$response->json('errors.password.0'));
    }
    public function test_sinhala_authentication_error_keeps_unauthorized_status(): void
    {
        $this->getJson('/api/v1/auth/me',['Accept-Language'=>'si'])->assertUnauthorized()->assertJsonPath('message','පිවිසීම අවශ්‍යයි.');
    }
    public function test_language_does_not_change_user_content_roles_memberships_or_selected_business(): void
    {
        $owner=User::factory()->create();$shop=Business::create(['name'=>'Overview']);$shop->members()->attach($owner->id,['role'=>'owner','status'=>'active']);
        $this->actingAs($owner)->withSession(['mirror_business_id'=>$shop->id])->getJson('/api/v1/businesses',['Accept-Language'=>'ta'])->assertOk()->assertJsonPath('businesses.0.name','Overview')->assertJsonPath('businesses.0.role','owner')->assertJsonPath('selected_business_id',$shop->id);
        $this->assertDatabaseCount('businesses',1);$this->assertDatabaseCount('business_memberships',1);
    }
    public function test_translated_permission_denial_still_blocks_staff_and_locale_is_reset(): void
    {
        $user=User::factory()->create();$shop=Business::create(['name'=>'Shop']);$shop->members()->attach($user->id,['role'=>'sales_staff','status'=>'active']);
        $this->actingAs($user)->postJson('/api/v1/businesses/'.$shop->id.'/staff-invitations',['email'=>'test@example.com','role'=>'admin','branch_ids'=>[]],['Accept-Language'=>'ta'])->assertForbidden()->assertJsonPath('message','உங்கள் பணியிடப் பதவிக்கு இந்தச் செயல் அனுமதிக்கப்படவில்லை.');
        $this->assertSame('en',app()->getLocale());
        $this->getJson('/api/v1/languages')->assertOk()->assertJsonPath('locale','en');
        $this->assertDatabaseCount('staff_invitations',0);
    }
}
