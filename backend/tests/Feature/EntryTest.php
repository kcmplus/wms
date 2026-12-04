<?php

namespace Tests\Feature;

use Tests\TestCase;

class EntryTest extends TestCase
{
    public function test_root_opens_the_warehouse_console(): void
    {
        $this->get('/')->assertRedirect('/admin/');
    }

    public function test_each_api_has_its_own_namespace(): void
    {
        $this->getJson('/api/v1/status')->assertExactJson([
            'service' => 'qinghe-wms', 'surface' => 'staff', 'status' => 'ok',
        ]);
        $this->getJson('/integration/v1/status')->assertExactJson([
            'service' => 'qinghe-wms', 'surface' => 'integration', 'status' => 'ok',
        ]);
    }

    public function test_unknown_api_routes_do_not_serve_a_vue_entry(): void
    {
        $this->get('/integration/v1/unknown')
            ->assertNotFound()->assertHeader('Content-Type', 'application/json');
        $this->get('/api/v1/unknown')
            ->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }
}
