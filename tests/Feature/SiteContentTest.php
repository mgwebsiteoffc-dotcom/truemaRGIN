<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\SiteContent;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    }

    public function test_public_browsing_and_content_are_available_without_login(): void
    {
        $this->get('/')->assertOk()->assertSee('Know the price. Protect your margin.');
        $this->get('/register')->assertOk()->assertSee('Create your Starter trial');
        $this->getJson('/api/site/content')
            ->assertOk()
            ->assertJsonPath('content.hero_title', SiteContent::DEFAULTS['hero_title']);
    }

    public function test_only_a_super_admin_can_edit_and_reset_public_content(): void
    {
        $brand = $this->user(['email' => 'brand@example.in']);
        $admin = $this->user(['email' => 'admin@example.in', 'is_admin' => 1]);
        $brandToken = (new AuthController)->makeToken($brand->id);
        $adminToken = (new AuthController)->makeToken($admin->id);

        $this->withHeader('Authorization', 'Bearer '.$brandToken)
            ->putJson('/api/admin/content', ['content' => ['hero_title' => 'Not allowed']])
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/admin/content', ['content' => ['hero_title' => 'A plain-text enterprise heading']])
            ->assertOk()
            ->assertJsonPath('content.hero_title', 'A plain-text enterprise heading');
        $this->assertSame('A plain-text enterprise heading', SiteContent::where('key', 'hero_title')->value('value'));

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/admin/content', ['content' => ['not_a_real_key' => 'x']])
            ->assertStatus(422);

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/content/hero_title/reset')
            ->assertOk()
            ->assertJsonPath('content.hero_title', SiteContent::DEFAULTS['hero_title']);
    }

    public function test_admin_plan_change_activates_a_trial_and_admin_login_is_separate(): void
    {
        $admin = $this->user(['email' => 'admin@example.in', 'is_admin' => 1, 'password_hash' => hash('sha256', 'secret123')]);
        $brand = $this->user(['email' => 'trial@example.in', 'password_hash' => hash('sha256', 'secret123')]);
        $workspace = Workspace::create([
            'id' => (string) Str::uuid(),
            'user_id' => $brand->id,
            'brand_name' => 'Trial Brand',
            'plan' => 'starter',
            'plan_status' => 'trial',
        ]);
        Subscription::create([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspace->id,
            'plan' => 'starter',
            'status' => 'trial',
        ]);
        $adminToken = (new AuthController)->makeToken($admin->id);

        $this->postJson('/api/auth/login', ['email' => 'admin@example.in', 'password' => 'secret123'])->assertForbidden();
        $this->postJson('/api/admin/login', ['email' => 'admin@example.in', 'password' => 'secret123'])
            ->assertOk()
            ->assertJson(['is_admin' => true]);

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/brand/'.$workspace->id.'/plan', ['plan' => 'pro'])
            ->assertOk();
        $this->assertSame('active', $workspace->fresh()->plan_status);
        $this->assertSame('pro', $workspace->fresh()->plan);
        $this->assertSame('active', Subscription::where('workspace_id', $workspace->id)->value('status'));

        $workspace->update(['plan_status' => 'suspended']);
        Subscription::where('workspace_id', $workspace->id)->update(['status' => 'suspended']);
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/brand/'.$workspace->id.'/plan', ['plan' => 'scale'])
            ->assertOk();
        $this->assertSame('suspended', $workspace->fresh()->plan_status);
        $this->assertSame('suspended', Subscription::where('workspace_id', $workspace->id)->value('status'));
    }

    private function user(array $attributes): User
    {
        return User::create(array_merge([
            'id' => (string) Str::uuid(),
            'email' => Str::random(8).'@example.in',
            'password_hash' => hash('sha256', 'secret123'),
            'name' => 'Test User',
            'is_admin' => 0,
        ], $attributes));
    }
}
