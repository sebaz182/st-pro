<?php

/*
 * Trusted hosts: only the exact host of APP_URL, outside "local" and the tests.
 */

use Illuminate\Http\Request;

beforeEach(function () {
    config(['app.url' => 'https://erp.example.com']);
});

afterEach(function () {
    app()['env'] = 'testing';
    Request::setTrustedHosts([]);
});

test('en producción rechaza un Host distinto al de APP_URL, incluidos subdominios', function () {
    app()['env'] = 'production';

    $this->get('https://evil.example/up')->assertBadRequest();
    $this->get('https://sub.erp.example.com/up')->assertBadRequest();
    $this->get('https://erp.example.com/up')->assertOk();
});

test('en el entorno local no restringe los hosts', function () {
    app()['env'] = 'local';

    $this->get('http://st-pro.test/up')->assertOk();
    $this->get('http://evil.example/up')->assertOk();
});
