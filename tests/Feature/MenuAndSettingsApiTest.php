<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Content;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MenuAndSettingsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CmsRoleSeeder::class);
    }

    public function test_admin_can_create_menu_with_nested_items_and_public_api_hides_draft_page_links(): void
    {
        $user = $this->author();
        $published = Content::query()->create(['type' => 'page', 'author_id' => $user->getKey()]);
        $publishedTranslation = $published->translations()->create([
            'locale' => 'fa', 'title' => 'صفحه منتشرشده', 'slug' => 'published-page', 'status' => 'published',
        ]);
        $draft = Content::query()->create(['type' => 'page', 'author_id' => $user->getKey()]);
        $draftTranslation = $draft->translations()->create([
            'locale' => 'fa', 'title' => 'صفحه پیش‌نویس', 'slug' => 'draft-page', 'status' => 'draft',
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/admin/menus', [
            'name' => 'main', 'locale' => 'fa',
            'items' => [
                ['label' => 'خانه', 'url' => '/', 'position' => 0],
                ['label' => 'صفحه عمومی', 'content_translation_id' => $publishedTranslation->getKey(), 'position' => 1],
                ['label' => 'زیرمنوی صفحه پیش‌نویس', 'content_translation_id' => $draftTranslation->getKey(), 'parent_index' => 1, 'position' => 0],
                ['label' => 'والد پیش‌نویس', 'content_translation_id' => $draftTranslation->getKey(), 'position' => 2],
                ['label' => 'فرزند صفحه منتشرشده', 'content_translation_id' => $publishedTranslation->getKey(), 'parent_index' => 3, 'position' => 0],
            ],
        ])->assertCreated()->assertJsonPath('data.name', 'main');

        $this->getJson('/api/v1/public/menus/main?locale=fa')
            ->assertOk()->assertJsonPath('data.name', 'main')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonFragment(['label' => 'خانه'])
            ->assertJsonFragment(['label' => 'صفحه عمومی'])
            ->assertJsonMissing(['label' => 'زیرمنوی صفحه پیش‌نویس'])
            ->assertJsonMissing(['label' => 'والد پیش‌نویس'])
            ->assertJsonMissing(['label' => 'فرزند صفحه منتشرشده']);
    }

    public function test_menu_items_cannot_link_to_a_page_in_another_locale_or_to_another_menus_item(): void
    {
        $user = $this->author();
        $menu = Menu::query()->create(['name' => 'footer', 'locale' => 'fa']);
        $otherMenu = Menu::query()->create(['name' => 'other', 'locale' => 'fa']);
        $otherItem = $otherMenu->items()->create(['label' => 'خارجی']);
        $englishPage = Content::query()->create(['type' => 'page', 'author_id' => $user->getKey()]);
        $englishTranslation = $englishPage->translations()->create([
            'locale' => 'en', 'title' => 'English', 'slug' => 'english-page',
        ]);

        $this->actingAs($user)->putJson('/api/v1/admin/menus/'.$menu->getKey(), [
            'name' => 'footer', 'locale' => 'fa',
            'items' => [['label' => 'لینک نامعتبر', 'content_translation_id' => $englishTranslation->getKey()]],
        ])->assertUnprocessable();

        $this->putJson('/api/v1/admin/menus/'.$menu->getKey(), [
            'name' => 'footer', 'locale' => 'fa',
            'items' => [['id' => $otherItem->getKey(), 'label' => 'دستکاری']],
        ])->assertUnprocessable();
    }

    public function test_admin_can_update_allowlisted_site_settings_and_public_api_returns_only_public_fields(): void
    {
        $user = $this->author();
        $this->actingAs($user)->putJson('/api/v1/admin/settings', [
            'site_name' => 'یا فاطمه',
            'site_description' => 'وب‌سایت رسمی',
            'contact_email' => 'info@example.org',
            'social_links' => [['label' => 'Instagram', 'url' => 'https://instagram.com/example']],
        ])->assertOk()->assertJsonPath('data.site_name.value', 'یا فاطمه');

        $this->getJson('/api/v1/public/settings')
            ->assertOk()->assertJsonPath('data.site_name', 'یا فاطمه')
            ->assertJsonPath('data.contact_email', 'info@example.org')
            ->assertJsonMissingPath('data.password')
            ->assertJsonPath('data.social_links.0.label', 'Instagram');

        $this->actingAs($user)->putJson('/api/v1/admin/settings', [
            'contact_email' => 'not-an-email',
        ])->assertUnprocessable();
    }

    public function test_menu_and_settings_admin_routes_require_content_editor_access(): void
    {
        $this->getJson('/api/v1/admin/menus')->assertUnauthorized();
        $this->getJson('/api/v1/admin/settings')->assertUnauthorized();
        $user = $this->author();
        $this->actingAs($user)->getJson('/api/v1/admin/menus')->assertOk();
        $this->getJson('/api/v1/admin/settings')->assertOk();
    }

    public function test_public_category_archive_only_returns_published_audio_and_video_content(): void
    {
        $user = $this->author();
        $category = Category::query()->create(['scope' => 'content', 'is_active' => true]);
        $category->translations()->create(['locale' => 'fa', 'name' => 'مداحی', 'slug' => 'maddahi']);
        $published = Content::query()->create(['type' => 'audio', 'author_id' => $user->getKey()]);
        $published->translations()->create(['locale' => 'fa', 'title' => 'صوت منتشرشده', 'slug' => 'published-audio', 'status' => 'published']);
        $draft = Content::query()->create(['type' => 'audio', 'author_id' => $user->getKey()]);
        $draft->translations()->create(['locale' => 'fa', 'title' => 'صوت پیش‌نویس', 'slug' => 'draft-audio', 'status' => 'draft']);
        $category->contents()->attach([$published->getKey(), $draft->getKey()]);

        $this->getJson('/api/v1/public/categories?locale=fa')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.slug', 'maddahi');
        $this->getJson('/api/v1/public/categories/maddahi/contents?locale=fa')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'published-audio');
    }

    private function author(): User
    {
        $user = User::query()->create([
            'name' => 'Author',
            'email' => Str::uuid().'@example.org',
            'password' => 'ValidPassword123',
            'role' => UserRole::Author,
            'is_active' => true,
        ]);
        $role = Role::query()->where('normalized_name', mb_strtoupper(UserRole::Author->value))->firstOrFail();
        $user->roles()->attach($role);

        return $user;
    }
}
