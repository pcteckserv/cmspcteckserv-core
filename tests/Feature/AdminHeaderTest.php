<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pcteckserv\CmsCore\Models\Role;
use Tests\TestCase;

class AdminHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_reuses_one_help_panel_and_offers_three_themes_to_a_limited_user(): void
    {
        $user = User::factory()->create(['name' => '<script>Nome</script>']);
        $html = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()->assertSee('&lt;script&gt;Nome&lt;/script&gt;', false)->getContent();
        preg_match('~<header\b[^>]*>(.*?)</header>~s', $html, $header);
        $this->assertStringContainsString('aria-label="Ajuda e contactos"', $header[1]);
        $this->assertStringContainsString('id="cms-theme-menu"', $header[1]);
        $this->assertSame(1, substr_count($html, 'data-cms-help-widget'));
        foreach (['light', 'dark', 'system'] as $value) $this->assertStringContainsString('data-cms-theme-choice="'.$value.'"', $header[1]);
        $this->assertStringContainsString('id="cms-profile-menu"', $header[1]);
        $this->assertLessThan(strpos($html, '<body>'), strpos($html, 'cms-admin-theme'));
    }

    public function test_superadmin_has_the_same_controls_and_existing_profile_actions(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['key' => 'core.super_admin'], ['name' => 'Superadmin']);
        $user->cmsRoles()->sync([$role->id]);
        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()->assertSee('Ajuda e contactos')->assertSee('Os meus dados')->assertSee('Terminar sessão')->assertSee('data-cms-theme-choice="dark"', false);
    }

    public function test_public_login_does_not_receive_admin_theme_or_help_controls(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('data-cms-theme-choice', false)->assertDontSee('data-cms-help-toggle', false);
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }
}
