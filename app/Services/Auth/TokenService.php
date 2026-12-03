<?php
namespace App\Services\Auth;
use App\Models\RefreshToken; use App\Models\User; use Illuminate\Support\Facades\DB; use Illuminate\Support\Str; use Illuminate\Support\Carbon; use Illuminate\Authentication\AuthenticationException;
class TokenService {
    public function issue(User $user, string $device='api'): array {
        $plain=Str::random(96); $days=(int)config('sonaraa.refresh_token_days',30);
        $user->refreshTokens()->create(['token_hash'=>hash('sha256',$plain),'expires_at'=>now()->addDays($days),'user_agent'=>request()->userAgent(),'ip_address'=>request()->ip()]);
        $access=$user->createToken($device, ['*'], now()->addMinutes((int)(config('sanctum.expiration') ?: 4320)))->plainTextToken;
        return ['accessToken'=>$access,'refreshToken'=>$plain,'user'=>$this->userPayload($user)];
    }
    public function rotate(string $plain): array {
        return DB::transaction(function() use($plain) {
            $row=RefreshToken::where('token_hash',hash('sha256',$plain))->lockForUpdate()->first();
            if(!$row || !$row->isUsable()) throw new AuthenticationException('Refresh token is invalid or expired.');
            $user=$row->user; $row->update(['revoked_at'=>now()]);
            $issued=$this->issue($user,'api-refresh');
            $new=RefreshToken::where('token_hash',hash('sha256',$issued['refreshToken']))->first();
            $row->update(['replaced_by_id'=>$new?->id]);
            return $issued;
        });
    }
    public function revokeAll(User $user): void { $user->refreshTokens()->whereNull('revoked_at')->update(['revoked_at'=>now()]); }
    public function userPayload(User $u): array { return ['id'=>$u->public_id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role]; }
}
