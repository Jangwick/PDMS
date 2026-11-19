<?php

use App\Models\IntegrationClient;
use App\Models\LoginLockout;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// php artisan pdms:otp-email admin@pdms.ph me@gmail.com   attach
// php artisan pdms:otp-email admin@pdms.ph                detach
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

// php artisan pdms:unlock admin@pdms.ph
Artisan::command('pdms:unlock {email : The sign-in email to unlock}', function () {
    $locked = LoginLockout::secondsLeft($this->argument('email')) > 0;
    LoginLockout::clear($this->argument('email'));
    $this->info($this->argument('email').($locked ? ' is unlocked.' : ' was not locked.').' Its failed sign-in attempts are back to zero.');

    return 0;
})->purpose('Lift a sign-in lock and reset the failed attempts of a sign-in email');

// php artisan pdms:integration-key
// Creates the one Bearer key every subsystem uses on /api/integrations/receive and
// /send (and the HR2 workforce endpoint), or replaces it: the old key stops working at once.
Artisan::command('pdms:integration-key', function () {
    $token = 'pdms_'.Str::random(48);

    IntegrationClient::updateOrCreate(['system_code' => 'cluster'], [
        'name' => 'HRMS cluster (shared key)',
        'token_hash' => hash('sha256', $token),
        'abilities' => ['integration:receive', 'integration:send', 'workforce:write'],
        'is_active' => true,
    ]);

    $this->info('Shared integration key. It is shown only now; PDMS keeps just its hash:');
    $this->line($token);
    $this->warn('Any earlier shared key no longer works.');

    return 0;
})->purpose('Create or replace the shared Bearer key for the cluster integration endpoints');
