<?php

namespace Tests\Feature;

use App\Jobs\GenerateTestCasesJob;
use App\Models\Component;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RbacAndDocsTest extends TestCase
{
    use RefreshDatabase;

    private string $validMarkdown = <<<'MD'
---
component: CheckoutForm
route: /checkout
test_ids:
  - checkout-card
  - checkout-submit
---

## Inputs
- Card details and billing address

## Validations
- Required fields enforced

## States
- Idle, processing, success, error

## Expected Behavior
- Displays order confirmation upon valid payment
MD;

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/components')->assertStatus(401);
        $this->getJson('/api/stats')->assertStatus(401);
        $this->getJson('/api/runs')->assertStatus(401);
    }

    public function test_viewer_is_forbidden_from_mutating_endpoints(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER]);
        $component = Component::create([
            'name' => 'Header',
            'route' => '/',
            'description' => 'Main header',
        ]);

        $this->actingAs($viewer)->getJson('/api/components')->assertOk();
        $this->actingAs($viewer)->postJson('/api/components', [
            'name' => 'New',
            'route' => '/new',
            'description' => 'Desc',
        ])->assertStatus(403);

        $this->actingAs($viewer)->postJson("/api/components/{$component->id}/docs", [
            'markdown_content' => $this->validMarkdown,
        ])->assertStatus(403);

        $this->actingAs($viewer)->postJson("/api/components/{$component->id}/runs", [
            'browsers' => ['chromium'],
        ])->assertStatus(403);
    }

    public function test_member_cannot_delete_component_or_manage_roles(): void
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $component = Component::create([
            'name' => 'Profile',
            'route' => '/profile',
            'description' => 'User profile',
        ]);

        $this->actingAs($member)->deleteJson("/api/components/{$component->id}")->assertStatus(403);
        $this->actingAs($member)->getJson('/api/users')->assertStatus(403);

        $this->actingAs($admin)->deleteJson("/api/components/{$component->id}")->assertNoContent();
    }

    public function test_saving_valid_component_doc_dispatches_ai_generation_job(): void
    {
        Queue::fake();

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'CheckoutForm',
            'route' => '/checkout',
            'description' => 'Checkout flow',
        ]);

        $response = $this->actingAs($member)->postJson("/api/components/{$component->id}/docs", [
            'markdown_content' => $this->validMarkdown,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.frontmatter.component', 'CheckoutForm');

        Queue::assertPushed(GenerateTestCasesJob::class);
    }

    public function test_saving_invalid_component_doc_returns_422_without_queuing_job(): void
    {
        Queue::fake();

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'CheckoutForm',
            'route' => '/checkout',
            'description' => 'Checkout flow',
        ]);

        $this->actingAs($member)->postJson("/api/components/{$component->id}/docs", [
            'markdown_content' => '# Missing frontmatter and sections',
        ])->assertStatus(422);

        Queue::assertNothingPushed();
    }
}
