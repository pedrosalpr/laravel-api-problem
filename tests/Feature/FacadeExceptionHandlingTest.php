<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Pedrosalpr\LaravelApiProblem\Facades\LaravelApiProblem;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    $handler = new class($this->app) extends Handler
    {
        public function render($request, Throwable $e)
        {
            return LaravelApiProblem::render($e, $request);
        }
    };

    $this->app->instance(ExceptionHandler::class, $handler);
});

test('http routes return problem+json when handled via LaravelApiProblem facade', function () {
    Route::get('/api/facade/forbidden', fn () => throw new AuthorizationException('No access.'));
    Route::get('/api/facade/conflict', fn () => throw new HttpException(Response::HTTP_CONFLICT, 'Resource conflict.'));
    Route::post('/api/facade/validate', function () {
        request()->validate(['name' => 'required|string']);
    });
    Route::get('/api/facade/problem', fn () => LaravelApiProblem::throw(
        statusCode: Response::HTTP_BAD_REQUEST,
        detail: 'Invalid coupon.',
        extensions: ['coupon' => 'EXPIRED2026'],
        title: 'Invalid Coupon',
        type: 'https://example.com/probs/invalid-coupon'
    ));

    getJson('/api/facade/forbidden')
        ->assertStatus(Response::HTTP_FORBIDDEN)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'status' => Response::HTTP_FORBIDDEN,
            'title' => 'Forbidden',
            'detail' => 'No access.',
        ]);

    getJson('/api/facade/conflict')
        ->assertStatus(Response::HTTP_CONFLICT)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'status' => Response::HTTP_CONFLICT,
            'title' => 'Conflict',
            'detail' => 'Resource conflict.',
        ]);

    postJson('/api/facade/validate', [])
        ->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonStructure(['status', 'type', 'title', 'detail', 'instance', 'timestamp', 'errors' => ['name']]);

    getJson('/api/facade/problem')
        ->assertStatus(Response::HTTP_BAD_REQUEST)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'status' => Response::HTTP_BAD_REQUEST,
            'title' => 'Invalid Coupon',
            'type' => 'https://example.com/probs/invalid-coupon',
            'detail' => 'Invalid coupon.',
            'coupon' => 'EXPIRED2026',
        ]);
});
