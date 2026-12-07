<?php

declare(strict_types=1);

namespace Pedrosalpr\LaravelApiProblem;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pedrosalpr\LaravelApiProblem\Exceptions\LaravelApiProblemException;
use Pedrosalpr\LaravelApiProblem\Http\LaravelHttpApiProblem;

class LaravelApiProblemManager
{
    public function make(\Throwable $exception, ?Request $request = null): LaravelApiProblem
    {
        return new LaravelApiProblem($exception, $this->resolveRequest($request));
    }

    public function render(\Throwable $exception, ?Request $request = null): JsonResponse
    {
        return $this->make($exception, $request)->render();
    }

    public function toDebuggableArray(\Throwable $exception, ?Request $request = null): array
    {
        return $this->make($exception, $request)->toDebuggableArray();
    }

    public function problem(
        int $statusCode,
        string $detail,
        ?string $instance = null,
        array $extensions = [],
        ?string $title = null,
        string $type = LaravelHttpApiProblem::TYPE_ABOUT_BLANK
    ): LaravelHttpApiProblem {
        return new LaravelHttpApiProblem(
            statusCode: $statusCode,
            detail: $detail,
            instance: $instance ?? $this->resolveRequest()->getUri(),
            extensions: $extensions,
            title: $title,
            type: $type,
        );
    }

    /**
     * @throws LaravelApiProblemException
     */
    public function throw(
        int $statusCode,
        string $detail,
        ?string $instance = null,
        array $extensions = [],
        ?string $title = null,
        string $type = LaravelHttpApiProblem::TYPE_ABOUT_BLANK,
        int $code = 0,
        ?\Throwable $previous = null
    ): never {
        throw new LaravelApiProblemException(
            statusCode: $statusCode,
            detail: $detail,
            instance: $instance ?? $this->resolveRequest()->getUri(),
            extensions: $extensions,
            title: $title,
            type: $type,
            code: $code,
            previous: $previous,
        );
    }

    private function resolveRequest(?Request $request = null): Request
    {
        return $request ?? request();
    }
}
