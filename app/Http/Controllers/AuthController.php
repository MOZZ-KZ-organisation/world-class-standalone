<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeClubRequest;
use App\Http\Requests\ChangeEmailRequest;
use App\Http\Requests\SendLoginCodeRequest;
use App\Http\Requests\SendRegisterCodeRequest;
use App\Http\Requests\VerifyCodeRequest;
use App\Http\Resources\ProfileResource;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\PhoneVerificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use TCG\Voyager\Models\Role;

class AuthController extends Controller
{
    public function __construct(protected PhoneVerificationService $verification)
    {
    }

    public function sendLoginCode(SendLoginCodeRequest $request)
    {
        $this->verification->send($request->phone, PhoneVerification::PURPOSE_LOGIN);

        return $this->codeSentResponse();
    }

    public function sendRegisterCode(SendRegisterCodeRequest $request)
    {
        $data = $request->validated();

        // Анкета ждёт подтверждения кода и сохраняется вместе с ним (клиент создаётся только после verify).
        $this->verification->send($data['phone'], PhoneVerification::PURPOSE_REGISTER, [
            'name'       => $data['name'],
            'email'      => $data['email'] ?? null,
            'birth_date' => Carbon::parse($data['birth_date'])->toDateString(),
            'club_id'    => $data['club_id'] ?? null,
        ]);

        return $this->codeSentResponse();
    }

    public function verifyCode(VerifyCodeRequest $request)
    {
        $verification = $this->verification->verify($request->phone, $request->password);

        $user = User::where('phone', $request->phone)->first();

        if ($verification->purpose === PhoneVerification::PURPOSE_REGISTER) {
            $user ??= $this->createClient($request->phone, $verification->payload ?? []);
        } elseif (!$user) {
            return response()->json(['message' => 'Пользователь не найден'], 404);
        }

        return response()->json([
            'token' => $user->createToken('auth-token')->plainTextToken,
        ]);
    }

    public function profile(Request $request)
    {
        return new ProfileResource($request->user()->load('club'));
    }

    /**
     * Смена клуба пользователя.
     */
    public function changeClub(ChangeClubRequest $request)
    {
        $user = $request->user();
        $user->update(['club_id' => $request->club_id]);

        return response()->json([
            'message' => 'Клуб обновлён',
            'club_id' => $user->club_id,
            'club'    => optional($user->club)->name,
        ]);
    }

    public function changeEmail(ChangeEmailRequest $request)
    {
        $request->user()->update(['email' => $request->email]);

        return response()->json(['message' => 'Email успешно обновлён']);
    }

    protected function createClient(string $phone, array $registration): User
    {
        return User::create(array_merge(
            User::splitName($registration['name'] ?? ''),
            [
                'phone'     => $phone,
                'email'     => $registration['email'] ?? null,
                'birthdate' => $registration['birth_date'] ?? null,
                'club_id'   => $registration['club_id'] ?? null,
                'role_id'   => Role::where('name', 'user')->value('id'),
                'password'  => Hash::make(Str::random(32)),
            ]
        ));
    }

    protected function codeSentResponse()
    {
        return response()->json([
            'message'    => 'Код отправлен',
            'expires_in' => (int) config('sms.code_ttl_minutes') * 60,
            'resend_in'  => (int) config('sms.resend_cooldown_seconds'),
        ]);
    }
}
