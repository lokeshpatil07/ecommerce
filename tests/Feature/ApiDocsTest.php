<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_api_documentation_ui_is_accessible(): void
    {
        $response = $this->get('/docs/api');

        $response->assertStatus(200);
    }

    public function test_openapi_specification_json_is_accessible(): void
    {
        $response = $this->getJson('/docs/api.json');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'openapi',
                'info' => [
                    'title',
                    'version',
                    'description',
                ],
                'paths',
            ]);
    }
}
