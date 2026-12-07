<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pedrosalpr\LaravelApiProblem\Exceptions\LaravelApiProblemException;
use Pedrosalpr\LaravelApiProblem\Facades\LaravelApiProblem as LaravelApiProblemFacade;
use Pedrosalpr\LaravelApiProblem\Http\LaravelHttpApiProblem;
use Pedrosalpr\LaravelApiProblem\LaravelApiProblem;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

test('facade make returns LaravelApiProblem instance with explicit or resolved request', function () {
    $exception = new RuntimeException('Something failed', 503);
    $request = Request::create('https://example.com/api/orders', 'POST');

    $instanceWithRequest = LaravelApiProblemFacade::make($exception, $request);
    $instanceWithoutRequest = LaravelApiProblemFacade::make($exception);

    expect($instanceWithRequest)->toBeInstanceOf(LaravelApiProblem::class)
        ->and($instanceWithRequest->render()->getData(true)['instance'])->toBe('https://example.com/api/orders')
        ->and($instanceWithoutRequest)->toBeInstanceOf(LaravelApiProblem::class);
});

test('facade render returns problem+json response', function () {
    $request = Request::create('https://example.com/api/rate-limit', 'GET');
    $exception = new TooManyRequestsHttpException(60, 'Too many attempts.');

    $response = LaravelApiProblemFacade::render($exception, $request);

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->getStatusCode())->toBe(Response::HTTP_TOO_MANY_REQUESTS)
        ->and($response->headers->get('content-type'))->toBe('application/problem+json')
        ->and($response->getData(true))->toMatchArray([
            'status' => Response::HTTP_TOO_MANY_REQUESTS,
            'title' => 'Too Many Requests',
            'detail' => 'Too many attempts.',
            'instance' => 'https://example.com/api/rate-limit',
        ]);
});

test('facade toDebuggableArray includes trace and nested previous exceptions', function () {
    $request = Request::create('https://example.com/api/chain', 'GET');
    $first = new InvalidArgumentException('Invalid ID', 101);
    $second = new LogicException('Domain failure', 202, $first);
    $third = new RuntimeException('Unhandled wrapper', 500, $second);

    $debug = LaravelApiProblemFacade::toDebuggableArray($third, $request);

    expect($debug['exception']['type'])->toBe(RuntimeException::class)
        ->and($debug['exception']['previous'])->toHaveCount(2)
        ->and($debug['exception']['previous'][0]['type'])->toBe(LogicException::class)
        ->and($debug['exception']['previous'][1]['type'])->toBe(InvalidArgumentException::class);
});

test('facade problem creates LaravelHttpApiProblem with defaults and custom values', function () {
    $problem = LaravelApiProblemFacade::problem(
        statusCode: 402,
        detail: 'Insufficient credits.',
        instance: 'https://example.com/api/billing',
        extensions: ['balance' => 0, 'required' => 50],
        title: 'Payment Required',
        type: 'https://example.com/probs/insufficient-credits'
    );

    expect($problem)->toBeInstanceOf(LaravelHttpApiProblem::class)
        ->and($problem->toArray())->toMatchArray([
            'status' => 402,
            'title' => 'Payment Required',
            'type' => 'https://example.com/probs/insufficient-credits',
            'detail' => 'Insufficient credits.',
            'instance' => 'https://example.com/api/billing',
            'balance' => 0,
            'required' => 50,
        ]);
});

test('facade throw throws LaravelApiProblemException', function () {
    expect(fn () => LaravelApiProblemFacade::throw(
        statusCode: 409,
        detail: 'Duplicate resource.',
        instance: 'https://example.com/api/items',
        extensions: ['sku' => 'ABC-123'],
        title: 'Duplicate SKU',
        type: 'https://example.com/probs/duplicate-sku'
    ))->toThrow(LaravelApiProblemException::class, 'Duplicate resource.');
});

test('handles subclasses of AuthorizationException and ValidationException', function () {
    $request = Request::create('/api/subclass', 'POST');

    $authException = new class('Custom forbidden') extends AuthorizationException {};
    $authResponse = LaravelApiProblemFacade::render($authException, $request);

    expect($authResponse->getStatusCode())->toBe(Response::HTTP_FORBIDDEN);

    $validator = Validator::make(['name' => ''], ['name' => 'required']);
    $validationException = new class($validator) extends ValidationException {};
    $validationResponse = LaravelApiProblemFacade::render($validationException, $request);

    expect($validationResponse->getStatusCode())->toBe(Response::HTTP_UNPROCESSABLE_ENTITY)
        ->and($validationResponse->getData(true))->toHaveKey('errors.name');
});

test('extracts associative, scalar, and empty context() from exceptions', function () {
    $request = Request::create('/api/context', 'GET');

    $arrayContextException = new class('Context array error', 422) extends Exception
    {
        public function context(): array
        {
            return ['request_id' => 'req-123', 'tenant' => 'acme'];
        }
    };

    $scalarContextException = new class('Context scalar error', 400) extends Exception
    {
        public function context(): string
        {
            return 'extra-info';
        }
    };

    $emptyContextException = new class('Context empty error', 400) extends Exception
    {
        public function context(): array
        {
            return [];
        }
    };

    expect(LaravelApiProblemFacade::render($arrayContextException, $request)->getData(true))
        ->toMatchArray(['request_id' => 'req-123', 'tenant' => 'acme'])
        ->and(LaravelApiProblemFacade::render($scalarContextException, $request)->getData(true))
        ->toMatchArray([0 => 'extra-info'])
        ->and(LaravelApiProblemFacade::render($emptyContextException, $request)->getData(true))
        ->not->toHaveKey(0);
});

test('uses exception class name as detail when exception message is empty', function () {
    $request = Request::create('/api/empty-msg', 'GET');
    $exception = new RuntimeException('');

    $data = LaravelApiProblemFacade::render($exception, $request)->getData(true);

    expect($data['detail'])->toBe(RuntimeException::class);
});

test('falls back to 500 for out-of-range HttpException or generic exception codes and uses Unknown title when unmapped', function () {
    $request = Request::create('/api/codes', 'GET');

    $invalidHttp = new HttpException(200, 'Strange status');
    $invalidGeneric = new Exception('Generic error', 700);
    $validGeneric = new Exception('Service down', 503);
    $unmappedStatus = new HttpException(498, 'Token expired');

    expect(LaravelApiProblemFacade::render($invalidHttp, $request)->getStatusCode())->toBe(500)
        ->and(LaravelApiProblemFacade::render($invalidGeneric, $request)->getStatusCode())->toBe(500)
        ->and(LaravelApiProblemFacade::render($validGeneric, $request)->getStatusCode())->toBe(503)
        ->and(LaravelApiProblemFacade::render($unmappedStatus, $request)->getData(true))
        ->toMatchArray([
            'status' => 498,
            'title' => 'Unknown',
            'detail' => 'Token expired',
        ]);
});
