<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SextaNet\LaravelOneclick\Facades\LaravelOneclick;
use SextaNet\LaravelOneclick\LaravelOneclick as Oneclick;
use SextaNet\LaravelOneclick\Models\OneclickCard;
use SextaNet\LaravelOneclick\Testing\OneclickSandbox;
use SextaNet\LaravelOneclick\Tests\Fixtures\Customer;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\SandboxRequestService;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;
use Transbank\Webpay\Oneclick\Responses\MallTransactionAuthorizeResponse;

function charge(string $tbkUser, string $buyOrder = 'parent-1'): MallTransactionAuthorizeResponse
{
    return Oneclick::pay('ana', $tbkUser, $buyOrder, [['commerce_code' => '597055555542', 'buy_order' => 'detail-1', 'amount' => 5000, 'installments_number' => 0]]);
}

it('inscribes and charges cards through the Transbank sandbox', function () {
    $sandbox = LaravelOneclick::fakeSandbox();

    $start = Oneclick::instance()->start('ana', 'ana@example.com', 'http://localhost/oneclick/response');

    expect($start->getUrlWebpay())->toBe(route('transbank-sandbox.oneclick'))
        ->and($sandbox)->toBeInstanceOf(OneclickSandbox::class)
        ->and($sandbox->sandbox())->toBe(TransbankSandbox::instance());

    $sandbox->resolve($start->getToken(), Outcome::Approved, TestCard::AmexCredit);

    $tbkUser = Oneclick::instance()->finish($start->getToken())->getTbkUser();

    expect(charge($tbkUser)->isApproved())->toBeTrue();

    $sandbox->assertCardInscribed('ana', TestCard::AmexCredit)->assertPaid('parent-1', 5000);
});

it('decides the next inscription and rejects the charges when asked', function () {
    $sandbox = LaravelOneclick::fakeSandbox();

    $sandbox->approvedTransaction($sandbox->approvedCard());

    $token = Oneclick::instance()->start('ana', 'ana@example.com', 'http://localhost/oneclick/response')->getToken();
    $tbkUser = Oneclick::instance()->finish($token)->getTbkUser();

    expect(charge($tbkUser)->isApproved())->toBeTrue();

    $sandbox->rejectedCharge();

    expect(charge($tbkUser, 'parent-2')->isApproved())->toBeFalse();
});

it('preloads an inscribed card for a model, ready to be charged', function () {
    Schema::create('customers', function (Blueprint $table) {
        $table->id();
        $table->string('username');
        $table->string('email');
        $table->timestamps();
    });

    (include __DIR__.'/../database/migrations/create_oneclick_cards_table.php')->up();

    $customer = Customer::create(['username' => 'ana', 'email' => 'ana@example.com']);

    $card = LaravelOneclick::fakeSandbox()->inscribedCard($customer, TestCard::VisaPrepaid);

    expect($card)->toBeInstanceOf(OneclickCard::class)
        ->and($customer->oneclick_cards()->sole()->is($card))->toBeTrue()
        ->and($card->username)->toBe('ana')
        ->and($card->card_type)->toBe('Visa')
        ->and($card->card_number)->toBe('XXXXXXXXXXXX6590')
        ->and(charge($card->tbk_user)->isApproved())->toBeTrue();
});

it('goes back to Transbank when the sandbox is disabled', function () {
    LaravelOneclick::fakeSandbox();

    TransbankSandbox::disable();

    expect(Oneclick::instance()->getRequestService())->not->toBeInstanceOf(SandboxRequestService::class)
        ->and(Oneclick::transactionInstance()->getRequestService())->not->toBeInstanceOf(SandboxRequestService::class);
});
