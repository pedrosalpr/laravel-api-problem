<?php

declare(strict_types=1);

namespace Pedrosalpr\LaravelApiProblem\Facades;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Pedrosalpr\LaravelApiProblem\Http\LaravelHttpApiProblem;
use Pedrosalpr\LaravelApiProblem\LaravelApiProblem as LaravelApiProblemInstance;
use Pedrosalpr\LaravelApiProblem\LaravelApiProblemManager;

/**
 * @method static LaravelApiProblemInstance make(\Throwable $exception, ?Request $request = null)
 * @method static JsonResponse              render(\Throwable $exception, ?Request $request = null)
 * @method static array                     toDebuggableArray(\Throwable $exception, ?Request $request = null)
 * @method static LaravelHttpApiProblem     problem(int $statusCode, string $detail, ?string $instance = null, array $extensions = [], ?string $title = null, string $type = LaravelHttpApiProblem::TYPE_ABOUT_BLANK)
 * @method static never                     throw(int $statusCode, string $detail, ?string $instance = null, array $extensions = [], ?string $title = null, string $type = LaravelHttpApiProblem::TYPE_ABOUT_BLANK, int $code = 0, ?\Throwable $previous = null)
 *
 * @see LaravelApiProblemManager
 */
class LaravelApiProblem extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LaravelApiProblemManager::class;
    }
}
