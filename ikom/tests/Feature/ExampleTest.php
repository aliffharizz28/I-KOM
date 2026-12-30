<?php

test('halaman utama membawa ke log masuk', function () {
    $response = $this->get('/');

    $response->assertRedirect('/login');
});
