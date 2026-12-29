<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeEmailRequest;
use App\Http\Requests\ConfirmEmailCodeRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UploadPhotoRequest;
use App\Http\Resources\ProfileResource;
use App\Services\EmailChangeService;
use Illuminate\Support\Facades\Storage;

class UserProfileController extends Controller
{
    protected $emailService;

    public function __construct(EmailChangeService $emailService)
    {
        $this->emailService = $emailService;
    }

    /** Редактирование профиля: ФИО, дата рождения, email. Телефон меняется только через админку. */
    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        return new ProfileResource($user->fresh('club'));
    }

    public function uploadPhoto(UploadPhotoRequest $request)
    {
        $user = $request->user();
        $disk = Storage::disk(config('voyager.storage.disk', 'public'));

        $newPath = $disk->putFile('users', $request->file('photo'));
        $oldPath = $user->avatar;

        $user->update(['avatar' => $newPath]);

        // Стандартную заглушку и внешние URL не трогаем.
        if ($oldPath && $oldPath !== 'users/profile.png' && $oldPath !== 'users/default.png'
            && !filter_var($oldPath, FILTER_VALIDATE_URL)) {
            $disk->delete($oldPath);
        }

        return new ProfileResource($user->fresh('club'));
    }

    public function requestEmailChange(ChangeEmailRequest $request)
    {
        $user = $request->user();
        $this->emailService->sendVerificationCode($user, $request->email);
        return response()->json(['message' => 'Код подтверждения отправлен на новую почту']);
    }

    public function confirmEmailChange(ConfirmEmailCodeRequest $request)
    {
        $user = $request->user();
        $success = $this->emailService->confirmCode($user, $request->email, $request->code);
        if (!$success) {
            return response()->json(['message' => 'Неверный код или срок действия истёк'], 400);
        }
        return response()->json(['message' => 'Email успешно изменён']);
    }
}
