<?php

declare(strict_types=1);

test('the landing page renders the welcome component', function (): void {
    $response = $this->get('/');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('Welcome'));
});
