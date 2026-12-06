<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use SextaNet\LaravelOneclick\LaravelOneclick;
use SextaNet\LaravelOneclick\Tests\Fixtures\Customer;

beforeEach(function () {
    Schema::create('customers', function (Blueprint $table) {
        $table->id();
        $table->string('username');
        $table->string('email');
        $table->timestamps();
    });

    (include __DIR__.'/../database/migrations/create_oneclick_cards_table.php')->up();

    $customer = Customer::create(['username' => 'ana', 'email' => 'ana@example.com']);

    Route::middleware('web')->group(function () use ($customer) {
        Route::get('/start', function () use ($customer) {
            LaravelOneclick::setApprovedUrl('/approved');
            LaravelOneclick::setRejectedUrl('/rejected');
            LaravelOneclick::setCancelledUrl('/cancelled');

            put_oneclickable_session($customer);
            put_oneclick_user_session('ana');

            return 'started';
        });

        Route::get('/another-request', fn () => 'ok');
    });
});

afterEach(fn () => LaravelOneclick::disableTests());

function finish_inscription(string $outcome): void
{
    $fake = LaravelOneclick::enableTests();

    match ($outcome) {
        'approved' => $fake->withInscriptionFinishApproved(),
        'rejected' => $fake->withInscriptionFinishRejected(),
        'cancelled' => $fake->withInscriptionFinishCancelled(),
    };
}

it('keeps the return urls when other requests happen before Transbank returns', function (string $outcome) {
    finish_inscription($outcome);

    $this->get('/start');
    $this->get('/another-request');
    $this->get('/another-request');

    $this->get(route('oneclick.response_url', ['TBK_TOKEN' => 'abc']))->assertRedirect("/{$outcome}");
})->with(['approved', 'rejected', 'cancelled']);

it('uses the return urls once and forgets all of them', function () {
    finish_inscription('cancelled');

    $this->get('/start');
    $this->get(route('oneclick.response_url', ['TBK_TOKEN' => 'abc']))->assertRedirect('/cancelled');

    expect(session()->has('approved_url'))->toBeFalse()
        ->and(session()->has('rejected_url'))->toBeFalse()
        ->and(session()->has('cancelled_url'))->toBeFalse();
});
