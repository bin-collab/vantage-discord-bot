<?php

namespace Tests\Feature\Admin;

use App\Enums\StaffRole;
use App\Filament\Widgets\BotHealthWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminLocale;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_admin_panel_defaults_to_simplified_chinese(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('仪表板')
            ->assertSee('成员管理')
            ->assertSee('工单管理');

        App::setLocale(AdminLocale::ZH_CN);
        Livewire::actingAs($admin)
            ->test(BotHealthWidget::class)
            ->assertSee('Discord Bot 状态');
    }

    public function test_authenticated_admin_can_switch_between_english_and_chinese(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->from('/admin')
            ->post(route('admin.locale.switch'), ['locale' => AdminLocale::EN])
            ->assertRedirect('/admin')
            ->assertSessionHas(AdminLocale::SESSION_KEY, AdminLocale::EN)
            ->assertCookie(AdminLocale::COOKIE_NAME, AdminLocale::EN);

        $this->assertSame(AdminLocale::EN, $admin->fresh()->locale);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Member Management')
            ->assertSee('Ticket Management');

        App::setLocale(AdminLocale::EN);
        Livewire::actingAs($admin)
            ->test(BotHealthWidget::class)
            ->assertSee('Discord Bot Status');

        $this->actingAs($admin)
            ->get('/admin/partners')
            ->assertOk()
            ->assertSee('Partner Members')
            ->assertSee('Sync Members from Discord');

        $this->actingAs($admin)
            ->from('/admin')
            ->post(route('admin.locale.switch'), ['locale' => AdminLocale::ZH_CN])
            ->assertRedirect('/admin')
            ->assertSessionHas(AdminLocale::SESSION_KEY, AdminLocale::ZH_CN);

        $this->assertSame(AdminLocale::ZH_CN, $admin->fresh()->locale);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('仪表板')
            ->assertSee('成员管理');
    }

    public function test_user_saved_locale_persists_without_session_key(): void
    {
        $admin = $this->createAdmin();
        $admin->forceFill(['locale' => AdminLocale::EN])->save();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Member Management');

        App::setLocale(AdminLocale::EN);
        Livewire::actingAs($admin)
            ->test(OperationalOverviewWidget::class)
            ->assertSee('Active Partners');
    }

    public function test_invalid_locale_is_rejected(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->from('/admin')
            ->post(route('admin.locale.switch'), ['locale' => 'fr_FR'])
            ->assertSessionHasErrors('locale');

        $this->assertNull($admin->fresh()->locale);
    }

    public function test_login_page_respects_locale_cookie(): void
    {
        $this->withCookie(AdminLocale::COOKIE_NAME, AdminLocale::EN)
            ->get('/admin/login')
            ->assertOk()
            ->assertSee('Sign in')
            ->assertSee('English');

        $this->withCookie(AdminLocale::COOKIE_NAME, AdminLocale::ZH_CN)
            ->get('/admin/login')
            ->assertOk()
            ->assertSee('简体中文');
    }

    public function test_chinese_and_english_translation_files_have_identical_keys(): void
    {
        $zhDir = lang_path(AdminLocale::ZH_CN);
        $enDir = lang_path(AdminLocale::EN);

        $zhFiles = array_map('basename', glob($zhDir.DIRECTORY_SEPARATOR.'*.php') ?: []);
        $enFiles = array_map('basename', glob($enDir.DIRECTORY_SEPARATOR.'*.php') ?: []);
        sort($zhFiles);
        sort($enFiles);

        $this->assertNotEmpty($zhFiles);
        $this->assertSame($zhFiles, $enFiles, 'zh_CN and en translation file lists must match.');

        foreach ($zhFiles as $file) {
            /** @var array<string, mixed> $zhTranslations */
            $zhTranslations = require $zhDir.DIRECTORY_SEPARATOR.$file;
            /** @var array<string, mixed> $enTranslations */
            $enTranslations = require $enDir.DIRECTORY_SEPARATOR.$file;

            $zhKeys = array_keys(Arr::dot($zhTranslations));
            $enKeys = array_keys(Arr::dot($enTranslations));
            sort($zhKeys);
            sort($enKeys);

            $this->assertSame(
                $zhKeys,
                $enKeys,
                "Translation keys mismatch in {$file}.",
            );
        }
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $role = Role::query()->where('slug', StaffRole::Admin->value)->firstOrFail();
        $user->roles()->sync([$role->getKey()]);

        return $user;
    }
}
