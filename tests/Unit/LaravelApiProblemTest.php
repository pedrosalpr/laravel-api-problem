<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pedrosalpr\LaravelApiProblem\Exceptions\LaravelApiProblemException;
use Pedrosalpr\LaravelApiProblem\LaravelApiProblem;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('LaravelApiProblem renders HttpException with its original status code', function () {
    $request = Request::create('/api/protected', 'GET');
    $exception = new HttpException(Response::HTTP_UNAUTHORIZED, 'Unauthorized access.');

    $response = (new LaravelApiProblem($exception, $request))->render();

    expect($response->getStatusCode())->toBe(Response::HTTP_UNAUTHORIZED)
        ->and($response->headers->get('content-type'))->toBe('application/problem+json')
        ->and($response->getData(true))->toMatchArray([
            'status' => Response::HTTP_UNAUTHORIZED,
            'title' => 'Unauthorized',
            'detail' => 'Unauthorized access.',
        ]);
});

test('LaravelApiProblem renders AuthorizationException with 403', function () {
    $request = Request::create('/api/admin', 'GET');
    $exception = new AuthorizationException('Forbidden action.');

    $response = (new LaravelApiProblem($exception, $request))->render();

    expect($response->getStatusCode())->toBe(Response::HTTP_FORBIDDEN)
        ->and($response->getData(true))->toMatchArray([
            'status' => Response::HTTP_FORBIDDEN,
            'title' => 'Forbidden',
            'detail' => 'Forbidden action.',
        ]);
});

test('LaravelApiProblem renders ValidationException with errors extension', function () {
    $request = Request::create('/api/users', 'POST');
    $validator = Validator::make(['email' => 'invalid'], ['email' => 'required|email']);
    $exception = new ValidationException($validator);

    $response = (new LaravelApiProblem($exception, $request))->render();
    $data = $response->getData(true);

    expect($response->getStatusCode())->toBe(Response::HTTP_UNPROCESSABLE_ENTITY)
        ->and($data)->toHaveKey('errors.email');
});

test('LaravelApiProblem renders LaravelApiProblemException with custom fields', function () {
    $request = Request::create('/api/orders', 'POST');
    $exception = new LaravelApiProblemException(
        statusCode: 409,
        detail: 'Order already processed.',
        instance: 'https://example.com/api/orders/1',
        extensions: ['order_id' => 1],
        title: 'Conflict State',
        type: 'https://example.com/probs/conflict'
    );

    $response = (new LaravelApiProblem($exception, $request))->render();

    expect($response->getStatusCode())->toBe(409)
        ->and($response->getData(true))->toMatchArray([
            'status' => 409,
            'title' => 'Conflict State',
            'type' => 'https://example.com/probs/conflict',
            'detail' => 'Order already processed.',
            'instance' => 'https://example.com/api/orders/1',
            'order_id' => 1,
        ]);
});

test('LaravelApiProblem handles exceptions with string codes such as PDOException without TypeError', function () {
    $request = Request::create('/api/db', 'GET');
    $exception = new PDOException('SQLSTATE[23000]: Integrity constraint violation', 0);
    $reflection = new ReflectionProperty(Exception::class, 'code');
    $reflection->setValue($exception, '23000');

    $response = (new LaravelApiProblem($exception, $request))->render();

    expect($response->getStatusCode())->toBe(Response::HTTP_INTERNAL_SERVER_ERROR)
        ->and($response->getData(true)['status'])->toBe(Response::HTTP_INTERNAL_SERVER_ERROR);
});

test('LaravelApiProblem toDebuggableArray includes exception and previous chain', function () {
    $request = Request::create('/api/debug', 'GET');
    $root = new RuntimeException('Root cause', 10);
    $exception = new Exception('Wrapper error', 500, $root);

    $debug = (new LaravelApiProblem($exception, $request))->toDebuggableArray();

    expect($debug)
        ->toHaveKeys(['status', 'type', 'title', 'detail', 'instance', 'timestamp', 'exception'])
        ->and($debug['exception']['message'])->toBe('Wrapper error')
        ->and($debug['exception']['previous'])->toHaveCount(1)
        ->and($debug['exception']['previous'][0]['message'])->toBe('Root cause');
});

test('artisan commands generate extend and exception classes', function () {
    $extendPath = app_path('ApiProblem/CustomApiProblem.php');
    $exceptionPath = app_path('Exceptions/ApiProblem/CustomProblemException.php');

    File::delete([$extendPath, $exceptionPath]);

    $this->artisan('laravel-api-problem:extend', ['name' => 'CustomApiProblem'])
        ->assertSuccessful();

    $this->artisan('laravel-api-problem:exception', ['name' => 'CustomProblemException'])
        ->assertSuccessful();

    expect(File::exists($extendPath))->toBeTrue()
        ->and(File::exists($exceptionPath))->toBeTrue();

    File::delete([$extendPath, $exceptionPath]);
});
