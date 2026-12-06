<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:511'],
            'name' => ['sometimes', 'required_without:full_name', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required_without:full_name', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->uuid, 'uuid')],
            'phone' => ['nullable', 'string', 'regex:/^(?=(?:\\D*\\d){7})[0-9+().\\s-]{7,30}$/'],
            'address' => ['nullable', 'string', 'max:2000'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $user = $request->user();
        if (isset($validated['full_name'])) {
            $parts = preg_split('/\s+/', trim($validated['full_name']), 2) ?: [];
            $validated['name'] = $parts[0] ?? '';
            $validated['last_name'] = $parts[1] ?? '';
            unset($validated['full_name']);
        }
        if (isset($validated['email']) && $validated['email'] !== $user->email) {
            $validated['email_verified_at'] = null;
        }
        $photo = $request->file('photo');
        unset($validated['photo']);
        $oldPhotoPath = $user->photo_path;

        if ($photo) {
            $newPhotoPath = $photo->store('employee-photos', config('filesystems.employee_photos_disk', 'local'));
            if (! is_string($newPhotoPath)) {
                return response()->json(['message' => 'La photo n’a pas pu être enregistrée.'], 503);
            }
            $validated['photo_path'] = $newPhotoPath;
        }

        $user->forceFill($validated)->save();
        if ($photo && $oldPhotoPath) {
            Storage::disk(config('filesystems.employee_photos_disk', 'local'))->delete($oldPhotoPath);
        }

        return UserResource::make($user->refresh()->load('department'))->response();
    }

    public function notificationPreferences(Request $request): JsonResponse
    {
        return response()->json(['data' => array_replace(User::DEFAULT_NOTIFICATION_PREFERENCES, $request->user()->notification_preferences ?? [])]);
    }

    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'missingAttendance' => ['required', 'boolean'],
            'lateArrivals' => ['required', 'boolean'],
            'leaveRequests' => ['required', 'boolean'],
            'birthdayGreetings' => ['sometimes', 'boolean'],
            'salaryUpdates' => ['sometimes', 'boolean'],
            'hrRequests' => ['sometimes', 'boolean'],
        ]);
        $preferences = array_replace(User::DEFAULT_NOTIFICATION_PREFERENCES, $request->user()->notification_preferences ?? [], $validated);
        $request->user()->update(['notification_preferences' => $preferences]);

        return response()->json(['data' => $preferences]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Le mot de passe actuel est incorrect.',
                'errors' => [
                    'current_password' => ['Le mot de passe actuel est incorrect.'],
                ],
            ], 422);
        }

        $user->forceFill(['password' => $validated['password']])->save();

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
