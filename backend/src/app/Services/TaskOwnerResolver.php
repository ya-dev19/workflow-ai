<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TaskOwnerResolver
{
    /**
     * Resolve the authenticated owner, falling back to the seeded local development user.
     */
    public function resolve(Request $request): User
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user;
        }

        $user = User::query()->where('email', 'test@example.com')->first();

        if ($user) {
            return $user;
        }

        throw new HttpException(
            JsonResponse::HTTP_SERVICE_UNAVAILABLE,
            '開発用ユーザーが見つかりません。データベースをSeederで初期化してください。',
        );
    }
}
