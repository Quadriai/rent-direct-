<?php

test('links use https when the proxy reports a secure request', function () {
    $this->get('/', ['X-Forwarded-Proto' => 'https'])
        ->assertOk()
        ->assertSee('href="https://', escape: false);
});
