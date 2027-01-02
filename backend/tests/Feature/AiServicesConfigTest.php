<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Platform administration > AI Services names the model that really answers. */
class AiServicesConfigTest extends TestCase
{
    use RefreshDatabase;

    private function chatModel(string $driver, string $url, string $model): string
    {
        config(['llm.text_driver' => $driver, 'llm.claude.base_url' => $url, 'llm.claude.model' => $model]);

        return $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum')
            ->getJson('/api/v1/platform/ai/config')->assertOk()->json('data.chat.model');
    }

    public function test_a_claude_name_behind_a_proxy_is_not_shown_as_the_model(): void
    {
        $this->assertSame('chosen by proxy.example', $this->chatModel('anthropicproxy', 'https://proxy.example/api', 'claude-sonnet-4-6'));
        $this->assertSame('glm-5.1', $this->chatModel('anthropicproxy', 'https://proxy.example/api', 'glm-5.1'));
        $this->assertSame('claude-sonnet-4-6', $this->chatModel('claude', 'https://api.anthropic.com', 'claude-sonnet-4-6'));
    }
}
