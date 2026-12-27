<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Employer;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DeleteEmployer
{
    public function execute(Employer $employer): void
    {
        if ($employer->demands()->exists()) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Cannot delete an employer that still has demands.'
            );
        }

        $employer->delete();
    }
}
