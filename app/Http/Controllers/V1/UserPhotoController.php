<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserPhotoController extends Controller
{
    public function show(Request $request, User $user): StreamedResponse
    {
        abort_unless(
            ($request->user()->uuid === $user->uuid
                || ($user->role === 'employee' && ($request->user()->isAdmin() || $request->user()->isHr())))
                && $user->photo_path
                && Storage::disk(config('filesystems.employee_photos_disk', 'local'))->exists($user->photo_path),
            404,
        );

        return Storage::disk(config('filesystems.employee_photos_disk', 'local'))->response($user->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
