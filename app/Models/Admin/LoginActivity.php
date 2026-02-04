<?php

namespace App\Models\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoginActivity extends Model
{
    use HasFactory;

    protected $fillable = [
        'token',
        'user_id',
        'user_agent',
        'browser',
        'platform',
        'device',
        'os',
        'login_ip_address',
        'login_at',
        'logout_at',
        'logout_reason',
        'logout_ip_address',
    ];

    protected $casts = [
        'login_at' => 'datetime',
        'logout_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function logout()
    {
        $this->logout_at = now();
        $this->save();
    }

    public function logoutWithReason($reason)
    {
        $this->logout_reason = $reason;
        $this->logout();
    }

    public function logoutWithIpAddress($ipAddress)
    {
        $this->logout_ip_address = $ipAddress;
        $this->logout();
    }

    public function logoutWithReasonAndIpAddress($reason, $ipAddress)
    {
        $this->logout_reason = $reason;
        $this->logout_ip_address = $ipAddress;
        $this->logout();
    }

    public function isLoggedOut()
    {
        return !is_null($this->logout_at);
    }
}
