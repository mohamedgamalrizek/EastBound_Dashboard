<?php

test('home redirects visitors to login', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});
