<?php

namespace App\Domain\Platform\Exceptions;

use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class QuotaExceededException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(Response::HTTP_TOO_MANY_REQUESTS, $message);
    }
}
