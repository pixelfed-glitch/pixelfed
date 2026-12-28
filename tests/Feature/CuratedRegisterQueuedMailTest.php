<?php

use App\Mail\CuratedRegisterConfirmEmail;
use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Curated onboarding: confirmation emails go through the queue
|--------------------------------------------------------------------------
|
| Sending them during the request made sign up hang and fail with a gateway
| timeout when the mail server was unreachable (#60).
|
*/

beforeEach(function () {
    config([
        'instance.curated_registration.enabled' => true,
        'instance.curated_registration.state.fallback_on_closed_reg' => true,
        'pixelfed.open_registration' => false,
    ]);
    Mail::fake();
});

it('queues the confirmation email when an application is submitted', function () {
    $this->withSession([
        'cur-reg.form-username' => 'applicant',
        'cur-reg.form-password' => 'correct-horse-battery',
        'cur-reg.form-reason' => 'I would like to share my photos here',
    ])->post('/auth/sign_up', [
        'step' => 3,
        'email' => 'applicant@example.com',
    ])->assertOk();

    $record = CuratedRegister::whereEmail('applicant@example.com')->firstOrFail();

    Mail::assertNothingSent();
    Mail::assertQueued(
        CuratedRegisterConfirmEmail::class,
        fn ($mail) => $mail->hasTo('applicant@example.com') && $mail->verify->is($record)
    );
});

it('queues the resent confirmation email with the new code', function () {
    $record = new CuratedRegister;
    $record->username = 'applicant';
    $record->email = 'applicant@example.com';
    $record->verify_code = 'old-code';
    $record->save();

    $this->post('/auth/sign_up/resend-confirmation', [
        'email' => 'applicant@example.com',
    ])->assertOk();

    $code = $record->fresh()->verify_code;

    expect($code)->not->toBe('old-code');
    expect(CuratedRegisterActivity::whereRegisterId($record->id)->count())->toBe(1);
    Mail::assertNothingSent();
    Mail::assertQueued(
        CuratedRegisterConfirmEmail::class,
        fn ($mail) => $mail->hasTo('applicant@example.com') && $mail->verify->verify_code === $code
    );
});
