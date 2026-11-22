<?php

declare(strict_types=1);

it('responde ao health check', function () {
    $this->get('/up')->assertOk();
});

it('devolve erros da API em application/problem+json com request_id', function () {
    $response = $this->getJson('/api/v1/rota-inexistente');

    $response->assertNotFound()
        ->assertHeader('X-Request-Id')
        ->assertJsonPath('status', 404)
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'request_id']);

    expect($response->headers->get('Content-Type'))->toContain('application/problem+json');
});
