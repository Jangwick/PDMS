<?php

use App\Models\LoginLockout;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// php artisan pdms:otp-email admin@example.com me@gmail.com   attach
// php artisan pdms:otp-email admin@example.com                detach
Artisan::command('pdms:otp-email {login : The sign-in email of the account} {email? : Where its sign-in codes go; leave out to detach}', function () {
    $user = User::where('email', $this->argument('login'))->first();
    if (! $user) {
        $this->error('No account signs in with '.$this->argument('login').'.');

        return 1;
    }

    $email = $this->argument('email');
    if ($email !== null && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error($email.' is not an email address.');

        return 1;
    }

    $user->forceFill(['otp_email' => $email])->save();
    $this->info($email
        ? "Sign-in codes for {$user->email} now go to {$email}. Its sign-in email and password are unchanged."
        : "{$user->email} no longer has a verification email attached.");

    return 0;
})->purpose('Attach or detach the email an account receives its sign-in codes at');

// php artisan pdms:unlock admin@example.com
Artisan::command('pdms:unlock {email : The sign-in email to unlock}', function () {
    $locked = LoginLockout::secondsLeft($this->argument('email')) > 0;
    LoginLockout::clear($this->argument('email'));
    $this->info($this->argument('email').($locked ? ' is unlocked.' : ' was not locked.').' Its failed sign-in attempts are back to zero.');

    return 0;
})->purpose('Lift a sign-in lock and reset the failed attempts of a sign-in email');
