<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\SubAgent;

final class CreateSubAgent
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(array $attributes): SubAgent
    {
        /** @var SubAgent $subAgent */
        $subAgent = SubAgent::query()->create($attributes);

        return $subAgent->load('branch');
    }
}
