<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Domain\Agency\Http\Resources\MeResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

final class MeController extends Controller
{
    public function __invoke(Request $request): MeResource
    {
        return new MeResource($request->user());
    }
}
